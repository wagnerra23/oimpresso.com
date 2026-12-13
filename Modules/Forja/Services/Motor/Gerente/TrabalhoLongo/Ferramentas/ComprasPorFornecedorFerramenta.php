<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Ferramentas;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\FerramentaDeLeitura;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Formato;

/**
 * Quanto a empresa pagou por um produto (ou por tudo) nos últimos N meses, por fornecedor: compras
 * recebidas (`transactions` type purchase, status received) com as linhas da compra
 * (`purchase_lines`), descontada a quantidade devolvida. O produto casa pelo nome como no recado ao
 * fornecedor ({@see \Modules\Forja\Services\Motor\Recados\DestinatariosDaEmpresa}): todas as palavras
 * pedidas no nome do produto. Só leitura, só da empresa. Não propõe cartão.
 */
class ComprasPorFornecedorFerramenta implements FerramentaDeLeitura
{
    /** Até quantos produtos casam com o nome (proteção contra nome vago demais). */
    private const MAX_PRODUTOS = 300;

    public function nome(): string
    {
        return 'compras_por_fornecedor';
    }

    public function descricao(): string
    {
        return 'Quanto a empresa pagou nas compras recebidas dos últimos N meses, por fornecedor (total, quantidade, número de compras e preço médio), de um produto pelo nome ou de tudo.';
    }

    public function parametros(): array
    {
        return [
            'produto' => ['tipo' => 'texto', 'padrao' => '', 'max' => 60, 'descricao' => 'palavras do nome do produto (vazio = todas as compras)'],
            'meses'   => ['tipo' => 'inteiro', 'padrao' => 6, 'min' => 1, 'max' => 24, 'descricao' => 'quantos meses para trás'],
            'limite'  => ['tipo' => 'inteiro', 'padrao' => 20, 'min' => 1, 'max' => 50, 'descricao' => 'quantos fornecedores listar'],
        ];
    }

    public function passo(array $args): string
    {
        $produto = trim((string) $args['produto']);

        return 'Somar as compras '.($produto !== '' ? 'de '.$produto.' ' : '').'dos últimos '.(int) $args['meses'].' meses, por fornecedor';
    }

    public function ler(int $businessId, array $args, CarbonImmutable $hoje): array
    {
        $meses = (int) $args['meses'];
        $produto = trim((string) $args['produto']);
        $desde = $hoje->startOfDay()->subMonths($meses);
        $vazio = [
            'colunas' => ['Fornecedor', 'Total pago', 'Quantidade', 'Compras', 'Preço médio'],
            'linhas'  => [],
            'chaves'  => [],
            'de_onde' => 'Compras recebidas da empresa ('.Formato::data($desde->toDateString()).' a '.Formato::data($hoje->toDateString()).'), pelas linhas de cada compra, descontado o que foi devolvido.',
        ];
        $nada = 'Nenhuma compra recebida '.($produto !== '' ? 'de '.$produto.' ' : '').'nos últimos '.$meses.' meses.';

        if (! Schema::hasTable('transactions') || ! Schema::hasTable('purchase_lines')) {
            return ['resumo' => $nada] + $vazio;
        }

        $produtos = null;
        if ($produto !== '') {
            $produtos = $this->produtos($businessId, $produto);
            if ($produtos === []) {
                return ['resumo' => 'Nenhum produto da empresa com "'.$produto.'" no nome.'] + $vazio;
            }
        }

        $devolvida = Schema::hasColumn('purchase_lines', 'quantity_returned') ? 'COALESCE(pl.quantity_returned, 0)' : '0';
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $q = DB::table('purchase_lines as pl')
            ->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $businessId)
            ->where('t.type', 'purchase')
            ->where('t.status', 'received')
            ->whereNotNull('t.contact_id')
            ->where('t.transaction_date', '>=', $desde->toDateTimeString())
            ->where('t.transaction_date', '<', $hoje->startOfDay()->addDay()->toDateTimeString());
        if ($produtos !== null) {
            $q->whereIn('pl.product_id', $produtos);
        }
        $porFornecedor = $q->groupBy('t.contact_id')
            ->selectRaw('t.contact_id as fornecedor_id')
            ->selectRaw("SUM((pl.quantity - {$devolvida}) * pl.purchase_price_inc_tax) as total")
            ->selectRaw("SUM(pl.quantity - {$devolvida}) as quantidade")
            ->selectRaw('COUNT(DISTINCT t.id) as compras')
            ->orderBy('t.contact_id')
            ->get();

        $nomes = [];
        $ids = $porFornecedor->pluck('fornecedor_id')->map(static fn ($id): int => (int) $id)->all();
        if ($ids !== [] && Schema::hasTable('contacts')) {
            $tenancy = 'business_id'; // marker NoMissingTenantScopeRule
            $fantasia = Schema::hasColumn('contacts', 'supplier_business_name');
            $nomes = DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $ids)
                ->get($fantasia ? ['id', 'name', 'supplier_business_name'] : ['id', 'name'])
                ->mapWithKeys(static fn ($c): array => [(int) $c->id => trim((string) (($fantasia ? $c->supplier_business_name : null) ?: $c->name))])
                ->all();
        }

        $lista = [];
        foreach ($porFornecedor as $r) {
            $total = round((float) $r->total, 2);
            $qtd = round((float) $r->quantidade, 4);
            if ($total <= 0) {
                continue;
            }
            $lista[] = [
                'id'         => (int) $r->fornecedor_id,
                'nome'       => ($nomes[(int) $r->fornecedor_id] ?? '') !== '' ? $nomes[(int) $r->fornecedor_id] : 'Fornecedor sem nome',
                'total'      => $total,
                'quantidade' => $qtd,
                'compras'    => (int) $r->compras,
                'medio'      => $qtd > 0 ? round($total / $qtd, 2) : 0.0,
            ];
        }
        if ($lista === []) {
            return ['resumo' => $nada] + $vazio;
        }
        usort($lista, static fn (array $a, array $b): int => [$b['total'], $a['id']] <=> [$a['total'], $b['id']]);

        $geral = round(array_sum(array_column($lista, 'total')), 2);
        $linhas = [];
        $chaves = [];
        foreach (array_slice($lista, 0, (int) $args['limite']) as $f) {
            $linhas[] = [$f['nome'], Formato::rs($f['total']), Formato::n($f['quantidade']), Formato::n($f['compras']), Formato::rs($f['medio'])];
            $chaves[] = 'fornecedor:'.$f['id'];
        }
        $maior = $lista[0];

        return [
            'resumo' => sprintf(
                '%s pagos %snos últimos %d meses, a %s. Quem mais recebeu: %s, com %s em %s; preço médio de %s.',
                Formato::rs($geral), $produto !== '' ? 'em '.$produto.' ' : 'em compras ', $meses,
                Formato::plural(count($lista), 'fornecedor', 'fornecedores'),
                $maior['nome'], Formato::rs($maior['total']), Formato::plural($maior['compras'], 'compra', 'compras'), Formato::rs($maior['medio']),
            ),
        ] + array_merge($vazio, ['linhas' => $linhas, 'chaves' => $chaves]);
    }

    /**
     * Produtos da empresa cujo nome tem todas as palavras pedidas (sem as de menos de 3 letras).
     *
     * @return list<int>
     */
    private function produtos(int $businessId, string $produto): array
    {
        if (! Schema::hasTable('products')) {
            return [];
        }
        $palavras = array_values(array_filter(
            explode(' ', ConversaComDono::normalizar($produto)),
            static fn (string $p): bool => mb_strlen($p) >= 3,
        ));
        if ($palavras === []) {
            return [];
        }
        $pedidas = array_flip($palavras);
        $saida = [];
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule
        foreach (DB::table('products')->where('business_id', $businessId)->select(['id', 'name'])->orderBy('id')->lazy(500) as $p) {
            if (array_diff_key($pedidas, array_flip(explode(' ', ConversaComDono::normalizar((string) $p->name)))) === []) {
                $saida[] = (int) $p->id;
                if (count($saida) >= self::MAX_PRODUTOS) {
                    break;
                }
            }
        }

        return $saida;
    }
}
