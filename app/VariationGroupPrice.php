<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class VariationGroupPrice extends Model
{
    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = ['id'];

    /** Preço de tabela entra na auditoria do produto, com antes e depois. */
    protected static function booted(): void
    {
        static::saved(function (self $preco): void {
            if ($preco->wasRecentlyCreated || $preco->wasChanged(['price_inc_tax', 'price_type'])) {
                $preco->naTrilha($preco->wasRecentlyCreated ? null : $preco->getPrevious(), $preco->getAttributes());
            }
        });
        static::deleted(fn (self $preco) => $preco->naTrilha($preco->getOriginal(), null));
    }

    /**
     * @param  array<string, mixed>|null  $antes
     * @param  array<string, mixed>|null  $depois
     */
    private function naTrilha(?array $antes, ?array $depois): void
    {
        $variacao = Variation::query()->withTrashed()->find($this->variation_id);
        // SUPERADMIN: a empresa vem do próprio produto; aqui não há empresa na sessão quando quem grava é uma rotina.
        $produto = $variacao === null ? null : Product::withoutGlobalScopes()->find($variacao->product_id);
        if ($produto === null) {
            return;
        }
        $tabela = SellingPriceGroup::query()->withTrashed()->find($this->price_group_id);
        $campo = 'preço em '.($tabela->name ?? 'tabela '.$this->price_group_id).($produto->type === 'variable' ? ' ('.$variacao->sub_sku.')' : '');
        // Coluna que não mudou não vem no "antes": vale a de agora.
        $texto = fn (?array $p): ?string => $p === null ? null
            : rtrim(rtrim(number_format((float) ($p['price_inc_tax'] ?? $this->price_inc_tax), 4, '.', ''), '0'), '.')
                .(($p['price_type'] ?? $this->price_type) === 'percentage' ? '%' : '');

        app(\App\Services\Acesso\RegistroDeAcesso::class)->mudou($produto, 'preco_de_tabela_alterado',
            [$campo => $texto($antes)], [$campo => $texto($depois)], (int) $produto->business_id);
    }

    /**
     * Accessor that Calculates the price of price group of a product based on price_type of it.
     */
    public function getCalculatedPriceAttribute()
    {
        if(isset($this->price_type) && $this->price_type == 'percentage'){
            //calculate the price
            $variation = Variation::find($this->variation_id);
            $utils = new \App\Utils\Util();
            $price = $utils->calc_percentage($variation->sell_price_inc_tax, $this->price_inc_tax);
        } else {
            $price = $this->price_inc_tax;
        }

        return $price;
    }
}
