<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/**
 * Loja de roupa fictícia (empresa 98, vizinha 99) para os casos UC-VLOJ-40 a 79.
 *
 * Só monta o estado de partida (peça com grade, saldo com lastro de compra, promoção cadastrada) e faz os pedidos
 * que a tela da venda faz. O que está sob teste passa sempre pela rota.
 */
final class CaixaDaLoja
{
    /** Permissões da vendedora: vende, recebe e troca; não cadastra nem muda preço. */
    public const VENDEDORA = ['sell.create', 'sell.view', 'direct_sell.view', 'sell.payments', 'access_sell_return', 'access_all_locations',
        'access_default_selling_price'];

    /** Nada sai para fora: fila, e-mail e rede são dublês (o desenho das telas no servidor é a própria aplicação). */
    public static function semRede(): void
    {
        $ssr = rtrim((string) config('inertia.ssr.url'), '/');
        Http::preventStrayRequests();
        Http::fake($ssr !== '' ? [$ssr.'/*' => Http::response('', 599)] : []);
        Queue::fake();
        Mail::fake();
        Notification::fake();
    }

    /** Entra como a pessoa, com a sessão que o login monta para uma empresa brasileira. */
    public static function entrar(object $t, User $user): void
    {
        $business = Business::findOrFail($user->business_id);
        $business->date_format = 'd/m/Y';
        $business->time_format = 24;
        $t->flushHeaders();
        $t->actingAs($user);
        session([
            'user' => ['id' => (int) $user->id, 'business_id' => (int) $user->business_id], 'business' => $business,
            'currency' => ['id' => (int) $business->currency_id, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
        ]);
    }

    /**
     * Peça com grade: preço, e o mesmo saldo de cada tamanho em cada loja, com a compra que dá lastro à venda.
     *
     * @param  list<string>  $tamanhos
     * @param  array<int, float>  $saldoPorLoja  loja => saldo de cada tamanho
     * @param  array<string, mixed>  $produto  marca, categoria…
     */
    public static function peca(int $biz, array $tamanhos, float $preco, array $saldoPorLoja, array $produto = []): EstoqueProduto
    {
        $p = EstoqueFixture::variableProduct($biz, count($tamanhos));
        DB::table('products')->where('id', $p->productId)->update($produto + ['name' => 'Peça VLOJ '.uniqid()]);
        foreach ($tamanhos as $i => $nome) {
            DB::table('variations')->where('id', $p->variations[$i]['variation_id'])
                ->update(['name' => $nome, 'default_sell_price' => $preco, 'sell_price_inc_tax' => $preco]);
        }
        foreach ($saldoPorLoja as $loja => $saldo) {
            DB::table('product_locations')->insert(['product_id' => $p->productId, 'location_id' => $loja]);
            $compra = (int) DB::table('transactions')->insertGetId([
                'business_id' => $biz, 'type' => 'purchase', 'status' => 'received', 'location_id' => $loja, 'payment_status' => 'paid',
                'transaction_date' => now()->subDays(3), 'total_before_tax' => 0, 'final_total' => 0, 'created_by' => EstoqueFixture::userId($biz),
                'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($p->variations as $i => $v) {
                EstoqueFixture::setStock($p, $i, $loja, $saldo);
                if ($saldo > 0) {
                    DB::table('purchase_lines')->insert([
                        'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $v['variation_id'], 'quantity' => $saldo,
                        'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0, 'purchase_price' => 10, 'purchase_price_inc_tax' => 10,
                        'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }

        return $p;
    }

    /**
     * Promoção ligada, valendo de ontem a amanhã, na loja dada.
     *
     * @param  array<string, mixed>  $mais
     * @param  list<int>  $variacoes
     */
    public static function promocao(int $biz, int $loja, string $tipo, float $valor, array $mais = [], array $variacoes = []): int
    {
        $id = (int) DB::table('discounts')->insertGetId($mais + [
            'name' => 'Promoção VLOJ', 'business_id' => $biz, 'location_id' => $loja, 'priority' => 1, 'discount_type' => $tipo,
            'discount_amount' => $valor, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($variacoes as $v) {
            DB::table('discount_variations')->insert(['discount_id' => $id, 'variation_id' => $v]);
        }

        return $id;
    }

    /** Tabela de preço, com o preço de cada variação nela. @param array<int, float> $precos */
    public static function tabela(int $biz, array $precos, string $tipo = 'fixed'): int
    {
        $id = (int) DB::table('selling_price_groups')->insertGetId(['name' => 'Tabela VLOJ '.uniqid(), 'business_id' => $biz, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now()]);
        foreach ($precos as $variacao => $preco) {
            DB::table('variation_group_prices')->insert(['variation_id' => $variacao, 'price_group_id' => $id, 'price_inc_tax' => $preco,
                'price_type' => $tipo, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    public static function cliente(int $biz, ?int $grupo = null): int
    {
        return (int) DB::table('contacts')->insertGetId([
            'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente Fictícia VLOJ', 'mobile' => '48900000000', 'contact_id' => 'VLOJ-'.uniqid(),
            'customer_group_id' => $grupo, 'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * A busca do caixa (ProductSearchAutocomplete.tsx › fetchProducts).
     *
     * @param  array<string, mixed>  $parametros
     * @return array<int, array<string, mixed>> variação => linha
     */
    public static function buscar(object $t, string $termo, int $loja, array $parametros = []): array
    {
        $corpo = $t->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/products/list?'.http_build_query(
            $parametros + ['term' => $termo, 'location_id' => $loja, 'search_fields' => ['name', 'sku']]))->assertOk()->getContent();
        $t->flushHeaders();

        return array_column((array) json_decode((string) $corpo, true), null, 'variation_id');
    }

    /** O preço que a tela usa: precoDaBusca.ts. @param array<string, mixed> $linha */
    public static function precoNaTela(array $linha): float
    {
        return (float) ($linha['variation_group_price'] ?? $linha['selling_price']);
    }

    /** Linha do carrinho como a tela manda (Create.tsx › handleSubmit). @return array<string, mixed> */
    public static function linha(EstoqueProduto $p, int $i, float $qtd, float $preco, float $desconto = 0, string $tipo = 'fixed'): array
    {
        return [
            'product_id' => $p->productId, 'variation_id' => $p->variations[$i]['variation_id'], 'name' => 'Peça', 'variation' => 'T'.$i, 'sku' => '',
            'quantity' => $qtd, 'unit_price' => $preco, 'discount' => $desconto, 'discount_type' => $tipo, 'unit_price_inc_tax' => $preco, 'item_tax' => 0,
            'tax_id' => null, 'line_discount_type' => $tipo, 'line_discount_amount' => $desconto, 'imei_number' => '', 'enable_stock' => 1, 'product_type' => 'single',
        ];
    }

    /**
     * Grava a venda pela rota que a tela chama. Devolve o id, ou 0 se foi recusada.
     *
     * @param  list<array<string, mixed>>  $linhas
     * @param  array<string, float>  $pagamentos
     * @param  array<string, mixed>  $mais
     */
    public static function vender(object $t, int $loja, int $cliente, array $linhas, float $total, array $pagamentos, array $mais = []): int
    {
        $antes = (int) DB::table('transactions')->max('id');
        $t->post('/pos', array_merge([
            'location_id' => $loja, 'contact_id' => $cliente, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final',
            'invoice_scheme_id' => null, 'invoice_no' => '', 'pay_term_number' => '', 'pay_term_type' => 'days', 'tax_rate_id' => null,
            'price_group' => null, 'default_price_group' => null, 'products' => $linhas, 'discount_type' => 'percentage', 'discount_amount' => 0,
            'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00',
            'payment' => array_map(fn ($forma, $valor) => ['method' => $forma, 'amount' => $valor, 'paid_on' => '', 'account_id' => null, 'note' => ''],
                array_keys($pagamentos), array_values($pagamentos)),
            'is_direct_sale' => 1, 'is_recurring' => 0, 'is_save_and_print' => 0, 'commission_agent' => null, 'sale_note' => '', 'staff_note' => '',
            'shipping_details' => '', 'shipping_address' => '', 'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '', 'final_total' => $total,
        ], $mais));

        return (int) DB::table('transactions')->where('id', '>', $antes)->where('type', 'sell')->where('location_id', $loja)->value('id');
    }

    /** Por que a venda não gravou. */
    public static function recusa(): string
    {
        return (string) data_get(session('status'), 'msg');
    }

    /** A linha gravada, com números. */
    public static function gravada(int $venda, int $variacao): ?object
    {
        return DB::table('transaction_sell_lines')->where('transaction_id', $venda)->where('variation_id', $variacao)->first();
    }

    /**
     * Desliga a chave direto no cadastro, mesmo com trabalho aberto (`definir` recusa, UC-VLOJ-545): os testes de "desligada,
     * a rota não existe" valem também para quem nunca passou pela tela.
     */
    public static function desligar(int $biz, string $regra): void
    {
        $empresa = \App\Business::query()->findOrFail($biz);
        $config = (array) $empresa->common_settings;
        unset($config[\App\Services\Loja\RegrasDaLoja::GRUPO][$regra]);
        $empresa->forceFill(['common_settings' => $config])->save();
    }
}
