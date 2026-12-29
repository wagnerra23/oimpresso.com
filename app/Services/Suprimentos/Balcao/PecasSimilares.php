<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Balcao;

use App\Services\Suprimentos\MercadoriaPresa;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Peças que se substituem (US-AP-016, regra `similares_na_venda`). O par vale nos dois sentidos e só ele: se A serve no
 * lugar de B e B no de C, A e C não viram similares sozinhas, porque ninguém disse isso. A venda oferece, a pessoa troca.
 */
final class PecasSimilares
{
    public const REGRA = 'similares_na_venda';

    public function __construct(private readonly RegrasDeSuprimentos $regras, private readonly MercadoriaPresa $presa) {}

    public function ligada(int $empresa): bool
    {
        return $this->regras->ligada($empresa, self::REGRA);
    }

    /** Quem chama já conferiu que as duas peças são da empresa. */
    public function ligar(int $empresa, int $peca, int $similar, int $quem): void
    {
        if ($peca === $similar) {
            throw new DomainException('Escolha duas peças diferentes.');
        }
        $novo = DB::table('produtos_similares')->insertOrIgnore(['business_id' => $empresa, 'variation_a' => min($peca, $similar), 'variation_b' => max($peca, $similar),
            'created_by' => $quem, 'created_at' => now(), 'updated_at' => now()]);
        if ($novo === 0) {
            throw new DomainException('Estas duas peças já estão ligadas.');
        }
    }

    /**
     * As similares com saldo livre na loja, a de maior saldo primeiro.
     *
     * @param  list<int>  $pecas
     * @return array<int, list<array{variation_id: int, product_id: int, nome: string, sku: string, preco: float, saldo: float}>> peça pedida => similares
     */
    public function comSaldo(int $empresa, int $loja, array $pecas): array
    {
        $pares = DB::table('produtos_similares')->where('business_id', $empresa)
            ->where(fn ($q) => $q->whereIn('variation_a', $pecas)->orWhereIn('variation_b', $pecas))->get(['variation_a', 'variation_b']);
        if ($pares->isEmpty()) {
            return [];
        }
        $fichas = [];
        foreach ($this->fichas($empresa, $loja, variacoes: $pares->pluck('variation_a')->merge($pares->pluck('variation_b'))->unique()->values()->all()) as $f) {
            if ($f['saldo'] !== null && $f['saldo'] > 0) {
                $f['saldo'] = round($this->presa->livre($empresa, $loja, $f['variation_id']), 4);
                $f['saldo'] > 0 && $fichas[$f['variation_id']] = $f;
            }
        }
        $saida = [];
        foreach ($pecas as $peca) {
            $dela = [];
            foreach ($pares as $p) {
                $outra = (int) $p->variation_a === $peca ? (int) $p->variation_b : ((int) $p->variation_b === $peca ? (int) $p->variation_a : 0);
                if (array_key_exists($outra, $fichas)) {
                    $dela[] = $fichas[$outra];
                }
            }
            usort($dela, fn ($x, $y) => [$y['saldo'], $x['nome']] <=> [$x['saldo'], $y['nome']]);
            if ($dela !== []) {
                $saida[$peca] = $dela;
            }
        }

        return $saida;
    }

    /**
     * Nome, código, preço de venda e saldo na loja. Só peça ativa e à venda. O preço que vale é o da busca da venda, que
     * aplica tabela e promoção; este serve para comparar.
     *
     * @param  list<int>  $variacoes
     * @param  list<int>  $produtos
     * @return list<array{variation_id: int, product_id: int, nome: string, sku: string, preco: float, saldo: ?float}> saldo nulo = não controla estoque
     */
    public function fichas(int $empresa, int $loja, array $variacoes = [], array $produtos = []): array
    {
        return DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variation_location_details as s', fn ($j) => $j->on('s.variation_id', '=', 'v.id')->where('s.location_id', $loja))
            ->where('p.business_id', $empresa)->where('p.is_inactive', 0)->where('p.not_for_selling', 0)->whereNull('v.deleted_at')
            ->where(fn ($q) => $q->whereIn('v.id', $variacoes)->orWhereIn('p.id', $produtos))
            ->groupBy('v.id', 'v.product_id', 'v.name', 'v.sub_sku', 'v.sell_price_inc_tax', 'p.name', 'p.type', 'p.enable_stock')->orderBy('p.name')->orderBy('v.id')->limit(300)
            ->selectRaw('v.id, v.product_id, v.sub_sku, v.sell_price_inc_tax as preco, p.enable_stock, COALESCE(SUM(s.qty_available), 0) as saldo, '.Listas::produto().' as nome')->get()
            ->map(fn (\stdClass $l) => ['variation_id' => (int) $l->id, 'product_id' => (int) $l->product_id, 'nome' => (string) $l->nome, 'sku' => (string) $l->sub_sku,
                'preco' => round((float) $l->preco, 2), 'saldo' => (int) $l->enable_stock === 1 ? round((float) $l->saldo, 4) : null])->all();
    }
}
