<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\PurchaseLine;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Utils\ProductUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * O custo que viaja com a mercadoria.
 *
 *  - `peloLote` (regra `transferencia_pelo_custo_do_lote`): a entrada no destino leva o custo dos lotes que saíram, não o
 *    do cadastro. Sem isso, transferir 10 de 10,00 com o cadastro em 20,00 cria 100,00 de estoque do nada.
 *  - `completar`: quem não vê preço de compra não recebe o custo na tela, então quem preenche é o servidor.
 *
 * Tier 0 (ADR 0093): só documentos da empresa recebida.
 */
final class CustoDaTransferencia
{
    public function __construct(private readonly RegrasDeSuprimentos $regras, private readonly ProductUtil $produtos) {}

    /** Depois de casar a saída com os lotes. O que saiu sem lote (venda sem estoque) fica com o preço que já tinha. */
    public function peloLote(int $empresa, int $saidaId): void
    {
        if (! $this->regras->ligada($empresa, 'transferencia_pelo_custo_do_lote')) {
            return;
        }
        $saida = DB::table('transactions')->where('business_id', $empresa)->where('type', 'sell_transfer')->where('id', $saidaId)->first(['id', 'final_total']);
        $entrada = $saida === null ? null : DB::table('transactions')->where('business_id', $empresa)->where('type', 'purchase_transfer')->where('transfer_parent_id', $saidaId)->value('id');
        if ($entrada === null) {
            return;
        }
        $saiu = DB::table('transaction_sell_lines as s')->join('transaction_sell_lines_purchase_lines as m', 'm.sell_line_id', '=', 's.id')->leftJoin('purchase_lines as p', 'p.id', '=', 'm.purchase_line_id')
            ->where('s.transaction_id', $saidaId)->groupBy('s.id', 's.variation_id', 's.quantity', 's.unit_price')->orderBy('s.id')
            ->selectRaw('s.id, s.variation_id, s.quantity, s.unit_price, SUM(m.quantity * COALESCE(p.purchase_price, s.unit_price)) as valor, SUM(m.quantity * COALESCE(p.purchase_price_inc_tax, s.unit_price)) as com_imposto')
            ->get()->filter(fn ($l) => (float) $l->quantity > 0)->groupBy('variation_id');
        $diferenca = 0.0;
        foreach ($saiu as $variacao => $linhas) {
            $chegou = PurchaseLine::where('transaction_id', $entrada)->where('variation_id', $variacao)->orderBy('id')->get();
            // Mesmo produto em duas linhas: cada uma com o seu lote. Se as linhas não batem, vale a média das que saíram.
            $aosPares = $chegou->count() === $linhas->count() && $chegou->every(fn ($c, $n) => abs((float) $c->quantity - (float) $linhas[$n]->quantity) < 0.0001);
            foreach ($chegou as $n => $linha) {
                $de = $aosPares ? collect([$linhas[$n]]) : $linhas;
                $quantidade = $de->sum(fn ($l) => (float) $l->quantity);
                $linha->update(['purchase_price' => round($de->sum(fn ($l) => (float) $l->valor) / $quantidade, 4), 'purchase_price_inc_tax' => round($de->sum(fn ($l) => (float) $l->com_imposto) / $quantidade, 4)]);
            }
            foreach ($linhas as $l) {
                $custo = round((float) $l->com_imposto / (float) $l->quantity, 4);
                DB::table('transaction_sell_lines')->where('id', $l->id)->update(['unit_price' => $custo, 'unit_price_before_discount' => $custo, 'unit_price_inc_tax' => $custo]);
                $diferenca += ($custo - (float) $l->unit_price) * (float) $l->quantity;
            }
        }
        if (abs($diferenca) >= 0.00005) {
            $total = round((float) $saida->final_total + $diferenca, 4);
            DB::table('transactions')->whereIn('id', [$saidaId, $entrada])->update(['total_before_tax' => $total, 'final_total' => $total]);
        }
    }

    public function veCusto(): bool
    {
        return auth()->user()?->can('view_purchase_price') ?? false;
    }

    /** Preço de cada item e total pelo cadastro, como a tela faria, para quem não vê custo. Só mexe no pedido, não grava. */
    public function completar(Request $request, int $empresa, int $local): void
    {
        $itens = $request->input('products');
        if ($this->veCusto() || ! is_array($itens)) {
            return;
        }
        $total = 0.0;
        foreach ($itens as $i => $item) {
            $produto = $this->produtos->getDetailsFromVariation((int) ($item['variation_id'] ?? 0), $empresa, $local, false);
            $vezes = max(0.0, (float) ($item['base_unit_multiplier'] ?? 1)) ?: 1.0;
            $custo = round((float) $produto->getAttribute('last_purchased_price') * $vezes, 4);
            $itens[$i]['unit_price'] = $custo;
            $total += $custo * (float) $this->produtos->num_uf($item['quantity'] ?? 0);
        }
        $request->merge(['products' => $itens, 'final_total' => round($total + (float) $this->produtos->num_uf($request->input('shipping_charges') ?? 0), 2)]);
    }
}
