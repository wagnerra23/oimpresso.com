<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\SuprimentosFixture as S;

/**
 * US-COM-037: editar a compra e salvar sem mexer não muda item, estoque, custo nem total, com caixa, câmbio, lote,
 * validade, pedido e campos próprios. Casos UC-PUREDT-11 a 15 (resources/js/Pages/Purchase/Edit.casos.md).
 *
 * A compra nasce por INSERT direto (fora do código testado); abre e salva pelas rotas da tela, na empresa fictícia 98.
 *
 * @covers-us US-COM-037
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente: rode na lane MySQL (purchase-pest).');
    }
    S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price', 'edit_purchase_price']);
});

/** Unidade "caixa" de 12 do produto. */
function semPerdaCaixa(EstoqueProduto $p, float $fator = 12): int
{
    return (int) DB::table('units')->insertGetId([
        'business_id' => S::BIZ, 'actual_name' => 'Caixa', 'short_name' => 'CX', 'allow_decimal' => 1, 'base_unit_id' => $p->unitId,
        'base_unit_multiplier' => $fator, 'created_by' => EstoqueFixture::userId(S::BIZ), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/**
 * 10 caixas de 12 a 24,00 a caixa mais 1,20 de imposto (gravado: 120 a 2,00 e 0,10), com desconto de 10, imposto de 5, frete de 7 e
 * despesa de 3 na moeda da empresa.
 *
 * @return array{0: int, 1: EstoqueProduto, 2: int, 3: int} compra, produto, filial, linha do pedido
 */
function semPerdaCompra(float $cambio, bool $caixa = true, array $cabecalho = []): array
{
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $unidade = $caixa ? semPerdaCaixa($p) : null;
    $quando = now()->subDays(3)->setTime(9, 41, 27);
    $base = [
        'business_id' => S::BIZ, 'location_id' => $local, 'contact_id' => S::fornecedor(), 'payment_status' => 'due', 'transaction_date' => $quando,
        'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0, 'created_at' => $quando, 'updated_at' => $quando,
    ];
    $pedido = (int) DB::table('transactions')->insertGetId($base + ['type' => 'purchase_order', 'status' => 'partial', 'total_before_tax' => 252, 'final_total' => 252]);
    $doPedido = (int) DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $pedido, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 240, 'po_quantity_purchased' => 120,
        'purchase_price' => 2, 'purchase_price_inc_tax' => 2.1, 'item_tax' => 0.1,
    ]);
    $compra = (int) DB::table('transactions')->insertGetId($cabecalho + $base + [
        'type' => 'purchase', 'status' => 'received', 'ref_no' => 'SEMP-'.uniqid(), 'exchange_rate' => $cambio, 'purchase_order_ids' => json_encode([(string) $pedido]),
        'discount_type' => 'fixed', 'discount_amount' => 10, 'tax_amount' => 5, 'shipping_charges' => 7, 'shipping_details' => 'Retira', 'additional_notes' => 'Nota',
        'additional_expense_key_1' => 'Carga', 'additional_expense_value_1' => 3, 'total_before_tax' => 252, 'final_total' => 257,
        'custom_field_1' => 'C1', 'custom_field_4' => 'C4', 'shipping_custom_field_1' => 'E1', 'shipping_custom_field_5' => 'E5', 'pay_term_number' => 30, 'pay_term_type' => 'days',
    ]);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 120, 'sub_unit_id' => $unidade,
        'pp_without_discount' => 2, 'purchase_price' => 2, 'purchase_price_inc_tax' => 2.1, 'item_tax' => 0.1, 'lot_number' => 'L-77', 'mfg_date' => '2026-11-02', 'exp_date' => '2027-05-03',
        'secondary_unit_quantity' => 4, 'purchase_order_line_id' => $doPedido, 'created_at' => $quando, 'updated_at' => $quando,
    ]);
    EstoqueFixture::setStock($p, 0, $local, 120);
    // A empresa pode copiar o custo da compra para o cadastro ao salvar: 2,00 a unidade, nunca 24,00 (o da caixa).
    DB::table('variations')->where('id', $p->variationId())->update(['default_purchase_price' => 2, 'dpp_inc_tax' => 2]);

    return [$compra, $p, $local, $doPedido];
}

/** Tudo o que a compra gravou, menos a hora da alteração. */
function semPerdaRetrato(int $compra, EstoqueProduto $p, int $local, int $doPedido): array
{
    $limpo = fn (object $l): array => array_diff_key((array) $l, ['updated_at' => 1]);

    return [
        'compra' => $limpo(DB::table('transactions')->find($compra)),
        'itens' => DB::table('purchase_lines')->where('transaction_id', $compra)->orderBy('id')->get()->map($limpo)->all(),
        'estoque' => S::saldo($p, $local),
        'recebido do pedido' => (float) DB::table('purchase_lines')->where('id', $doPedido)->value('po_quantity_purchased'),
        'custo do cadastro' => (array) DB::table('variations')->where('id', $p->variationId())->first(['default_purchase_price', 'dpp_inc_tax', 'sell_price_inc_tax']),
    ];
}

/** O que a tela recebe ao abrir. */
function semPerdaAbrir(object $t, int $compra): array
{
    $m = public_path('build-inertia/manifest.json');

    return $t->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($m) ? md5_file($m) : '1'])
        ->get("/purchases/{$compra}/edit")->assertOk()->json('props.purchase');
}

function semPerdaTexto(float $v): string
{
    return rtrim(rtrim(number_format($v, 12, ',', ''), '0'), ',');
}

/** O pedido que o Edit.tsx monta com o que recebeu (o mesmo formato é provado em tests/js/purchase-editar-sem-perda.test.tsx). */
function semPerdaPedido(array $c, ?callable $mexer = null, array $menos = []): array
{
    $itens = array_map(function (array $l) use ($menos): array {
        $l = array_diff_key($l, array_flip($menos));
        foreach (['quantity', 'pp_without_discount', 'discount_percent', 'purchase_price', 'purchase_price_inc_tax', 'item_tax'] as $n) {
            $l[$n] = semPerdaTexto((float) $l[$n]);
        }

        return array_diff_key($l, ['id' => 1]) + ['purchase_line_id' => $l['id'], 'purchase_line_tax_id' => $l['tax_id'] ?? ''];
    }, $c['purchase_lines']);
    $corpo = ['_method' => 'PUT', 'purchases' => $itens];
    foreach (['ref_no', 'status', 'contact_id', 'transaction_date', 'location_id', 'discount_type', 'additional_notes', 'exchange_rate'] as $campo) {
        $corpo[$campo] = (string) ($c[$campo] ?? '');
    }
    $corpo['tax_id'] = $c['tax_id'] ?? '';
    foreach (['discount_amount', 'tax_amount', 'shipping_charges', 'total_before_tax', 'final_total'] as $campo) {
        $corpo[$campo] = semPerdaTexto((float) $c[$campo]);
    }
    foreach ($c['additional_expenses'] as $i => $d) {
        $corpo['additional_expense_key_'.($i + 1)] = $d['key'] ?? '';
        $corpo['additional_expense_value_'.($i + 1)] = semPerdaTexto((float) $d['value']);
    }

    return $mexer ? $mexer($corpo) : $corpo;
}

function semPerdaSalvar(object $t, int $compra, array $corpo): void
{
    $t->flushHeaders()->post("/purchases/{$compra}", $corpo)->assertRedirect('/purchases');
    expect(session('status.success'))->toBe(1, 'não salvou: '.json_encode(session('status')));
}

it('UC-PUREDT-11 · abrir e salvar sem mexer deixa item, estoque, custo e total iguais', function (float $cambio, bool $caixa) {
    [$compra, $p, $local, $doPedido] = semPerdaCompra($cambio, $caixa);
    $antes = semPerdaRetrato($compra, $p, $local, $doPedido);

    $aberta = semPerdaAbrir($this, $compra);
    expect($aberta['transaction_date'])->toBe($antes['compra']['transaction_date'])
        ->and((float) $aberta['purchase_lines'][0]['quantity'])->toBe($caixa ? 10.0 : 120.0)
        ->and(round((float) $aberta['purchase_lines'][0]['purchase_price'] * $cambio, 8))->toBe($caixa ? 24.0 : 2.0)
        ->and(round((float) $aberta['final_total'] * $cambio, 8))->toBe(257.0);

    semPerdaSalvar($this, $compra, semPerdaPedido($aberta));
    expect(semPerdaRetrato($compra, $p, $local, $doPedido))->toBe($antes);

    // Segunda vez: o defeito do câmbio multiplicava a cada salvar.
    semPerdaSalvar($this, $compra, semPerdaPedido(semPerdaAbrir($this, $compra)));
    expect(semPerdaRetrato($compra, $p, $local, $doPedido))->toBe($antes);
})->with([
    'caixa, sem câmbio' => [1.0, true], 'caixa, com câmbio' => [5.123, true], 'unidade, com câmbio' => [5.123, false], 'unidade, sem câmbio' => [1.0, false],
]);

it('UC-PUREDT-11 · desconto em porcentagem e pedido vazio de propósito', function () {
    [$compra, $p, $local, $doPedido] = semPerdaCompra(5.123, true, ['discount_type' => 'percentage', 'discount_amount' => 10, 'final_total' => 241.8]);
    $antes = semPerdaRetrato($compra, $p, $local, $doPedido);
    $aberta = semPerdaAbrir($this, $compra);
    expect((float) $aberta['discount_amount'])->toBe(10.0);
    semPerdaSalvar($this, $compra, semPerdaPedido($aberta));
    expect(semPerdaRetrato($compra, $p, $local, $doPedido))->toBe($antes);
});

it('UC-PUREDT-12 · mudar de 10 para 11 caixas soma 12 no estoque e no pedido', function () {
    [$compra, $p, $local, $doPedido] = semPerdaCompra(5.123);
    $corpo = semPerdaPedido(semPerdaAbrir($this, $compra), function (array $c): array {
        $c['purchases'][0]['quantity'] = '11';
        $c['total_before_tax'] = semPerdaTexto(11 * 25.2 / 5.123);
        $c['final_total'] = semPerdaTexto((11 * 25.2 + 5) / 5.123);

        return $c;
    });
    semPerdaSalvar($this, $compra, $corpo);
    $linha = DB::table('purchase_lines')->where('transaction_id', $compra)->first();
    expect((float) $linha->quantity)->toBe(132.0)->and((float) $linha->purchase_price)->toBe(2.0)
        ->and(S::saldo($p, $local))->toBe(132.0)
        ->and((float) DB::table('purchase_lines')->where('id', $doPedido)->value('po_quantity_purchased'))->toBe(132.0)
        ->and((float) DB::table('transactions')->where('id', $compra)->value('final_total'))->toBe(282.2);
});

it('UC-PUREDT-13 · a tela que já estava aberta antes da publicação também não muda nada', function (float $cambio) {
    [$compra, $p, $local, $doPedido] = semPerdaCompra($cambio);
    $antes = semPerdaRetrato($compra, $p, $local, $doPedido);
    // Ela mostrava 10 e 24,00 na moeda da empresa, e mandava o nome da unidade sem dizer qual era.
    $aberta = semPerdaAbrir($this, $compra);
    foreach (['discount_amount', 'tax_amount', 'shipping_charges', 'total_before_tax', 'final_total'] as $campo) {
        $aberta[$campo] *= $cambio;
    }
    foreach (['pp_without_discount', 'purchase_price', 'purchase_price_inc_tax', 'item_tax'] as $campo) {
        $aberta['purchase_lines'][0][$campo] *= $cambio;
    }
    $aberta['additional_expenses'][0]['value'] *= $cambio;
    semPerdaSalvar($this, $compra, semPerdaPedido($aberta, null, ['product_unit_id', 'sub_unit_id']));
    expect(semPerdaRetrato($compra, $p, $local, $doPedido))->toBe($antes);
})->with([1.0, 5.123]);

it('UC-PUREDT-14 · campo ausente mantém e campo vazio limpa', function () {
    [$compra, $p, $local, $doPedido] = semPerdaCompra(5.123);
    $antes = semPerdaRetrato($compra, $p, $local, $doPedido);
    $linha = (int) DB::table('purchase_lines')->where('transaction_id', $compra)->value('id');

    // Quem chama por fora mandando só o item: nada muda.
    semPerdaSalvar($this, $compra, ['_method' => 'PUT', 'purchases' => [['purchase_line_id' => $linha, 'product_id' => $p->productId, 'variation_id' => $p->variationId()]]]);
    expect(semPerdaRetrato($compra, $p, $local, $doPedido))->toBe($antes);

    // Vazio é escolha: tira o lote, a validade, o campo próprio e a despesa (e o total acompanha).
    semPerdaSalvar($this, $compra, [
        '_method' => 'PUT', 'custom_field_1' => '', 'additional_expense_key_1' => '', 'additional_expense_value_1' => '', 'final_total' => semPerdaTexto(254 / 5.123),
        'purchases' => [['purchase_line_id' => $linha, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'lot_number' => '', 'exp_date' => '']],
    ]);
    $depois = semPerdaRetrato($compra, $p, $local, $doPedido);
    expect([$depois['itens'][0]['lot_number'], $depois['itens'][0]['exp_date'], $depois['itens'][0]['mfg_date']])->toBe([null, null, '2026-11-02'])
        ->and([$depois['compra']['custom_field_1'], $depois['compra']['custom_field_4']])->toBe([null, 'C4'])
        ->and((float) $depois['compra']['additional_expense_value_1'])->toBe(0.0)
        ->and((float) $depois['compra']['final_total'])->toBe(254.0)
        ->and($depois['estoque'])->toBe(120.0);

    // Unidade vazia = unidade base: 120 soltas em vez de 10 caixas.
    semPerdaSalvar($this, $compra, ['_method' => 'PUT', 'purchases' => [[
        'purchase_line_id' => $linha, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'sub_unit_id' => '', 'quantity' => '120',
        'pp_without_discount' => semPerdaTexto(2 / 5.123), 'purchase_price' => semPerdaTexto(2 / 5.123), 'purchase_price_inc_tax' => semPerdaTexto(2.1 / 5.123), 'item_tax' => semPerdaTexto(0.1 / 5.123),
    ]]]);
    $solta = DB::table('purchase_lines')->where('id', $linha)->first();
    expect([$solta->sub_unit_id, (float) $solta->quantity, (float) $solta->purchase_price])->toBe([null, 120.0, 2.0])
        ->and(S::saldo($p, $local))->toBe(120.0);
});

it('UC-PUREDT-14 · linha de outra compra continua recusada', function () {
    [$compra] = semPerdaCompra(1.0);
    [, $q] = semPerdaCompra(1.0);
    $alheia = (int) DB::table('purchase_lines')->where('product_id', $q->productId)->whereNotNull('lot_number')->value('id');
    $this->post("/purchases/{$compra}", ['_method' => 'PUT', 'purchases' => [['purchase_line_id' => $alheia, 'product_id' => $q->productId, 'variation_id' => $q->variationId()]]])->assertStatus(422);
});

it('UC-PUREDT-15 · o comando lista a compra que ficou com sinal do defeito e não altera nada', function () {
    $registrar = fn (int $compra, float $de, float $para) => DB::table('activity_log')->insert([
        'log_name' => 'default', 'description' => 'edited', 'subject_type' => App\Transaction::class, 'subject_id' => $compra, 'business_id' => S::BIZ,
        'properties' => json_encode(['attributes' => ['final_total' => $para], 'old' => ['final_total' => $de]]), 'created_at' => now(), 'updated_at' => now(),
    ]);
    // Boa: editada, sem sinal. Estragada: 10 unidades a 24,00, total vezes o câmbio, sem o vínculo, com a data da edição.
    [$boa] = semPerdaCompra(5.123);
    $registrar($boa, 257, 257);
    [$ruim, $p, $local] = semPerdaCompra(5.123);
    S::lote($p, $local, 5, 2);
    $registrar($ruim, 257, 257 * 5.123);
    DB::table('purchase_lines')->where('transaction_id', $ruim)->update(['quantity' => 10, 'sub_unit_id' => null, 'purchase_price' => 24, 'purchase_order_line_id' => null]);
    DB::table('transactions')->where('id', $ruim)->update(['transaction_date' => now()]);
    $fotografia = fn () => [DB::table('transactions')->whereIn('id', [$boa, $ruim])->get()->toJson(), DB::table('purchase_lines')->where('transaction_id', $ruim)->get()->toJson()];
    $antes = $fotografia();

    expect(Artisan::call('compras:conferir-edicoes', ['--business' => S::BIZ]))->toBe(1);
    $saida = Artisan::output();
    $daRuim = implode("\n", preg_grep("/^\| \d+ +\| {$ruim} /", explode("\n", $saida)) ?: []);
    expect($daRuim)->toContain('faltariam 110 no estoque')->toContain('câmbio 5,123')->toContain('sem o vínculo')->toContain('data da compra igual')
        ->and(preg_grep("/^\| \d+ +\| {$boa} /", explode("\n", $saida)))->toBe([])
        ->and($fotografia())->toBe($antes);

    // Antes do período, nada a dizer.
    expect(Artisan::call('compras:conferir-edicoes', ['--business' => S::BIZ, '--desde' => now()->addDay()->toDateString()]))->toBe(0);
});

it('UC-PUREDT-21 · a tela abre com o nome do fornecedor, salvar sem mexer o mantém, e trocar grava o escolhido', function () {
    S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price', 'edit_purchase_price']);
    [$compra] = semPerdaCompra(1);
    $gravado = (int) DB::table('transactions')->where('id', $compra)->value('contact_id');
    $doBanco = fn (): int => (int) DB::table('transactions')->where('id', $compra)->value('contact_id');
    DB::table('contacts')->where('id', $gravado)->update(['name' => 'Papelaria Fictícia']);
    $c = semPerdaAbrir($this, $compra);
    expect($c['contact_id'])->toBe($gravado)->and($c['contact_name'])->toBe('Papelaria Fictícia');
    semPerdaSalvar($this, $compra, semPerdaPedido($c));
    expect($doBanco())->toBe($gravado);

    // Cadastro só com a razão social, e já inativo: continua aparecendo e continua gravado.
    DB::table('contacts')->where('id', $gravado)->update(['name' => '', 'supplier_business_name' => 'Fictícia Papéis Ltda', 'contact_status' => 'inactive']);
    $c = semPerdaAbrir($this, $compra);
    expect($c['contact_name'])->toBe('Fictícia Papéis Ltda');
    semPerdaSalvar($this, $compra, semPerdaPedido($c));
    expect($doBanco())->toBe($gravado);

    // Vazio e fornecedor de outra empresa são recusados, sem tocar no gravado.
    foreach (['', (string) S::fornecedor(99)] as $ruim) {
        $this->postJson("/purchases/{$compra}", semPerdaPedido($c, fn (array $p) => ['contact_id' => $ruim] + $p))->assertStatus(422)->assertJsonValidationErrors('contact_id');
    }
    expect($doBanco())->toBe($gravado);

    $outro = S::fornecedor();
    semPerdaSalvar($this, $compra, semPerdaPedido(semPerdaAbrir($this, $compra), fn (array $p) => ['contact_id' => (string) $outro] + $p));
    expect($doBanco())->toBe($outro);
});

it('UC-PUREDT-21 · pedido de compra e devolução abrem com o nome do fornecedor, também o cadastrado só pela razão social', function () {
    S::entrar($this, ['purchase.view', 'purchase.update', 'purchase_order.view_all', 'purchase_order.update', 'view_purchase_price']);
    [$compra] = semPerdaCompra(1);
    $f = (int) DB::table('transactions')->where('id', $compra)->value('contact_id');
    DB::table('contacts')->where('id', $f)->update(['name' => '', 'supplier_business_name' => 'Fictícia Papéis Ltda']);
    foreach (['purchase_order' => '/purchase-order/%d/edit', 'purchase_return' => '/purchase-return/edit/%d'] as $tipo => $url) {
        DB::table('transactions')->where('id', $compra)->update(['type' => $tipo, 'status' => $tipo === 'purchase_order' ? 'ordered' : 'final']);
        $html = html_entity_decode((string) $this->flushHeaders()->get(sprintf($url, $compra))->assertOk()->getContent());
        expect(preg_match('#<option[^>]*value="'.$f.'"[^>]*selected[^>]*>\s*Fictícia Papéis Ltda\s*</option>#u', $html))->toBe(1, $tipo);
    }
});

it('UC-PUREDT-20 · outra pessoa mudou a compra com a tela aberta: avisa, não grava, e grava quando a pessoa confirma', function () {
    [$compra] = semPerdaCompra(1.0);
    $m = public_path('build-inertia/manifest.json');
    $versao = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($m) ? md5_file($m) : '1'])->get("/purchases/{$compra}/edit")->assertOk()->json('props.versao');
    $corpo = ['additional_notes' => 'a minha', '_versao' => $versao] + semPerdaPedido(semPerdaAbrir($this, $compra));
    DB::table('purchase_lines')->where('transaction_id', $compra)->update(['pp_without_discount' => 7]);

    $this->flushHeaders()->post("/purchases/{$compra}", $corpo)->assertSessionHasErrors('_versao');
    expect(DB::table('transactions')->where('id', $compra)->value('additional_notes'))->not->toBe('a minha');
    semPerdaSalvar($this, $compra, ['_por_cima' => 1] + $corpo);
    expect(DB::table('transactions')->where('id', $compra)->value('additional_notes'))->toBe('a minha');
});

it('UC-PURCRE-28 · desconto maior que a compra é recusado na nova e na edição, e o estoque não muda', function () {
    $this->user = auth()->user();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $local = S::local();
    EstoqueFixture::setStock($p, 0, $local, 0);
    $compra = fn (string $desconto, float $total) => \Tests\Support\CenarioDeLojas::compra($p, 0, $local, S::fornecedor(), 10, ['discount_amount' => $desconto, 'final_total' => (string) $total]);

    $this->post('/purchases', $compra('500', -400))->assertSessionHasErrors('discount_amount');
    expect(DB::table('purchase_lines')->where('product_id', $p->productId)->exists())->toBeFalse()->and(EstoqueFixture::currentStock($p, 0, $local))->toBe(0.0);

    $this->post('/purchases', $compra('100', 0))->assertSessionHasNoErrors(); // de graça, passa
    $linha = DB::table('purchase_lines')->where('product_id', $p->productId)->sole();
    $edicao = $compra('500', -400);
    $edicao['purchases'][0]['purchase_line_id'] = $linha->id;
    $this->put("/purchases/{$linha->transaction_id}", $edicao)->assertSessionHasErrors('discount_amount');
    expect((float) DB::table('transactions')->where('id', $linha->transaction_id)->value('final_total'))->toBe(0.0);
});
