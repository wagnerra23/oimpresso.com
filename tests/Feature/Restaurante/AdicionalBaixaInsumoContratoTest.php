<?php

// @covers-us US-REST-004

declare(strict_types=1);
// Cobre UC-MODIF-08, UC-MODIF-09, UC-MODIF-10, UC-MODIF-11, UC-MODIF-12, UC-MODIF-13, UC-MODIF-14, UC-MODIF-15, UC-MODIF-16, UC-MODIF-17, UC-MODIF-18 (Restaurante/Modificadores/Index.casos.md).

use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use App\Services\Sells\CancelamentoDaVenda;
use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;

/**
 * O adicional ("bacon extra") era cobrado e não tirava nada do estoque. Agora cada opção pode ter um insumo ligado
 * (`variations.combo_variations`, o formato do kit) e a venda o baixa como linha filha do adicional, com preço zero.
 *
 * Dupla prova da REGRA MESTRE (estoque), 50 adicionais × 0,030 kg com 10 kg em estoque:
 *   Caminho 1 — conta à mão: 50 × 0,030 = 1,5 kg; 10 − 1,5 = 8,5 kg no saldo da loja.
 *   Caminho 2 — o lote de compra, outra tabela e outro código (mapPurchaseSell): `quantity_sold` tem de dar 1,5.
 *
 * Venda pelo `/pos` (SellPosController), como em SellsKitEstoqueContratoTest. Empresa fictícia 98, adversária 99
 * (ADR 0358).
 */
uses(DatabaseTransactions::class);

/** Produto com $qtd em estoque e o mesmo lastro de compra (sem lastro o store recusa por falta de compra). */
function adinProduto(object $test, float $qtd): EstoqueProduto
{
    $p = EstoqueFixture::singleProduct($test->bizId);
    EstoqueFixture::setStock($p, 0, $test->loja, $qtd);
    $quando = ['created_at' => now()->subDay(), 'updated_at' => now()->subDay()];
    $compra = (int) DB::table('transactions')->insertGetId([
        'business_id' => $test->bizId, 'type' => 'purchase', 'status' => 'received', 'location_id' => $test->loja,
        'payment_status' => 'paid', 'transaction_date' => now()->subDay(), 'total_before_tax' => 0, 'final_total' => 0,
        'created_by' => $test->user->id, 'essentials_duration' => 0,
    ] + $quando);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => $qtd,
        'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 0, 'purchase_price_inc_tax' => 0, 'item_tax' => 0,
    ] + $quando);

    return $p;
}

/** Conjunto com uma opção de adicional; `$insumo` = [variação, quantidade, unidade] ou null. */
function adinAdicional(object $test, ?array $insumo): object
{
    $quando = ['created_at' => now(), 'updated_at' => now()];
    $set = (int) DB::table('products')->insertGetId([
        'name' => 'Extras '.uniqid(), 'business_id' => $test->bizId, 'type' => 'modifier', 'tax_type' => 'inclusive',
        'sku' => 'ADIN-'.uniqid(), 'created_by' => $test->user->id,
    ] + $quando);
    $pv = (int) DB::table('product_variations')->insertGetId(['name' => 'DUMMY', 'product_id' => $set] + $quando);
    $var = (int) DB::table('variations')->insertGetId([
        'name' => 'Bacon extra', 'product_id' => $set, 'product_variation_id' => $pv, 'sub_sku' => 'ADINV-'.uniqid(),
        'default_sell_price' => 2, 'sell_price_inc_tax' => 2,
        'combo_variations' => $insumo === null ? null : json_encode([['variation_id' => $insumo[0], 'quantity' => $insumo[1], 'unit_id' => $insumo[2]]]),
    ] + $quando);

    return (object) ['set' => $set, 'variacao' => $var];
}

/**
 * Linha do pedido: $qtd pratos a 10,00 com $qtd de cada adicional a 2,00. A quantidade do adicional é a total da
 * linha, como o pos.js manda e o total cobra.
 */
function adinLinha(object $test, float $qtd, array $adicionais, array $ids = []): array
{
    $linha = [
        'product_id' => $test->prato->productId, 'variation_id' => $test->prato->variationId(), 'name' => 'prato', 'quantity' => $qtd,
        'unit_price' => 10, 'unit_price_inc_tax' => 10, 'item_tax' => 0, 'tax_id' => null, 'discount' => 0,
        'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'imei_number' => '', 'enable_stock' => 1, 'product_type' => 'single',
    ];
    if (isset($ids['prato'])) {
        $linha['transaction_sell_lines_id'] = $ids['prato'];
    }
    foreach ($adicionais as $i => $a) {
        $linha['modifier'][$i] = $a->variacao;
        $linha['modifier_set_id'][$i] = $a->set;
        $linha['modifier_price'][$i] = 2;
        $linha['modifier_quantity'][$i] = $qtd;
        if (isset($ids['adicionais'][$i])) {
            $linha['modifier_sell_line_id'][$i] = $ids['adicionais'][$i];
        }
    }

    return $linha;
}

/** Posta a venda (a prazo, sem pagamento) e devolve o id dela. */
function adinVender(object $test, float $qtd, array $adicionais, string $status = 'final'): int
{
    $total = $qtd * 10 + $qtd * 2 * count($adicionais);
    $antes = (int) DB::table('transactions')->max('id');
    $test->flushHeaders()->post('/pos', [
        'location_id' => $test->loja, 'contact_id' => $test->contato, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => $status,
        'invoice_scheme_id' => null, 'invoice_no' => '', 'pay_term_number' => '', 'pay_term_type' => 'days', 'price_group_id' => null,
        'commission_agent_id' => null, 'tax_rate_id' => null, 'vehicle_id' => null,
        'products' => [adinLinha($test, $qtd, $adicionais)],
        'payments' => [], 'payment' => [], 'is_credit_sale' => 1, 'discount_type' => 'fixed', 'discount_amount' => 0,
        'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00', 'notes' => '', 'staff_note' => '', 'is_recurring' => 0,
        'customer_secondary_address' => '', 'sell_document' => null, 'is_direct_sale' => 1, 'is_save_and_print' => 0,
        'commission_agent' => null, 'price_group' => null, 'default_price_group' => null, 'sale_note' => '', 'additional_notes' => '',
        'shipping_details' => '', 'shipping_address' => '', 'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '',
        'additional_expense_key_1' => '', 'additional_expense_value_1' => 0, 'final_total' => $total,
    ]);
    $venda = (int) DB::table('transactions')->where('business_id', $test->bizId)->where('type', 'sell')->where('id', '>', $antes)->max('id');
    expect($venda)->toBeGreaterThan(0, 'a venda não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));

    return $venda;
}

/** Salva a edição da venda pela rota da tela, com $qtd pratos e os adicionais dados. */
function adinEditar(object $test, int $venda, float $qtd, array $adicionais, string $status = 'final'): void
{
    $ids = ['prato' => (int) adinLinhas($venda)->firstWhere('parent_sell_line_id', null)->id, 'adicionais' => []];
    foreach ($adicionais as $i => $a) {
        $gravada = adinLinhas($venda)->firstWhere('variation_id', $a->variacao);
        if ($gravada !== null) {
            $ids['adicionais'][$i] = (int) $gravada->id;
        }
    }
    $test->put("/pos/{$venda}", [
        'transaction_date' => (string) DB::table('transactions')->where('id', $venda)->value('transaction_date'),
        'contact_id' => $test->contato, 'location_id' => $test->loja, 'status' => $status, 'discount_type' => 'fixed', 'discount_amount' => 0,
        'tax_rate_id' => null, 'shipping_charges' => 0, 'calcular_total_no_servidor' => 1, 'is_credit_sale' => 1,
        'products' => [adinLinha($test, $qtd, $adicionais, $ids)],
    ])->assertSessionHasNoErrors();
    expect((int) data_get(session('status'), 'success', 0))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE));
}

function adinLinhas(int $venda): \Illuminate\Support\Collection
{
    return DB::table('transaction_sell_lines')->where('transaction_id', $venda)->orderBy('id')->get();
}

/** Linhas de insumo da venda (filhas de adicional). */
function adinInsumos(int $venda): \Illuminate\Support\Collection
{
    return adinLinhas($venda)->where('children_type', 'combo')->values();
}

/** [saldo na loja, quanto saiu do lote de compra] do insumo: os dois caminhos da conta. */
function adinEstoque(object $test): array
{
    return [
        round(EstoqueFixture::currentStock($test->bacon, 0, $test->loja), 4),
        round((float) DB::table('purchase_lines')->where('variation_id', $test->bacon->variationId())->sum('quantity_sold'), 4),
    ];
}

/** Devolve $qtd do adicional da venda. Mesmo preparo do DevolucaoRmaOnda5Test: sem nota de devolução e sem prazo de edição. */
function adinDevolverAdicional(object $test, int $venda, float $qtd): void
{
    config(['nfebrasil.devolucao_pela_venda' => false, 'nfebrasil.devolucao_pela_venda_business_ids' => [],
        'fiscal.nota_credito' => false, 'fiscal.nota_credito_business_ids' => [], 'fiscal.devolucao_nfce' => false]);
    DB::table('business')->where('id', $test->bizId)->update(['transaction_edit_days' => null]);
    app(OcorrenciaDevolucaoVenda::class)->registrar(
        $test->bizId,
        $venda,
        [['sell_line_id' => (int) adinLinhas($venda)->firstWhere('children_type', 'modifier')->id, 'quantidade' => $qtd, 'resolucao' => 'devolver', 'motivo' => 'defeito', 'causa' => 'producao']],
        ['created_by' => (int) $test->user->id]
    );
}

/** Rascunho ou orçamento vira venda pelo "Converter em venda" (a rota tem o nome trocado mesmo). */
function adinConverter(object $test, int $rascunho): void
{
    $test->flushHeaders()->get("/sells/convert-to-draft/{$rascunho}")->assertRedirect();
    expect((int) data_get(session('status'), 'success', 0))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE));
}

/** Roda a venda (ou edição) que deve ser recusada e devolve o motivo; vazio se ela passou. */
function adinRecusa(Closure $acao): string
{
    try {
        $acao();
    } catch (\PHPUnit\Framework\ExpectationFailedException) {
        return (string) data_get(session('status'), 'msg', '');
    }

    return '';
}

/** Unidade que vale $fator da unidade do bacon (0,001 = grama). */
function adinUnidade(object $test, float $fator = 0.001): int
{
    return (int) DB::table('units')->insertGetId([
        'business_id' => $test->bizId, 'actual_name' => 'Grama '.uniqid(), 'short_name' => 'g', 'allow_decimal' => 1, 'base_unit_id' => $test->bacon->unitId,
        'base_unit_multiplier' => $fator, 'created_by' => $test->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Troca a composição gravada da opção; null desliga o insumo. */
function adinCadastro(object $test, object $opcao, ?float $quantidade): void
{
    DB::table('variations')->where('id', $opcao->variacao)->update(['combo_variations' => $quantidade === null ? null
        : json_encode([['variation_id' => $test->bacon->variationId(), 'quantity' => $quantidade, 'unit_id' => $test->bacon->unitId]])]);
}

/** Liga a chave da empresa "Rascunho baixa o insumo do adicional pelo cadastro atual". */
function adinPeloCadastroAtual(object $test): void
{
    $pos = json_decode((string) DB::table('business')->where('id', $test->bizId)->value('pos_settings'), true) ?: [];
    DB::table('business')->where('id', $test->bizId)->update(['pos_settings' => json_encode(['insumo_adicional_pelo_cadastro' => '1'] + $pos)]);
}

function adinTotal(int $venda): float
{
    return (float) DB::table('transactions')->where('id', $venda)->value('final_total');
}

beforeEach(function () {
    \Tests\Support\RestaurantePacote::ligar();
    if (! EstoqueFixture::schemaReady() || ! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->bizId = (int) $this->business->id;
    $this->loja = EstoqueFixture::locationId($this->bizId);
    $this->contato = (int) DB::table('contacts')->where('business_id', $this->bizId)->orderBy('id')->value('id');
    if ($this->contato === 0) {
        $this->markTestSkipped('Sem contato na empresa de teste.');
    }
    $this->user = $this->usuarioComPermissoes([
        'sell.create', 'sell.update', 'sell.view', 'direct_sell.access', 'access_all_locations', 'access_sell_return',
        'product.view', 'product.create', 'product.update', 'direct_sell.view', 'quotation.update', 'unit.delete',
    ], $this->business);
    $this->actingAs($this->user);

    // Módulo de adicionais ligado (no banco também: a sessão pode ser remontada no request) e venda sem estoque desligada.
    $pos = json_decode((string) DB::table('business')->where('id', $this->bizId)->value('pos_settings'), true) ?: [];
    DB::table('business')->where('id', $this->bizId)->update([
        'enabled_modules' => json_encode(array_values(array_unique(array_merge((array) $this->business->enabled_modules, ['modifiers'])))),
        'pos_settings' => json_encode(['allow_overselling' => 0] + $pos),
    ]);
    $sessao = \App\Business::findOrFail($this->bizId);
    $sessao->date_format = 'd/m/Y';
    $sessao->time_format = 24;
    session(['user.business_id' => $this->bizId, 'user.id' => $this->user->id, 'business' => $sessao,
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);

    $this->prato = adinProduto($this, 200);
    $this->bacon = adinProduto($this, 10);
    $this->extra = adinAdicional($this, [$this->bacon->variationId(), 0.03, $this->bacon->unitId]);
});

test('UC-MODIF-08 50 adicionais × 0,030 kg baixam 1,5 kg do insumo, no saldo e no lote, sem mudar o total', function () {
    $semInsumo = adinVender($this, 50, [adinAdicional($this, null)]);
    expect(adinEstoque($this))->toBe([10.0, 0.0]);

    $venda = adinVender($this, 50, [$this->extra]);

    expect(adinEstoque($this))->toBe([8.5, 1.5]); // 10 − 50 × 0,030
    expect(adinTotal($venda))->toBe(600.0)->toBe(adinTotal($semInsumo)); // 50 × 10 + 50 × 2

    $insumos = adinInsumos($venda);
    expect($insumos)->toHaveCount(1);
    expect((float) $insumos[0]->quantity)->toBe(1.5);
    expect([(float) $insumos[0]->unit_price, (float) $insumos[0]->unit_price_inc_tax, (float) $insumos[0]->item_tax])->toBe([0.0, 0.0, 0.0]);
    expect((int) $insumos[0]->parent_sell_line_id)->toBe((int) adinLinhas($venda)->firstWhere('children_type', 'modifier')->id);
});

test('UC-MODIF-08 a cozinha e os pedidos não mostram o insumo como item', function () {
    $venda = adinVender($this, 2, [$this->extra]);
    expect(adinLinhas($venda))->toHaveCount(3); // prato, adicional e insumo

    $pedido = app(\App\Utils\RestaurantUtil::class)->getAllOrders($this->bizId)->firstWhere('id', $venda);

    expect($pedido->sell_lines->pluck('variation_id')->map(fn ($v) => (int) $v)->all())->toBe([$this->prato->variationId(), $this->extra->variacao]);
});

test('UC-MODIF-08 a nota fiscal não leva o insumo: só o prato e o adicional, como antes', function () {
    $venda = adinVender($this, 2, [$this->extra]);

    $itens = app(\Modules\NfeBrasil\Services\NfeService::class)->linhasDaVenda($this->bizId, $venda);

    expect(array_column($itens, 'sell_line_id'))->toBe(adinLinhas($venda)->where('children_type', '<>', 'combo')->pluck('id')->map(fn ($i) => (int) $i)->values()->all())
        ->and($itens)->toHaveCount(2)
        ->and(array_sum(array_map(fn ($i) => $i['quantidade'] * $i['valor_unitario'], $itens)))->toBe(24.0); // 2 × 10 + 2 × 2
});

test('UC-MODIF-08 o insumo em grama baixa em quilo, e duas opções podem usar o mesmo insumo', function () {
    $grama = (int) DB::table('units')->insertGetId([
        'business_id' => $this->bizId, 'actual_name' => 'Grama '.uniqid(), 'short_name' => 'g', 'allow_decimal' => 1,
        'base_unit_id' => $this->bacon->unitId, 'base_unit_multiplier' => 0.001, 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $emGrama = adinAdicional($this, [$this->bacon->variationId(), 50, $grama]);

    adinVender($this, 10, [$this->extra, $emGrama]);

    expect(adinEstoque($this))->toBe([9.2, 0.8]); // 10 × 0,030 + 10 × 50 g = 0,3 + 0,5
});

test('UC-MODIF-09 adicional sem insumo ligado continua sem mexer no estoque nem criar linha', function () {
    $venda = adinVender($this, 50, [adinAdicional($this, null)]);

    expect(adinLinhas($venda))->toHaveCount(2);
    expect(adinEstoque($this))->toBe([10.0, 0.0]);
});

test('UC-MODIF-09 rascunho e orçamento não baixam; ao finalizar o rascunho, baixa uma vez', function () {
    adinVender($this, 50, [$this->extra], 'quotation');
    expect(adinEstoque($this))->toBe([10.0, 0.0]);

    $rascunho = adinVender($this, 50, [$this->extra], 'draft');
    expect(DB::table('transactions')->where('id', $rascunho)->value('status'))->toBe('draft');
    expect(adinEstoque($this))->toBe([10.0, 0.0]);

    adinEditar($this, $rascunho, 50, [$this->extra], 'final');
    expect(adinEstoque($this))->toBe([8.5, 1.5]);
    expect(adinInsumos($rascunho))->toHaveCount(1);
});

test('UC-MODIF-10 editar ajusta só a diferença, salvar sem mexer não muda nada e tirar o adicional devolve', function () {
    $venda = adinVender($this, 50, [$this->extra]);

    adinEditar($this, $venda, 50, [$this->extra]);
    expect(adinEstoque($this))->toBe([8.5, 1.5]);
    expect(adinInsumos($venda))->toHaveCount(1);

    adinEditar($this, $venda, 20, [$this->extra]);
    expect(adinEstoque($this))->toBe([9.4, 0.6]); // 20 × 0,030; voltam 0,9
    expect(adinTotal($venda))->toBe(240.0);

    adinEditar($this, $venda, 60, [$this->extra]);
    expect(adinEstoque($this))->toBe([8.2, 1.8]); // 60 × 0,030

    adinEditar($this, $venda, 60, []);
    expect(adinEstoque($this))->toBe([10.0, 0.0]);
    expect(adinInsumos($venda))->toHaveCount(0);
});

test('UC-MODIF-10 mudar o cadastro depois não mexe na proporção da venda feita, nem baixa insumo da venda antiga', function () {
    $antiga = adinAdicional($this, null);
    $vendaAntiga = adinVender($this, 10, [$antiga]);
    $venda = adinVender($this, 50, [$this->extra]);
    $novo = json_encode([['variation_id' => $this->bacon->variationId(), 'quantity' => 0.05, 'unit_id' => $this->bacon->unitId]]);
    DB::table('variations')->whereIn('id', [$antiga->variacao, $this->extra->variacao])->update(['combo_variations' => $novo]);

    adinEditar($this, $venda, 20, [$this->extra]);
    expect(adinEstoque($this))->toBe([9.4, 0.6]); // 20 × 0,030, não × 0,050

    adinEditar($this, $vendaAntiga, 5, [$antiga]);
    expect(adinEstoque($this))->toBe([9.4, 0.6]);
    expect(adinInsumos($vendaAntiga))->toHaveCount(0);
});

test('UC-MODIF-11 cancelar devolve o insumo uma vez só', function () {
    $venda = adinVender($this, 50, [$this->extra]);
    expect(adinEstoque($this))->toBe([8.5, 1.5]);

    app(CancelamentoDaVenda::class)->aplicar($this->bizId, $venda, 'teste');
    expect(adinEstoque($this))->toBe([10.0, 0.0]);

    $segunda = app(CancelamentoDaVenda::class)->aplicar($this->bizId, $venda, 'teste');
    expect($segunda['ja_estava_cancelada'])->toBeTrue();
    expect(adinEstoque($this))->toBe([10.0, 0.0]);
});

test('UC-MODIF-11 excluir a venda devolve o insumo', function () {
    $venda = adinVender($this, 50, [$this->extra]);

    $saida = app(TransactionUtil::class)->deleteSale($this->bizId, $venda);

    expect($saida['success'] ?? null)->toBeTrue((string) ($saida['msg'] ?? ''));
    expect(adinEstoque($this))->toBe([10.0, 0.0]);
});

test('UC-MODIF-11 a venda que volta a rascunho devolve o insumo', function () {
    $venda = adinVender($this, 50, [$this->extra]);
    $linhas = adinLinhas($venda);
    $ids = ['prato' => (int) $linhas[0]->id, 'adicionais' => [(int) $linhas->firstWhere('children_type', 'modifier')->id]];
    $transacao = Transaction::where('business_id', $this->bizId)->findOrFail($venda);
    $transacao->status = 'draft';
    $transacao->save();

    app(TransactionUtil::class)->createOrUpdateSellLines($transacao, [adinLinha($this, 50, [$this->extra], $ids)], $this->loja, true, 'final');

    expect(adinEstoque($this)[0])->toBe(10.0);
});

test('UC-MODIF-11 devolver 20 dos 50 adicionais traz de volta 0,6 kg do insumo', function () {
    $venda = adinVender($this, 50, [$this->extra]);
    adinDevolverAdicional($this, $venda, 20);

    expect(adinEstoque($this)[0])->toBe(9.1); // 8,5 + 20 × 0,030
    expect((float) adinInsumos($venda)[0]->quantity_returned)->toBe(0.6);
});

test('UC-MODIF-12 sem estoque do insumo e sem "vender sem estoque", a venda é recusada e nada muda', function () {
    $antes = (int) DB::table('transactions')->max('id');
    $caro = adinAdicional($this, [$this->bacon->variationId(), 1, $this->bacon->unitId]);

    try {
        adinVender($this, 11, [$caro]); // pede 11 kg, há 10
        $gravou = true;
    } catch (\PHPUnit\Framework\ExpectationFailedException) {
        $gravou = false;
    }

    expect($gravou)->toBeFalse();
    expect(DB::table('transactions')->where('business_id', $this->bizId)->where('type', 'sell')->where('id', '>', $antes)->exists())->toBeFalse();
    expect(adinEstoque($this))->toBe([10.0, 0.0]);
});

test('UC-MODIF-12 Tier 0 — insumo da empresa 99 não liga pelo cadastro, não aparece na busca e, se estiver gravado, a venda o ignora', function () {
    $outra = $this->seededSupportClientTenant();
    $alheio = EstoqueFixture::singleProduct((int) $outra->id);
    $lojaAlheia = EstoqueFixture::locationId((int) $outra->id);
    EstoqueFixture::setStock($alheio, 0, $lojaAlheia, 10);
    $nome = 'Tentativa '.uniqid();

    adinAjax($this, 'POST', '/modules/modifiers', [
        'name' => $nome, 'modifier_name' => ['Bacon'], 'modifier_price' => ['2,00'],
        'modifier_insumo' => [['variation_id' => $alheio->variationId(), 'quantity' => '0,030', 'unit_id' => $alheio->unitId]],
    ])->assertStatus(422)->assertJsonValidationErrors(['modifier_insumo.0']);
    expect(DB::table('products')->where('name', $nome)->exists())->toBeFalse();

    $sku = (string) DB::table('products')->where('id', $alheio->productId)->value('sku');
    adinAjax($this, 'GET', '/modules/modifiers/insumos?term='.$sku)->assertOk()->assertExactJson([]);

    $venda = adinVender($this, 5, [adinAdicional($this, [$alheio->variationId(), 0.03, $alheio->unitId])]);
    expect(adinInsumos($venda))->toHaveCount(0);
    expect(EstoqueFixture::totalStock($alheio))->toBe(10.0);
});

function adinAjax(object $test, string $metodo, string $url, array $dados = []): \Illuminate\Testing\TestResponse
{
    $test->flushHeaders();

    return $test->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->json($metodo, $url, $dados);
}

/** combo_variations gravado de cada opção do conjunto, por nome. */
function adinComposicao(int $conjunto): array
{
    return DB::table('variations')->where('product_id', $conjunto)->whereNull('deleted_at')->orderBy('id')->pluck('combo_variations', 'name')
        ->map(fn ($c) => $c === null ? null : json_decode((string) $c, true))->all();
}

test('UC-MODIF-13 ligar o insumo no cadastro, salvar sem mexer preserva, trocar e desligar', function () {
    $nome = 'Extras '.uniqid();
    $bacon = ['variation_id' => $this->bacon->variationId(), 'quantity' => '0,030', 'unit_id' => $this->bacon->unitId];
    adinAjax($this, 'POST', '/modules/modifiers', [
        'name' => $nome, 'modifier_name' => ['Sem insumo', 'Bacon'], 'modifier_price' => ['1,00', '2,00'],
        'modifier_insumo' => [1 => $bacon],
    ])->assertOk()->assertJson(['success' => 1]);
    $conjunto = (int) DB::table('products')->where('name', $nome)->value('id');
    $ligado = [['variation_id' => $this->bacon->variationId(), 'quantity' => 0.03, 'unit_id' => $this->bacon->unitId]];
    expect(adinComposicao($conjunto))->toEqual(['Sem insumo' => null, 'Bacon' => $ligado]);

    $opcoes = collect(adinAjax($this, 'GET', "/modules/modifiers/{$conjunto}/edit")->assertOk()->json('modificadores'))->keyBy('nome');
    expect($opcoes['Sem insumo']['insumo'])->toBeNull();
    expect([$opcoes['Bacon']['insumo']['variation_id'], $opcoes['Bacon']['insumo']['quantidade'], $opcoes['Bacon']['insumo']['unit_id']])
        ->toBe([$this->bacon->variationId(), '0,03', $this->bacon->unitId]);

    // Por referência: a tela sempre manda as opções de agora; mandar a lista velha apagaria a opção recém-criada.
    $salvar = function (array $mais) use (&$opcoes, $conjunto, $nome) {
        return adinAjax($this, 'PUT', "/modules/modifiers/{$conjunto}", [
            'name' => $nome,
            'modifier_name_edit' => $opcoes->mapWithKeys(fn ($o) => [$o['id'] => $o['nome']])->all(),
            'modifier_price_edit' => $opcoes->mapWithKeys(fn ($o) => [$o['id'] => '2,00'])->all(),
        ] + $mais);
    };

    // Sem falar de insumo, o que estava ligado fica; opção nova nasce com o insumo dela.
    $salvar(['modifier_name' => ['Dobro'], 'modifier_price' => ['4,00'], 'modifier_insumo' => [['quantity' => '0,06'] + $bacon]])
        ->assertOk()->assertJson(['success' => 1]);
    expect(adinComposicao($conjunto))->toEqual(['Sem insumo' => null, 'Bacon' => $ligado, 'Dobro' => [['quantity' => 0.06] + $ligado[0]]]);
    $opcoes = collect(adinAjax($this, 'GET', "/modules/modifiers/{$conjunto}/edit")->json('modificadores'))->keyBy('nome');

    $id = $opcoes['Bacon']['id'];
    $salvar(['modifier_insumo_edit' => [$id => ['quantity' => '0,045'] + $bacon]])->assertOk()->assertJson(['success' => 1]);
    expect(adinComposicao($conjunto)['Bacon'][0]['quantity'])->toBe(0.045);

    $salvar(['modifier_insumo_edit' => [$id => ['variation_id' => '']]])->assertOk()->assertJson(['success' => 1]);
    expect(adinComposicao($conjunto)['Bacon'])->toBeNull();
    expect(adinComposicao($conjunto)['Dobro'])->not->toBeNull();
});

test('UC-MODIF-13 quantidade ambígua, zero, unidade de outro produto e produto sem estoque voltam erro no campo', function (string $caso) {
    $semEstoque = EstoqueFixture::singleProduct($this->bizId, false);
    $outraUnidade = (int) DB::table('units')->insertGetId([
        'business_id' => $this->bizId, 'actual_name' => 'Metro '.uniqid(), 'short_name' => 'm', 'allow_decimal' => 1,
        'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $certo = ['variation_id' => $this->bacon->variationId(), 'quantity' => '0,030', 'unit_id' => $this->bacon->unitId];
    $insumo = [
        'ponto decimal' => ['quantity' => '0.030'] + $certo,
        'zero' => ['quantity' => '0,000'] + $certo,
        'vazia' => ['quantity' => ''] + $certo,
        'unidade alheia' => ['unit_id' => $outraUnidade] + $certo,
        'sem controle de estoque' => ['variation_id' => $semEstoque->variationId()] + $certo,
    ][$caso];

    adinAjax($this, 'POST', '/modules/modifiers', [
        'name' => 'Erro', 'modifier_name' => ['Bacon'], 'modifier_price' => ['2,00'], 'modifier_insumo' => [$insumo],
    ])->assertStatus(422)->assertJsonValidationErrors(['modifier_insumo.0']);
})->with(['ponto decimal', 'zero', 'vazia', 'unidade alheia', 'sem controle de estoque']);

test('UC-MODIF-13 a busca devolve o insumo com a unidade e pede permissão de cadastro', function () {
    $sku = (string) DB::table('products')->where('id', $this->bacon->productId)->value('sku');
    $achados = adinAjax($this, 'GET', '/modules/modifiers/insumos?term='.$sku)->assertOk()->json();
    expect($achados)->toHaveCount(1);
    expect($achados[0]['variation_id'])->toBe($this->bacon->variationId());
    expect(array_column($achados[0]['unidades'], 'id'))->toContain($this->bacon->unitId);

    $soVe = $this->usuarioComPermissoes(['product.view'], $this->business);
    $this->actingAs($soVe);
    session(['user.id' => $soVe->id]);
    adinAjax($this, 'GET', '/modules/modifiers/insumos?term='.$sku)->assertForbidden();
});

test('UC-MODIF-13 insumo que deixou de controlar estoque: renomear pela tela antiga funciona, e não dá para escolher outro assim', function () {
    $nome = 'Extras '.uniqid();
    $bacon = ['variation_id' => $this->bacon->variationId(), 'quantity' => '0,030', 'unit_id' => $this->bacon->unitId];
    adinAjax($this, 'POST', '/modules/modifiers', [
        'name' => $nome, 'modifier_name' => ['Bacon'], 'modifier_price' => ['2,00'], 'modifier_insumo' => [$bacon],
    ])->assertOk()->assertJson(['success' => 1]);
    $conjunto = (int) DB::table('products')->where('name', $nome)->value('id');
    $id = (int) DB::table('variations')->where('product_id', $conjunto)->value('id');
    DB::table('products')->where('id', $this->bacon->productId)->update(['enable_stock' => 0]);

    // A Blade reenvia o insumo de toda opção, mexido ou não.
    $salvar = fn (string $novo, array $insumo) => adinAjax($this, 'PUT', "/modules/modifiers/{$conjunto}", [
        'name' => $novo, 'modifier_name_edit' => [$id => 'Bacon'], 'modifier_price_edit' => [$id => '2,00'], 'modifier_insumo_edit' => [$id => $insumo],
    ]);
    $salvar($nome.' B', ['quantity' => '0,03'] + $bacon)->assertOk()->assertJson(['success' => 1]);
    expect(DB::table('products')->where('id', $conjunto)->value('name'))->toBe($nome.' B');
    expect(adinComposicao($conjunto)['Bacon'])->toEqual([['variation_id' => $this->bacon->variationId(), 'quantity' => 0.03, 'unit_id' => $this->bacon->unitId]]);

    $salvar($nome, ['quantity' => '0,04'] + $bacon)->assertOk()->assertJson(['success' => 1]);
    expect(adinComposicao($conjunto)['Bacon'][0]['quantity'])->toBe(0.04);

    $outro = EstoqueFixture::singleProduct($this->bizId, false);
    $salvar($nome, ['variation_id' => $outro->variationId()] + $bacon)->assertStatus(422)->assertJsonValidationErrors(["modifier_insumo_edit.{$id}"]);
    expect(adinComposicao($conjunto)['Bacon'][0]['variation_id'])->toBe($this->bacon->variationId());
});

test('UC-MODIF-14 unidade usada na composição de adicional ou de kit não é excluída; a livre sai', function (string $tipo) {
    $grama = adinUnidade($this);
    $usa = adinAdicional($this, [$this->bacon->variationId(), 30, (string) $grama]); // o kit grava a unidade como texto
    DB::table('products')->where('id', $usa->set)->update(['type' => $tipo]);
    $nome = (string) DB::table('products')->where('id', $usa->set)->value('name');

    $r = adinAjax($this, 'DELETE', "/units/{$grama}")->assertOk();
    expect($r->json('success'))->toBeFalse()->and((string) $r->json('msg'))->toContain($nome);
    expect(DB::table('units')->where('id', $grama)->whereNull('deleted_at')->exists())->toBeTrue();

    // Tier 0: composição da 99 com o mesmo número de unidade não segura a exclusão na 98.
    $livre = adinUnidade($this);
    $outra = (object) ['bizId' => (int) $this->seededSupportClientTenant()->id, 'user' => $this->user];
    adinAdicional($outra, [$this->bacon->variationId(), 30, $livre]);
    expect(adinAjax($this, 'DELETE', "/units/{$livre}")->json('success'))->toBeTrue();
})->with(['adicional' => ['modifier'], 'kit' => ['combo']]);

test('UC-MODIF-14 unidade que já não existe: a venda é recusada com motivo, em vez de baixar 1.500 kg', function () {
    $grama = adinUnidade($this);
    $emGrama = adinAdicional($this, [$this->bacon->variationId(), 30, $grama]);
    $antiga = adinVender($this, 50, [$emGrama]);
    expect(adinEstoque($this))->toBe([8.5, 1.5]); // 50 × 30 g = 1.500 g = 1,5 kg

    DB::table('units')->where('id', $grama)->update(['deleted_at' => now()]);
    // Com venda sem estoque ligada, nada mais seguraria os 1.500 kg.
    $pos = json_decode((string) DB::table('business')->where('id', $this->bizId)->value('pos_settings'), true) ?: [];
    DB::table('business')->where('id', $this->bizId)->update(['pos_settings' => json_encode(['allow_overselling' => 1] + $pos)]);

    expect(adinRecusa(fn () => adinVender($this, 50, [$emGrama])))->toContain('unidade do insumo');
    expect(adinEstoque($this))->toBe([8.5, 1.5]);

    // A venda já feita segue pela proporção gravada nela.
    adinEditar($this, $antiga, 20, [$emGrama]);
    expect(adinEstoque($this))->toBe([9.4, 0.6]);
});

test('UC-MODIF-15 na cópia, o insumo aponta para o adicional da cópia, e devolver 20 traz 0,6 kg', function (string $de, string $rota, array $vendida, float $devolvida) {
    $origem = adinVender($this, 50, [$this->extra], $de);
    $this->flushHeaders()->get("{$rota}/{$origem}")->assertRedirect();
    $copia = (int) DB::table('transactions')->where('business_id', $this->bizId)->where('duplicated_from_id', $origem)->value('id');
    expect($copia)->toBeGreaterThan(0);

    $linhas = adinLinhas($copia);
    $adicional = $linhas->firstWhere('children_type', 'modifier');
    expect($linhas)->toHaveCount(3);
    expect((int) $adicional->parent_sell_line_id)->toBe((int) $linhas->firstWhere('variation_id', $this->prato->variationId())->id);
    expect((int) adinInsumos($copia)[0]->parent_sell_line_id)->toBe((int) $adicional->id);

    adinConverter($this, $copia);
    expect(adinEstoque($this))->toBe($vendida);

    adinDevolverAdicional($this, $copia, 20);
    expect(adinEstoque($this)[0])->toBe($devolvida); // + 20 × 0,030
})->with([
    'orçamento' => ['quotation', '/sells/copy-quotation', [8.5, 1.5], 9.1],
    'venda' => ['final', '/sells/duplicate', [7.0, 3.0], 7.6], // a original também saiu: 10 − 1,5 − 1,5
]);

test('UC-MODIF-16 o insumo guardado para um cliente não sai como adicional, na venda nem no rascunho finalizado', function () {
    app(\App\Services\Loja\RegrasDaLoja::class)->definir($this->bizId, 'peca_de_outra_loja', true);
    DB::table('stock_reservations')->insert(['business_id' => $this->bizId, 'transaction_id' => 0, 'product_id' => $this->bacon->productId,
        'variation_id' => $this->bacon->variationId(), 'location_id' => $this->loja, 'qty_reserved' => 9, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

    // 10 kg, 9 guardados, livre 1: 50 adicionais pedem 1,5; 30 pedem 0,9.
    expect(adinRecusa(fn () => adinVender($this, 50, [$this->extra])))->toContain('guardada')->toContain('livre: 1');
    expect(adinEstoque($this))->toBe([10.0, 0.0]);
    adinVender($this, 30, [$this->extra]);
    expect(adinEstoque($this))->toBe([9.1, 0.9]);

    $rascunho = adinVender($this, 50, [$this->extra], 'draft');
    expect(adinRecusa(fn () => adinEditar($this, $rascunho, 50, [$this->extra])))->toContain('guardada');
    expect(DB::table('transactions')->where('id', $rascunho)->value('status'))->toBe('draft');
    expect(adinEstoque($this))->toBe([9.1, 0.9]);
});

test('UC-MODIF-17 rascunho que vira venda: sem a chave baixa a quantidade do dia; com ela, a do cadastro atual', function (string $caminho, bool $atual, array $esperado) {
    $rascunho = adinVender($this, 50, [$this->extra], 'draft');
    adinCadastro($this, $this->extra, 0.05);
    if ($atual) {
        adinPeloCadastroAtual($this);
    }

    $caminho === 'editar' ? adinEditar($this, $rascunho, 50, [$this->extra]) : adinConverter($this, $rascunho);

    expect(adinEstoque($this))->toBe($esperado);
    expect(adinInsumos($rascunho))->toHaveCount(1);
    expect((float) adinInsumos($rascunho)[0]->quantity)->toBe($esperado[1]);
    expect(adinTotal($rascunho))->toBe(600.0);
})->with([
    'editar, do dia' => ['editar', false, [8.5, 1.5]], // 50 × 0,030
    'editar, atual' => ['editar', true, [7.5, 2.5]], // 50 × 0,050
    'converter, do dia' => ['converter', false, [8.5, 1.5]],
    'converter, atual' => ['converter', true, [7.5, 2.5]],
]);

test('UC-MODIF-17 com a chave, insumo desligado depois não sai, ligado depois sai, e a venda já feita não muda', function () {
    adinPeloCadastroAtual($this);
    $desligou = adinVender($this, 50, [$this->extra], 'draft');
    adinCadastro($this, $this->extra, null);
    adinConverter($this, $desligou);
    expect(adinEstoque($this))->toBe([10.0, 0.0]);
    expect(adinInsumos($desligou))->toHaveCount(0);

    $semInsumo = adinAdicional($this, null);
    $ligou = adinVender($this, 50, [$semInsumo], 'draft');
    adinCadastro($this, $semInsumo, 0.03);
    adinConverter($this, $ligou);
    expect(adinEstoque($this))->toBe([8.5, 1.5]);

    adinCadastro($this, $semInsumo, 0.05);
    adinEditar($this, $ligou, 20, [$semInsumo]);
    expect(adinEstoque($this))->toBe([9.4, 0.6]); // 20 × 0,030, a proporção da venda
});

/** Custo guardado por unidade: do prato e do kg de bacon. O adicional não tem compra, então não tem custo. */
function adinCustos(object $test, int $venda, float $prato, float $bacon): Transaction
{
    foreach ([$test->prato->variationId() => $prato, $test->bacon->variationId() => $bacon] as $variacao => $custo) {
        DB::table('transaction_sell_lines')->where('transaction_id', $venda)->where('variation_id', $variacao)->update(['custo_previsto' => $custo]);
    }
    DB::table('transaction_sell_lines')->where('transaction_id', $venda)->where('children_type', 'modifier')->update(['custo_previsto' => null]);

    return Transaction::where('business_id', $test->bizId)->findOrFail($venda);
}

test('UC-MODIF-18 a margem mínima conta a venda do adicional junto do custo do insumo', function () {
    $margem = fn (Transaction $t) => \App\Observers\TransactionMargemMinimaObserver::margem($t);
    $venda = adinCustos($this, adinVender($this, 50, [$this->extra], 'draft'), 6, 40);

    // Caminho 1: receita 50 × 10 + 50 × 2 = 600; custo 50 × 6 + 1,5 × 40 = 360; (600 − 360) / 600. Antes: (500 − 360) / 500 = 28%.
    // Caminho 2: lucro do prato 50 × (10 − 6) = 200, do adicional 50 × (2 − 0,030 × 40) = 40; 240 / 600.
    expect($margem($venda))->toBe(40.0)->toBe(round((50 * (10 - 6) + 50 * (2 - 0.03 * 40)) / 600 * 100, 1));

    $venda->discount_type = 'fixed';
    $venda->discount_amount = 60;
    expect($margem($venda))->toBe(33.3); // (540 − 360) / 540

    // Sem insumo ligado, a conta é a de sempre: só o prato, que tem custo. (500 − 350) / 500.
    expect($margem(adinCustos($this, adinVender($this, 50, [adinAdicional($this, null)], 'draft'), 7, 40)))->toBe(30.0);
});

test('UC-MODIF-18 o orçamento de 40% converte com mínimo de 35%; pelo cadastro atual, com mais insumo, a margem de 33,3% recusa', function () {
    if (! Schema::hasColumn('fsm_modelos_empresa', 'margem_minima_pct')) {
        $this->markTestSkipped('Coluna margem_minima_pct ausente.');
    }
    DB::table('fsm_modelos_empresa')->updateOrInsert(['business_id' => $this->bizId], ['modelo' => 'cv-pequena', 'margem_minima_pct' => 35, 'updated_at' => now()]);
    $primeiro = (int) adinCustos($this, adinVender($this, 50, [$this->extra], 'draft'), 6, 40)->id;
    $segundo = (int) adinCustos($this, adinVender($this, 50, [$this->extra], 'draft'), 6, 40)->id;

    adinConverter($this, $primeiro);
    expect(adinEstoque($this))->toBe([8.5, 1.5]);

    // 50 × 0,050 × 40 = 100 de insumo: (600 − 400) / 600 = 33,3%.
    adinPeloCadastroAtual($this);
    adinCadastro($this, $this->extra, 0.05);
    expect(adinRecusa(fn () => adinConverter($this, $segundo)))->toContain('33,3%');
    expect(DB::table('transactions')->where('id', $segundo)->value('status'))->toBe('draft');
    expect((float) adinInsumos($segundo)[0]->quantity)->toBe(1.5); // a recusa desfaz a troca
    expect(adinEstoque($this))->toBe([8.5, 1.5]);
});
