# Transpallet — Fase 2 (Laravel)

Dashboard web de monitoramento de paletização com dados simulados, conforme a documentação do projeto.

## Instalação (copie estes arquivos sobre um projeto Laravel 11/12 novo)
```bash
composer create-project laravel/laravel transpallet

php artisan config:clear
php artisan serve          # http://127.0.0.1:8000
php artisan test           # testes das regras (meta, progresso, emergência, CLP)
```
Opcional no `.env`: `TRANSPALLET_PIN=1234` e `APP_TIMEZONE=America/Sao_Paulo` (em `config/app.php`: `'timezone' => 'America/Sao_Paulo'`).

## Mapa dos arquivos
| Arquivo | Função |
|---|---|
| `app/Services/SimuladorPaletizacao.php` | Simula CLP/processo: produção, paradas, falhas, emergência, perda de comunicação, atividades, alertas |
| `app/Http/Controllers/DashboardController.php` | Endpoints e validação (meta > 0) |
| `routes/web.php` | `/`, `/api/estado`, `/api/lote`, `/api/meta`, `/api/comando` |
| `resources/views/dashboard.blade.php` | Interface conforme protótipo de alta fidelidade |
| `public/js/transpallet.js` | Polling a cada 1 s, indicadores, palete isométrico, gráfico |
| `config/transpallet.php` | Ciclo, dimensões do palete (3×2×3 = 18), probabilidade de falha, PIN |

## Decisões técnicas (Etapas 2–5)
- **Meta nunca fixa:** informada a cada lote (campo "Configurar lote"); validação `meta >= 1`. Alteração com lote ativo exige PIN de usuário autorizado e fica registrada nas atividades.
- **Cálculos:** restante = meta − produzidas; progresso = produzidas / meta × 100, limitado a 100% (ex.: 128 de 350 → 222 restantes, 36,6%).
- **Lote ≠ palete:** o palete tem capacidade própria (config); o painel mostra "paletes concluídos" e "caixas no palete em montagem" separadamente do total do lote. Cada caixa ocupa uma posição (camada/linha/coluna) no palete isométrico; ao completar aparece "PALETE COMPLETO".
- **Status:** texto + indicador (não só cor). Verde = normal, âmbar = parado/aviso, vermelho = falha crítica/emergência. Avisos comuns aparecem em faixa âmbar; falhas críticas em faixa vermelha com "Rearmar".
- **CLP offline:** o painel mostra "Sem comunicação" (estado desconhecido), nunca "Parado".
- **Rendimento:** caixas × ciclo nominal ÷ tempo decorrido do lote (disponibilidade × desempenho), máx. 100%, comparado ao lote anterior.
- **Atualização:** polling (1 s) em `/api/estado`; a simulação avança pelo tempo decorrido.
- **Stack:** Laravel + Blade + JavaScript puro + SVG/CSS (sem dependências de front-end).
- **Segurança:** o botão de emergência é só visual/registro; a parada real deve ser por hardware, independente da web.

## Integração futura com equipamentos reais (pesquisa)
- **OPC UA:** padrão industrial para ler tags do CLP (estado, contador de caixas, sensores) com modelo de dados e segurança; no PHP costuma-se usar um gateway (Node-RED/Python) em vez de falar OPC UA direto.
- **MQTT:** publicação/assinatura leve; o CLP/gateway publica tópicos como `transpallet/lote/producao`; o Laravel assina (php-mqtt/client) e grava o estado no lugar do simulador.
- **Node-RED:** ponte visual entre OPC UA/Modbus e MQTT/HTTP, útil para tratar e normalizar dados.
- **API REST:** ideal para comandos pontuais e histórico (ex.: o gateway chama `POST /api/...`); substitui o `SimuladorPaletizacao` mantendo o mesmo JSON.
- **WebSocket:** troca o polling por push em tempo real (Laravel Reverb + Echo), reduzindo latência e carga.
- Caminho sugerido: CLP → OPC UA → Node-RED → MQTT → Laravel (Reverb) → navegador. Trocar apenas a origem do método `avancar()`.
