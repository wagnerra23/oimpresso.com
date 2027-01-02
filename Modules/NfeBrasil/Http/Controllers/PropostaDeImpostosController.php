<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Plataforma\PlanoDaJana;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\NfeBrasil\Services\Tributacao\PropostaDeImpostos;

/**
 * "Configurar com a IA" na Tributação (UC-NFTR-111 a 119). A permissão `nfe.tributacao.manage` é da rota. Ver e tirar
 * linha valem para todos; pedir à IA é do Jana Pro. Nenhuma rota daqui grava regra: isso é o aceite do contador.
 */
class PropostaDeImpostosController extends Controller
{
    public function __construct(private readonly PropostaDeImpostos $proposta, private readonly PlanoDaJana $plano) {}

    /** GET /nfe-brasil/tributacao/proposta-ia */
    public function index(Request $request): JsonResponse
    {
        $biz = $this->empresa($request);

        return response()->json(['pro' => $this->plano->ehPro($biz)] + $this->proposta->painel($biz));
    }

    /** POST /nfe-brasil/tributacao/proposta-ia — pede a proposta do próximo lote de NCMs. */
    public function gerar(Request $request): JsonResponse
    {
        $biz = $this->empresa($request);
        abort_unless($this->plano->ehPro($biz), 403, 'Configurar os impostos com a IA faz parte do Jana Pro.');
        set_time_limit(180); // a IA responde em até 120 s
        $r = $this->proposta->gerar($biz, $request->user());

        return response()->json($r + ['pro' => true] + $this->proposta->painel($biz));
    }

    /** POST /nfe-brasil/tributacao/proposta-ia/{id}/tirar */
    public function tirar(Request $request, int $id): JsonResponse
    {
        $biz = $this->empresa($request);
        $this->proposta->tirar($biz, $id, $request->user());

        return response()->json(['pro' => $this->plano->ehPro($biz)] + $this->proposta->painel($biz));
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('business.id');
    }
}
