<?php

declare(strict_types=1);

namespace Modules\Fiscal\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Modules\NfeBrasil\Exceptions\ReenvioRecusadoException;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\Operacoes\CorrecaoDaRecusa;
use RuntimeException;

/** /fiscal/acoes/nfe/{emissao}/correcao: GET mostra o que muda no cliente, POST corrige e reenvia. */
class CorrecaoDaRecusaController extends Controller
{
    public function __construct(private readonly CorrecaoDaRecusa $correcao) {}

    public function previa(Request $request, int $emissao): JsonResponse
    {
        return $this->responder($request, fn (int $biz) => $this->correcao->previa($biz, $emissao));
    }

    public function aplicar(Request $request, int $emissao): JsonResponse
    {
        $ie = (string) $request->validate(['ie' => 'required|string|max:20'])['ie'];

        return $this->responder($request, function (int $biz) use ($request, $emissao, $ie): array {
            $nova = $this->correcao->aplicar($biz, $emissao, $ie);
            activity('fiscal.nfe')->causedBy($request->user())
                ->withProperties(['business_id' => $biz, 'emissao' => $emissao, 'nova' => $nova->id, 'status' => $nova->status])->log('nfe.recusa_corrigida');

            return ['ok' => $nova->status === 'autorizada', 'numero' => $nova->numero, 'motivo' => trim("{$nova->cstat} {$nova->motivo}")];
        }, mudaCliente: true);
    }

    private function responder(Request $request, callable $fazer, bool $mudaCliente = false): JsonResponse
    {
        $u = $request->user();
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($u->can('superadmin') || $u->can('fiscal.nfe.acoes'), 403, 'Sem permissão fiscal.nfe.acoes');
        abort_unless(! $mudaCliente || $u->can('superadmin') || $u->can('customer.update'), 403, 'Sem permissão para alterar o cliente');
        abort_unless($biz > 0 && FuncoesDoFiscal::ligada($biz, 'corrigir_recusa'), 404);
        try {
            return response()->json($fazer($biz));
        } catch (ReenvioRecusadoException $e) {
            Log::error('Fiscal.correcao.reenvio falhou', ['business_id' => $biz, 'error' => $e->getPrevious()?->getMessage()]);

            return response()->json(['message' => $e->getMessage(), 'acao' => $e->recusa['acao'] ?? null], 422);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
