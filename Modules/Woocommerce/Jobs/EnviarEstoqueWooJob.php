<?php

declare(strict_types=1);

namespace Modules\Woocommerce\Jobs;

use App\Business;
use App\Product;
use App\Services\Loja\SaldoDoCanal;
use App\Utils\ModuleUtil;
use App\VariationLocationDetails;
use Automattic\WooCommerce\Client;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Modules\Woocommerce\Utils\WoocommerceUtil;

/**
 * Manda para a loja WooCommerce o estoque atual de UM produto simples (US-WOO-007).
 *
 * Só LÊ o estoque do ERP (`variation_location_details.qty_available` no local configurado na Woo)
 * e envia `stock_quantity`. Não grava estoque no ERP. Mesmas regras do sync manual
 * (`WoocommerceUtil::syncProducts`): produto simples com controle de estoque, já ligado à Woo
 * (`woocommerce_product_id`), sem `woocommerce_disable_sync`, local da Woo configurado, e
 * `manage_stock_for_update` diferente de "false".
 *
 * Único por empresa+produto e com atraso no envio: uma rajada de baixas (venda com 10 linhas)
 * vira um envio só, já com o estoque final.
 */
class EnviarEstoqueWooJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $uniqueFor = 600;

    public function __construct(public int $businessId, public int $productId)
    {
    }

    public function uniqueId(): string
    {
        return $this->businessId.':'.$this->productId;
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * Estoque que vai para a Woo, ou null quando este produto não deve ser enviado.
     * Público para o teste conferir o valor por um segundo caminho.
     */
    public static function quantidadeParaWoo(int $businessId, int $productId): ?string
    {
        // Empresa sem o pacote WooCommerce não envia, mesmo com configuração antiga gravada.
        if (! app(ModuleUtil::class)->hasThePermissionInSubscription($businessId, 'woocommerce_module', 'superadmin_package')) {
            return null;
        }
        $config = app(WoocommerceUtil::class)->get_api_settings($businessId);
        if (empty($config) || empty($config->location_id) || (($config->manage_stock_for_update ?? null) === 'false')) {
            return null;
        }

        $produto = Product::query()
            ->where('business_id', $businessId)
            ->where('id', $productId)
            ->where('type', 'single')
            ->where('enable_stock', 1)
            ->where('woocommerce_disable_sync', 0)
            ->whereNotNull('woocommerce_product_id')
            ->first();
        if ($produto === null) {
            return null;
        }

        $qtd = VariationLocationDetails::query()
            ->where('product_id', $produto->id)
            ->where('location_id', (int) $config->location_id)
            ->first(['variation_id', 'qty_available']);
        // UC-VLOJ-435: peças guardadas e reservas (chave `estoque_de_seguranca`); desligada, o saldo cheio.
        // UC-VLOJ-547: sem linha de saldo no local do canal, as outras lojas ainda podem ter a peça.
        $variacao = (int) ($qtd->variation_id ?? DB::table('variations')->where('product_id', $produto->id)->whereNull('deleted_at')->value('id'));
        $qtd = app(SaldoDoCanal::class)->paraEnviar($businessId, 'woocommerce', (int) $config->location_id, $variacao, (float) ($qtd->qty_available ?? 0));

        return self::formatar($businessId, $qtd);
    }

    /**
     * Produto com tamanho e cor (UC-VLOJ-436): cada variação já ligada à Woo e quanto vai para ela. Só com a chave
     * `estoque_de_seguranca`; sem ela a variação segue indo pelo botão de sincronizar, como antes.
     *
     * @return array<int, string> id da variação na Woo => quantidade
     */
    public static function variacoesParaWoo(int $businessId, int $productId): array
    {
        $canal = app(SaldoDoCanal::class);
        if (! $canal->ligada($businessId) || ! app(ModuleUtil::class)->hasThePermissionInSubscription($businessId, 'woocommerce_module', 'superadmin_package')) {
            return [];
        }
        $config = app(WoocommerceUtil::class)->get_api_settings($businessId);
        if (empty($config) || empty($config->location_id) || (($config->manage_stock_for_update ?? null) === 'false')) {
            return [];
        }
        $local = (int) $config->location_id;

        return DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variation_location_details as d', fn ($j) => $j->on('d.variation_id', '=', 'v.id')->where('d.location_id', $local))
            ->where('p.business_id', $businessId)->where('p.id', $productId)->where('p.type', 'variable')->where('p.enable_stock', 1)->where('p.woocommerce_disable_sync', 0)
            ->whereNotNull('p.woocommerce_product_id')->whereNotNull('v.woocommerce_variation_id')->whereNull('v.deleted_at')->orderBy('v.id')
            ->get(['v.id', 'v.woocommerce_variation_id', 'd.qty_available'])
            ->mapWithKeys(fn (object $v) => [(int) $v->woocommerce_variation_id => self::formatar($businessId,
                $canal->paraEnviar($businessId, 'woocommerce', $local, (int) $v->id, (float) $v->qty_available))])->all();
    }

    private static function formatar(int $businessId, float $qtd): string
    {
        $casas = (int) (Business::query()->where('id', $businessId)->value('quantity_precision') ?: 2);

        return number_format($qtd, $casas, '.', '');
    }

    public function handle(WoocommerceUtil $util): void
    {
        $qtd = self::quantidadeParaWoo($this->businessId, $this->productId);
        $variacoes = $qtd === null ? self::variacoesParaWoo($this->businessId, $this->productId) : [];
        if ($qtd === null && $variacoes === []) {
            return;
        }

        $wooId = (int) Product::query()->where('business_id', $this->businessId)->where('id', $this->productId)->value('woocommerce_product_id');

        // `WoocommerceUtil::woo_client()` declara `@return obj` (classe que não existe); o objeto
        // real é o Client da Automattic, e é ele que o PHPStan precisa ver aqui.
        /** @var Client $cliente */
        $cliente = $util->woo_client($this->businessId);
        // A Woo aceita até 100 variações por lote.
        foreach (array_chunk($variacoes, 100, true) as $lote) {
            $cliente->post('products/'.$wooId.'/variations/batch', ['update' => array_map(
                fn (int $id, string $q) => ['id' => $id, 'manage_stock' => true, 'stock_quantity' => $q], array_keys($lote), $lote)]);
        }
        if ($qtd === null) {
            return;
        }
        $cliente->put('products/'.$wooId, [
            'manage_stock' => true,
            'stock_quantity' => $qtd,
        ]);
    }
}
