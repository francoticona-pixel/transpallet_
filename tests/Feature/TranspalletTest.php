<?php

namespace Tests\Feature;

use App\Services\SimuladorPaletizacao;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TranspalletTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::store('file')->forget('transpallet.estado');
    }

    public function test_calculo_de_progresso_e_restante(): void
    {
        $r = SimuladorPaletizacao::calcular(128, 350);
        $this->assertSame(222, $r['restante']);
        $this->assertEquals(36.6, $r['progresso']);
    }

    public function test_progresso_limitado_a_100(): void
    {
        $this->assertEquals(100, SimuladorPaletizacao::calcular(120, 80)['progresso']);
    }

    public function test_meta_e_configuravel_por_lote(): void
    {
        foreach ([80, 350, 500] as $meta) {
            $this->postJson('/api/lote', ['produto' => 'Produto A', 'meta' => $meta])
                ->assertOk()->assertJsonPath('meta', $meta);
        }
    }

    public function test_meta_zero_e_rejeitada(): void
    {
        $this->postJson('/api/lote', ['produto' => 'Produto A', 'meta' => 0])->assertStatus(422);
    }

    public function test_alterar_meta_exige_usuario_autorizado(): void
    {
        $this->postJson('/api/lote', ['produto' => 'A', 'meta' => 100]);
        $this->postJson('/api/meta', ['meta' => 150, 'pin' => 'errado'])->assertStatus(422);
        $this->postJson('/api/meta', ['meta' => 150, 'pin' => config('transpallet.pin')])->assertOk()->assertJsonPath('meta', 150);
    }

    public function test_emergencia_bloqueia_retomada_ate_rearme(): void
    {
        $this->postJson('/api/lote', ['produto' => 'A', 'meta' => 100]);
        $this->postJson('/api/comando', ['acao' => 'emergencia'])->assertJsonPath('status', 'falha');
        $this->postJson('/api/comando', ['acao' => 'retomar'])->assertStatus(422);
        $this->postJson('/api/comando', ['acao' => 'rearmar'])->assertJsonPath('status', 'parado');
    }

    public function test_sem_clp_o_estado_e_desconhecido_e_nao_parado(): void
    {
        $this->postJson('/api/lote', ['produto' => 'A', 'meta' => 100]);
        $this->postJson('/api/comando', ['acao' => 'clp'])->assertJsonPath('status', 'desconhecido');
    }
}
