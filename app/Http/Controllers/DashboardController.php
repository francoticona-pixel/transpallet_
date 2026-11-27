<?php

namespace App\Http\Controllers;

use App\Services\SimuladorPaletizacao;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private SimuladorPaletizacao $sim)
    {
    }

    public function index()
    {
        return view('dashboard');
    }

    /** Consultado periodicamente pela interface (polling). Avança a simulação e devolve o estado. */
    public function estado(): JsonResponse
    {
        return response()->json($this->sim->avancar());
    }

    public function iniciarLote(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'produto' => 'required|string|max:60',
            'meta'    => 'required|integer|min:1|max:100000', // meta sempre configurável, maior que zero
        ], [
            'meta.min' => 'A meta deve ser maior que zero.',
            'meta.integer' => 'A meta deve ser um número inteiro.',
        ]);

        return $this->executar(fn () => $this->sim->iniciarLote($dados['produto'], (int) $dados['meta']));
    }

    public function alterarMeta(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'meta' => 'required|integer|min:1|max:100000',
            'pin'  => 'required|string',
        ]);

        return $this->executar(fn () => $this->sim->alterarMeta((int) $dados['meta'], $dados['pin']));
    }

    public function comando(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'acao'   => 'required|in:pausar,retomar,falha,emergencia,rearmar,clp,auto',
            'sensor' => 'nullable|in:entrada,saida,altura',
        ]);

        return $this->executar(fn () => $this->sim->comando($dados['acao'], $dados['sensor'] ?? null));
    }

    private function executar(callable $acao): JsonResponse
    {
        try {
            return response()->json($acao());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
