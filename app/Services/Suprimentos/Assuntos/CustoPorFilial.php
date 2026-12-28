<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Quanto custou, em média, o que resta em cada filial. Lido dos lotes: transferência e frete já vêm com o custo deles. */
final class CustoPorFilial extends Assunto
{
    public function regra(): string
    {
        return 'custo_por_filial';
    }

    public function titulo(): string
    {
        return 'Custo por filial';
    }

    public function explica(): string
    {
        return 'O custo médio do que resta em cada filial, comparado com a média da empresa.';
    }

    public function permissaoDeVer(): string
    {
        return 'view_purchase_price';
    }

    public function colunas(): array
    {
        return ['produto' => ['Produto', 'texto'], 'codigo' => ['Código', 'texto'], 'filial' => ['Filial', 'texto'], 'quantidade' => ['Resta nos lotes', 'qtd'], 'custo' => ['Custo na filial', 'custo'], 'empresa' => ['Média da empresa', 'custo'],
            'diferenca' => ['Diferença', 'pct'], 'valor' => ['Valor', 'dinheiro']];
    }

    public function linhas(Contexto $c): iterable
    {
        $empresa = self::restante($c->empresa)->groupBy('l.variation_id')->selectRaw('l.variation_id, SUM(resta * custo) / SUM(resta) as media');

        return Listas::comProduto(DB::query()->fromSub(self::restante($c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('l.location_id', $c->filiais))->groupBy('l.variation_id', 'l.location_id')
            ->selectRaw('l.variation_id, l.location_id, SUM(resta) as q, SUM(resta * custo) as valor'), 'x'), $c->empresa, 'x.variation_id')->joinSub($empresa, 'e', 'e.variation_id', '=', 'x.variation_id')->join('business_locations as f', 'f.id', '=', 'x.location_id')
            ->orderBy('p.name')->orderBy('v.id')->orderBy('f.name')->selectRaw('x.*, e.media, f.name as filial, v.sub_sku, '.Listas::produto().' as produto')->get()
            ->map(fn ($x) => ['id' => "{$x->location_id}-{$x->variation_id}", 'produto' => $x->produto, 'codigo' => $x->sub_sku, 'filial' => $x->filial, 'quantidade' => (float) $x->q, 'custo' => $x->valor / $x->q, 'empresa' => (float) $x->media,
                'diferenca' => $x->media > 0 ? ($x->valor / $x->q / $x->media - 1) * 100 : null, 'valor' => round((float) $x->valor, 2)]);
    }

    /** Linhas de lote com sobra: variation_id, location_id, resta, custo. */
    public static function restante(int $empresa): Builder
    {
        return DB::query()->fromSub(DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->where('t.business_id', $empresa)->where('t.status', 'received')
            ->whereIn('t.type', ['purchase', 'opening_stock', 'production_purchase', 'purchase_transfer'])
            ->selectRaw('pl.variation_id, t.location_id, pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned - pl.mfg_quantity_used as resta, pl.purchase_price_inc_tax as custo')->havingRaw('resta > 0.00005'), 'l');
    }
}
