<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\Domain\Fsm\Models\StockReservation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * O que ainda vai entrar e o que já tem dono, por produto e filial. A consulta de estoque e o plano de compra usam a mesma
 * conta, para o previsto ser um só (US-ESTOQUE-011, US-ESTOQUE-012). Só lê; a empresa é sempre explícita (ADR 0093).
 */
final class CompromissosDoEstoque
{
    /** Compra e pedido em aberto, ordem de fabricação em rascunho e transferência a caminho. @param list<int>|null $filiais */
    public function aChegar(int $empresa, ?array $filiais = null): Builder
    {
        $compras = fn (string $conta) => $this->linhas('purchase_lines', $empresa, $filiais, $conta);

        return $this->somar(
            $compras('l.quantity - l.quantity_returned')->where('t.type', 'purchase')->whereIn('t.status', ['ordered', 'pending']),
            $compras('GREATEST(l.quantity - l.po_quantity_purchased, 0)')->where('t.type', 'purchase_order')->whereIn('t.status', ['ordered', 'partial'])->whereNull('t.pedido_encerrado_em'),
            $compras('l.quantity')->whereIn('t.type', ['production_purchase', 'purchase_transfer'])->whereIn('t.status', ['pending', 'in_transit']),
        );
    }

    /** Reserva, pedido de venda sem reserva, insumo de ordem em rascunho e transferência que ainda não saiu. @param list<int>|null $filiais */
    public function prometido(int $empresa, ?array $filiais = null): Builder
    {
        $reservas = fn () => DB::table('stock_reservations as r')->where('r.business_id', $empresa)->where('r.status', 'active');
        $vendas = fn (string $conta) => $this->linhas('transaction_sell_lines', $empresa, $filiais, $conta);

        return $this->somar(
            $reservas()->when($filiais !== null, fn ($q) => $q->whereIn('r.location_id', $filiais))->selectRaw('r.variation_id, r.location_id, r.qty_reserved as qtd'),
            // Com reserva, o pedido já está na linha de cima. Só reserva de venda: a OS com o mesmo id não o esconde.
            $vendas('GREATEST(l.quantity - l.so_quantity_invoiced, 0)')->where('t.type', 'sales_order')->whereIn('t.status', ['ordered', 'partial'])
                ->whereNotIn('t.id', $reservas()->whereNotNull('r.transaction_id')->when(StockReservation::temTipoDoSujeito(), fn ($q) => $q->whereNull('r.subject_type'))->select('r.transaction_id')),
            // A ordem que guardou o insumo (`ReservaDoInsumoDaOrdem`) também já está na linha das reservas.
            $vendas('l.quantity')->where(fn ($q) => $q->where(fn ($w) => $w->where('t.type', 'production_sell')->where('t.status', 'draft')
                ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('stock_reservations as ro')->where('ro.business_id', $empresa)->where('ro.status', 'active')->whereColumn('ro.transaction_id', 't.mfg_parent_production_purchase_id')
                    ->whereColumn('ro.variation_id', 'l.variation_id')->when(StockReservation::temTipoDoSujeito(), fn ($s) => $s->whereNull('ro.subject_type'))))->orWhere(fn ($w) => $w->where('t.type', 'sell_transfer')->where('t.status', 'pending'))),
        );
    }

    /**
     * As duas contas da empresa inteira, para quem decide item a item quanto comprar (requisição pelo mínimo e motor).
     *
     * @return array{chega: array<int, array<int, float>>, prometido: array<int, array<int, float>>} cada uma variação => [filial => quantidade]
     */
    public function porVariacao(int $empresa): array
    {
        $mapa = function (Builder $q): array {
            $m = [];
            foreach ($q->get() as $x) {
                $m[(int) $x->variation_id][(int) $x->location_id] = round((float) $x->qtd, 4);
            }

            return $m;
        };

        return ['chega' => $mapa($this->aChegar($empresa)), 'prometido' => $mapa($this->prometido($empresa))];
    }

    /** @param list<int>|null $filiais */
    private function linhas(string $tabela, int $empresa, ?array $filiais, string $conta): Builder
    {
        return DB::table("{$tabela} as l")->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $empresa)
            ->when($filiais !== null, fn ($q) => $q->whereIn('t.location_id', $filiais))->selectRaw("l.variation_id, t.location_id, {$conta} as qtd");
    }

    private function somar(Builder $primeira, Builder ...$outras): Builder
    {
        foreach ($outras as $q) {
            $primeira->unionAll($q);
        }

        return DB::query()->fromSub($primeira, 'x')->groupBy('variation_id', 'location_id')->selectRaw('variation_id, location_id, SUM(qtd) as qtd');
    }
}
