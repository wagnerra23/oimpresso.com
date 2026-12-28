<?php

declare(strict_types=1);

namespace Modules\Compras\Services;

use App\Services\Loja\MarkupNaCompra;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sugere o preço de venda das peças de uma compra recebida (chave `markup_na_compra`), na fila de propostas que o detalhe
 * da compra já tem. Nada muda no produto até alguém aceitar. Sugerir de novo troca só o que ainda está pendente.
 * O custo é o médio das linhas da peça nesta compra. Tier 0: compra, peça e proposta só da empresa.
 */
final class SugestaoPeloMarkup
{
    public function __construct(private readonly PropostasDePreco $propostas) {}

    /** @return int quantas peças ganharam proposta */
    public function sugerir(int $businessId, int $compraId, float $markup, bool $terminaEm90): int
    {
        $compra = DB::table('transactions')->where('business_id', $businessId)->where('type', 'purchase')->where('id', $compraId)->first(['status']);
        abort_if($compra === null, 404);
        if ($compra->status !== 'received') {
            throw ValidationException::withMessages(['geral' => 'A sugestão usa o custo da mercadoria que chegou: receba a compra antes.']);
        }

        return DB::transaction(function () use ($businessId, $compraId, $markup, $terminaEm90) {
            DB::table('compras_propostas_preco')->where('business_id', $businessId)->where('transaction_id', $compraId)->where('status', 'pendente')->delete();
            $pecas = DB::table('purchase_lines as l')->join('variations as v', 'v.id', '=', 'l.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')
                ->where('l.transaction_id', $compraId)->where('p.business_id', $businessId)->whereNull('v.deleted_at')->groupBy('v.id', 'v.dpp_inc_tax', 'v.sell_price_inc_tax')
                ->havingRaw('SUM(l.quantity) > 0')->orderBy('v.id')
                ->selectRaw('v.id, v.dpp_inc_tax, v.sell_price_inc_tax, SUM(l.quantity * l.purchase_price_inc_tax) / SUM(l.quantity) as custo')->get();
            $novas = [];
            foreach ($pecas as $v) {
                $preco = MarkupNaCompra::preco((float) $v->custo, $markup, $terminaEm90);
                if ($preco > 0 && abs($preco - (float) $v->sell_price_inc_tax) >= 0.005) {
                    $novas[] = ['business_id' => $businessId, 'variation_id' => $v->id, 'transaction_id' => $compraId, 'custo_antes' => $v->dpp_inc_tax, 'custo_depois' => round((float) $v->custo, 4),
                        'preco_antes' => $v->sell_price_inc_tax, 'preco_proposto' => $preco, 'status' => 'pendente', 'created_at' => now(), 'updated_at' => now()];
                }
            }
            DB::table('compras_propostas_preco')->insert($novas);

            return count($novas);
        });
    }

    /**
     * Aceita as propostas pendentes da compra. A que perdeu a vez (o preço mudou depois) fica na fila, com o aviso.
     *
     * @param  list<int>|null  $ids  nulo: todas
     * @return array{aceitas: int, ficaram: int}
     */
    public function aceitar(int $businessId, int $compraId, int $userId, ?array $ids): array
    {
        $pendentes = DB::table('compras_propostas_preco')->where('business_id', $businessId)->where('transaction_id', $compraId)->where('status', 'pendente')
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('id')->get(['id', 'preco_antes', 'variation_id']);
        $aceitas = 0;
        foreach ($pendentes as $p) {
            try {
                $this->propostas->aprovar($businessId, (int) $p->id, $userId);
                $aceitas++;
            } catch (DomainException) {
                continue;
            }
            // A peça que nasceu sem preço estava fora de venda só por isso.
            if ((float) $p->preco_antes <= 0) {
                DB::table('products')->where('business_id', $businessId)->where('not_for_selling', 1)
                    ->whereIn('id', fn ($q) => $q->select('product_id')->from('variations')->where('id', $p->variation_id))->update(['not_for_selling' => 0, 'updated_at' => now()]);
            }
        }

        return ['aceitas' => $aceitas, 'ficaram' => count($pendentes) - $aceitas];
    }
}
