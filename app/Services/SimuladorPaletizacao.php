<?php

namespace App\Services;

use DomainException;
use Illuminate\Support\Facades\Cache;

/**
 * Simula o controlador (CLP) e o processo de paletização.
 * O estado fica em cache (arquivo) e avança conforme o tempo decorrido a cada consulta.
 */
class SimuladorPaletizacao
{
    private const KEY = 'transpallet.estado';
    private const SENSORES = [
        'entrada' => 'Sensor de Entrada',
        'saida'   => 'Sensor de Saída',
        'altura'  => 'Sensor de Altura',
    ];

    // ---------- cálculos puros (Etapa 4) ----------

    /** Quantidade restante e percentual de conclusão (limitado a 100%). */
    public static function calcular(int $produzidas, int $meta): array
    {
        $progresso = $meta > 0 ? min(100, round($produzidas / $meta * 100, 1)) : 0;

        return ['restante' => max(0, $meta - $produzidas), 'progresso' => $progresso];
    }

    public function capacidadePalete(): int
    {
        return config('transpallet.colunas') * config('transpallet.linhas') * config('transpallet.camadas');
    }

    // ---------- persistência ----------

    private function carregar(): array
    {
        return Cache::store('file')->get(self::KEY) ?? $this->inicial();
    }

    private function salvar(array $s): void
    {
        Cache::store('file')->forever(self::KEY, $s);
    }

    private function inicial(): array
    {
        $s = [
            'lote' => null, 'lote_seq' => 1023, 'produzidas' => 0,
            'paletes_concluidos' => 0, 'caixas_palete' => 0,
            'status' => 'parado', 'motivo' => 'Aguardando configuração de lote',
            'emergencia' => false, 'clp' => 'online', 'modo' => 'Produção', 'falhas_auto' => true,
            'sensores' => [], 'atividades' => [], 'alertas' => [], 'historico' => [],
            'acumulo' => 0.0, 'ciclo_atual' => config('transpallet.ciclo_nominal'),
            'ultimo_tick' => microtime(true), 'ultima_amostra' => 0,
            'inicio_ts' => null, 'rend_anterior' => null,
        ];
        foreach (self::SENSORES as $chave => $nome) {
            $s['sensores'][$chave] = ['nome' => $nome, 'estado' => 'ok', 'msg' => null];
        }

        return $s;
    }

    private function log(array &$s, string $msg, string $nivel = 'info'): void
    {
        array_unshift($s['atividades'], ['hora' => date('H:i:s'), 'msg' => $msg, 'nivel' => $nivel]);
        $s['atividades'] = array_slice($s['atividades'], 0, 30);
    }

    private function alertar(array &$s, string $id, string $msg, string $nivel): void
    {
        $s['alertas'][$id] = ['msg' => $msg, 'nivel' => $nivel];
    }

    // ---------- comandos ----------

    public function iniciarLote(string $produto, int $meta): array
    {
        if ($meta <= 0) {
            throw new DomainException('A meta deve ser maior que zero.');
        }
        $s = $this->carregar();
        if ($s['emergencia']) {
            throw new DomainException('Emergência ativa: rearme o sistema antes de iniciar um lote.');
        }
        if ($s['status'] === 'falha') {
            throw new DomainException('Há uma falha ativa: rearme o sistema antes de iniciar um lote.');
        }

        if ($s['lote']) {
            $s['rend_anterior'] = $this->rendimento($s) ?? $s['rend_anterior'];
        }
        $s['lote_seq']++;
        $s['lote'] = ['id' => $s['lote_seq'], 'produto' => $produto, 'meta' => $meta, 'inicio' => date('H:i:s')];
        $s['inicio_ts'] = microtime(true);
        $s['produzidas'] = 0;
        $s['paletes_concluidos'] = 0;
        $s['caixas_palete'] = 0;
        $s['historico'] = [];
        $s['acumulo'] = 0.0;
        $s['ultimo_tick'] = microtime(true);
        $s['ultima_amostra'] = 0;
        $s['status'] = 'operacao';
        $s['motivo'] = 'Operação normal';
        $this->log($s, "Novo lote #{$s['lote_seq']} iniciado — meta de {$meta} caixas ({$produto})");
        $this->salvar($s);

        return $this->publico($s);
    }

    public function alterarMeta(int $meta, string $pin): array
    {
        if ($pin !== (string) config('transpallet.pin')) {
            throw new DomainException('Usuário não autorizado a alterar a meta.');
        }
        if ($meta <= 0) {
            throw new DomainException('A meta deve ser maior que zero.');
        }
        $s = $this->carregar();
        if (!$s['lote']) {
            throw new DomainException('Não há lote ativo.');
        }
        $antiga = $s['lote']['meta'];
        $s['lote']['meta'] = $meta;
        if ($s['status'] === 'parado' && $s['motivo'] === 'Lote concluído' && $s['produzidas'] < $meta) {
            $s['motivo'] = 'Meta ampliada — aguardando retomada';
        }
        $this->log($s, "Meta alterada de {$antiga} para {$meta} caixas", 'aviso');
        $this->salvar($s);

        return $this->publico($s);
    }

    public function comando(string $acao, ?string $sensor = null): array
    {
        $s = $this->carregar();

        switch ($acao) {
            case 'pausar':
                if ($s['status'] === 'operacao') {
                    $s['status'] = 'parado';
                    $s['motivo'] = 'Pausa solicitada pelo operador';
                    $this->log($s, 'Processo pausado', 'aviso');
                }
                break;

            case 'retomar':
                if ($s['emergencia'] || $s['status'] === 'falha') {
                    throw new DomainException('Rearme o sistema antes de retomar.');
                }
                if (!$s['lote']) {
                    throw new DomainException('Configure um lote antes de retomar.');
                }
                if ($s['produzidas'] >= $s['lote']['meta']) {
                    throw new DomainException('Meta já atingida. Inicie um novo lote.');
                }
                $s['status'] = 'operacao';
                $s['motivo'] = 'Operação normal';
                $s['ultimo_tick'] = microtime(true);
                $this->log($s, 'Processo retomado');
                break;

            case 'falha':
                $chave = ($sensor && isset(self::SENSORES[$sensor])) ? $sensor : 'altura';
                $this->falha($s, $chave, 'Falha injetada pela simulação');
                break;

            case 'emergencia':
                $s['emergencia'] = true;
                $s['status'] = 'falha';
                $s['motivo'] = 'Emergência acionada';
                $this->alertar($s, 'emergencia', 'EMERGÊNCIA ACIONADA — máquina parada', 'critico');
                $this->log($s, 'Emergência acionada', 'critico');
                break;

            case 'rearmar':
                $s['emergencia'] = false;
                $s['alertas'] = [];
                foreach (array_keys($s['sensores']) as $chave) {
                    $s['sensores'][$chave]['estado'] = 'ok';
                    $s['sensores'][$chave]['msg'] = null;
                }
                if ($s['clp'] !== 'online') {
                    $this->alertar($s, 'clp', 'Sem comunicação com o CLP. Isso NÃO confirma que a máquina está parada.', 'aviso');
                }
                $s['status'] = 'parado';
                $s['motivo'] = 'Rearme realizado — aguardando retomada';
                $this->log($s, 'Sistema rearmado', 'aviso');
                break;

            case 'clp':
                if ($s['clp'] === 'online') {
                    $s['clp'] = 'falha';
                    $this->alertar($s, 'clp', 'Sem comunicação com o CLP. Isso NÃO confirma que a máquina está parada.', 'aviso');
                    $this->log($s, 'Comunicação com o CLP perdida', 'aviso');
                } else {
                    $s['clp'] = 'online';
                    unset($s['alertas']['clp']);
                    $s['ultimo_tick'] = microtime(true);
                    $this->log($s, 'Comunicação com o CLP restabelecida');
                }
                break;

            case 'auto':
                $s['falhas_auto'] = !$s['falhas_auto'];
                break;

            default:
                throw new DomainException('Comando desconhecido.');
        }

        $this->salvar($s);

        return $this->publico($s);
    }

    private function falha(array &$s, string $sensor, string $detalhe): void
    {
        $s['status'] = 'falha';
        $s['motivo'] = self::SENSORES[$sensor] . ' em falha';
        $s['sensores'][$sensor]['estado'] = 'falha';
        $s['sensores'][$sensor]['msg'] = $detalhe;
        $this->alertar($s, 'sensor_' . $sensor, $s['motivo'] . ' — verificar a instalação', 'critico');
        $this->log($s, $s['motivo'], 'critico');
    }

    // ---------- avanço da simulação ----------

    public function avancar(): array
    {
        $s = $this->carregar();
        $agora = microtime(true);
        $dt = min($agora - $s['ultimo_tick'], 10);
        $s['ultimo_tick'] = $agora;

        // Com o CLP fora do ar o painel não recebe eventos: a produção exibida congela.
        if ($s['status'] === 'operacao' && $s['clp'] === 'online' && $s['lote']) {
            $s['acumulo'] += $dt;
            while ($s['status'] === 'operacao' && $s['acumulo'] >= $s['ciclo_atual']) {
                $s['acumulo'] -= $s['ciclo_atual'];
                $s['ciclo_atual'] = config('transpallet.ciclo_nominal') * (1 + mt_rand(0, 30) / 100);
                $this->produzirCaixa($s);
            }
        }

        if ($s['lote'] && $s['clp'] === 'online' && $agora - $s['ultima_amostra'] >= 5) {
            $s['ultima_amostra'] = $agora;
            $s['historico'][] = ['t' => date('H:i:s'), 'v' => $this->rendimento($s) ?? 0];
            $s['historico'] = array_slice($s['historico'], -60);
        }

        $this->salvar($s);

        return $this->publico($s);
    }

    private function produzirCaixa(array &$s): void
    {
        $cap = $this->capacidadePalete();
        if ($s['caixas_palete'] >= $cap) {
            $s['caixas_palete'] = 0; // novo palete assume o lugar do anterior
        }
        $s['produzidas']++;
        $s['caixas_palete']++;

        if ($s['caixas_palete'] === $cap) {
            $s['paletes_concluidos']++;
            $this->log($s, "Palete #{$s['paletes_concluidos']} concluído com sucesso ({$cap} caixas)");
        }

        if ($s['produzidas'] >= $s['lote']['meta']) {
            $s['status'] = 'parado';
            $s['motivo'] = 'Lote concluído';
            $this->log($s, "Lote #{$s['lote']['id']} concluído — {$s['produzidas']} caixas");

            return;
        }

        if ($s['falhas_auto'] && mt_rand() / mt_getrandmax() < config('transpallet.prob_falha')) {
            $this->falha($s, array_rand(self::SENSORES), 'Falha aleatória (simulação)');
        }
    }

    /**
     * Rendimento = (caixas × ciclo nominal) ÷ tempo decorrido do lote × 100.
     * Combina disponibilidade (paradas) e desempenho (velocidade), limitado a 100%.
     */
    private function rendimento(array $s): ?float
    {
        if (!$s['lote'] || !$s['inicio_ts']) {
            return null;
        }
        $decorrido = microtime(true) - $s['inicio_ts'];
        if ($decorrido < 5) {
            return null;
        }

        return min(100, round($s['produzidas'] * config('transpallet.ciclo_nominal') / $decorrido * 100, 1));
    }

    // ---------- saída para a interface ----------

    private function publico(array $s): array
    {
        $meta = $s['lote']['meta'] ?? 0;
        $calc = self::calcular($s['produzidas'], $meta);
        $rend = $this->rendimento($s);
        $online = $s['clp'] === 'online';

        return [
            'lote' => $s['lote'],
            // Sem comunicação o estado real é desconhecido — nunca "parado".
            'status' => $online ? $s['status'] : 'desconhecido',
            'motivo' => $online ? $s['motivo'] : 'Comunicação indisponível',
            'emergencia' => $s['emergencia'],
            'clp' => $s['clp'],
            'modo' => $s['modo'],
            'falhas_auto' => $s['falhas_auto'],
            'produzidas' => $s['produzidas'],
            'meta' => $meta,
            'restante' => $calc['restante'],
            'progresso' => $calc['progresso'],
            'paletes_concluidos' => $s['paletes_concluidos'],
            'caixas_palete' => $s['caixas_palete'],
            'palete' => [
                'colunas' => config('transpallet.colunas'),
                'linhas' => config('transpallet.linhas'),
                'camadas' => config('transpallet.camadas'),
                'capacidade' => $this->capacidadePalete(),
            ],
            'palete_completo' => $s['caixas_palete'] >= $this->capacidadePalete(),
            'rendimento' => $rend,
            'rendimento_delta' => ($rend !== null && $s['rend_anterior'] !== null) ? round($rend - $s['rend_anterior'], 1) : null,
            'sensores' => $s['sensores'],
            'atividades' => $s['atividades'],
            'alertas' => array_values($s['alertas']),
            'historico' => $s['historico'],
            'agora' => date('c'),
        ];
    }
}
