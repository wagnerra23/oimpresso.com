<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use App\Services\Estoque\CompromissosDoEstoque;
use App\Services\Suprimentos\MercadoriaPresa;
use App\Services\Suprimentos\Balcao\VendaPerdida;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\ConversaComDono;

/**
 * Entrega · repor itens abaixo do estoque mínimo.
 *
 * Fonte: o estoque do UltimatePOS — `variation_location_details.qty_available` (um saldo por
 * variação e local) contra `products.alert_quantity`, só produto com `enable_stock = 1`
 * (a mesma base do alerta de estoque do `ProductUtil::getProductAlert`). Aqui "abaixo" é
 * estrito (saldo < mínimo): saldo igual ao mínimo não falta nada. O que está em endereço bloqueado
 * não conta no saldo (US-ESTOQUE-012), o prometido soma e o que está a caminho desconta: a mesma conta da
 * requisição pelo estoque mínimo e do plano de compra.
 *
 * `variation_location_details` e `variations` não têm `business_id`: a empresa entra pelo
 * produto (`products.business_id`) e pelo local (`business_locations.business_id`), nos joins.
 *
 * UMA candidata por empresa (chave `empresa`) com até 30 itens, os de maior valor em falta.
 * R$ em jogo = Σ (mínimo + prometido − saldo sem o bloqueado − a caminho) × preço de venda cadastrado, com teto: o menor entre
 * `teto_repor_estoque` (padrão 20 mil reais) e 25% do faturamento de 30 dias — reposição é
 * venda em risco, não venda perdida certa, e não pode pesar mais que o próprio caixa.
 *
 * Com a regra `venda_perdida` da empresa ligada (US-AP-019), o que os clientes pediram e não havia no
 * último mês também conta: o mínimo do item passa a ser o maior entre o do cadastro e o que faltou.
 * Item sem mínimo no cadastro entra pela falta. Desligada, a conta é a de sempre.
 *
 * Rendeu = ao menos metade dos itens listados voltou ao mínimo (só o que chegou conta, não o que está a caminho) no fim da janela (14 dias).
 */
final class EstoqueMinimoFonte implements FonteDeTarefas
{
    public const ACAO = 'repor_estoque';

    private const MAX_ITENS = 30;

    public function objetivo(): string
    {
        return 'entrega';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return (int) config('projectmgmt.motor.janela_repor_estoque', 14);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $itens = $this->abaixoDoMinimo($ctx->businessId);
        $ctx->registrarSinal('entrega', 'itens_abaixo_minimo', 'empresa', (float) count($itens));
        if ($itens === []) {
            return [];
        }

        usort($itens, static fn (array $a, array $b): int => [$b['valor'], $a['vld_id']] <=> [$a['valor'], $b['vld_id']]);
        $listados = array_slice($itens, 0, self::MAX_ITENS);
        $soma = round(array_sum(array_column($listados, 'valor')), 2);
        $teto = (float) $ctx->cfg('teto_repor_estoque', 20000.0);
        if ($ctx->faturamento30d > 0) {
            $teto = min($teto, round(0.25 * $ctx->faturamento30d, 2));
        }
        $rs = round(min($soma, $teto), 2);
        $zerados = count(array_filter($listados, static fn (array $i): bool => $i['saldo'] <= 0));
        $n = count($listados);

        $c = new Candidata(
            objetivo: 'entrega',
            acaoTipo: self::ACAO,
            acaoChave: self::ACAO,
            chave: 'empresa',
            titulo: sprintf('Repor estoque: %d %s abaixo do mínimo, R$ %s em vendas em risco', $n, $n === 1 ? 'item' : 'itens', number_format($rs, 2, ',', '.')),
            rsEmJogo: $rs,
            // Item zerado já perde venda hoje: 1,0 sem ruptura até 2,0 com todos zerados.
            urgencia: round(1.0 + $zerados / $n, 2),
            minutosDono: (int) $ctx->cfg('minutos_repor_estoque', 10),
            risco: (float) $ctx->cfg('risco_repor_estoque', 0.05),
            explicacao: [
                'itens'         => $listados,
                'listados'      => $n,
                'abaixo_total'  => count($itens),
                'zerados'       => $zerados,
                'soma_em_falta' => $soma,
                'teto'          => $teto,
                'regra'         => 'R$ = Σ (mínimo − saldo) × preço de venda, limitado ao menor entre o teto e 25% do faturamento de 30 dias',
            ],
            semControle: true,
        );

        return [$c];
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $itens = array_values((array) ($tarefa->explicacao['itens'] ?? []));
        if ($businessId <= 0 || $itens === []) {
            return null;
        }
        $agora = $this->saldos($businessId, array_map(static fn ($i): int => (int) $i['vld_id'], $itens));
        $voltaram = [];
        foreach ($itens as $i) {
            $atual = $agora[(int) $i['vld_id']] ?? null;
            if ($atual !== null && $atual['saldo'] >= max($atual['minimo'], (float) ($i['perdida'] ?? 0))) {
                $voltaram[] = (int) $i['vld_id'];
            }
        }
        $parcela = count($voltaram) / count($itens);

        return [
            'sucesso'       => $parcela >= (float) config('projectmgmt.motor.sucesso_repor_estoque', 0.5),
            'rs_recuperado' => round((float) $tarefa->rs_em_jogo * $parcela, 2),
            'dados'         => ['listados' => count($itens), 'voltaram' => $voltaram, 'parcela' => round($parcela, 4)],
        ];
    }

    /**
     * Produtos com controle de estoque da empresa cujo nome tem TODAS as palavras pedidas
     * (palavra inteira, sem acento), para o vigia do gerente achar "a lona" pelo nome. Quando um
     * nome bate exato, só os exatos contam. A busca é em PHP: o texto do dono não entra em SQL.
     *
     * @param  list<string>  $palavras  já normalizadas (ConversaComDono::normalizar)
     * @return list<array{id: int, nome: string}>
     */
    public function produtosComONome(int $businessId, array $palavras): array
    {
        if ($businessId <= 0 || $palavras === [] || ! Schema::hasTable('products')) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $q = DB::table('products')->where('business_id', $businessId);
        if (Schema::hasColumn('products', 'enable_stock')) {
            $q->where('enable_stock', 1);
        }
        if (Schema::hasColumn('products', 'is_inactive')) {
            $q->where('is_inactive', 0);
        }

        $procurado = implode(' ', $palavras);
        $exatos = [];
        $parecidos = [];
        foreach ($q->orderBy('id')->lazy(500) as $p) {
            $nome = trim((string) $p->name);
            $v = ConversaComDono::normalizar($nome);
            if ($v === '') {
                continue;
            }
            $item = ['id' => (int) $p->id, 'nome' => $nome];
            if ($v === $procurado) {
                $exatos[$item['id']] = $item;
            } elseif (array_diff_key(array_flip($palavras), array_flip(explode(' ', $v))) === []) {
                $parecidos[$item['id']] = $item;
            }
        }

        return array_values($exatos !== [] ? $exatos : $parecidos);
    }

    /**
     * Saldo do produto somado em todos os locais da empresa (`variation_location_details`), o que o
     * vigia de estoque compara com o limite do dono. Null = produto não existe nesta empresa.
     */
    public function saldoDoProduto(int $businessId, int $productId): ?float
    {
        if ($businessId <= 0 || $productId <= 0 || ! $this->temTabelas()) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $existe = DB::table('products')->where('business_id', $businessId)->where('id', $productId)->exists();
        if (! $existe) {
            return null;
        }

        return round((float) $this->base($businessId)->where('p.id', $productId)->sum('vld.qty_available'), 4);
    }

    /** @return list<array{vld_id: int, variation_id: int, product_id: int, location_id: int, produto: string, sku: ?string, saldo: float, minimo: float, falta: float, preco: float, valor: float, perdida?: float}> */
    private function abaixoDoMinimo(int $businessId): array
    {
        if ($businessId <= 0 || ! $this->temTabelas()) {
            return [];
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (CLI, sem sessão)
        $bloqueadas = self::bloqueadas($businessId);
        ['chega' => $chega, 'prometido' => $prometido] = self::compromissos($businessId);
        $perdidas = app(VendaPerdida::class)->semPedido($businessId);
        $pedidas = array_values(array_unique(array_map(static fn (string $k): int => (int) explode(':', $k)[1], array_keys($perdidas))));
        $q = $this->base($businessId)
            ->where('p.enable_stock', 1)
            ->where(fn ($w) => $w
                ->where(fn ($m) => $m->whereNotNull('p.alert_quantity')->where('p.alert_quantity', '>', 0)
                    ->where(fn ($s) => $s->whereColumn('vld.qty_available', '<', 'p.alert_quantity')->orWhereIn('vld.variation_id', array_keys($bloqueadas + $prometido))))
                ->when($pedidas !== [], fn ($m) => $m->orWhereIn('vld.variation_id', $pedidas)));
        if (Schema::hasColumn('products', 'is_inactive')) {
            $q->where('p.is_inactive', 0);
        }
        if (Schema::hasColumn('variations', 'deleted_at')) {
            $q->whereNull('v.deleted_at');
        }
        $q->whereNotIn('vld.location_id', self::foraDaVenda($businessId));
        $linhas = $q->orderBy('vld.id')->get(['vld.id', 'vld.variation_id', 'vld.product_id', 'vld.location_id', 'vld.qty_available', 'p.alert_quantity', 'p.name', 'v.name as variacao', 'v.sub_sku', 'v.default_sell_price']);

        $saida = [];
        foreach ($linhas as $l) {
            $saldo = round((float) $l->qty_available, 4);
            $perdida = $perdidas[$l->location_id.':'.$l->variation_id] ?? 0.0;
            $minimo = round(max((float) $l->alert_quantity, $perdida), 4);
            $bloqueado = $bloqueadas[$l->variation_id][$l->location_id] ?? 0.0;
            $reservado = $prometido[$l->variation_id][$l->location_id] ?? 0.0;
            $caminho = $chega[$l->variation_id][$l->location_id] ?? 0.0;
            $falta = round($minimo - ($saldo - $bloqueado) + $reservado - $caminho, 4);
            if ($minimo <= 0 || $falta <= 0) {
                continue; // a peça que faltou numa filial pode não ter mínimo na outra; ou o resto, com o que está a caminho, ainda o cobre
            }
            $preco = round((float) ($l->default_sell_price ?? 0), 2);
            $variacao = trim((string) ($l->variacao ?? ''));
            $saida[] = [
                'vld_id'       => (int) $l->id,
                'variation_id' => (int) $l->variation_id,
                'product_id'   => (int) $l->product_id,
                'location_id'  => (int) $l->location_id,
                'produto'      => (string) $l->name.($variacao !== '' && $variacao !== 'DUMMY' ? ' — '.$variacao : ''),
                'sku'          => $l->sub_sku !== null ? (string) $l->sub_sku : null,
                'saldo'        => $saldo,
                'minimo'       => $minimo,
                'falta'        => $falta,
                'preco'        => $preco,
                'valor'        => round($falta * $preco, 2),
            ] + array_filter(['perdida' => $perdida, 'bloqueado' => $bloqueado, 'prometido' => $reservado, 'a_caminho' => $caminho], fn (float $x): bool => $x > 0);
        }

        return $saida;
    }

    /** @return array<int, array{saldo: float, minimo: float}> */
    private function saldos(int $businessId, array $vldIds): array
    {
        if ($vldIds === [] || ! $this->temTabelas()) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito

        $bloqueadas = self::bloqueadas($businessId);
        $prometido = self::compromissos($businessId)['prometido'];

        return $this->base($businessId)
            ->whereIn('vld.id', $vldIds)
            ->get(['vld.id', 'vld.variation_id', 'vld.location_id', 'vld.qty_available', 'p.alert_quantity'])
            ->mapWithKeys(fn ($l) => [(int) $l->id => ['saldo' => round((float) $l->qty_available - ($bloqueadas[$l->variation_id][$l->location_id] ?? 0.0) - ($prometido[$l->variation_id][$l->location_id] ?? 0.0), 4), 'minimo' => (float) $l->alert_quantity]])
            ->all();
    }

    /**
     * O que está em endereço bloqueado na empresa; vazio na instalação sem as tabelas de endereço.
     *
     * @return array<int, array<int, float>> variação => [local => quantidade]
     */
    public static function bloqueadas(int $businessId): array
    {
        return Schema::hasTable('estoque_por_endereco') ? app(MercadoriaPresa::class)->bloqueadas($businessId) : [];
    }

    /**
     * O que está a caminho e o que já tem dono; vazio na instalação sem as tabelas de reserva, compra e venda.
     *
     * @return array{chega: array<int, array<int, float>>, prometido: array<int, array<int, float>>} variação => [local => quantidade]
     */
    public static function compromissos(int $businessId): array
    {
        foreach (['stock_reservations', 'purchase_lines', 'transaction_sell_lines', 'transactions'] as $tabela) {
            if (! Schema::hasTable($tabela)) {
                return ['chega' => [], 'prometido' => []];
            }
        }

        return app(CompromissosDoEstoque::class)->porVariacao($businessId);
    }

    /** Saldo por local, preso à empresa pelo produto e pelo local. */
    private function base(int $businessId): \Illuminate\Database\Query\Builder
    {
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $q = DB::table('variation_location_details as vld')
            ->join('products as p', fn ($j) => $j->on('p.id', '=', 'vld.product_id')->where('p.business_id', '=', $businessId))
            ->join('variations as v', fn ($j) => $j->on('v.id', '=', 'vld.variation_id')->on('v.product_id', '=', 'p.id'))
            ->where('p.business_id', $businessId);
        if (Schema::hasTable('business_locations')) {
            $q->join('business_locations as bl', fn ($j) => $j->on('bl.id', '=', 'vld.location_id')->where('bl.business_id', '=', $businessId));
        }

        return $q;
    }

    private function temTabelas(): bool
    {
        return Schema::hasTable('variation_location_details') && Schema::hasTable('products') && Schema::hasTable('variations')
            && Schema::hasColumn('products', 'alert_quantity');
    }

    /** Locais que não vendem e não se repõem (US-ESTOQUE-020); vazio na instalação sem a tabela. @return list<int> */
    public static function foraDaVenda(int $businessId): array
    {
        return Schema::hasTable(\App\Services\Suprimentos\LocalForaDaVenda::TABELA) ? app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($businessId) : [];
    }
}
