<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sells;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SellsV3Controller;
use App\Services\FeatureFlagService;
use App\Services\Sells\ProntidaoDaVendaParaFaturar;
use App\Services\Sells\RecebimentoDaVenda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Pronto para faturar e receber, na gaveta da venda (US-SELL-084 · UC-SH-10..17).
 *
 *   GET /sells/{id}/faturar-receber → { data: { ligado, venda, prontidao, recebivel, pode } }
 *
 * Só leitura. Receber não passa por aqui: o bloco da gaveta chama a baixa do Financeiro
 * (POST /financeiro/unificado/{id}/baixar), que tem a regra e a permissão dela; este controlador só diz
 * qual título baixar e se o botão aparece. Nenhuma rota emite nota.
 *
 * `ligado` segue a flag da venda V3 (`useV3SellsGravar`, desligada por padrão): sem ela o bloco não
 * aparece na gaveta, que é a mesma da tela de venda padrão. A `prontidao` monta a nota para responder como o Emitir
 * (UC-SH-35), então só sai com o bloco ligado e para a aba Fiscal (`?parte=receber`, da aba Pagamento, não a lê).
 * Permissão: a mesma de abrir a gaveta (`SellController::sheetData`); quem só vê as próprias vendas
 * (ou as em que é comissionado) só lê essas. Tier 0: a empresa vem da sessão; venda de outra empresa = 404.
 */
class FaturarReceberController extends Controller
{
    public function __construct(
        private readonly ProntidaoDaVendaParaFaturar $prontidao,
        private readonly RecebimentoDaVenda $recebimento,
    ) {}

    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $todas = $user !== null && ($user->can('superadmin') || $user->can('direct_sell.view'));
        $proprias = $user !== null && $user->can('view_own_sell_only');
        $comissionado = $user !== null && $user->can('view_commission_agent_sell');
        abort_unless($todas || $proprias || $comissionado, 403, 'Sem permissão para ver vendas.');

        $biz = (int) $request->session()->get('user.business_id');
        abort_if($biz <= 0, 403, 'Sessão sem empresa.');

        $consulta = DB::table('transactions')->where('business_id', $biz)->where('id', $id)->where('type', 'sell');
        if (! $todas) {
            $userId = (int) $user?->id;
            $consulta->where(function ($q) use ($userId, $proprias, $comissionado) {
                if ($proprias) {
                    $q->orWhereIn('created_by', \App\Services\Acesso\Alcance::equipe($userId));
                }
                if ($comissionado) {
                    $q->orWhereIn('commission_agent', \App\Services\Acesso\Alcance::equipe($userId));
                }
            });
        }
        $venda = $consulta->first(['id', 'type', 'location_id', 'invoice_no', 'final_total', 'status']) ?? abort(404, 'Venda não encontrada.');

        $ligado = app(FeatureFlagService::class)->isOn(SellsV3Controller::FLAG_GRAVAR, ['business_id' => $biz]);

        return response()->json(['data' => [
            'ligado' => $ligado,
            'venda' => [
                'id' => (int) $venda->id,
                'numero' => (string) $venda->invoice_no,
                'valor' => round((float) $venda->final_total, 2),
                'status' => (string) $venda->status,
            ],
            'prontidao' => $ligado && $request->query('parte') !== 'receber' ? $this->prontidao->daVenda($biz, (int) $venda->id) : null,
            'recebivel' => \App\Services\Pessoas\LojasDaPessoa::deOutra($venda) ? null : $this->recebimento->recebivel($biz, (int) $venda->id), // US-FIN-102
            'pode' => ['receber' => $this->podeReceber($request)],
        ]]);
    }

    /**
     * A mesma regra da baixa do Financeiro (UnificadoController::baixar): ver títulos a receber
     * (contas_receber.view, ou o painel sem tipo próprio) E poder baixar (painel ou contas_receber.baixar).
     * A baixa confere de novo; aqui só decide se o botão aparece.
     */
    private function podeReceber(Request $request): bool
    {
        $u = $request->user();
        if ($u === null || ! Route::has('financeiro.unificado.baixar')) {
            return false;
        }
        $vePainel = $u->can('financeiro.dashboard.view');
        $veReceber = $u->can('financeiro.contas_receber.view') || ($vePainel && ! $u->can('financeiro.contas_pagar.view'));

        return $veReceber && ($vePainel || $u->can('financeiro.contas_receber.baixar'));
    }
}
