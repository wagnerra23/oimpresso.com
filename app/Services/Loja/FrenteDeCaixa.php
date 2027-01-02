<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contact;
use App\Http\Middleware\ConfereLeitura;
use App\Product;
use App\Services\Acesso\Alcance;
use App\Services\Caixa\FechamentoDoCaixa;
use App\Services\Sells\IcmsStDaVenda;
use App\Transaction;
use App\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Frente de caixa (`/pos/create` com a chave `frente_de_caixa`), US-SELL-090.
 *
 * Aqui só se lê para a tela e se guarda o carrinho suspenso. Quem grava a venda é o `SellPosController::store` de sempre, com as
 * mesmas conferências de preço, limite, estoque e caixa: esta tela não tem conta própria no servidor.
 *
 * Tier 0: a empresa é sempre explícita, e a loja chega aqui já conferida contra as lojas da pessoa.
 */
final class FrenteDeCaixa
{
    public const REGRA = 'frente_de_caixa';

    /** Marca da tela no pedido da venda (`origem_tela`). */
    public const ORIGEM = 'frente_de_caixa';

    private const POR_PAGINA = 60;

    public function __construct(
        private readonly RegrasDaLoja $regras,
        private readonly PromocaoNoCaixa $promocao,
        private readonly FechamentoDoCaixa $caixa,
    ) {}

    public function ligada(int $biz): bool
    {
        return $this->regras->ligada($biz, self::REGRA);
    }

    /**
     * Esta abertura de `/pos/create` é da frente de caixa? Link com qualquer parâmetro (reparo, cliente ou produto já escolhido,
     * `completa=1`) abre a venda completa. Empresa com ICMS-ST na venda também: a frente não mostra esse valor.
     *
     * @param  array<array-key, mixed>  $query
     */
    public function abre(int $biz, array $query): bool
    {
        return array_filter($query, fn ($v) => $v !== null && $v !== '') === [] && $this->ligada($biz) && ! IcmsStDaVenda::podeTer($biz);
    }

    /** O pedido da venda veio desta tela? @param array<array-key, mixed> $input */
    public function veioDaqui(int $biz, array $input): bool
    {
        return ($input['origem_tela'] ?? null) === self::ORIGEM && $this->ligada($biz);
    }

    /**
     * Os produtos da grade, um por cartão, com as peças (cor e tamanho), o preço que o caixa cobra e o saldo da loja.
     *
     * O preço é o da busca da venda (`ProductUtil::filterProduct`): a tabela, se a peça tem preço nela, senão o de loja, e por cima
     * a promoção da loja quando a empresa usa.
     *
     * @param  array{q?: ?string, codigo?: ?string, categoria?: ?int, marca?: ?int, variacoes?: list<int>, pagina?: ?int}  $filtro
     * @return array{produtos: list<array<string, mixed>>, tem_mais: bool}
     */
    public function produtos(int $biz, int $loja, ?int $tabela, int $cliente, array $filtro): array
    {
        $pagina = max(1, (int) ($filtro['pagina'] ?? 1));
        $variacoes = array_slice(array_map('intval', $filtro['variacoes'] ?? []), 0, 200);
        $q = Product::query()->active()->where('products.business_id', $biz)->where('products.type', '<>', 'modifier')
            ->where('products.not_for_selling', 0);
        $q->ForLocation($loja); // @phpstan-ignore method.notFound (escopo do Product)

        if ($variacoes !== []) {
            $q->whereHas('variations', fn (Builder $v) => $v->whereIn('variations.id', $variacoes));
        } elseif (($codigo = trim((string) ($filtro['codigo'] ?? ''))) !== '') {
            $q->where(fn (Builder $w) => $w->where('products.sku', $codigo)
                ->orWhereHas('variations', fn (Builder $v) => $v->where('variations.sub_sku', $codigo)->orWhere('variations.ean', $codigo)));
        } else {
            foreach (preg_split('/[\s\p{Z}]+/u', trim((string) ($filtro['q'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $palavra) {
                $parte = '%'.addcslashes($palavra, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('products.name', 'like', $parte)->orWhere('products.sku', 'like', $parte)
                    ->orWhereHas('variations', fn (Builder $v) => $v->where('variations.sub_sku', 'like', $parte)->orWhere('variations.ean', 'like', $parte)
                        ->orWhere(fn (Builder $n) => $n->where('variations.name', '<>', 'DUMMY')->where('variations.name', 'like', $parte))));
            }
            if (! empty($filtro['categoria'])) {
                $q->where(fn (Builder $w) => $w->where('products.category_id', (int) $filtro['categoria'])->orWhere('products.sub_category_id', (int) $filtro['categoria']));
            }
            if (! empty($filtro['marca'])) {
                $q->where('products.brand_id', (int) $filtro['marca']);
            }
        }

        $quantos = $variacoes === [] ? self::POR_PAGINA : 200;
        $ids = $q->orderBy('products.name')->orderBy('products.id')->skip(($pagina - 1) * $quantos)->take($quantos + 1)->pluck('products.id');
        $temMais = $ids->count() > $quantos;
        $ids = $ids->take($quantos);

        $linhas = Product::query()->join('variations as v', 'v.product_id', '=', 'products.id')->whereNull('v.deleted_at')
            ->leftJoin('variation_location_details as s', fn ($j) => $j->on('s.variation_id', '=', 'v.id')->where('s.location_id', '=', $loja))
            ->leftJoin('variation_group_prices as g', fn ($j) => $j->on('g.variation_id', '=', 'v.id')->where('g.price_group_id', '=', (int) $tabela))
            ->where('products.business_id', $biz)->whereIn('products.id', $ids)->orderBy('v.id')
            ->get(['products.id as product_id', 'products.name', 'products.image', 'products.enable_stock', 'products.sku', 'v.id as variation_id', 'v.name as variacao', 'v.sub_sku', 'v.ean',
                'v.sell_price_inc_tax as selling_price', 's.qty_available',
                DB::raw("CASE WHEN g.price_type = 'fixed' THEN g.price_inc_tax ELSE NULLIF(g.price_inc_tax * v.sell_price_inc_tax / 100, 0) END as variation_group_price")]);
        // Grupo de cliente com percentual: muda o preço de loja, e a peça que tem preço na tabela fica com o da tabela (regra de `SellPosController::getSellLineRow`).
        $pct = $this->percentualDoGrupo($biz, $cliente);
        if ($pct !== 0.0) {
            foreach ($linhas as $l) {
                $l->setAttribute('selling_price', round((float) $l->getAttribute('selling_price') * (100 + $pct) / 100, 2));
            }
        }
        $this->promocao->naBusca($biz, $linhas, $loja, $tabela, $cliente);

        $porProduto = [];
        foreach ($linhas as $l) {
            $id = (int) $l->getAttribute('product_id');
            $variacao = (int) $l->getAttribute('variation_id');
            $porProduto[$id] ??= ['id' => $id, 'nome' => (string) $l->getAttribute('name'), 'sku' => (string) $l->getAttribute('sku'),
                'foto' => empty($l->getAttribute('image')) ? null : (string) $l->getAttribute('image_url'), 'controla_estoque' => (bool) $l->getAttribute('enable_stock'), 'pecas' => []];
            $nome = (string) $l->getAttribute('variacao');
            $cheio = $l->getAttribute('preco_sem_promocao');
            [$tamanho, $cor] = $nome === 'DUMMY' ? [null, null] : TamanhoECor::separar($nome);
            $porProduto[$id]['pecas'][$variacao] = [
                'id' => $variacao, 'nome' => $nome === 'DUMMY' ? '' : $nome, 'tamanho' => $tamanho, 'cor' => $cor, 'sku' => (string) $l->getAttribute('sub_sku'), 'ean' => (string) $l->getAttribute('ean'),
                'preco' => round((float) ($l->getAttribute('variation_group_price') ?? $l->getAttribute('selling_price')), 4),
                'cheio' => $cheio === null ? null : round((float) $cheio, 4),
                'saldo' => (float) $l->getAttribute('qty_available'),
            ];
        }

        return ['tem_mais' => $temMais, 'produtos' => array_values(array_filter(array_map(
            fn ($id) => isset($porProduto[$id]) ? ['pecas' => array_values($porProduto[$id]['pecas'])] + $porProduto[$id] : null, $ids->all())))];
    }

    /** Negativo desconta, positivo acrescenta. */
    private function percentualDoGrupo(int $biz, int $cliente): float
    {
        return $cliente <= 0 ? 0.0 : (float) DB::table('contacts as c')
            ->join('customer_groups as g', fn ($j) => $j->on('g.id', '=', 'c.customer_group_id')->on('g.business_id', '=', 'c.business_id'))
            ->where('c.business_id', $biz)->where('c.id', $cliente)->where('g.price_calculation_type', 'percentage')->value('g.amount');
    }

    /**
     * O caixa aberto da pessoa: os mesmos números da tela de fechamento.
     *
     * @return array<string, mixed>|null
     */
    public function turno(int $biz, User $quem, ?string $configuracaoDoPdv): ?array
    {
        $caixa = $this->caixa->caixa($biz, $quem, null);
        if ($caixa === null) {
            return null;
        }
        $r = $this->caixa->resumo($caixa);
        $contagem = $this->caixa->contagem($caixa, $r, $configuracaoDoPdv);

        return [
            'id' => $r['id'], 'user_id' => (int) $caixa->user_id, 'aberto_em' => $r['aberto_em'], 'loja' => $r['loja'],
            'formas' => array_values(array_filter($r['formas'], fn (array $f) => $f['vendas'] != 0)),
            'troco_inicial' => $r['totais']['troco_inicial'], 'vendas' => $r['soma_das_formas']['vendas'], 'movimentos' => $r['totais']['movimentos'],
            'despesas' => $r['totais']['dinheiro_despesas'], 'devolucoes' => $r['totais']['dinheiro_devolucoes'],
            'esperado' => $r['conferencia']['esperado'], 'cartoes' => $r['conferencia']['cartoes'], 'cheques' => $r['conferencia']['cheques'],
            // Empresa que confere forma por forma fecha na tela completa, que tem os campos.
            'confere_por_forma' => $contagem['formas'] !== [],
        ];
    }

    /**
     * Últimas vendas das lojas da pessoa, pelo número ou pelo cliente. Quem só vê as próprias vendas recebe só as próprias.
     *
     * @param  list<int>  $lojas
     * @return list<array<string, mixed>>
     */
    public function recentes(int $biz, User $quem, array $lojas, string $busca): array
    {
        $q = DB::table('transactions as t')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('t.business_id', $biz)->where('t.type', 'sell')->where('t.status', 'final')->whereIn('t.location_id', $lojas);
        if (Transaction::soVeAsPropriasVendas($quem) || ! $quem->canAny(['sell.view', 'direct_sell.view'])) {
            $equipe = Alcance::equipe((int) $quem->id);
            $q->where(fn ($w) => $w->whereIn('t.created_by', $equipe)->orWhereIn('t.commission_agent', $equipe));
        }
        if ($busca !== '') {
            $parte = '%'.addcslashes($busca, '%_\\').'%';
            $q->where(fn ($w) => $w->where('t.invoice_no', 'like', $parte)->orWhere('c.name', 'like', $parte)->orWhere('c.supplier_business_name', 'like', $parte));
        }

        return $q->orderByDesc('t.id')->limit(30)
            ->get(['t.id', 't.invoice_no', 't.transaction_date', 't.final_total', 'c.name', 'c.supplier_business_name'])
            ->map(fn ($v) => ['id' => (int) $v->id, 'numero' => (string) $v->invoice_no, 'data' => (string) $v->transaction_date,
                'total' => round((float) $v->final_total, 2), 'cliente' => (string) ($v->supplier_business_name ?: $v->name)])->all();
    }

    /** A venda que acabou de sair desta tela, para a conclusão. @return array{id: int, numero: string, total: float, orcamento: bool, link: string}|null */
    public function vendaSalva(int $biz, int $id): ?array
    {
        $v = $id > 0 ? DB::table('transactions')->where('business_id', $biz)->where('id', $id)->where('type', 'sell')->first(['id', 'invoice_no', 'final_total', 'status']) : null;

        return $v === null ? null : ['id' => (int) $v->id, 'numero' => (string) $v->invoice_no, 'total' => round((float) $v->final_total, 2), 'orcamento' => $v->status !== 'final',
            'link' => (string) app(\App\Utils\TransactionUtil::class)->getInvoiceUrl($id, $biz)];
    }

    /** @return list<array<string, mixed>> as vendas guardadas da loja, a mais nova primeiro */
    public function suspensas(int $biz, int $loja): array
    {
        return $this->guardadas($biz)->where('v.location_id', $loja)->leftJoin('contacts as c', 'c.id', '=', 'v.contact_id')->leftJoin('users as u', 'u.id', '=', 'v.created_by')
            ->orderByDesc('v.id')->limit(100)->get(['v.id', 'v.nome', 'v.total', 'v.pecas', 'v.created_at', 'c.name as cliente', 'c.type', 'c.is_default', 'u.first_name'])
            ->map(fn ($v) => ['id' => (int) $v->id, 'nome' => (string) ($v->nome ?: ((int) $v->is_default === 1 ? '' : $v->cliente)), 'total' => round((float) $v->total, 2), 'pecas' => (int) $v->pecas,
                'quando' => (string) $v->created_at, 'quem' => (string) $v->first_name])->all();
    }

    /**
     * O cliente da venda: crédito e tabela de preço dele. Quem só vê os próprios clientes só alcança os próprios.
     *
     * @return array<string, mixed>|null
     */
    public function cliente(int $biz, User $quem, int $id): ?array
    {
        $c = Contact::query()->where('contacts.business_id', $biz)->where('contacts.id', $id)->onlyCustomers()
            ->first(['contacts.id', 'contacts.name', 'contacts.supplier_business_name', 'contacts.mobile', 'contacts.balance', 'contacts.is_default', 'contacts.customer_group_id', 'contacts.selling_price_group_id', 'contacts.mensagem_venda']);
        if ($c === null) {
            return null;
        }
        $tabelas = DB::table('selling_price_groups')->where('business_id', $biz)->whereNull('deleted_at');
        $propria = (clone $tabelas)->where('id', (int) $c->getAttribute('selling_price_group_id'))->value('id');
        $doGrupo = DB::table('customer_groups')->where('business_id', $biz)->where('id', (int) $c->getAttribute('customer_group_id'))->value('selling_price_group_id');

        return ['id' => (int) $c->id, 'nome' => (string) ($c->supplier_business_name ?: $c->name), 'telefone' => (string) $c->mobile, 'consumidor' => (bool) $c->is_default,
            'credito' => ConfereLeitura::le($quem, 'devido') ? max(0.0, round((float) $c->balance, 2)) : 0.0,
            'tabela' => ((int) ($propria ?? $doGrupo)) ?: null, 'aviso' => (string) $c->getAttribute('mensagem_venda')];
    }

    /** @param array{location_id: int, contact_id?: ?int, nome?: ?string, total: float, pecas: int, carrinho: array<string, mixed>} $d */
    public function suspender(int $biz, int $quem, array $d): int
    {
        $cliente = (int) ($d['contact_id'] ?? 0);
        if ($cliente > 0 && DB::table('contacts')->where('business_id', $biz)->where('id', $cliente)->doesntExist()) {
            throw new LojaException('Este cliente não está mais no cadastro. Escolha outro antes de suspender.');
        }

        return (int) DB::table('loja_vendas_suspensas')->insertGetId([
            'business_id' => $biz, 'location_id' => $d['location_id'], 'contact_id' => $cliente ?: null, 'nome' => trim((string) ($d['nome'] ?? '')) ?: null,
            'carrinho' => json_encode($d['carrinho'], JSON_THROW_ON_ERROR), 'total' => $d['total'], 'pecas' => $d['pecas'], 'created_by' => $quem,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Tira a venda da lista e devolve o carrinho. Dois caixas ao mesmo tempo: só um leva.
     *
     * @param  list<int>  $lojas
     * @return array<string, mixed>
     */
    public function retomar(int $biz, int $quem, array $lojas, int $id): array
    {
        $v = $this->guardadas($biz)->where('v.id', $id)->whereIn('v.location_id', $lojas)->first(['v.carrinho', 'v.location_id', 'v.contact_id']);
        $levou = $v === null ? 0 : DB::table('loja_vendas_suspensas')->where('business_id', $biz)->where('id', $id)->whereNull('retomada_em')
            ->update(['retomada_em' => now(), 'retomada_por' => $quem, 'updated_at' => now()]);
        if ($levou === 0) {
            throw new LojaException('Esta venda já foi retomada em outro caixa.');
        }

        return ['location_id' => (int) $v->location_id, 'contact_id' => $v->contact_id === null ? null : (int) $v->contact_id,
            'carrinho' => json_decode((string) $v->carrinho, true)];
    }

    private function guardadas(int $biz): \Illuminate\Database\Query\Builder
    {
        return DB::table('loja_vendas_suspensas as v')->where('v.business_id', $biz)->whereNull('v.retomada_em');
    }
}
