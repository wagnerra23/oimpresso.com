<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Orçamento de compra por coleção (chave `orcamento_de_compra`, G05): a verba, o que já está comprometido, o que chegou e
 * quanto ainda dá para comprar. A verba é da pessoa; o resto sai das compras, na hora, e nunca é digitado.
 *
 *   recebido     = compras recebidas, sem o que foi devolvido ao fornecedor;
 *   comprometido = compras pedidas ou a caminho + o que falta chegar dos pedidos de compra abertos;
 *   ainda pode   = verba − recebido − comprometido (negativo = estourou).
 *
 * Tudo pelo custo com imposto da linha da compra. Requisição não entra: ainda não é compromisso com o fornecedor.
 * Tier 0: empresa recebida. A verba é da empresa inteira, então só vê quem enxerga todas as lojas.
 */
final class OrcamentoDeCompra
{
    public const REGRA = 'orcamento_de_compra';

    /** @return list<array{colecao: string, verba: float|null, recebido: float, comprometido: float, pode: float|null, usado_pct: float|null}> */
    public function montar(int $biz): array
    {
        $linhas = [];
        $somar = function (Builder $q, string $conta, string $campo, int $sinal = 1) use (&$linhas): void {
            foreach ($q->groupBy('p.colecao')->selectRaw("p.colecao, SUM({$conta}) as q")->get() as $r) {
                $k = mb_strtolower((string) $r->colecao);
                $linhas[$k] ??= ['colecao' => (string) $r->colecao, 'recebido' => 0.0, 'comprometido' => 0.0];
                $linhas[$k][$campo] += $sinal * (float) $r->q;
            }
        };
        $compras = fn (string ...$tipos) => DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('t.business_id', $biz)->where('p.business_id', $biz)->whereIn('t.type', $tipos)->whereNotNull('p.colecao')->where('p.colecao', '<>', '');
        $custo = 'l.purchase_price_inc_tax';
        $somar($compras('purchase')->where('t.status', 'received'), "(l.quantity - COALESCE(l.quantity_returned, 0)) * {$custo}", 'recebido');
        $somar($compras('purchase_return'), "COALESCE(l.quantity_returned, 0) * {$custo}", 'recebido', -1);
        $somar($compras('purchase')->whereIn('t.status', ['ordered', 'pending']), "(l.quantity - COALESCE(l.quantity_returned, 0)) * {$custo}", 'comprometido');
        $somar($compras('purchase_order')->whereIn('t.status', ['ordered', 'partial']), "GREATEST(l.quantity - l.po_quantity_purchased, 0) * {$custo}", 'comprometido');
        $verbas = DB::table('loja_orcamentos')->where('business_id', $biz)->pluck('valor', 'colecao')->mapWithKeys(fn ($v, $c) => [mb_strtolower((string) $c) => [(string) $c, (float) $v]])->all();
        foreach ($verbas as $k => [$nome]) {
            $linhas[$k] ??= ['colecao' => $nome, 'recebido' => 0.0, 'comprometido' => 0.0];
        }
        $saida = [];
        foreach ($linhas as $k => $l) {
            $recebido = round($l['recebido'], 2);
            $comprometido = round($l['comprometido'], 2);
            $verba = $verbas[$k][1] ?? null;
            $saida[] = ['colecao' => $l['colecao'], 'verba' => $verba, 'recebido' => $recebido, 'comprometido' => $comprometido,
                'pode' => $verba === null ? null : round($verba - $recebido - $comprometido, 2), 'usado_pct' => $verba ? round(($recebido + $comprometido) / $verba * 100, 1) : null];
        }
        usort($saida, fn ($a, $b) => [$a['verba'] === null ? 1 : 0, $b['colecao']] <=> [$b['verba'] === null ? 1 : 0, $a['colecao']]);

        return $saida;
    }

    /** Zero apaga a verba. A grafia da coleção é a do cadastro das peças. */
    public function salvar(int $biz, int $userId, string $colecao, float $valor): void
    {
        $chave = ['business_id' => $biz, 'colecao' => $colecao];
        if ($valor <= 0) {
            DB::table('loja_orcamentos')->where($chave)->delete();

            return;
        }
        DB::table('loja_orcamentos')->upsert([$chave + ['valor' => round($valor, 2), 'alterado_por' => $userId, 'created_at' => now(), 'updated_at' => now()]], array_keys($chave), ['valor', 'alterado_por', 'updated_at']);
    }
}
