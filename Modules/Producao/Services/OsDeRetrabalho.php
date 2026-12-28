<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use App\Domain\Fsm\Services\ExecuteStageActionService;
use App\Scopes\ScopeByBusiness;
use Illuminate\Support\Facades\DB;
use Modules\Producao\Entities\Ordem;
use Modules\Producao\Entities\Programacao;
use RuntimeException;

/**
 * OS de RETRABALHO aberta pela devolução de venda (Devolução V3.2, onda 4, decisão 3 do roteiro:
 * "a OS nasce na Produção, ligada ao item da venda original e marcada como garantia ou cobrável").
 *
 * O quê: uma `pcp_ordens` com `origem = retrabalho`, na situação inicial do processo do item
 * (Aguardando liberação), ligada à venda original (`transaction_id`) e à linha refeita
 * (`retrabalho_de_linha_id`). A linha NÃO vai em `transaction_sell_line_id`: a OS do item já ocupa
 * aquele lugar no índice único. Se o produto tem roteiro, as etapas são programadas como numa OS
 * nova; sem roteiro, a OS nasce sem etapas (o PCP programa à mão).
 *
 * Estoque: nada agora. Os insumos baixam quando a OS produzir, pelo apontamento de sempre.
 * Custo: o da OS (CustoRealService). Na garantia, é perda de qualidade (`retrabalho_tipo`).
 *
 * Idempotente: uma OS por item da devolução (`pcp_ordens_biz_dev_item_uq`). Tier 0: lê e grava só
 * no `$businessId` recebido.
 */
final class OsDeRetrabalho
{
    public function __construct(
        private readonly ProcessoDaOrdem $processo,
        private readonly ProgramacaoDoRoteiro $programacao,
        private readonly ExecuteStageActionService $fsm,
    ) {}

    /**
     * Abre (ou devolve a já aberta) a OS de retrabalho de um item da devolução.
     *
     * @param  array{devolucao_item_id:int, transaction_id:int, transaction_sell_line_id:int, product_id:int, variation_id:?int, quantidade:float, tipo:string, motivo:?string, created_by:?int}  $pedido
     */
    public function abrir(int $businessId, array $pedido): Ordem
    {
        if (! in_array($pedido['tipo'], [Ordem::RETRABALHO_GARANTIA, Ordem::RETRABALHO_COBRAVEL], true)) {
            throw new RuntimeException('Tipo da refação inválido: garantia ou cobrável.');
        }
        if ((float) $pedido['quantidade'] <= 0) {
            throw new RuntimeException('A quantidade a refazer tem de ser maior que zero.');
        }

        return DB::transaction(function () use ($businessId, $pedido) {
            // SUPERADMIN: chamado pela devolução (tela, job); a empresa vem do pedido, não da sessão.
            $existente = Ordem::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)
                ->where('devolucao_item_id', $pedido['devolucao_item_id'])->lockForUpdate()->first();
            if ($existente !== null) {
                return $existente;
            }

            // O roteiro tem de ser da mesma empresa do vínculo (Tier 0, UC-PCROT-04) e ativo (UC-PCROT-17), como na OS da venda.
            $roteiroId = DB::table('pcp_produto_roteiro as pr')
                ->join('pcp_roteiros as r', fn ($j) => $j->on('r.id', '=', 'pr.roteiro_id')->where('r.business_id', $businessId)->where('r.ativo', true))
                ->where('pr.business_id', $businessId)->where('pr.product_id', $pedido['product_id'])
                ->value('pr.roteiro_id');
            $inicial = $this->processo->etapaInicial($businessId);
            $autor = (int) ($pedido['created_by'] ?? 0);

            // SUPERADMIN: mesma razão da leitura acima.
            $ordem = Ordem::withoutGlobalScope(ScopeByBusiness::class)->create([
                'business_id' => $businessId,
                'transaction_id' => $pedido['transaction_id'],
                'transaction_sell_line_id' => null,
                'product_id' => $pedido['product_id'],
                'variation_id' => $pedido['variation_id'],
                'quantidade' => round((float) $pedido['quantidade'], 4),
                'roteiro_id' => $roteiroId === null ? null : (int) $roteiroId,
                'current_stage_id' => $inicial->id,
                'created_by' => $autor > 0 ? $autor : null,
                'origem' => Ordem::ORIGEM_RETRABALHO,
                'retrabalho_tipo' => $pedido['tipo'],
                'retrabalho_motivo' => $pedido['motivo'],
                'retrabalho_de_linha_id' => $pedido['transaction_sell_line_id'],
                'devolucao_item_id' => $pedido['devolucao_item_id'],
            ]);
            if ($roteiroId !== null) {
                $this->programacao->programar($businessId, Ordem::OS_TIPO, (int) $ordem->id, (int) $roteiroId, $autor);
            }

            return $ordem;
        });
    }

    /**
     * Cancela a OS de retrabalho quando a devolução é cancelada. Só antes de liberar (nada foi
     * consumido nem apontado); depois disso é recusado, e a devolução não se cancela.
     * OS já cancelada: nada a fazer.
     */
    public function cancelar(int $businessId, int $ordemId): void
    {
        DB::transaction(function () use ($businessId, $ordemId) {
            // SUPERADMIN: chamado pelo cancelamento da devolução; a empresa vem do pedido.
            $ordem = Ordem::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)
                ->where('origem', Ordem::ORIGEM_RETRABALHO)->with('currentStage')->lockForUpdate()->find($ordemId);
            if ($ordem === null) {
                throw new RuntimeException('OS de retrabalho não encontrada nesta empresa.');
            }
            $etapa = $ordem->currentStage;
            if ($etapa !== null && (bool) $etapa->is_cancelled) {
                return;
            }
            if ($etapa === null || $etapa->key !== 'aguardando_liberacao') {
                throw new RuntimeException("A OS de retrabalho {$ordem->id} já foi liberada para a produção: cancele ou conclua a OS na Produção antes.");
            }
            $this->processo->garantir($businessId);
            $this->fsm->execute($ordem, 'cancelar_pela_venda', null, ['ator' => 'devolucao_cancelada', 'devolucao_item_id' => $ordem->devolucao_item_id]);
            Programacao::query()->where('business_id', $businessId)->where('os_tipo', Ordem::OS_TIPO)->where('os_id', $ordem->id)
                ->whereIn('status', ['pendente', 'iniciada'])->update(['status' => 'cancelada']);
        });
    }

    /**
     * Situação das OS de retrabalho de uma lista de itens da devolução (para a gaveta).
     *
     * @param  list<int>  $itens
     * @return array<int, array{id:int, situacao:string, tipo:?string, quantidade:float}>
     */
    public function situacaoDosItens(int $businessId, array $itens): array
    {
        if ($itens === []) {
            return [];
        }

        return DB::table('pcp_ordens as o')
            ->leftJoin('sale_process_stages as s', 's.id', '=', 'o.current_stage_id')
            ->where('o.business_id', $businessId)
            ->whereIn('o.devolucao_item_id', $itens)
            ->get(['o.id', 'o.devolucao_item_id', 's.name', 'o.retrabalho_tipo', 'o.quantidade'])
            ->mapWithKeys(fn ($o) => [(int) $o->devolucao_item_id => [
                'id' => (int) $o->id,
                'situacao' => (string) ($o->name ?? '—'),
                'tipo' => $o->retrabalho_tipo,
                'quantidade' => (float) $o->quantidade,
            ]])
            ->all();
    }
}
