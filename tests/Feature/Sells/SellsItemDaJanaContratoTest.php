<?php

declare(strict_types=1);
// Cobre UC-JUNICA-34, UC-JUNICA-35, UC-JUNICA-36 (resources/js/Pages/Jana/TelaUnica.casos.md).

use App\Services\Jana\ItemDaVendaAoLado;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * A quantidade de um item da venda, preenchida pela Jana (UC-JUNICA-34/35/36, RUNBOOK-tela-unica §8).
 *
 * A Jana só propõe a quantidade. O total novo é do núcleo (`calculateInvoiceTotal` + a conta por diferença
 * do Salvar da edição) e vai no rascunho como o campo `total`, calculado. Nada é gravado: a venda, as linhas
 * e o estoque ficam iguais até a pessoa salvar na edição da venda.
 *
 * Conta feita à mão (regra mestre de valor): 1 linha, 2 × 50 = 100. Com 3, 3 × 50 = 150. Com desconto de
 * 10 na venda: 100 → 90 antes e 150 − 10 = 140 depois. Desconto da Jana: 10% de 100 = 10 → 90; 15 fixo → 85;
 * 3 itens com 10% → 150 − 15 = 135; venda com 10 fixo passando a 20% → 90 antes e 100 − 20 = 80 depois.
 * Preço da Jana: 50 → 60 = 2 × 60 = 120. Item com 10% de desconto e imposto de 10% (2 × 49,50 = 99): preço 60
 * → 60 × 0,9 = 54, + 5,40 de imposto = 59,40 por unidade → 2 × 59,40 = 118,80.
 *
 * ⛔ Tenant fictício 98 (ADR 0358) contra o 2º business semeado. Nunca biz=4. Nada envia mensagem.
 * ⚠️ SKIP sem o schema UltimatePOS: leia assertions, não "0 failed" (LC-13).
 */
uses(DatabaseTransactions::class, \Tests\Support\WithSeededTenant::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('transaction_payments') || ! Schema::hasTable('jana_rascunhos')) {
        $this->markTestSkipped('Schema UltimatePOS/Jana ausente — roda na lane MySQL / CT 100.');
    }
    $this->bizId = EstoqueFixture::businessId(); // 98
    $this->biz = \App\Business::findOrFail($this->bizId);
    $this->user = $this->usuarioComPermissoes(['direct_sell.view', 'direct_sell.update', 'access_all_locations'], $this->biz);
    Mail::fake();
    Notification::fake();
    $this->venda = sjvVenda($this->bizId);
});

/** Venda direta final: 1 linha, 2 × 50 = 100, sem nota nem pagamento. */
function sjvVenda(int $bizId, float $desconto = 0): array
{
    $loc = EstoqueFixture::locationId($bizId);
    $p = EstoqueFixture::singleProduct($bizId);
    EstoqueFixture::setStock($p, 0, $loc, 8);
    $uid = (int) DB::table('users')->where('business_id', $bizId)->orderBy('id')->value('id');
    $contato = (int) DB::table('contacts')->where('business_id', $bizId)->orderBy('id')->value('id');
    $id = (int) DB::table('transactions')->insertGetId([
        'business_id' => $bizId, 'location_id' => $loc, 'contact_id' => $contato, 'type' => 'sell', 'status' => 'final',
        'is_direct_sale' => 1, 'payment_status' => 'due', 'transaction_date' => now()->subDay()->startOfMinute(),
        'invoice_no' => 'JV'.random_int(100000, 999999), 'discount_type' => 'fixed', 'discount_amount' => $desconto,
        'shipping_charges' => 0, 'total_before_tax' => 100, 'final_total' => 100 - $desconto,
        'created_by' => $uid, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $linha = (int) DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $id, 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'],
        'quantity' => 2, 'quantity_returned' => 0, 'unit_price_before_discount' => 50, 'unit_price' => 50,
        'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'unit_price_inc_tax' => 50, 'item_tax' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return ['id' => $id, 'numero' => (string) DB::table('transactions')->where('id', $id)->value('invoice_no'), 'linha' => $linha, 'produto' => $p, 'loc' => $loc];
}

/**
 * O que a ferramenta da Jana faz com o módulo: acha a venda pelo número e pede a proposta. A ligação na
 * ferramenta (tag) entra com a tela que salva o rascunho; até lá o serviço é chamado direto.
 *
 * @param  array<string, string>  $pedido
 */
function sjvPreencher(int $biz, User $user, string $ref, array $pedido): array
{
    $modulo = app(ItemDaVendaAoLado::class);
    $id = $modulo->achar($biz, $ref);
    if ($id === null) {
        return ['ok' => false, 'erro' => 'não achei'];
    }
    $r = $modulo->propor($user, $biz, $id, $pedido);

    return $r['ok'] ? $r + ['id' => $id, 'mudancas' => array_map(fn (array $c) => "{$c['rotulo']}: {$c['de_rotulo']} → {$c['para_rotulo']}", $r['campos'])] : $r;
}

function sjvEstado(array $v): array
{
    return [
        'final_total' => number_format((float) DB::table('transactions')->where('id', $v['id'])->value('final_total'), 2, '.', ''),
        'quantidade' => number_format((float) DB::table('transaction_sell_lines')->where('id', $v['linha'])->value('quantity'), 4, '.', ''),
        'estoque' => EstoqueFixture::currentStock($v['produto'], 0, $v['loc']),
    ];
}

it('UC-JUNICA-34/36 [T0] · a Jana preenche a quantidade, o total novo vem do núcleo e nada é gravado', function () {
    $antes = sjvEstado($this->venda);

    // Pelo número sem as letras, como a pessoa fala.
    $r = sjvPreencher($this->bizId, $this->user, $this->venda['numero'], ['item_1_quantidade' => '3']);

    expect($r['ok'])->toBeTrue()
        ->and($r['id'])->toBe($this->venda['id'])
        ->and($r['mudancas'])->toHaveCount(2)
        ->and($r['mudancas'][0])->toEndWith('quantidade: 2 → 3')
        ->and($r['mudancas'][1])->toBe('Total da venda: R$ 100,00 → R$ 150,00')
        ->and(array_filter(array_column($r['campos'], 'sem_volta')))->toHaveCount(1)
        ->and(sjvEstado($this->venda))->toBe($antes);

    $campos = $r['campos'];
    expect($campos[0])->toMatchArray(['campo' => 'item_1_quantidade', 'linha' => $this->venda['linha'], 'de' => '2', 'para' => '3'])
        ->and($campos[1])->toMatchArray(['campo' => 'total', 'calculado' => true, 'de' => '100.00', 'para' => '150.00']);
    Mail::assertNothingSent();
    Notification::assertNothingSent();
});

it('UC-JUNICA-36 [T0] · com desconto na venda, o total novo desconta como o Salvar', function () {
    $v = sjvVenda($this->bizId, 10);

    $r = sjvPreencher($this->bizId, $this->user, $v['numero'], ['item_1_quantidade' => '3']);

    expect($r['ok'])->toBeTrue()
        ->and($r['mudancas'][1])->toBe('Total da venda: R$ 90,00 → R$ 140,00');
});

it('UC-JUNICA-35 [T0] · venda com pagamento, item que não existe, quantidade quebrada, sem permissão ou de outra empresa: nada é proposto', function () {
    $v = $this->venda;

    $inexistente = sjvPreencher($this->bizId, $this->user, $v['numero'], ['item_2_quantidade' => '3']);
    $quebrada = sjvPreencher($this->bizId, $this->user, $v['numero'], ['item_1_quantidade' => '-1']);
    $zero = sjvPreencher($this->bizId, $this->user, $v['numero'], ['item_1_quantidade' => '0']);
    $semCampo = sjvPreencher($this->bizId, $this->user, $v['numero'], ['observacao' => 'urgente']);
    $semDesconto = sjvPreencher($this->bizId, $this->user, $v['numero'], ['desconto' => '10%']);

    $soVer = $this->usuarioComPermissoes(['direct_sell.view', 'access_all_locations'], $this->biz);
    $semPermissao = sjvPreencher($this->bizId, $soVer, $v['numero'], ['item_1_quantidade' => '3']);

    $outra = $this->seededSupportClientTenant();
    $daOutra = $this->usuarioComPermissoes(['direct_sell.view', 'direct_sell.update', 'access_all_locations'], $outra);
    $outraEmpresa = sjvPreencher((int) $outra->id, $daOutra, $v['numero'], ['item_1_quantidade' => '3']);

    DB::table('transaction_payments')->insert([
        'transaction_id' => $v['id'], 'business_id' => $this->bizId, 'amount' => 100, 'method' => 'cash', 'is_return' => 0,
        'paid_on' => now(), 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $paga = sjvPreencher($this->bizId, $this->user->fresh(), $v['numero'], ['item_1_quantidade' => '3']);

    expect($inexistente['ok'])->toBeFalse()
        ->and($inexistente['erro'])->toContain('não tem o item 2: ela tem 1')
        ->and($quebrada['ok'])->toBeFalse()
        ->and($zero['ok'])->toBeFalse()
        ->and($semCampo['ok'])->toBeFalse()
        ->and($semCampo['erro'])->toBe('Nesta venda a Jana preenche a quantidade ou o preço de um item, ou o desconto da venda.')
        ->and($semDesconto['ok'])->toBeFalse()
        ->and($semDesconto['erro'])->toContain('não pode mudar o desconto')
        ->and($semPermissao['ok'])->toBeFalse()
        ->and($outraEmpresa['ok'])->toBeFalse()
        ->and($paga['ok'])->toBeFalse()
        ->and($paga['erro'])->toContain('pagamento')
        ->and(sjvEstado($v)['final_total'])->toBe('100.00');
});

/*
 * O Salvar da edição (PUT /pos/{id}) com o rascunho da Jana. A tela manda o total que mostrou; o servidor
 * calcula o dele pela mesma conta e grava só se baterem. Venda direta: a resposta volta como `status` na sessão.
 */

/** Sessão de produção para o update (SetSessionData): `business` é o modelo, com a moeda do banco. */
function sjvSessao(object $test, User $user): void
{
    $business = \App\Business::findOrFail($test->bizId);
    $business->date_format = 'd/m/Y';
    $business->time_format = 24;
    $moeda = DB::table('currencies')->where('id', $business->currency_id)->first();
    $test->actingAs($user);
    session([
        'user.business_id' => $test->bizId, 'user.id' => $user->id, 'business' => $business,
        'currency' => [
            'id' => (int) ($moeda->id ?? 1), 'code' => (string) ($moeda->code ?? 'BRL'), 'symbol' => (string) ($moeda->symbol ?? 'R$'),
            'thousand_separator' => (string) ($moeda->thousand_separator ?? '.'), 'decimal_separator' => (string) ($moeda->decimal_separator ?? ','),
        ],
    ]);
}

/** A venda de 2 × 50 com a compra que deu o estoque (o update casa venda com compra). */
function sjvVendaComCompra(object $test): array
{
    $v = sjvVenda($test->bizId);
    $compra = (int) DB::table('transactions')->insertGetId([
        'business_id' => $test->bizId, 'type' => 'purchase', 'status' => 'received', 'location_id' => $v['loc'],
        'payment_status' => 'paid', 'transaction_date' => now()->subDays(3), 'total_before_tax' => 0, 'final_total' => 0,
        'created_by' => $test->user->id, 'essentials_duration' => 0, 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3),
    ]);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compra, 'product_id' => $v['produto']->productId, 'variation_id' => $v['produto']->variations[0]['variation_id'],
        'quantity' => 10, 'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 0, 'purchase_price_inc_tax' => 0, 'item_tax' => 0, 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3),
    ]);

    return $v;
}

/** O que a edição React manda: a linha com a quantidade dada, mais o rascunho e o total mostrado. */
function sjvSalvar(array $v, string $quantidade, int $rascunho, string $totalMostrado, string $descTipo = 'fixed', float $desc = 0, float $preco = 50): array
{
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');
    $contato = (int) DB::table('transactions')->where('id', $v['id'])->value('contact_id');

    return [
        '_method' => 'PUT', 'transaction_date' => (string) DB::table('transactions')->where('id', $v['id'])->value('transaction_date'),
        'contact_id' => $contato, 'location_id' => $v['loc'], 'status' => 'final', 'discount_type' => $descTipo,
        'discount_amount' => $pt($desc), 'tax_rate_id' => null, 'shipping_charges' => $pt(0), 'calcular_total_no_servidor' => 1,
        'rascunho' => $rascunho, 'total_mostrado' => $totalMostrado,
        'products' => [[
            'transaction_sell_lines_id' => $v['linha'], 'product_id' => $v['produto']->productId,
            'variation_id' => $v['produto']->variations[0]['variation_id'], 'quantity' => $pt($quantidade),
            'unit_price' => $pt($preco), 'unit_price_inc_tax' => $pt($preco), 'item_tax' => $pt(0), 'tax_id' => null,
            'line_discount_amount' => $pt(0), 'line_discount_type' => 'fixed', 'imei_number' => '',
        ]],
    ];
}

function sjvRascunho(int $id): ?string
{
    return DB::table('jana_rascunhos')->where('id', $id)->value('estado');
}

it('UC-JUNICA-36 [T0] · salvar a venda que a Jana preencheu grava o total mostrado e fecha o rascunho', function () {
    $quem = $this->usuarioComPermissoes(['direct_sell.view', 'direct_sell.update', 'direct_sell.access', 'sell.update', 'access_all_locations'], $this->biz);
    $v = sjvVendaComCompra($this);
    $r = sjvPreencher($this->bizId, $quem, $v['numero'], ['item_1_quantidade' => '3']);
    $rascunho = app(\App\Services\Jana\RascunhosAoLado::class)->guardar($this->bizId, $quem->id, ItemDaVendaAoLado::TIPO, $v['id'], $r['campos'], null);
    sjvSessao($this, $quem);

    $this->put("/pos/{$v['id']}", sjvSalvar($v, '3', $rascunho, $r['campos'][1]['para']))->assertSessionHasNoErrors();

    expect((int) data_get(session('status'), 'success', 0))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE))
        ->and(sjvEstado($v))->toBe(['final_total' => '150.00', 'quantidade' => '3.0000', 'estoque' => 7.0])
        ->and(sjvRascunho($rascunho))->toBe('salvo');
    Mail::assertNothingSent();
});

it('UC-JUNICA-36 [T0] · se o total do servidor não é o que a tela mostrou, nada é gravado e o rascunho segue aberto', function () {
    $quem = $this->usuarioComPermissoes(['direct_sell.view', 'direct_sell.update', 'direct_sell.access', 'sell.update', 'access_all_locations'], $this->biz);
    $v = sjvVendaComCompra($this);
    $r = sjvPreencher($this->bizId, $quem, $v['numero'], ['item_1_quantidade' => '3']);
    $rascunho = app(\App\Services\Jana\RascunhosAoLado::class)->guardar($this->bizId, $quem->id, ItemDaVendaAoLado::TIPO, $v['id'], $r['campos'], null);
    $antes = sjvEstado($v);
    sjvSessao($this, $quem);

    // A tela mostrou 140 (o preço mudou depois); o servidor calcula 150.
    $this->put("/pos/{$v['id']}", sjvSalvar($v, '3', $rascunho, '140.00'));

    expect((int) data_get(session('status'), 'success', 1))->toBe(0)
        ->and((string) data_get(session('status'), 'msg'))->toContain('era R$ 140,00 e agora é R$ 150,00')
        ->and(sjvEstado($v))->toBe($antes)
        ->and(sjvRascunho($rascunho))->toBe('aberto');
});

it('UC-JUNICA-36 [T0] · a edição ao lado recebe o rascunho recalculado; a venda mudou depois, vencido e nada trocado', function () {
    $v = $this->venda;
    $r = sjvPreencher($this->bizId, $this->user, $v['numero'], ['item_1_quantidade' => '3']);
    $rascunho = app(\App\Services\Jana\RascunhosAoLado::class)->guardar($this->bizId, $this->user->id, ItemDaVendaAoLado::TIPO, $v['id'], $r['campos'], null);
    // Sem chave desde 2026-12-17 (decisão [W]): toda empresa procura o rascunho aberto.
    config(['feature-flags.forced_on' => '']);
    $ficha = app(\App\Services\Jana\VendaAoLado::class)->ficha($this->user, $this->bizId, $v['id']);

    $tela = app(ItemDaVendaAoLado::class)->paraTela($this->user, $this->bizId, $v['id']);
    // Outra pessoa da empresa não vê o rascunho desta.
    $outra = $this->usuarioComPermissoes(['direct_sell.view', 'direct_sell.update', 'access_all_locations'], $this->biz);
    $deOutra = app(ItemDaVendaAoLado::class)->paraTela($outra, $this->bizId, $v['id']);

    DB::table('transaction_sell_lines')->where('id', $v['linha'])->update(['quantity' => 5]);
    $depois = app(ItemDaVendaAoLado::class)->paraTela($this->user, $this->bizId, $v['id']);

    expect($tela)->toMatchArray(['id' => $rascunho, 'vencido' => false, 'total' => ['de' => '100.00', 'para' => '150.00']])
        ->and($tela['itens'][0])->toMatchArray(['linha' => $v['linha'], 'de' => '2', 'para' => '3'])
        ->and($ficha?->href)->toBe("/sells/{$v['id']}/edit")
        ->and($deOutra)->toBeNull()
        ->and($depois)->toMatchArray(['vencido' => true, 'total' => null]);
});

/*
 * O desconto da venda inteira (UC-JUNICA-36). A Jana propõe só o número; o total é da mesma conta do Salvar.
 */

function sjvComDesconto(object $test): User
{
    return $test->usuarioComPermissoes(['direct_sell.view', 'direct_sell.update', 'direct_sell.access', 'sell.update', 'access_all_locations', 'edit_product_discount_from_sale_screen'], $test->biz);
}

it('UC-JUNICA-36 [T0] · a Jana preenche o desconto da venda e o total novo vem do núcleo; nada é gravado', function () {
    $quem = sjvComDesconto($this);
    $v = $this->venda;
    $antes = sjvEstado($v);

    $pct = sjvPreencher($this->bizId, $quem, $v['numero'], ['desconto' => '10%']);
    $fixo = sjvPreencher($this->bizId, $quem, $v['numero'], ['desconto' => 'R$ 15,00']);
    $junto = sjvPreencher($this->bizId, $quem, $v['numero'], ['item_1_quantidade' => '3', 'desconto' => '10%']);
    $gravado = sjvVenda($this->bizId, 10);
    $troca = sjvPreencher($this->bizId, $quem, $gravado['numero'], ['desconto' => '20%']);

    expect($pct['ok'])->toBeTrue()
        ->and($pct['mudancas'])->toBe(['Desconto da venda: sem desconto → 10%', 'Total da venda: R$ 100,00 → R$ 90,00'])
        ->and($pct['campos'][0])->toMatchArray(['campo' => 'desconto', 'de' => '0.00', 'para' => '10.00', 'de_tipo' => 'fixed', 'para_tipo' => 'percentage'])
        ->and($pct['campos'][0]['sem_volta'])->toContain('o desconto não volta')
        ->and($fixo['mudancas'][1])->toBe('Total da venda: R$ 100,00 → R$ 85,00')
        ->and($junto['mudancas'])->toHaveCount(3)
        ->and($junto['mudancas'][2])->toBe('Total da venda: R$ 100,00 → R$ 135,00')
        ->and($troca['mudancas'])->toBe(['Desconto da venda: R$ 10,00 → 20%', 'Total da venda: R$ 90,00 → R$ 80,00'])
        ->and(sjvEstado($v))->toBe($antes);
    Mail::assertNothingSent();
});

it('UC-JUNICA-35/36 [T0] · desconto acima de 100%, maior que os itens ou escrito errado: nada é proposto', function () {
    $quem = sjvComDesconto($this);
    $v = $this->venda;

    $cento = sjvPreencher($this->bizId, $quem, $v['numero'], ['desconto' => '150%']);
    $maior = sjvPreencher($this->bizId, $quem, $v['numero'], ['desconto' => '200']);
    $errado = sjvPreencher($this->bizId, $quem, $v['numero'], ['desconto' => 'dez']);
    $negativo = sjvPreencher($this->bizId, $quem, $v['numero'], ['desconto' => '-5']);

    expect($cento['ok'])->toBeFalse()
        ->and($cento['erro'])->toContain('de 0 a 100')
        ->and($maior['ok'])->toBeFalse()
        ->and($maior['erro'])->toBe("O desconto de R$ 200,00 passa do valor dos itens da venda {$v['numero']}, que é R$ 100,00.")
        ->and($errado['ok'])->toBeFalse()
        ->and($negativo['ok'])->toBeFalse()
        ->and(sjvEstado($v)['final_total'])->toBe('100.00');
});

it('UC-JUNICA-36 [T0] · salvar o desconto que a Jana preencheu grava o total mostrado (a outra conta da mesma regra)', function () {
    $quem = sjvComDesconto($this);
    $v = sjvVendaComCompra($this);
    $r = sjvPreencher($this->bizId, $quem, $v['numero'], ['desconto' => '10%']);
    $rascunho = app(\App\Services\Jana\RascunhosAoLado::class)->guardar($this->bizId, $quem->id, ItemDaVendaAoLado::TIPO, $v['id'], $r['campos'], null);
    $antes = sjvEstado($v);
    sjvSessao($this, $quem);

    // A Jana mostrou 90; o Salvar da edição calcula o dele pelo caminho de sempre e só grava se bater.
    $this->put("/pos/{$v['id']}", sjvSalvar($v, '2', $rascunho, $r['campos'][1]['para'], 'percentage', 10))->assertSessionHasNoErrors();

    expect($r['campos'][1]['para'])->toBe('90.00')
        ->and((int) data_get(session('status'), 'success', 0))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE))
        ->and(sjvEstado($v))->toBe(['final_total' => '90.00'] + $antes)
        ->and(DB::table('transactions')->where('id', $v['id'])->first(['discount_type', 'discount_amount']))
        ->toMatchObject(['discount_type' => 'percentage'])
        ->and(sjvRascunho($rascunho))->toBe('salvo');
    Mail::assertNothingSent();
});

it('UC-SEDIT-55 [T0] · venda gravada com desconto maior que o valor: a Jana mostra o total certo, e é o que o Salvar grava', function (array $gravado, array $pedido, string $total, string $qtd, string $tipo, float $desconto) {
    $quem = sjvComDesconto($this);
    $v = sjvVendaComCompra($this); // 2 × 50 = 100
    DB::table('transactions')->where('id', $v['id'])->update($gravado);
    $r = sjvPreencher($this->bizId, $quem, $v['numero'], $pedido);
    $rascunho = app(\App\Services\Jana\RascunhosAoLado::class)->guardar($this->bizId, $quem->id, ItemDaVendaAoLado::TIPO, $v['id'], $r['campos'], null);
    sjvSessao($this, $quem);

    $this->put("/pos/{$v['id']}", sjvSalvar($v, $qtd, $rascunho, $r['campos'][1]['para'], $tipo, $desconto))->assertSessionHasNoErrors();

    expect($r['campos'][1]['para'])->toBe($total)
        ->and((int) data_get(session('status'), 'success', 0))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE))
        ->and(round((float) sjvEstado($v)['final_total'], 2))->toBe((float) $total);
})->with([
    'R$ 500 vira 10%' => [['discount_amount' => 500, 'final_total' => 0], ['desconto' => '10%'], '90.00', '2', 'percentage', 10],
    '5093% segue, com uma peça' => [['discount_type' => 'percentage', 'discount_amount' => 5093, 'final_total' => 94.91], ['item_1_quantidade' => '1'], '47.46', '1', 'percentage', 5093],
]);

it('UC-SEDIT-57 [T0] · venda com desconto no item: a Jana mostra o total certo ao mudar a quantidade', function (array $linha, float $gravado, string $total) {
    $quem = sjvComDesconto($this);
    $v = sjvVendaComCompra($this); // 2 × 50 = 100
    DB::table('transaction_sell_lines')->where('transaction_id', $v['id'])->update($linha + ['updated_at' => now()]);
    DB::table('transactions')->where('id', $v['id'])->update(['final_total' => $gravado]);

    expect(sjvPreencher($this->bizId, $quem, $v['numero'], ['item_1_quantidade' => '1'])['campos'][1]['para'])->toBe($total);
})->with([
    '10%' => [['line_discount_type' => 'percentage', 'line_discount_amount' => 10], 90, '45.00'],
    'R$ 10 na linha inteira' => [['line_discount_type' => 'fixed', 'line_discount_amount' => 10], 90, '40.00'],
    'sem desconto' => [[], 100, '50.00'],
]);

it('UC-JUNICA-36 [T0] · a edição ao lado recebe o desconto da Jana; o desconto gravado mudou depois, vencido', function () {
    $quem = sjvComDesconto($this);
    $v = $this->venda;
    $r = sjvPreencher($this->bizId, $quem, $v['numero'], ['desconto' => '10%']);
    app(\App\Services\Jana\RascunhosAoLado::class)->guardar($this->bizId, $quem->id, ItemDaVendaAoLado::TIPO, $v['id'], $r['campos'], null);

    $tela = app(ItemDaVendaAoLado::class)->paraTela($quem, $this->bizId, $v['id']);
    DB::table('transactions')->where('id', $v['id'])->update(['discount_amount' => 5, 'final_total' => 95]);
    $depois = app(ItemDaVendaAoLado::class)->paraTela($quem, $this->bizId, $v['id']);

    expect($tela)->toMatchArray(['vencido' => false, 'itens' => [], 'total' => ['de' => '100.00', 'para' => '90.00']])
        ->and($tela['desconto'])->toMatchArray(['de' => '0.00', 'para' => '10.00', 'para_tipo' => 'percentage', 'para_rotulo' => '10%'])
        ->and($depois)->toMatchArray(['vencido' => true, 'total' => null]);
});

/*
 * O preço de uma unidade do item (UC-JUNICA-36): o de antes do desconto do item, como a tela edita.
 */

function sjvComPreco(object $test): User
{
    return $test->usuarioComPermissoes(['direct_sell.view', 'direct_sell.update', 'direct_sell.access', 'sell.update', 'access_all_locations', 'edit_product_price_from_sale_screen'], $test->biz);
}

it('UC-JUNICA-36 [T0] · a Jana preenche o preço do item e o total novo sai da conta da tela; nada é gravado', function () {
    $quem = sjvComPreco($this);
    $v = $this->venda;
    $antes = sjvEstado($v);

    $simples = sjvPreencher($this->bizId, $quem, $v['numero'], ['item_1_preco' => '60,00']);
    // Item com 10% de desconto e imposto de 10% sobre o preço com desconto: 50 → 45 + 4,50 = 49,50.
    $outra = sjvVenda($this->bizId);
    DB::table('transaction_sell_lines')->where('id', $outra['linha'])->update([
        'line_discount_type' => 'percentage', 'line_discount_amount' => 10, 'unit_price' => 50, 'item_tax' => 4.5, 'unit_price_inc_tax' => 49.5,
    ]);
    DB::table('transactions')->where('id', $outra['id'])->update(['final_total' => 99]);
    $comImposto = sjvPreencher($this->bizId, $quem, $outra['numero'], ['item_1_preco' => '60']);

    expect($simples['ok'])->toBeTrue()
        ->and($simples['mudancas'][0])->toEndWith('preço: R$ 50,00 → R$ 60,00')
        ->and($simples['mudancas'][1])->toBe('Total da venda: R$ 100,00 → R$ 120,00')
        ->and($simples['campos'][0])->toMatchArray(['campo' => 'item_1_preco', 'linha' => $v['linha'], 'de' => '50.00', 'para' => '60.00'])
        ->and($simples['campos'][0]['sem_volta'])->toContain('o preço não volta')
        ->and($comImposto['mudancas'][1])->toBe('Total da venda: R$ 99,00 → R$ 118,80')
        ->and(sjvEstado($v))->toBe($antes);
    Mail::assertNothingSent();
});

it('UC-JUNICA-35/36 [T0] · preço sem permissão, zero, em percentual ou abaixo do desconto do item: nada é proposto', function () {
    $v = $this->venda;
    $quem = sjvComPreco($this);

    $semPermissao = sjvPreencher($this->bizId, $this->user, $v['numero'], ['item_1_preco' => '60']);
    $zero = sjvPreencher($this->bizId, $quem, $v['numero'], ['item_1_preco' => '0']);
    $pct = sjvPreencher($this->bizId, $quem, $v['numero'], ['item_1_preco' => '10%']);
    DB::table('transaction_sell_lines')->where('id', $v['linha'])->update(['line_discount_amount' => 45]);
    $abaixo = sjvPreencher($this->bizId, $quem, $v['numero'], ['item_1_preco' => '40']);

    expect($semPermissao['ok'])->toBeFalse()
        ->and($semPermissao['erro'])->toContain('não pode mudar o preço')
        ->and($zero['ok'])->toBeFalse()
        ->and($pct['ok'])->toBeFalse()
        ->and($pct['erro'])->toContain('em reais, maior que zero')
        ->and($abaixo['ok'])->toBeFalse()
        ->and($abaixo['erro'])->toContain('abaixo do desconto');
});

it('UC-JUNICA-36 [T0] · salvar o preço que a Jana preencheu grava o total mostrado (a outra conta da mesma regra)', function () {
    $quem = sjvComPreco($this);
    $v = sjvVendaComCompra($this);
    $r = sjvPreencher($this->bizId, $quem, $v['numero'], ['item_1_preco' => '60']);
    $rascunho = app(\App\Services\Jana\RascunhosAoLado::class)->guardar($this->bizId, $quem->id, ItemDaVendaAoLado::TIPO, $v['id'], $r['campos'], null);
    $antes = sjvEstado($v);
    sjvSessao($this, $quem);

    $this->put("/pos/{$v['id']}", sjvSalvar($v, '2', $rascunho, $r['campos'][1]['para'], 'fixed', 0, 60))->assertSessionHasNoErrors();

    expect($r['campos'][1]['para'])->toBe('120.00')
        ->and((int) data_get(session('status'), 'success', 0))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE))
        ->and(sjvEstado($v))->toBe(['final_total' => '120.00'] + $antes)
        ->and(sjvRascunho($rascunho))->toBe('salvo');
    Mail::assertNothingSent();
});

it('UC-JUNICA-36 [T0] · a edição ao lado recebe o preço da Jana; o preço gravado mudou depois, vencido', function () {
    $quem = sjvComPreco($this);
    $v = $this->venda;
    $r = sjvPreencher($this->bizId, $quem, $v['numero'], ['item_1_preco' => '60']);
    app(\App\Services\Jana\RascunhosAoLado::class)->guardar($this->bizId, $quem->id, ItemDaVendaAoLado::TIPO, $v['id'], $r['campos'], null);

    $tela = app(ItemDaVendaAoLado::class)->paraTela($quem, $this->bizId, $v['id']);
    DB::table('transaction_sell_lines')->where('id', $v['linha'])->update(['unit_price_before_discount' => 55]);
    $depois = app(ItemDaVendaAoLado::class)->paraTela($quem, $this->bizId, $v['id']);

    expect($tela)->toMatchArray(['vencido' => false, 'itens' => [], 'total' => ['de' => '100.00', 'para' => '120.00']])
        ->and($tela['precos'][0])->toMatchArray(['linha' => $v['linha'], 'de' => '50.00', 'para' => '60.00', 'para_rotulo' => 'R$ 60,00'])
        ->and($depois)->toMatchArray(['vencido' => true, 'total' => null]);
});

// =============================================================================
// UC-JUNICA-36 + UC-SEDIT-19/20 — item vendido em caixa, kit e adicional. A Jana segue a tela de edição:
//   em caixa ela fala em caixas (quantidade e preço da caixa) e o total sai na unidade base, como o servidor
//   grava; o kit muda como qualquer item (o total só usa a linha do kit); o item com adicional tem a
//   quantidade travada (o preço muda).
// =============================================================================

/** A venda de 2 × 50 vira 24 unidades a 5,00 com 0,50 fixo/un de desconto (108,00), gravadas em caixas de 12. */
function sjvEmCaixa(object $test): array
{
    $v = sjvVendaComCompra($test);
    $caixa = (int) DB::table('units')->insertGetId([
        'business_id' => $test->bizId, 'actual_name' => 'Caixa SJV', 'short_name' => 'cx', 'allow_decimal' => 0,
        'base_unit_id' => $v['produto']->unitId, 'base_unit_multiplier' => 12, 'created_by' => $test->user->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transaction_sell_lines')->where('id', $v['linha'])->update([
        'quantity' => 24, 'unit_price_before_discount' => 5, 'unit_price' => 4.5, 'line_discount_amount' => 0.5,
        'unit_price_inc_tax' => 4.5, 'sub_unit_id' => $caixa,
    ]);
    DB::table('transactions')->where('id', $v['id'])->update(['final_total' => 108, 'total_before_tax' => 108]);
    DB::table('purchase_lines')->where('product_id', $v['produto']->productId)->update(['quantity' => 100]);
    EstoqueFixture::setStock($v['produto'], 0, $v['loc'], 76);

    return $v + ['caixa' => $caixa];
}

/** Uma linha filha (peça do kit ou adicional) pendurada no item 1 da venda. */
function sjvFilha(object $test, array $v, string $tipo): int
{
    $p = EstoqueFixture::singleProduct($test->bizId, false);

    return (int) DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $v['id'], 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'],
        'quantity' => 2, 'quantity_returned' => 0, 'unit_price_before_discount' => 0, 'unit_price' => 0,
        'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'unit_price_inc_tax' => 0, 'item_tax' => 0,
        'parent_sell_line_id' => $v['linha'], 'children_type' => $tipo, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('UC-JUNICA-36 [T0] · item em caixa: a Jana fala em caixas e o total sai na unidade base; nada é gravado', function () {
    $quem = sjvComPreco($this);
    $v = sjvEmCaixa($this);
    $antes = sjvEstado($v);

    $qtd = sjvPreencher($this->bizId, $quem, $v['numero'], ['item_1_quantidade' => '3']);
    $preco = sjvPreencher($this->bizId, $quem, $v['numero'], ['item_1_preco' => '72']);
    $quebrada = sjvPreencher($this->bizId, $quem, $v['numero'], ['item_1_quantidade' => '2,5']);

    // 3 caixas a 54 (60 − 6) = 162 = 36 × 4,50. Caixa a 72 com 6 de desconto = 66 × 2 = 132 = 24 × (6 − 0,5).
    expect($qtd['ok'])->toBeTrue()
        ->and($qtd['campos'][0])->toMatchArray(['campo' => 'item_1_quantidade', 'de' => '2', 'para' => '3'])
        ->and($qtd['campos'][0]['rotulo'])->toEndWith('quantidade (Caixa SJV)')
        ->and($qtd['mudancas'][1])->toBe('Total da venda: R$ 108,00 → R$ 162,00')
        ->and($preco['campos'][0])->toMatchArray(['campo' => 'item_1_preco', 'de' => '60.00', 'para' => '72.00'])
        ->and($preco['mudancas'][1])->toBe('Total da venda: R$ 108,00 → R$ 132,00')
        ->and($quebrada['ok'])->toBeFalse()
        ->and(sjvEstado($v))->toBe($antes);
});

it('UC-JUNICA-36 [T0] · salvar as caixas que a Jana preencheu grava 36 unidades e o total mostrado', function () {
    $quem = $this->usuarioComPermissoes(['direct_sell.view', 'direct_sell.update', 'direct_sell.access', 'sell.update', 'access_all_locations'], $this->biz);
    $v = sjvEmCaixa($this);
    $r = sjvPreencher($this->bizId, $quem, $v['numero'], ['item_1_quantidade' => '3']);
    $rascunho = app(\App\Services\Jana\RascunhosAoLado::class)->guardar($this->bizId, $quem->id, ItemDaVendaAoLado::TIPO, $v['id'], $r['campos'], null);
    sjvSessao($this, $quem);
    $tela = app(ItemDaVendaAoLado::class)->paraTela($quem, $this->bizId, $v['id']);

    // O que a tela manda para a linha em caixas (UC-SEDIT-19): preços da caixa, a unidade e o multiplicador.
    $payload = sjvSalvar($v, '3', $rascunho, $r['campos'][1]['para'], 'fixed', 0, 60);
    $payload['products'][0] = array_merge($payload['products'][0], [
        'unit_price_inc_tax' => '54,0000', 'line_discount_amount' => '6,0000',
        'sub_unit_id' => $v['caixa'], 'product_unit_id' => $v['produto']->unitId, 'base_unit_multiplier' => 12,
    ]);
    $this->put("/pos/{$v['id']}", $payload)->assertSessionHasNoErrors();

    expect($tela['vencido'])->toBeFalse()
        ->and($tela['itens'][0])->toMatchArray(['de' => '2', 'para' => '3'])
        ->and((int) data_get(session('status'), 'success', 0))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE))
        ->and(sjvEstado($v))->toBe(['final_total' => '162.00', 'quantidade' => '36.0000', 'estoque' => 64.0])
        ->and(sjvRascunho($rascunho))->toBe('salvo');
});

it('UC-JUNICA-36 [T0] · kit muda como qualquer item; item com adicional só muda o preço', function () {
    $quem = sjvComPreco($this);
    $kit = sjvVenda($this->bizId);
    sjvFilha($this, $kit, 'combo');
    $comAdicional = sjvVenda($this->bizId);
    sjvFilha($this, $comAdicional, 'modifier');

    $qtdKit = sjvPreencher($this->bizId, $quem, $kit['numero'], ['item_1_quantidade' => '3']);
    $qtdAdicional = sjvPreencher($this->bizId, $quem, $comAdicional['numero'], ['item_1_quantidade' => '3']);
    $precoAdicional = sjvPreencher($this->bizId, $quem, $comAdicional['numero'], ['item_1_preco' => '60']);

    expect($qtdKit['ok'])->toBeTrue()
        ->and($qtdKit['mudancas'][1])->toBe('Total da venda: R$ 100,00 → R$ 150,00')
        ->and($qtdAdicional)->toMatchArray(['ok' => false])
        ->and($qtdAdicional['erro'])->toEndWith('tem adicional: a quantidade dele não muda aqui nem na tela.')
        ->and($precoAdicional['ok'])->toBeTrue()
        ->and($precoAdicional['mudancas'][1])->toBe('Total da venda: R$ 100,00 → R$ 120,00');
});
