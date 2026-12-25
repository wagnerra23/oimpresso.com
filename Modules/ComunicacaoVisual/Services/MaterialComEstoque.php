<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Events\ProductsCreatedOrModified;
use App\Product;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Material;

/**
 * O material sai do estoque pelo produto ligado a ele (US-COMVIS-083 · UC-CVMAT-07), e o produto do catálogo pronto nasce
 * sem controle de estoque. Aqui a tela Materiais mostra quem está sem controle e liga, sem passar pelo cadastro de produtos.
 *
 * Ligar é a mesma coluna do cadastro (`products.enable_stock`); o saldo entra depois, pela janela de estoque inicial.
 * Tier 0 (ADR 0093): `business_id` explícito; material ou produto de outra empresa não existe aqui.
 */
final class MaterialComEstoque
{
    /** @return list<string> materiais ativos por m² sem produto, ou com produto que não controla estoque */
    public function faltam(int $businessId): array
    {
        return DB::table('comvis_materiais as m')->leftJoin('products as p', fn ($j) => $j->on('p.id', '=', 'm.product_id')->on('p.business_id', '=', 'm.business_id'))
            ->where('m.business_id', $businessId)->where('m.ativo', true)->whereNull('m.deleted_at')->where(fn ($q) => $q->whereNull('m.unidade')->orWhere('m.unidade', 'm2'))
            ->where(fn ($q) => $q->whereNull('p.id')->orWhere('p.enable_stock', 0))->orderBy('m.nome')->pluck('m.nome')->map(fn ($n) => (string) $n)->all();
    }

    /**
     * @param  list<int>  $produtos
     * @return array<int, float|null> saldo por produto, somando os locais; null = não controla estoque
     */
    public function saldos(int $businessId, array $produtos): array
    {
        return $produtos === [] ? [] : DB::table('products as p')->leftJoin('variation_location_details as v', 'v.product_id', '=', 'p.id')->where('p.business_id', $businessId)->whereIn('p.id', $produtos)
            ->groupBy('p.id', 'p.enable_stock')->get(['p.id', 'p.enable_stock', DB::raw('SUM(v.qty_available) as saldo')])->mapWithKeys(fn ($p) => [(int) $p->id => $p->enable_stock ? round((float) $p->saldo, 3) : null])->all();
    }

    /** Liga o controle do produto do material. Produto sem local ganha os da empresa: sem local, o estoque inicial não teria onde entrar. */
    public function ligar(int $businessId, int $materialId): int
    {
        $material = Material::query()->where('comvis_materiais.business_id', $businessId)->whereKey($materialId)->firstOrFail();
        if ($material->product_id === null) {
            throw new \DomainException('Ligue o material a um produto da venda antes: é no produto que o estoque fica.');
        }
        $produto = Product::query()->where('products.business_id', $businessId)->whereKey($material->product_id)->first() ?? throw (new ModelNotFoundException)->setModel(Product::class, [$material->product_id]);

        return DB::transaction(function () use ($businessId, $produto) {
            $produto->forceFill(['enable_stock' => 1])->save();
            if (DB::table('product_locations')->where('product_id', $produto->id)->doesntExist()) {
                $produto->product_locations()->sync(DB::table('business_locations')->where('business_id', $businessId)->whereNull('deleted_at')->pluck('id')->all());
            }
            event(new ProductsCreatedOrModified($produto, 'updated'));

            return (int) $produto->id;
        });
    }
}
