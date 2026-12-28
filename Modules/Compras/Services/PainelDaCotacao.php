<?php

declare(strict_types=1);

namespace Modules\Compras\Services;

use Illuminate\Support\Facades\DB;

/** O que a tela de cotações mostra (US-COM-036). Só lê; quem grava é o `CotacaoDeCompra`. Tier 0 (ADR 0093). */
final class PainelDaCotacao
{
    public function __construct(private readonly CotacaoDeCompra $cotacoes, private readonly PrecosPorFornecedor $precos) {}

    /**
     * @param  list<int>|null  $filiais
     * @return list<array<string, mixed>>
     */
    public function lista(int $businessId, ?array $filiais): array
    {
        return DB::table('compras_cotacoes as c')->join('business_locations as l', 'l.id', '=', 'c.location_id')
            ->tap(\App\Services\Acesso\LojasPermitidas::limite('c.location_id'))->where('c.business_id', $businessId)->when($filiais !== null, fn ($q) => $q->whereIn('c.location_id', $filiais))
            ->orderByDesc('c.id')->limit(100)
            ->selectRaw('c.id, c.ref_no, c.status, c.created_at, l.name as local,
                (SELECT COUNT(*) FROM compras_cotacao_itens i WHERE i.cotacao_id = c.id) as itens,
                (SELECT COUNT(*) FROM compras_cotacao_fornecedores f WHERE f.cotacao_id = c.id) as fornecedores,
                (SELECT COUNT(DISTINCT r.contact_id) FROM compras_cotacao_respostas r WHERE r.cotacao_id = c.id) as responderam')
            ->get()->map(fn ($c) => [
                'id' => (int) $c->id, 'ref' => (string) $c->ref_no, 'status' => (string) $c->status, 'data' => substr((string) $c->created_at, 0, 10),
                'local' => (string) $c->local, 'itens' => (int) $c->itens, 'fornecedores' => (int) $c->fornecedores, 'responderam' => (int) $c->responderam,
            ])->all();
    }

    /** @return array<string, mixed>|null */
    public function detalhe(int $businessId, int $id): ?array
    {
        $c = DB::table('compras_cotacoes as c')->join('business_locations as l', 'l.id', '=', 'c.location_id')
            ->where('c.business_id', $businessId)->where('c.id', $id)->first(['c.*', 'l.name as local']);
        if ($c === null) {
            return null;
        }
        $itens = DB::table('compras_cotacao_itens as i')->join('variations as v', 'v.id', '=', 'i.variation_id')->join('products as p', 'p.id', '=', 'i.product_id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')->where('i.cotacao_id', $id)
            ->selectRaw("i.id, i.vencedor_contact_id, IF(p.type = 'variable', CONCAT(p.name, ' ', v.name), p.name) as produto, u.short_name as unidade")->get()->keyBy('id');
        $comparados = $this->cotacoes->comparar($businessId, $id);
        $pagos = $this->precos->dosProdutos($businessId, array_column($comparados, 'variation_id'));

        return [
            'id' => (int) $c->id, 'ref' => (string) $c->ref_no, 'status' => (string) $c->status, 'data' => substr((string) $c->created_at, 0, 10),
            'local' => (string) $c->local, 'location_id' => (int) $c->location_id,
            'itens' => array_map(fn (array $i) => [
                'id' => $i['item_id'], 'variation_id' => $i['variation_id'], 'produto' => (string) $itens[$i['item_id']]->produto,
                'unidade' => (string) $itens[$i['item_id']]->unidade, 'quantidade' => (float) $i['quantidade'],
                'melhor' => $i['melhor_contact_id'], 'vencedor' => $itens[$i['item_id']]->vencedor_contact_id,
                'respostas' => array_map(fn (array $r) => ['fornecedor_id' => $r['contact_id'], 'preco' => (float) $r['preco_unitario'], 'prazo' => $r['prazo_dias']], $i['respostas']),
                'ja_pago' => array_slice($pagos[$i['variation_id']] ?? [], 0, 3),
            ], $comparados),
            'fornecedores' => DB::table('compras_cotacao_fornecedores as f')->join('contacts as k', 'k.id', '=', 'f.contact_id')->where('f.cotacao_id', $id)->orderBy('f.id')
                ->selectRaw("k.id, COALESCE(NULLIF(k.supplier_business_name, ''), k.name) as nome, f.frete")->get()
                ->map(fn ($f) => ['id' => (int) $f->id, 'nome' => (string) $f->nome, 'frete' => $f->frete === null ? null : (float) $f->frete])->all(),
            'pedidos' => DB::table('transactions')->where('business_id', $businessId)->where('type', 'purchase_order')
                ->where('additional_notes', 'Gerado da cotação '.$c->ref_no)->orderBy('id')->get(['id', 'ref_no'])
                ->map(fn ($p) => ['id' => (int) $p->id, 'ref' => (string) $p->ref_no])->all(),
        ];
    }
}
