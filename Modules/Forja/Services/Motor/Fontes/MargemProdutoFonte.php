<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Margem · revisar o preço de produto vendido abaixo do custo nos últimos 30 dias.
 *
 * Fonte: vendas finalizadas do UltimatePOS (`transactions` type=sell, status=final) e suas
 * linhas (`transaction_sell_lines`). Preço = `unit_price` da linha (sem imposto, já com o
 * desconto da linha). Custo = `variations.default_purchase_price` (custo de compra cadastrado,
 * sem imposto) — a base que o UltimatePOS usa para o lucro estimado; variação sem custo
 * cadastrado (0) fica de fora, porque sem custo não há como acusar prejuízo.
 * Linha filha de combo/modificador (`parent_sell_line_id`) fica de fora: o preço vai no pai.
 *
 * Tier 0: a linha e a variação não têm `business_id` — a empresa entra pela venda
 * (`transactions.business_id`) e pelo produto (`products.business_id`), nos joins.
 *
 * Uma candidata por variação (chave `produto:<variation_id>`), as 10 de maior prejuízo.
 * R$ em jogo = prejuízo no período: Σ (custo − preço) × (quantidade − devolvida).
 *
 * Rendeu (janela 30 dias) = o preço cadastrado subiu e cobre o custo, OU não houve mais
 * venda abaixo do custo desde a proposta.
 */
final class MargemProdutoFonte implements FonteDeTarefas
{
    public const ACAO = 'revisar_preco_produto';

    private const DIAS = 30;

    public function objetivo(): string
    {
        return 'margem';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return (int) config('projectmgmt.motor.janela_revisar_preco_produto', 30);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $de = $ctx->hoje->subDays(self::DIAS)->startOfDay();
        $ate = $ctx->hoje->addDay()->startOfDay();
        $porVariacao = $this->prejuizos($ctx->businessId, $de, $ate);
        $ctx->registrarSinal('margem', 'perda_abaixo_custo_30d', 'empresa', round(array_sum(array_column($porVariacao, 'perda')), 2), ['produtos' => count($porVariacao)]);
        if ($porVariacao === []) {
            return [];
        }

        usort($porVariacao, static fn (array $a, array $b): int => [$b['perda'], $a['variation_id']] <=> [$a['perda'], $b['variation_id']]);
        $top = array_slice($porVariacao, 0, max(1, (int) $ctx->cfg('top_revisar_preco_produto', 10)));

        $saida = [];
        foreach ($top as $p) {
            $n = count($p['linhas']);
            $taxa = $p['custo_total'] > 0 ? $p['perda'] / $p['custo_total'] : 0.0;
            $saida[] = new Candidata(
                objetivo: 'margem',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO,
                chave: 'produto:'.$p['variation_id'],
                titulo: sprintf('Revisar preço de %s: R$ %s de prejuízo em %d %s nos últimos 30 dias', $p['produto'], number_format($p['perda'], 2, ',', '.'), $n, $n === 1 ? 'venda' : 'vendas'),
                rsEmJogo: $p['perda'],
                // Prejuízo de 0% a 75% do custo leva a urgência de 1,0 a 2,5.
                urgencia: round(min(2.5, max(1.0, 1.0 + 2 * $taxa)), 2),
                minutosDono: (int) $ctx->cfg('minutos_revisar_preco_produto', 5),
                risco: (float) $ctx->cfg('risco_revisar_preco_produto', 0.1),
                explicacao: [
                    'variation_id'     => $p['variation_id'],
                    'product_id'       => $p['product_id'],
                    'produto'          => $p['produto'],
                    'custo_cadastrado' => $p['custo'],
                    'preco_cadastrado' => $p['preco_cadastrado'],
                    'menor_preco'      => $p['menor_preco'],
                    'quantidade'       => $p['quantidade'],
                    'perda'            => $p['perda'],
                    'linhas'           => array_slice($p['linhas'], 0, 20),
                    'vendas'           => $n,
                    'periodo'          => ['de' => $de->toDateString(), 'ate' => $ctx->hoje->toDateString()],
                    'regra'            => 'perda = Σ (custo de compra cadastrado − preço da linha sem imposto) × (quantidade − devolvida)',
                ],
            );
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $variationId = (int) ($tarefa->explicacao['variation_id'] ?? 0);
        if ($businessId <= 0 || $variationId <= 0 || ! $this->temTabelas()) {
            return null;
        }
        $desde = CarbonImmutable::parse((string) $tarefa->ciclo_data)->startOfDay()->addDay();
        $depois = $this->prejuizos($businessId, $desde, $hoje->addDay()->startOfDay(), $variationId);
        $perdaDepois = round((float) ($depois[0]['perda'] ?? 0.0), 2);

        $v = $this->precoAtual($businessId, $variationId);
        if ($v === null) {
            return null;
        }
        $precoAntes = (float) ($tarefa->explicacao['preco_cadastrado'] ?? 0);
        $precoHoje = $v['preco'];
        $ajustado = $precoHoje > $precoAntes && $precoHoje >= $v['custo'];
        $perdaAntes = (float) ($tarefa->explicacao['perda'] ?? $tarefa->rs_em_jogo);

        return [
            'sucesso'       => $ajustado || $perdaDepois <= 0.0,
            'rs_recuperado' => round(max(0.0, $perdaAntes - $perdaDepois), 2),
            'dados'         => ['preco_antes' => $precoAntes, 'preco_hoje' => $precoHoje, 'custo_hoje' => $v['custo'], 'perda_depois' => $perdaDepois, 'preco_ajustado' => $ajustado],
        ];
    }

    /**
     * O preço e o custo cadastrados HOJE da variação, só se o produto é da empresa: usado pelo
     * `medir` e pela ação do cartão (a proposta de preço novo, que nunca grava no cadastro).
     *
     * @return array{preco: float, custo: float}|null
     */
    public function precoAtual(int $businessId, int $variationId): ?array
    {
        if ($businessId <= 0 || $variationId <= 0 || ! $this->temTabelas()) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $v = DB::table('variations as v')
            ->join('products as p', fn ($j) => $j->on('p.id', '=', 'v.product_id')->where('p.business_id', '=', $businessId))
            ->where('p.business_id', $businessId)
            ->where('v.id', $variationId)
            ->first(['v.default_purchase_price', 'v.default_sell_price']);

        return $v === null ? null : ['preco' => (float) $v->default_sell_price, 'custo' => (float) $v->default_purchase_price];
    }

    /**
     * Prejuízo por variação no período [de, ate).
     *
     * @return list<array{variation_id: int, product_id: int, produto: string, custo: float, preco_cadastrado: float, menor_preco: float, quantidade: float, perda: float, custo_total: float, linhas: list<array{linha_id: int, venda_id: int, preco: float, quantidade: float}>}>
     */
    private function prejuizos(int $businessId, CarbonImmutable $de, CarbonImmutable $ate, ?int $soVariacao = null): array
    {
        if ($businessId <= 0 || ! $this->temTabelas()) {
            return [];
        }
        $temDevolvida = Schema::hasColumn('transaction_sell_lines', 'quantity_returned');

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (CLI, sem sessão)
        $q = DB::table('transaction_sell_lines as l')
            ->join('transactions as t', fn ($j) => $j->on('t.id', '=', 'l.transaction_id')->where('t.business_id', '=', $businessId))
            ->join('variations as v', 'v.id', '=', 'l.variation_id')
            ->join('products as p', fn ($j) => $j->on('p.id', '=', 'v.product_id')->where('p.business_id', '=', $businessId))
            ->where('t.business_id', $businessId)
            ->where('t.type', 'sell')
            ->where('t.status', 'final')
            ->where('t.transaction_date', '>=', $de->toDateTimeString())
            ->where('t.transaction_date', '<', $ate->toDateTimeString())
            ->where('v.default_purchase_price', '>', 0)
            ->whereColumn('l.unit_price', '<', 'v.default_purchase_price');
        if (Schema::hasColumn('transaction_sell_lines', 'parent_sell_line_id')) {
            $q->whereNull('l.parent_sell_line_id');
        }
        if ($soVariacao !== null) {
            $q->where('l.variation_id', $soVariacao);
        }
        $linhas = $q->orderBy('l.id')->get(array_merge(
            ['l.id', 'l.transaction_id', 'l.variation_id', 'v.product_id', 'l.quantity', 'l.unit_price', 'v.default_purchase_price', 'v.default_sell_price', 'v.name as variacao', 'p.name'],
            $temDevolvida ? ['l.quantity_returned'] : [],
        ));

        $por = [];
        foreach ($linhas as $l) {
            $qtd = (float) $l->quantity - ($temDevolvida ? (float) ($l->quantity_returned ?? 0) : 0.0);
            if ($qtd <= 0) {
                continue;
            }
            $id = (int) $l->variation_id;
            $custo = (float) $l->default_purchase_price;
            $preco = (float) $l->unit_price;
            $variacao = trim((string) ($l->variacao ?? ''));
            $p = $por[$id] ?? [
                'variation_id' => $id, 'product_id' => (int) $l->product_id,
                'produto' => (string) $l->name.($variacao !== '' && $variacao !== 'DUMMY' ? ' — '.$variacao : ''),
                'custo' => round($custo, 2), 'preco_cadastrado' => round((float) $l->default_sell_price, 2),
                'menor_preco' => $preco, 'quantidade' => 0.0, 'perda' => 0.0, 'custo_total' => 0.0, 'linhas' => [],
            ];
            $p['menor_preco'] = round(min($p['menor_preco'], $preco), 2);
            $p['quantidade'] = round($p['quantidade'] + $qtd, 4);
            $p['perda'] = round($p['perda'] + ($custo - $preco) * $qtd, 2);
            $p['custo_total'] = round($p['custo_total'] + $custo * $qtd, 2);
            $p['linhas'][] = ['linha_id' => (int) $l->id, 'venda_id' => (int) $l->transaction_id, 'preco' => round($preco, 2), 'quantidade' => $qtd];
            $por[$id] = $p;
        }
        ksort($por);

        return array_values(array_filter($por, static fn (array $p): bool => $p['perda'] > 0));
    }

    private function temTabelas(): bool
    {
        return Schema::hasTable('transaction_sell_lines') && Schema::hasTable('transactions')
            && Schema::hasTable('variations') && Schema::hasTable('products');
    }
}
