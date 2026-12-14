<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\Coletores\NomesDosContatos;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Entrega · cobrar o fornecedor de um pedido de compra atrasado (onda D).
 *
 * Fonte: o pedido de compra do núcleo (`transactions` tipo `purchase_order`, status `ordered` ou
 * `partial`, com `delivery_date` = a data que o fornecedor prometeu) e as linhas dele
 * (`purchase_lines`, o que falta = `quantity − po_quantity_purchased`, a mesma conta do recebimento
 * do pedido e da necessidade de compra do módulo Compras). São tabelas do núcleo, lidas direto como
 * as outras fontes leem `transactions`. Atrasado = a data prometida ficou `compra_dias_atraso` dias
 * (padrão 1) para trás e ainda falta item.
 *
 * Uma candidata por pedido; assunto `fornecedor:<id>`. R$ em jogo = valor do que falta entregar
 * (falta × preço de compra com imposto da linha): o material que a produção espera. O cartão só
 * revisa: aprovar não manda nada ao fornecedor (o recado ao fornecedor, quando existir, sai por um
 * cartão de mensagem aprovado pelo dono).
 *
 * Rendeu (janela 7 dias) = o pedido chegou inteiro; R$ recuperado = o valor que chegou desde o cartão.
 *
 * Tier 0: `business_id` do ciclo em `transactions` e em `products`; `purchase_lines` não tem a coluna
 * e entra só pelos ids dos pedidos desta empresa.
 */
final class CompraAtrasadaFonte implements FonteDeTarefas
{
    public const ACAO = 'cobrar_fornecedor_atraso';

    private const MAX_ITENS = 10;

    public function __construct(private readonly NomesDosContatos $contatos) {}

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
        return 7;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        if (! $this->instalado()) {
            return [];
        }
        $biz = $ctx->businessId;
        $atraso = max(1, (int) $ctx->cfg('compra_dias_atraso', 1));
        $hoje = $ctx->hoje->startOfDay();

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $q = DB::table('transactions')
            ->where('business_id', $biz)
            ->where('type', 'purchase_order')
            ->whereIn('status', ['ordered', 'partial'])
            ->whereNotNull('delivery_date')
            ->whereDate('delivery_date', '<=', $hoje->subDays($atraso)->toDateString());
        if (Schema::hasColumn('transactions', 'cancelled_at')) {
            $q->whereNull('cancelled_at');
        }
        $pedidos = $q->orderBy('id')->get(['id', 'ref_no', 'contact_id', 'status', 'delivery_date']);
        if ($pedidos->isEmpty()) {
            return [];
        }

        $faltas = $this->faltas($biz, array_map(static fn (object $p): int => (int) $p->id, $pedidos->all()));
        $nomes = $this->contatos->deIds($biz, array_map(static fn (object $p): int => (int) ($p->contact_id ?? 0), $pedidos->all()));
        $ctx->registrarSinal('entrega', 'compras_atrasadas', 'empresa', (float) count(array_filter($faltas, static fn (array $f): bool => $f['itens'] !== [])));

        $saida = [];
        foreach ($pedidos as $p) {
            $id = (int) $p->id;
            $falta = $faltas[$id] ?? ['valor' => 0.0, 'itens' => []];
            if ($falta['itens'] === []) {
                continue; // tudo recebido; só o status ficou para trás
            }
            $fid = (int) ($p->contact_id ?? 0);
            $temFornecedor = $fid > 0 && isset($nomes[$fid]);
            $fornecedor = $temFornecedor && $nomes[$fid]['nome'] !== '' ? $nomes[$fid]['nome'] : 'fornecedor sem cadastro';
            $prometido = CarbonImmutable::parse((string) $p->delivery_date)->startOfDay();
            $dias = (int) $prometido->diffInDays($hoje);
            $numero = (string) ($p->ref_no ?: '#'.$id);
            $valor = $falta['valor'];

            $c = new Candidata(
                objetivo: 'entrega',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':'.($dias <= 7 ? '1-7' : '8+'),
                chave: 'pedido_compra:'.$id,
                titulo: sprintf(
                    'Cobrar %s: pedido de compra %s atrasado %d %s, R$ %s ainda por entregar',
                    $fornecedor, $numero, $dias, $dias === 1 ? 'dia' : 'dias', number_format($valor, 2, ',', '.'),
                ),
                rsEmJogo: $valor,
                urgencia: match (true) {
                    $dias > 7 => 1.8,
                    $dias > 2 => 1.5,
                    default   => 1.2,
                },
                minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 5),
                risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.05),
                explicacao: [
                    'origem'         => 'pedido_compra',
                    'pedido_id'      => $id,
                    'numero'         => $numero,
                    'status'         => (string) $p->status,
                    'fornecedor_id'  => $temFornecedor ? $fid : null,
                    'fornecedor'     => $fornecedor,
                    'prometido_para' => $prometido->toDateString(),
                    'dias_atraso'    => $dias,
                    'dias_minimo'    => $atraso,
                    'valor_pendente' => $valor,
                    'itens'          => array_slice($falta['itens'], 0, self::MAX_ITENS),
                    'itens_total'    => count($falta['itens']),
                    'regra'          => 'R$ = Σ (pedido − recebido) × preço de compra com imposto',
                ],
            );
            $c->assunto = $temFornecedor ? 'fornecedor:'.$fid : 'pedido_compra:'.$id;
            $saida[] = $c;
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $id = (int) ($tarefa->explicacao['pedido_id'] ?? 0);
        $antes = round((float) ($tarefa->explicacao['valor_pendente'] ?? $tarefa->rs_em_jogo), 2);
        if ($businessId <= 0 || $id <= 0 || ! $this->instalado()) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $p = DB::table('transactions')->where('business_id', $businessId)->where('id', $id)->where('type', 'purchase_order')->first(['id', 'status']);
        if ($p === null) {
            return null; // pedido apagado: não dá para medir
        }
        $falta = $this->faltas($businessId, [$id])[$id] ?? ['valor' => 0.0, 'itens' => []];
        $chegou = $p->status === 'completed' || $falta['itens'] === [];

        return [
            'sucesso'       => $chegou,
            'rs_recuperado' => $chegou ? $antes : max(0.0, round($antes - $falta['valor'], 2)),
            'dados'         => ['status' => (string) $p->status, 'pendente_na_proposta' => $antes, 'pendente_hoje' => $falta['valor'], 'itens_faltando' => count($falta['itens'])],
        ];
    }

    /**
     * O que falta entregar em cada pedido, com o nome do produto (só produtos desta empresa).
     *
     * @param  list<int>  $pedidos  ids de pedidos JÁ filtrados pela empresa
     * @return array<int, array{valor: float, itens: list<array{produto: string, falta: float, valor: float}>}>
     */
    private function faltas(int $businessId, array $pedidos): array
    {
        if ($pedidos === []) {
            return [];
        }
        $linhas = DB::table('purchase_lines')
            ->whereIn('transaction_id', $pedidos)
            ->whereColumn('quantity', '>', 'po_quantity_purchased')
            ->orderBy('transaction_id')->orderBy('id')
            ->get(['transaction_id', 'product_id', 'quantity', 'po_quantity_purchased', 'purchase_price', 'purchase_price_inc_tax']);

        $produtos = [];
        $ids = array_values(array_unique(array_map(static fn (object $l): int => (int) $l->product_id, $linhas->all())));
        if ($ids !== [] && Schema::hasTable('products')) {
            $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
            foreach (DB::table('products')->where('business_id', $businessId)->whereIn('id', $ids)->get(['id', 'name']) as $pr) {
                $produtos[(int) $pr->id] = trim((string) $pr->name);
            }
        }

        $saida = [];
        foreach ($linhas as $l) {
            $pid = (int) $l->transaction_id;
            $qtd = round((float) $l->quantity - (float) $l->po_quantity_purchased, 4);
            $preco = (float) $l->purchase_price_inc_tax > 0 ? (float) $l->purchase_price_inc_tax : (float) $l->purchase_price;
            $valor = round($qtd * $preco, 2);
            $saida[$pid] ??= ['valor' => 0.0, 'itens' => []];
            $saida[$pid]['valor'] = round($saida[$pid]['valor'] + $valor, 2);
            $saida[$pid]['itens'][] = ['produto' => $produtos[(int) $l->product_id] ?? 'produto #'.(int) $l->product_id, 'falta' => $qtd, 'valor' => $valor];
        }

        return $saida;
    }

    private function instalado(): bool
    {
        return Schema::hasTable('transactions') && Schema::hasColumn('transactions', 'delivery_date') && Schema::hasTable('purchase_lines');
    }
}
