<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Domain\Fsm\Models\StockReservation;
use App\Services\Suprimentos\Painel\Listas;
use App\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * O que falta entregar de cada pedido de venda, e a Nova venda aberta com o que dá para mandar agora (US-ESTOQUE-094, regra
 * `pedido_a_entregar`). Só lê: quem grava é a venda de sempre (POST /pos), com caixa, pagamento, limite e nota, e é ela que
 * recusa passar do que falta (TransactionUtil::updateSalesOrderLine).
 *
 * Livre = saldo da filial, menos o que está preso (MercadoriaPresa) e o reservado para outros. Kit não abre pela Nova venda, que
 * não monta as peças dele. Tier 0 (ADR 0093): tudo pela empresa recebida, nas filiais e nos pedidos que a pessoa pode ver.
 */
final class PedidoAEntregar
{
    public const REGRA = 'pedido_a_entregar';

    private const FOLGA = 0.00005;

    public function __construct(private readonly RegrasDeSuprimentos $regras, private readonly MercadoriaPresa $presa) {}

    public static function podeVer(?User $u): bool
    {
        return $u !== null && $u->canAny(['so.view_all', 'so.view_own']);
    }

    /**
     * Itens de pedido em aberto que ainda faltam sair, com `falta`, `livre` (nulo = não controla estoque) e `agora`.
     *
     * @param  list<int>|null  $filiais  nulo = todas
     * @return Collection<int, \stdClass>
     */
    public function itens(int $empresa, User $quem, ?array $filiais, ?int $pedido = null): Collection
    {
        $linhas = Listas::comProduto(DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id'), $empresa, 'l.variation_id')
            ->leftJoin('contacts as k', 'k.id', '=', 't.contact_id')->join('business_locations as f', 'f.id', '=', 't.location_id')
            ->where('t.business_id', $empresa)->where('t.type', 'sales_order')->whereIn('t.status', ['ordered', 'partial'])->whereNull('l.parent_sell_line_id')
            ->whereRaw('l.quantity - l.so_quantity_invoiced > ?', [self::FOLGA])
            ->when(! $quem->can('so.view_all'), fn ($q) => $q->where('t.created_by', $quem->id))
            ->when($filiais !== null, fn ($q) => $q->whereIn('t.location_id', $filiais))->when($pedido !== null, fn ($q) => $q->where('t.id', $pedido))
            ->orderBy('t.transaction_date')->orderBy('l.id')->limit(3000)
            ->selectRaw('l.*, t.id as pedido, t.invoice_no as numero, t.transaction_date as data, t.location_id as filial, f.name as loja, p.name as produto, p.type as tipo, p.enable_stock, '
                ."v.name as variacao, v.sub_sku, COALESCE(NULLIF(k.supplier_business_name, ''), k.name) as cliente, ".Listas::produto().' as item')->get();

        $livre = [];
        foreach ($linhas->groupBy('filial') as $filial => $daFilial) {
            $livre[$filial] = $this->livres($empresa, (int) $filial, $daFilial->pluck('variation_id')->unique()->map(fn ($v) => (int) $v)->values()->all());
        }
        $usado = [];
        foreach ($linhas as $x) {
            $x->falta = round((float) $x->quantity - (float) $x->so_quantity_invoiced, 4);
            $daqui = $livre[$x->filial][(int) $x->variation_id];
            $x->livre = (int) $x->enable_stock === 1 && $x->tipo !== 'combo' ? max(0.0, round($daqui['livre'] + ($daqui['pedidos'][(int) $x->pedido] ?? 0.0), 4)) : null;
            // O mesmo produto em dois itens do pedido não conta o saldo duas vezes.
            $ja = $usado[$x->pedido][$x->variation_id] ?? 0.0;
            $x->agora = $x->tipo === 'combo' ? 0.0 : ($x->livre === null ? $x->falta : max(0.0, round(min($x->falta, $x->livre - $ja), 4)));
            $usado[$x->pedido][$x->variation_id] = $ja + $x->agora;
        }

        return $linhas;
    }

    /**
     * A Nova venda com o pedido (prop `prefill` do Sells/Create). Nulo = regra desligada, sem permissão, de outra empresa, de
     * outra filial, ou nada a entregar: a tela dá o mesmo aviso para todos.
     *
     * @return array<string, mixed>|null
     */
    public function paraVenda(int $empresa, ?User $quem, ?array $filiais, int $pedido): ?array
    {
        if ($quem === null || ! self::podeVer($quem) || ! $this->regras->ligada($empresa, self::REGRA)) {
            return null;
        }
        $itens = $this->itens($empresa, $quem, $filiais, $pedido);
        $p = $itens->isEmpty() ? null : DB::table('transactions')->where('business_id', $empresa)->where('id', $pedido)->first();
        if ($p === null) {
            return null;
        }
        $avisos = $itens->filter(fn ($x) => $x->agora + self::FOLGA < $x->falta)->map(fn ($x) => $x->tipo === 'combo'
            ? "{$x->item}: kit não entra por aqui. Fature o kit pelo pedido."
            : "{$x->item}: faltam ".Listas::br($x->falta).' e há '.Listas::br($x->agora).' livres nesta loja.')->values()->all();
        $extras = (float) $p->shipping_charges + array_sum(array_map(fn (int $i) => (float) ($p->{"additional_expense_value_{$i}"} ?? 0), [1, 2, 3, 4]));
        if ($extras > 0) {
            $avisos[] = 'O pedido tem frete ou despesa de R$ '.Listas::br($extras, 2).'. Lance nesta venda se for cobrar agora.';
        }
        $imposto = $p->tax_id === null ? null : DB::table('tax_rates')->where('business_id', $empresa)->where('id', $p->tax_id)->first(['id', 'name', 'amount']);

        return [
            'contato' => (int) $p->contact_id,
            'prazo' => ['pay_term_number' => $p->pay_term_number, 'pay_term_type' => $p->pay_term_type, 'shipping_address' => $p->shipping_address],
            'location_id' => (int) $p->location_id,
            'nota' => "Pedido {$p->invoice_no}",
            'avisos' => $avisos,
            'itens' => $itens->filter(fn ($x) => $x->agora > self::FOLGA)->map(fn ($x) => [
                'product_id' => (int) $x->product_id, 'variation_id' => (int) $x->variation_id, 'name' => (string) $x->produto, 'variation' => $x->variacao !== 'DUMMY' ? (string) $x->variacao : null,
                'sku' => (string) $x->sub_sku, 'quantity' => $x->agora, 'unit_price' => (float) $x->unit_price_inc_tax, 'discount' => 0, 'discount_type' => 'fixed', 'imei_number' => '',
                // O preço da linha já é o final do pedido; daqui saem as partes dele (cheio, desconto e imposto) para gravar igual.
                'do_pedido' => ['so_line_id' => (int) $x->id, 'falta' => $x->falta, 'preco' => (float) $x->unit_price_inc_tax, 'cheio' => (float) $x->unit_price_before_discount,
                    'desconto' => (float) $x->line_discount_amount, 'desconto_tipo' => $x->line_discount_type, 'imposto' => (float) $x->item_tax, 'tax_id' => $x->tax_id === null ? null : (int) $x->tax_id],
            ])->values()->all(),
            'pedido' => [
                'id' => (int) $p->id, 'numero' => (string) $p->invoice_no, 'comissao' => $p->commission_agent === null ? null : (int) $p->commission_agent,
                'desconto_tipo' => $p->discount_type === 'percentage' ? 'percentage' : 'fixed',
                // Em %, vale o mesmo em cada parte. Em reais, é o que ainda não foi dado, repartido pelo valor que falta entregar.
                'desconto' => $p->discount_type === 'percentage' ? (float) $p->discount_amount : $this->descontoQueFalta($empresa, $p),
                'valor_que_falta' => round((float) $itens->sum(fn ($x) => $x->falta * (float) $x->unit_price_inc_tax), 4),
                'imposto' => $imposto === null ? null : ['id' => (int) $imposto->id, 'nome' => (string) $imposto->name, 'pct' => (float) $imposto->amount],
            ],
        ];
    }

    /** O desconto em reais do pedido, menos o que as notas dele que valem já deram. */
    private function descontoQueFalta(int $empresa, \stdClass $pedido): float
    {
        $dado = 0.0;
        $notas = DB::table('transaction_sell_lines as l')->join('transaction_sell_lines as o', 'o.id', '=', 'l.so_line_id')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('o.transaction_id', $pedido->id)->where('t.business_id', $empresa)->where('t.type', 'sell')->where('t.status', '<>', 'cancelled')->groupBy('t.id', 't.discount_type', 't.discount_amount', 't.total_before_tax')
            ->get(['t.id', 't.discount_type', 't.discount_amount', 't.total_before_tax']);
        foreach ($notas as $n) {
            $dado += $n->discount_type === 'percentage' ? (float) $n->total_before_tax * (float) $n->discount_amount / 100 : (float) $n->discount_amount;
        }

        return max(0.0, round((float) $pedido->discount_amount - $dado, 2));
    }

    /**
     * O que pode sair da filial, e quanto está guardado para cada pedido (só ele pode usar).
     *
     * @param  list<int>  $variacoes
     * @return array<int, array{livre: float, pedidos: array<int, float>}>
     */
    private function livres(int $empresa, int $filial, array $variacoes): array
    {
        $saldo = DB::table('variation_location_details')->where('location_id', $filial)->whereIn('variation_id', $variacoes)->groupBy('variation_id')->selectRaw('variation_id, SUM(qty_available) as q')->pluck('q', 'variation_id');
        $presos = $this->presa->presos($empresa, $filial, $variacoes);
        $reservas = DB::table('stock_reservations')->where('business_id', $empresa)->where('location_id', $filial)->where('status', 'active')->whereIn('variation_id', $variacoes)
            ->get(['variation_id', 'transaction_id', 'qty_reserved', ...(StockReservation::temTipoDoSujeito() ? ['subject_type'] : [])]);
        $saida = [];
        foreach ($variacoes as $v) {
            $dela = $reservas->where('variation_id', $v);
            $saida[$v] = [
                'livre' => (float) ($saldo[$v] ?? 0) - ($presos[$v] ?? 0.0) - (float) $dela->sum(fn ($r) => (float) $r->qty_reserved),
                'pedidos' => $dela->filter(fn ($r) => $r->transaction_id !== null && ($r->subject_type ?? null) === null)->groupBy('transaction_id')
                    ->map(fn ($g) => (float) $g->sum(fn ($r) => (float) $r->qty_reserved))->all(),
            ];
        }

        return $saida;
    }
}
