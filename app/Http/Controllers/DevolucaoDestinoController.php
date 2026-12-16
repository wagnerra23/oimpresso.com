<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Domain\Devolucao\Services\AprovacaoDaDevolucao;
use App\Domain\Devolucao\Services\CreditoDoCliente;
use App\Domain\Devolucao\Services\DestinoDaDevolucao;
use App\Domain\Devolucao\Services\InspecaoDaDevolucao;
use App\Domain\Devolucao\Services\PrazoDaTroca;
use App\Exceptions\SellReturnExceedsSold;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Configuração "motivo → depósito" da devolução de venda, por empresa (ADR 0465 decisão 6;
 * onda 1, passo 3). Cada motivo do item aponta para um depósito (um local da empresa) ou para
 * Perdas. Sem configuração, vale o padrão de DevolucaoOcorrenciaItem::MOTIVOS (o local da venda;
 * "personalizado" vai para Perdas).
 *
 *   GET /vendas/devolucoes/configuracao  → SellReturn/Ocorrencias/Destinos
 *   PUT /vendas/devolucoes/configuracao  grava pelo DestinoDaDevolucao::definirPadrao
 *
 * Só configuração: não mexe em estoque nem em valor. Vale para as devoluções registradas daqui em
 * diante; as já gravadas guardam o destino de cada item.
 *
 * Onda 3: a mesma tela guarda a validade do crédito do cliente, em meses (padrão 6). Vale para os
 * créditos que nascerem daqui em diante; os já dados guardam a data deles.
 *
 * Onda 4 (2026-12-09): e o prazo da troca por desistência, em dias (vazio = sem prazo). Vale para as
 * devoluções concluídas daqui em diante.
 *
 * Onda 5 (2026-12-09): o limite da aprovação por valor (alçada; vazio = sem aprovação) e a inspeção
 * obrigatória no recebimento. Valem para as devoluções confirmadas ou recebidas daqui em diante.
 *
 * Permissão: access_sell_return E business_settings.access (muda o destino da mercadoria de
 * todos). Tier 0: business_id da sessão, explícito ao serviço; local de outra empresa é recusado
 * pelo serviço (conferirLocal).
 */
class DevolucaoDestinoController extends Controller
{
    public function __construct(
        private readonly DestinoDaDevolucao $destinos,
        private readonly CreditoDoCliente $creditos,
    ) {
    }

    public function edit(Request $request): InertiaResponse
    {
        $this->exigirPermissao();
        $businessId = (int) $request->session()->get('user.business_id');

        return Inertia::render('SellReturn/Ocorrencias/Destinos', [
            'motivos' => DevolucaoVendaController::motivosDaEmpresa($businessId),
            'locais' => DB::table('business_locations')
                ->where('business_id', $businessId)
                ->where('is_active', 1)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($l) => ['id' => (int) $l->id, 'nome' => (string) $l->name])
                ->all(),
            'credito_meses' => $this->creditos->meses($businessId),
            'troca_dias' => app(PrazoDaTroca::class)->dias($businessId),
            'alcada_valor' => app(AprovacaoDaDevolucao::class)->limite($businessId),
            'inspecao_obrigatoria' => app(InspecaoDaDevolucao::class)->obrigatoria($businessId),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $this->exigirPermissao();
        $businessId = (int) $request->session()->get('user.business_id');

        $v = $request->validate([
            'regras' => ['required', 'array', 'min:1'],
            'regras.*.motivo' => ['required', 'string', 'in:' . implode(',', array_keys(DevolucaoOcorrenciaItem::MOTIVOS))],
            'regras.*.destino_tipo' => ['required', 'string', 'in:' . DevolucaoOcorrenciaItem::DESTINO_ESTOQUE . ',' . DevolucaoOcorrenciaItem::DESTINO_PERDA],
            'regras.*.destino_location_id' => ['nullable', 'integer', 'min:1'],
            'credito_meses' => ['nullable', 'integer', 'min:1', 'max:' . CreditoDoCliente::MESES_MAXIMO],
            // Prazo da troca por desistência, em dias; vazio = sem prazo (2026-12-09).
            'troca_dias' => ['nullable', 'integer', 'min:1', 'max:' . PrazoDaTroca::DIAS_MAXIMO],
            // Onda 5: limite da aprovação (vazio = sem aprovação) e inspeção obrigatória.
            'alcada_valor' => ['nullable', 'numeric', 'gt:0', 'max:' . AprovacaoDaDevolucao::VALOR_MAXIMO],
            'inspecao_obrigatoria' => ['nullable', 'boolean'],
        ]);

        try {
            DB::transaction(function () use ($businessId, $v) {
                foreach ($v['regras'] as $regra) {
                    $this->destinos->definirPadrao(
                        $businessId,
                        (string) $regra['motivo'],
                        (string) $regra['destino_tipo'],
                        empty($regra['destino_location_id']) ? null : (int) $regra['destino_location_id'],
                    );
                }
                if (isset($v['credito_meses'])) {
                    $this->creditos->salvarMeses($businessId, (int) $v['credito_meses']);
                }
                if (array_key_exists('troca_dias', $v)) {
                    app(PrazoDaTroca::class)->salvar($businessId, $v['troca_dias'] === null ? null : (int) $v['troca_dias']);
                }
                if (array_key_exists('alcada_valor', $v)) {
                    app(AprovacaoDaDevolucao::class)->salvarLimite($businessId, $v['alcada_valor'] === null ? null : (float) $v['alcada_valor']);
                }
                if (array_key_exists('inspecao_obrigatoria', $v) && $v['inspecao_obrigatoria'] !== null) {
                    app(InspecaoDaDevolucao::class)->salvarObrigatoria($businessId, (bool) $v['inspecao_obrigatoria']);
                }
            });
        } catch (SellReturnExceedsSold $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        return response()->json([
            'mensagem' => 'Destinos salvos.',
            'motivos' => DevolucaoVendaController::motivosDaEmpresa($businessId),
            'credito_meses' => $this->creditos->meses($businessId),
            'troca_dias' => app(PrazoDaTroca::class)->dias($businessId),
            'alcada_valor' => app(AprovacaoDaDevolucao::class)->limite($businessId),
            'inspecao_obrigatoria' => app(InspecaoDaDevolucao::class)->obrigatoria($businessId),
        ]);
    }

    private function exigirPermissao(): void
    {
        $user = auth()->user();
        if (! $user->can('access_sell_return') || ! $user->can('business_settings.access')) {
            abort(403, 'Unauthorized action.');
        }
    }
}
