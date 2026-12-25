<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;

/**
 * Promoção cadastrada em Descontos valendo no caixa (casos P59 e M24, UC-VLOJ-40 a 49).
 *
 * A tela da venda pega o preço em `/products/list`, que não consultava `discounts`. Com a regra `promocao_no_caixa`
 * ligada, a busca já devolve o preço com desconto e a venda registra a promoção na linha (`discount_id`).
 *
 * Qual promoção vale: ativa, no período, da loja da venda; peça escolhida, ou marca/categoria (as duas, quando as duas
 * foram preenchidas); da tabela de preço em uso ou sem tabela definida; marcada para grupo de cliente, quando o cliente
 * tem grupo. Ganha a de maior prioridade (empate: a mais nova) e não acumula. Fora do período o preço volta sozinho,
 * porque nada é gravado no cadastro.
 *
 * Diferença de propósito para `ProductUtil::getProductDiscount` (vitrine e Blade antigas): lá a promoção de marca E
 * categoria pega a peça sem marca, e a promoção de uma peça pega qualquer peça sem marca e sem categoria. Aqui, não.
 *
 * Tier 0: a empresa é sempre explícita. As consultas são por lista, nunca uma por peça.
 */
final class PromocaoNoCaixa
{
    public function __construct(private readonly RegrasDaLoja $regras) {}

    public function ligada(int $businessId): bool
    {
        return $this->regras->ligada($businessId, 'promocao_no_caixa');
    }

    /**
     * Preço com a promoção nas linhas da busca, quando a empresa ligou a regra. Sem loja não há promoção.
     *
     * O desconto sai do preço que valeria: o da tabela, se a peça tem, senão o de loja. Como a tela prefere
     * `variation_group_price`, os dois campos recebem o preço da promoção.
     *
     * @param  iterable<\App\Product>  $linhas  de `ProductUtil::filterProduct`
     */
    public function naBusca(int $businessId, iterable $linhas, ?int $locationId, ?int $priceGroupId = null, ?int $contactId = null): void
    {
        if (! $locationId || ! $this->ligada($businessId)) {
            return;
        }
        $ids = [];
        foreach ($linhas as $linha) {
            $ids[] = (int) $linha->getAttribute('variation_id');
        }
        $promocoes = $this->porVariacao($businessId, $ids, $locationId, $priceGroupId, $contactId);
        foreach ($linhas as $linha) {
            $promocao = $promocoes[(int) $linha->getAttribute('variation_id')] ?? null;
            if ($promocao === null) {
                continue;
            }
            $daTabela = $linha->getAttribute('variation_group_price');
            $cheio = (float) ($daTabela ?? $linha->getAttribute('selling_price'));
            $preco = $this->preco($promocao, $cheio);
            $linha->setAttribute('selling_price', $preco);
            if ($daTabela !== null) {
                $linha->setAttribute('variation_group_price', $preco);
            }
            $linha->setAttribute('preco_sem_promocao', $cheio);
            $linha->setAttribute('promocao_id', $promocao['id']);
            $linha->setAttribute('promocao_nome', $promocao['nome']);
        }
    }

    /**
     * Promoção de cada peça do pedido de venda, com o preço dela. Vazio com a regra desligada.
     *
     * @param  array<string, mixed>  $input  o pedido da tela, com `products`, `location_id`, `price_group` e `contact_id`
     * @return array<int, array{id: int, nome: string, tipo: string, valor: float, preco: float, cheio: float}> por variação
     */
    public function naVenda(int $businessId, array $input): array
    {
        $ids = array_map(fn ($i) => (int) (is_array($i) ? ($i['variation_id'] ?? 0) : 0), array_values((array) ($input['products'] ?? [])));
        $loja = (int) ($input['location_id'] ?? 0);
        if ($loja <= 0 || ! $this->ligada($businessId)) {
            return [];
        }
        $tabela = (int) (($input['price_group'] ?? 0) ?: ($input['default_price_group'] ?? 0));
        $promocoes = $this->porVariacao($businessId, $ids, $loja, $tabela, (int) ($input['contact_id'] ?? 0));
        if ($promocoes === []) {
            return [];
        }

        // O mesmo preço de partida da busca (ProductUtil::filterProduct): tabela fixa, ou percentual do preço de loja.
        $precos = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variation_group_prices as g', fn ($j) => $j->on('g.variation_id', '=', 'v.id')->where('g.price_group_id', '=', $tabela))
            ->where('p.business_id', $businessId)->whereIn('v.id', array_keys($promocoes))
            ->get(['v.id', 'v.sell_price_inc_tax', 'g.price_inc_tax', 'g.price_type'])->keyBy('id');
        $saida = [];
        foreach ($promocoes as $variacao => $promocao) {
            $v = $precos->get($variacao);
            if ($v === null) {
                continue;
            }
            $deLoja = (float) $v->sell_price_inc_tax;
            $naTabela = $v->price_inc_tax === null ? null
                : ($v->price_type === 'fixed' ? (float) $v->price_inc_tax : ((float) $v->price_inc_tax * $deLoja / 100 ?: null));
            $saida[$variacao] = $promocao + ['preco' => $this->preco($promocao, $naTabela ?? $deLoja), 'cheio' => round($naTabela ?? $deLoja, 2)];
        }

        return $saida;
    }

    /**
     * Marca a promoção (`discount_id`) nas linhas vendidas pelo preço dela, e tira a que a tela tenha mandado sem valer.
     * Preço digitado pela vendedora não é promoção. Com a regra desligada devolve as linhas como vieram.
     *
     * @param  array<array-key, mixed>  $linhas
     * @param  array<int, array{id: int, nome: string, tipo: string, valor: float, preco: float}>  $promocoes  de `naVenda`
     * @param  callable(mixed): float  $numero  o `num_uf` de quem grava
     * @return array<array-key, mixed>
     */
    public function marcar(int $businessId, array $linhas, array $promocoes, callable $numero): array
    {
        if (! $this->ligada($businessId)) {
            return $linhas;
        }
        foreach ($linhas as $i => $linha) {
            if (! is_array($linha)) {
                continue;
            }
            $promocao = $promocoes[(int) ($linha['variation_id'] ?? 0)] ?? null;
            $vale = $promocao !== null
                && ($this->descontoEhDaPromocao($linha, $promocao, $numero) || abs($numero($linha['unit_price'] ?? 0) - $promocao['preco']) < 0.005);
            $linhas[$i]['discount_id'] = $vale ? $promocao['id'] : null;
        }

        return $linhas;
    }

    /**
     * A linha traz a promoção como desconto do item (preço cheio + desconto), do jeito da tela antiga?
     *
     * @param  array<array-key, mixed>  $linha
     * @param  array{id: int, nome: string, tipo: string, valor: float, preco: float}  $promocao
     * @param  callable(mixed): float  $numero
     */
    public function descontoEhDaPromocao(array $linha, array $promocao, callable $numero): bool
    {
        return (int) ($linha['discount_id'] ?? 0) === $promocao['id']
            && ($linha['line_discount_type'] ?? '') === $promocao['tipo']
            && abs($numero($linha['line_discount_amount'] ?? 0) - $promocao['valor']) < 0.005;
    }

    /**
     * A promoção que vale agora para cada peça, em no máximo quatro consultas para a lista inteira.
     *
     * @param  array<array-key, int>  $variacoes
     * @return array<int, array{id: int, nome: string, tipo: string, valor: float}>
     */
    private function porVariacao(int $businessId, array $variacoes, int $locationId, ?int $priceGroupId, ?int $contactId): array
    {
        $variacoes = array_values(array_unique(array_filter($variacoes)));
        if ($variacoes === []) {
            return [];
        }
        $temGrupo = $contactId && DB::table('contacts as c')->join('customer_groups as g', 'g.id', '=', 'c.customer_group_id')
            ->where('c.business_id', $businessId)->where('c.id', $contactId)->exists();
        $agora = now()->toDateTimeString();
        $descontos = DB::table('discounts')->where('business_id', $businessId)->where('location_id', $locationId)->where('is_active', 1)
            ->where('starts_at', '<=', $agora)->where('ends_at', '>=', $agora)
            ->where(fn ($q) => $q->whereNull('spg')->orWhere('spg', '')->orWhere('spg', (string) (int) $priceGroupId))
            ->when($temGrupo, fn ($q) => $q->where('applicable_in_cg', 1))
            ->orderByDesc('priority')->orderByDesc('created_at')->orderByDesc('id')
            ->get(['id', 'name', 'brand_id', 'category_id', 'discount_type', 'discount_amount']);
        if ($descontos->isEmpty()) {
            return [];
        }

        $daPeca = DB::table('discount_variations')->whereIn('discount_id', $descontos->pluck('id'))->get(['discount_id', 'variation_id'])
            ->groupBy('discount_id')->map(fn ($g) => array_flip($g->pluck('variation_id')->map(fn ($v) => (int) $v)->all()));
        $cadastro = $descontos->contains(fn ($d) => $d->brand_id || $d->category_id)
            ? DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)
                ->whereIn('v.id', $variacoes)->get(['v.id', 'p.brand_id', 'p.category_id'])->keyBy('id')
            : collect();

        $saida = [];
        foreach ($variacoes as $variacao) {
            foreach ($descontos as $d) {
                $peca = $cadastro->get($variacao);
                $escolhidas = $daPeca->get($d->id);
                $casa = $escolhidas !== null ? isset($escolhidas[$variacao])
                    : (($d->brand_id || $d->category_id) && $peca !== null
                        && (! $d->brand_id || (int) $d->brand_id === (int) $peca->brand_id)
                        && (! $d->category_id || (int) $d->category_id === (int) $peca->category_id));
                if ($casa) {
                    $saida[$variacao] = ['id' => (int) $d->id, 'nome' => (string) $d->name, 'tipo' => (string) $d->discount_type, 'valor' => (float) $d->discount_amount];
                    break;
                }
            }
        }

        return $saida;
    }

    /** @param array{tipo: string, valor: float, ...} $promocao */
    private function preco(array $promocao, float $cheio): float
    {
        $preco = $promocao['tipo'] === 'percentage' ? $cheio * (100 - $promocao['valor']) / 100 : $cheio - $promocao['valor'];

        return max(0.0, round($preco, 2));
    }
}
