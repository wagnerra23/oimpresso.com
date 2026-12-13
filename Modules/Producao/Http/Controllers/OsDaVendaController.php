<?php

declare(strict_types=1);

namespace Modules\Producao\Http\Controllers;

use App\Services\FeatureFlagService;
use App\Services\Sells\IniciarPipelineVendaV3;
use App\Utils\ModuleUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Producao\Services\CriarOsDaVenda;
use Modules\Producao\Services\PrometerPrazoDaVenda;

/**
 * "1 OS por produto" da venda vira OS do PCP (US-SELL-082 · UC-PCROT-10..12): uma `pcp_ordens` por
 * item, pelo mesmo CriarOsDaVenda da aprovação, com o roteiro do produto ou o padrão da empresa e as
 * medidas do item. Depois, a data prometida, como o CriarOsDaVendaJob.
 *
 * Portões, nesta ordem:
 * - Producao no pacote e a flag `useV3VendaGrafica` ligada para a empresa; senão 404 com
 *   `caminho = oficina`, e o botão (CriarOsButton) segue para a OS da OficinaAuto, como antes;
 * - quem altera venda (`sell.update`, `direct_sell.update`) ou quem produz (`producao.access`); senão 403;
 * - venda de outra empresa ou inexistente → 404 (ADR 0093: a empresa vem da sessão).
 *
 * Idempotente: a OS é única por empresa + linha; clicar de novo não duplica.
 */
class OsDaVendaController extends Controller
{
    public function __construct(
        private readonly CriarOsDaVenda $criarOs,
        private readonly PrometerPrazoDaVenda $prazo,
        private readonly ModuleUtil $moduleUtil,
        private readonly FeatureFlagService $flags,
    ) {}

    public function criar(Request $request, int $id): JsonResponse
    {
        $biz = (int) $request->session()->get('user.business_id');
        $user = $request->user();
        abort_if($user === null, 403);
        $pacote = $user->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($biz, 'producao_module');
        if ($biz <= 0 || ! $pacote || ! $this->flags->isOn(IniciarPipelineVendaV3::FLAG_GRAFICA, ['business_id' => $biz])) {
            return response()->json(['success' => false, 'caminho' => 'oficina', 'msg' => 'A OS desta empresa não é da Produção.'], 404);
        }
        abort_unless($user->can('sell.update') || $user->can('direct_sell.update') || $user->can('producao.access'), 403);

        $resumo = $this->criarOs->criarComResumo($biz, $id, (int) $user->id);
        if (! $resumo['venda']) {
            return response()->json(['success' => false, 'msg' => 'Venda não encontrada.'], 404);
        }
        if ($resumo['criadas'] !== []) {
            $this->prazo->gravar($biz, $id);
        }

        $criadas = count($resumo['criadas']);
        $existentes = count($resumo['ordens']) - $criadas;

        return response()->json([
            'success' => true,
            'message' => $this->mensagem($criadas, $existentes, $resumo['sem_roteiro']),
            'created_count' => $criadas,
            'existing_count' => $existentes,
            'sem_roteiro' => $resumo['sem_roteiro'],
            'ordens' => $resumo['ordens'],
        ]);
    }

    private function mensagem(int $criadas, int $existentes, int $semRoteiro): string
    {
        $sem = $semRoteiro > 0 ? " {$semRoteiro} item(ns) sem roteiro ficaram sem OS: ligue o produto a um roteiro ou marque um roteiro padrão." : '';
        if ($criadas > 0) {
            return "{$criadas} OS criada(s) na Produção.".$sem;
        }
        if ($existentes > 0) {
            return 'As OS desta venda já existem na Produção.'.$sem;
        }

        return 'Nenhuma OS criada:'.($sem !== '' ? $sem : ' a venda não tem itens.');
    }
}
