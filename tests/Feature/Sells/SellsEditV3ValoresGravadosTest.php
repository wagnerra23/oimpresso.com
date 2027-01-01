<?php

// Cobre UC-V457 e UC-V458 (resources/js/Pages/Sells/CreateV3.casos.md) — o orçamento da tela antiga reaberto na venda nova.

declare(strict_types=1);

use App\Business;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\EstoqueFixture;

/**
 * O orçamento da tela antiga tem embalagem, despesa extra, imposto do pedido, pontos e arredondamento, que a venda nova não
 * edita. O teste lê o que o servidor entrega à tela, monta o envio como o `gravacao-dominio.ts` monta sem ninguém mexer
 * (conferido em tests/js/sells-v3-valores-gravados.test.tsx) e compara a linha inteira do banco antes e depois.
 *
 * Conta à mão: 3 × 20,00 + embalagem 5,00 + despesa 12,50 + arredondamento 0,01 = 77,51. Empresa 98 (ADR 0358).
 *
 * @covers-us US-SELL-081
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    Http::fake();
    Queue::fake();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    expect($this->biz)->toBe(98);
    $this->loc = EstoqueFixture::locationId($this->biz, '-VGV');
    $this->user = $this->usuarioComPermissoes(['sell.create', 'sell.update', 'sell.view', 'direct_sell.access', 'direct_sell.view',
        'direct_sell.update', 'access_all_locations', 'sell.payments'], $empresa);
    $this->contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente VGV',
        'contact_id' => 'VGV-'.uniqid(), 'mobile' => '48900000000', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    if (! DB::table('contacts')->where('business_id', $this->biz)->where('is_default', 1)->whereIn('type', ['customer', 'both'])->exists()) {
        DB::table('contacts')->where('id', $this->contato)->update(['is_default' => 1]);
    }
    vgvSessao($this, []);
});

function vgvSessao(object $t, array $modulos): void
{
    DB::table('business')->where('id', $t->biz)->update(['enabled_modules' => json_encode($modulos)]);
    $t->actingAs($t->user);
    $business = Business::findOrFail($t->biz);
    $business->date_format = 'd/m/Y';
    $business->time_format = 24;
    session(['user.business_id' => $t->biz, 'user.id' => $t->user->id, 'business' => $business,
        'currency' => ['id' => (int) $business->currency_id, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
}

/** Orçamento feito na tela antiga, 3 × 20,00. */
function vgvOrcamento(object $t, array $colunas = [], array $doItem = []): int
{
    $p = EstoqueFixture::singleProduct($t->biz);
    EstoqueFixture::setStock($p, 0, $t->loc, 10);
    $agora = ['created_at' => now(), 'updated_at' => now()];
    $id = (int) DB::table('transactions')->insertGetId(array_merge($agora, ['business_id' => $t->biz, 'location_id' => $t->loc, 'created_by' => $t->user->id,
        'essentials_duration' => 0, 'contact_id' => $t->contato, 'type' => 'sell', 'status' => 'draft', 'sub_status' => 'quotation', 'is_quotation' => 1,
        'is_direct_sale' => 1, 'invoice_no' => 'VGV-'.substr(uniqid(), -8), 'invoice_token' => 'vgv'.uniqid(), 'transaction_date' => '2026-12-20 09:41:27',
        'discount_type' => 'fixed', 'discount_amount' => 0, 'shipping_charges' => 0, 'total_before_tax' => 60, 'tax_amount' => 0, 'final_total' => 77.51,
        'types_of_service_id' => 7, 'packing_charge' => 5, 'packing_charge_type' => 'fixed', 'additional_expense_key_1' => 'Montagem', 'additional_expense_value_1' => 12.5,
        'round_off_amount' => 0.01, 'is_kitchen_order' => 1, 'exchange_rate' => 1, 'recur_interval' => 1, 'recur_repetitions' => 0, 'pay_term_number' => 30, 'pay_term_type' => 'days'], $colunas));
    $item = (int) DB::table('transaction_sell_lines')->insertGetId(array_merge($agora, ['transaction_id' => $id, 'product_id' => $p->productId,
        'variation_id' => $p->variations[0]['variation_id'], 'quantity' => 3, 'quantity_returned' => 0, 'unit_price_before_discount' => 20, 'unit_price' => 20,
        'unit_price_inc_tax' => 20, 'item_tax' => 0, 'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'sell_line_note' => '',
        'res_service_staff_id' => $t->user->id, 'secondary_unit_quantity' => 1.5], $doItem));
    DB::table('sell_line_warranties')->insert(['sell_line_id' => $item, 'warranty_id' => DB::table('warranties')->insertGetId($agora + ['name' => 'Garantia VGV',
        'business_id' => $t->biz, 'duration' => 3, 'duration_type' => 'months'])]);

    return $id;
}

function vgvProps(object $t, int $id): array
{
    $m = public_path('build-inertia/manifest.json');

    return $t->flushHeaders()->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($m) ? md5_file($m) : '1'])
        ->get("/sells/{$id}/edit-v3")->assertOk()->json('props');
}

/** O envio da venda nova sem ninguém mexer (gravacao-dominio.ts::montarPayloadEdicaoVenda com `reaberta`). */
function vgvSalvar(object $t, int $id, array $por_cima = []): void
{
    $props = vgvProps($t, $id);
    [$edicao, $v] = [$props['edicao'], $props['edicao']['valores']];
    $pt = fn (float|int $n): string => number_format((float) $n, 4, ',', '');
    $itens = array_map(fn (array $i): array => [
        'transaction_sell_lines_id' => $i['sellLineId'], 'product_id' => $i['ids']['productId'], 'variation_id' => $i['ids']['variationId'], 'name' => $i['nome'],
        'quantity' => $i['qtd'], 'unit_price' => $i['preco'], 'unit_price_inc_tax' => $pt($i['gravado']['unitarioComImposto']), 'item_tax' => 0, 'tax_id' => null,
        'line_discount_type' => $i['descTipo'] === 'fixo' ? 'fixed' : 'percentage', 'line_discount_amount' => $i['desc'], 'product_type' => 'single', 'enable_stock' => 1,
        'warranty_id' => $i['gravado']['garantiaId'], 'res_service_staff_id' => $i['gravado']['atendenteId'], 'secondary_unit_quantity' => $pt($i['gravado']['quantidadeSecundaria']),
    ], $props['cena']['itens']);

    $t->flushHeaders()->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])->putJson("/pos/{$id}", array_merge($edicao['base'], [
        'final_total' => $v['total'], 'round_off_amount' => $v['arredondamento'], 'price_group' => null, 'pay_term_number' => 30, 'pay_term_type' => 'days',
        'origem_tela' => 'venda_v3', 'is_credit_sale' => 1, 'products' => $itens, 'producao_linhas' => array_map(fn () => null, $itens),
    ], $por_cima))->assertSessionHasNoErrors();
    expect((int) data_get(session('status'), 'success', 0))->toBe(1, 'não salvou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));
}

/** A venda e os itens inteiros. Só o carimbo de alteração fica de fora. */
function vgvRetrato(int $id): array
{
    return [
        collect((array) DB::table('transactions')->where('id', $id)->first())->except('updated_at')->all(),
        DB::table('transaction_sell_lines')->where('transaction_id', $id)->get()->map(fn ($l) => collect((array) $l)->except('updated_at')->all())->all(),
        DB::table('sell_line_warranties')->whereIn('sell_line_id', DB::table('transaction_sell_lines')->where('transaction_id', $id)->pluck('id'))->pluck('warranty_id')->all(),
    ];
}

it('UC-V457 · abrir na venda nova e salvar sem mexer não muda nenhuma coluna do orçamento', function (array $modulos, array $colunas, array $doItem) {
    vgvSessao($this, $modulos);
    if (isset($colunas['tax_id'])) {
        $colunas['tax_id'] = DB::table('tax_rates')->insertGetId(['business_id' => $this->biz, 'name' => 'VGV 10', 'amount' => 10, 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    $id = vgvOrcamento($this, $colunas, $doItem);
    $antes = vgvRetrato($id);

    vgvSalvar($this, $id);

    expect(vgvRetrato($id))->toBe($antes);
})->with([
    'embalagem, despesa e arredondamento' => [['types_of_service', 'kitchen'], [], []],
    // O tipo de serviço foi desligado depois: o "5,0000" que volta não pode virar erro nem zero.
    'tipo de serviço desligado na empresa' => [[], [], []],
    // 60 − 6 + 5,40 + 7,25 + 3 + 12,50 = 82,15, arredondado para 82,00.
    'imposto do pedido, desconto e embalagem em %, frete e arredondamento para baixo' => [['types_of_service', 'kitchen'], ['tax_id' => 1, 'tax_amount' => 5.4,
        'discount_type' => 'percentage', 'discount_amount' => 10, 'shipping_charges' => 7.25, 'packing_charge_type' => 'percent', 'round_off_amount' => -0.15, 'final_total' => 82], []],
    // Item de 25,00 com 5,00 de desconto por peça; a tela antiga grava o unitário já com o desconto.
    'desconto no item' => [['types_of_service', 'kitchen'], [], ['unit_price_before_discount' => 25, 'line_discount_amount' => 5]],
]);

it('UC-V457 · a tela recebe os valores gravados para somar e mostrar', function () {
    $id = vgvOrcamento($this);

    expect(vgvProps($this, $id)['edicao']['valores'])->toEqual(['total' => 77.51, 'arredondamento' => 0.01, 'imposto' => null,
        'embalagem' => ['tipo' => 'fixed', 'valor' => 5], 'despesas' => [['nome' => 'Montagem', 'valor' => 12.5]], 'pontos' => 0, 'icmsSt' => 0]);
});

it('UC-V457 · transformar em venda leva o total inteiro para a venda e para a conta a receber', function () {
    $id = vgvOrcamento($this);
    $p = DB::table('transaction_sell_lines')->where('transaction_id', $id)->first(['product_id', 'variation_id']);
    $compra = (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'location_id' => $this->loc, 'created_by' => $this->user->id, 'essentials_duration' => 0,
        'type' => 'purchase', 'status' => 'received', 'payment_status' => 'paid', 'transaction_date' => now()->subDays(30), 'total_before_tax' => 0, 'final_total' => 0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('purchase_lines')->insert(['transaction_id' => $compra, 'product_id' => $p->product_id, 'variation_id' => $p->variation_id, 'quantity' => 10, 'quantity_sold' => 0,
        'quantity_adjusted' => 0, 'quantity_returned' => 0, 'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);

    vgvSalvar($this, $id, ['status' => 'final', 'invoice_no' => '']);

    $venda = DB::table('transactions')->where('id', $id)->first();
    expect([$venda->status, (float) $venda->final_total, (float) $venda->packing_charge, (float) $venda->additional_expense_value_1])->toBe(['final', 77.51, 5.0, 12.5]);
    expect((float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $id)->sum('valor_total'))->toBe(77.51);
});

it('UC-V457 · orçamento com imposto que a venda nova não sabe refazer abre no editor atual', function (array $colunas, array $doItem) {
    if (isset($colunas['tax_id'])) {
        $colunas['tax_id'] = DB::table('tax_rates')->insertGetId(['business_id' => $this->biz, 'name' => 'VGV fora', 'amount' => 10, 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => now()]);
    }
    $id = vgvOrcamento($this, $colunas, $doItem);

    $this->flushHeaders()->get("/sells/{$id}/edit-v3")->assertRedirect(action([\App\Http\Controllers\SellController::class, 'edit'], [$id, 'editor' => 'atual']));
})->with([
    'imposto por item' => [[], ['item_tax' => 2, 'unit_price_inc_tax' => 22]],
    'taxa do pedido que saiu do cadastro' => [['tax_id' => 1, 'tax_amount' => 6], []],
]);

it('UC-V458 · a consulta separa o que o histórico confirma do que falta conferir, e não grava nada', function () {
    $certo = vgvOrcamento($this);
    // Perdeu ao salvar: a mesma gravação que a venda nova fazia antes do conserto.
    $perdeu = vgvOrcamento($this);
    App\Transaction::findOrFail($perdeu)->update(['final_total' => 60, 'round_off_amount' => 0]);
    $semHistorico = vgvOrcamento($this, ['final_total' => 60, 'round_off_amount' => 0, 'status' => 'final', 'sub_status' => null, 'is_quotation' => 0]);
    $retrato = fn () => [DB::table('transactions')->count(), DB::table('activity_log')->count(), vgvRetrato($certo), vgvRetrato($perdeu), vgvRetrato($semHistorico)];
    $antes = $retrato();
    $consulta = function (array $opcoes = []): array {
        Artisan::call('sells:valor-perdido', $opcoes + ['--business' => [$this->biz], '--json' => true, '--detalhe' => true]);

        return json_decode(Artisan::output(), true);
    };

    $achadas = collect($consulta()['detalhe'])->whereIn('id', [$certo, $perdeu, $semHistorico])->keyBy('id')
        ->map(fn (array $a): array => [$a['situacao'], $a['evidencia'], (float) $a['falta']])->all();
    expect($achadas)->toBe([$perdeu => ['orçamento', 'confirmada', 17.5], $semHistorico => ['venda', 'a conferir', 17.5]]);
    expect($retrato())->toBe($antes);
    expect($consulta(['--business' => [99]])['detalhe'])->not->toContain(['empresa' => $this->biz]);

    // Sem --detalhe saem só a empresa e as contagens.
    expect(Artisan::call('sells:valor-perdido', ['--business' => [$this->biz]]))->toBe(0);
    expect(Artisan::output())->not->toContain(DB::table('transactions')->where('id', $perdeu)->value('invoice_no'))->not->toContain('17,50');
    expect(Artisan::call('sells:valor-perdido', ['--desde' => 'ontem']))->toBe(2);
});
