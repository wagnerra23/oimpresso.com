<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** O custo médio móvel de cada produto e o que o mudou por último. Só lê: a conta é da compra, da devolução e da despesa. */
final class CustoMedioDaEmpresa extends Assunto
{
    private const ORIGENS = ['entrada' => 'Compra', 'devolucao' => 'Devolução ao fornecedor', 'despesa' => 'Despesa', 'semente' => 'Começo'];

    public function regra(): string
    {
        return 'custo_medio_movel';
    }

    public function titulo(): string
    {
        return 'Custo médio';
    }

    public function explica(): string
    {
        return 'O custo médio móvel de cada produto, desde que a função foi ligada, comparado com o custo do cadastro. Compra, devolução e correção de preço refazem a conta.';
    }

    public function permissaoDeVer(): string
    {
        return 'view_purchase_price';
    }

    public function colunas(): array
    {
        return ['produto' => ['Produto', 'texto'], 'codigo' => ['Código', 'texto'], 'saldo' => ['Saldo', 'qtd'], 'antes' => ['Custo antes', 'custo'], 'medio' => ['Custo médio', 'custo'], 'cadastro' => ['Custo do cadastro', 'custo'],
            'diferenca' => ['Diferença', 'pct'], 'valor' => ['Valor do estoque', 'dinheiro'], 'mudou' => ['Mudou por', 'texto'], 'quando' => ['Em', 'data']];
    }

    public function linhas(Contexto $c): iterable
    {
        $ultimo = DB::table('compras_custo_medio_movimentos')->where('business_id', $c->empresa)->where('ativo', 1)->groupBy('variation_id')->selectRaw('MAX(id) as id');
        $saldos = DB::table('variation_location_details as s')->join('business_locations as f', 'f.id', '=', 's.location_id')->where('f.business_id', $c->empresa)->groupBy('s.variation_id')->selectRaw('s.variation_id, SUM(s.qty_available) as saldo');

        return Listas::comProduto(DB::table('compras_custo_medio as x'), $c->empresa, 'x.variation_id')->leftJoinSub($saldos, 's', 's.variation_id', '=', 'x.variation_id')
            ->leftJoin('compras_custo_medio_movimentos as m', fn ($j) => $j->on('m.variation_id', '=', 'x.variation_id')->on('m.business_id', '=', 'x.business_id')->whereIn('m.id', $ultimo))
            ->where('x.business_id', $c->empresa)->orderBy('p.name')->orderBy('v.id')->limit(5000)
            ->selectRaw('x.variation_id, x.custo_medio, s.saldo, v.sub_sku, v.dpp_inc_tax, m.custo_antes, m.origem, m.registrado_em, '.Listas::produto().' as produto')->get()
            ->map(fn ($x) => ['id' => $x->variation_id, 'produto' => $x->produto, 'codigo' => $x->sub_sku, 'saldo' => (float) $x->saldo, 'antes' => $x->custo_antes === null ? null : (float) $x->custo_antes, 'medio' => (float) $x->custo_medio, 'cadastro' => (float) $x->dpp_inc_tax,
                'diferenca' => $x->dpp_inc_tax > 0 ? ($x->custo_medio / $x->dpp_inc_tax - 1) * 100 : null, 'valor' => round(max(0, (float) $x->saldo) * (float) $x->custo_medio, 2), 'mudou' => self::ORIGENS[$x->origem] ?? '', 'quando' => $x->registrado_em]);
    }
}
