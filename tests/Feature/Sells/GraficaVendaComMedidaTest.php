<?php

// @covers-us US-SELL-081

declare(strict_types=1);
// Cobre UC-V417, UC-V420, UC-V467 e UC-SCAIXA-16 (resources/js/Pages/Sells/CreateV3.casos.md) na venda por medida que já nasce final.

use App\Business;
use App\Http\Controllers\SellsV3Controller;
use App\Services\Sells\BaseEdicaoVendaV3;
use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Sells\MedidasDaLinhaV3;
use App\Services\Sells\OrdemDeEntregaDaVendaEmPdf;
use App\Transaction;
use App\Utils\CashRegisterUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\SeparacaoNotasDaVenda;
use Tests\Support\EstoqueFixture;

/**
 * Venda de balcão por medida, da tela à nota: o que a gráfica faz todo dia, sem orçamento antes.
 *
 * Empresa fictícia 98 (ADR 0358), pelas rotas que a tela chama (POST e PUT /pos). A nota é só a prévia
 * (`previaXml`): nada é assinado nem vai à SEFAZ.
 *
 * CONTA À MÃO (independente do código):
 *   lona    3 peças de 2,37 × 0,73 m = 3 × 1,7301 = 5,1903 → 5,190 m² (3 casas, como o orçamento: UC-V464); a R$ 50,00 = 259,50
 *   adesivo 2 peças de 1,00 × 0,50 m = 1,0000 m²; a R$ 80,00 = 80,00 · as duas = 339,50
 *   lona com preço digitado de 47,50 = 246,525 → 246,53
 *   desconto de 19,50 nas duas = 320,00
 */
uses(DatabaseTransactions::class);

const GVM_LONA = ['pecas' => 3, 'altura' => 0.73, 'largura' => 2.37, 'area' => 5.19];
const GVM_ADESIVO = ['pecas' => 2, 'altura' => 0.5, 'largura' => 1.0, 'area' => 1.0];

function gvmProduto(object $t, string $nome, float $estoque): object
{
    $p = EstoqueFixture::singleProduct($t->biz);
    DB::table('products')->where('id', $p->productId)->update(['name' => $nome, 'ncm' => '49111090']);
    EstoqueFixture::setStock($p, 0, $t->loc, $estoque);
    $compra = (int) DB::table('transactions')->insertGetId([
        'business_id' => $t->biz, 'type' => 'purchase', 'status' => 'received', 'location_id' => $t->loc, 'payment_status' => 'paid',
        'transaction_date' => now()->subDays(3), 'total_before_tax' => 0, 'final_total' => 0, 'created_by' => $t->user->id,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'], 'quantity' => $estoque,
        'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0, 'purchase_price' => 0, 'purchase_price_inc_tax' => 0, 'item_tax' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return $p;
}

/** Linha no formato que a V3 manda (gravacao-dominio.ts::montarPayloadVenda). */
function gvmLinha(object $p, float|string $area, float|string $preco, array $extra = []): array
{
    return $extra + [
        'product_id' => $p->productId, 'variation_id' => (int) $p->variations[0]['variation_id'], 'name' => 'x', 'variation' => null, 'sku' => 'x',
        'quantity' => $area, 'unit_price' => $preco, 'unit_price_inc_tax' => $preco, 'discount' => 0, 'discount_type' => 'percentage',
        'line_discount_type' => 'percentage', 'line_discount_amount' => 0, 'imei_number' => '', 'item_tax' => 0, 'tax_id' => null,
        'enable_stock' => 1, 'product_type' => 'single',
    ];
}

function gvmVender(object $t, array $linhas, array $producao, float $total, float $dinheiro, array $extra = []): int
{
    $antes = (int) DB::table('transactions')->max('id');
    $t->postJson('/pos', array_merge([
        'location_id' => $t->loc, 'contact_id' => $t->cliente, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final', 'invoice_no' => '',
        'pay_term_number' => '', 'pay_term_type' => 'days', 'sinal_minimo_pct' => null, 'commission_agent' => null, 'price_group' => null,
        'default_price_group' => null, 'tax_rate_id' => null, 'vehicle_id' => null, 'products' => $linhas,
        'payment' => [['amount' => $dinheiro, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']],
        'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00', 'sale_note' => '', 'additional_notes' => '',
        'staff_note' => '', 'is_recurring' => 0, 'customer_secondary_address' => '', 'shipping_details' => '', 'shipping_address' => '',
        'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '', 'is_direct_sale' => 1, 'is_save_and_print' => 0,
        'final_total' => $total, 'origem_tela' => 'venda_v3', 'producao_linhas' => $producao,
    ], $extra));
    $id = (int) DB::table('transactions')->where('business_id', $t->biz)->where('type', 'sell')->where('id', '>', $antes)->value('id');
    expect($id)->toBeGreaterThan(0, 'a venda não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));

    return $id;
}

/** Dinheiro que o fechamento do turno espera na gaveta. */
function gvmGaveta(int $turno): float
{
    $d = app(CashRegisterUtil::class)->getRegisterDetails($turno);

    return round((float) $d->cash_in_hand + (float) $d->total_cash - (float) $d->total_cash_refund - (float) $d->total_cash_expense, 2);
}

/** @return array{itens: list<array{q: string, u: string, un: string, total: string}>, pago: array<string, string>, prod: string, desc: string, outro: string, nota: string} */
function gvmNota(int $venda): array
{
    $svc = new class(\Mockery::mock(CertificadoService::class)) extends NfeService
    {
        public string $xml = '';

        public function emitir(int $businessId, array $dadosNfe): NfeEmissao
        {
            $this->xml = $this->previaXml($businessId, ['emit' => [
                'uf' => 'SC', 'cod_municipio' => '4218707', 'municipio' => 'TUBARAO', 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA',
                'nome_fantasia' => 'TESTE', 'ie' => '251040852', 'crt' => 1, 'logradouro' => 'RUA B', 'numero_end' => '1', 'bairro' => 'CENTRO',
                'cep' => '88701000', 'ambiente' => 2,
            ]] + $dadosNfe);

            return new NfeEmissao();
        }
    };
    $svc->emitirParaTransaction(Transaction::findOrFail($venda), '55');
    $xml = simplexml_load_string(preg_replace('/xmlns="[^"]+"/', '', $svc->xml));
    $itens = [];
    foreach ($xml->xpath('//det/prod') as $p) {
        $itens[] = ['q' => (string) $p->qCom, 'un' => (string) $p->uCom, 'u' => rtrim(rtrim((string) $p->vUnCom, '0'), '.'), 'total' => (string) $p->vProd];
    }
    $t = $xml->xpath('//ICMSTot')[0];

    $pago = [];
    foreach ($xml->xpath('//detPag') as $p) {
        $pago[(string) $p->tPag] = (string) $p->vPag;
    }

    return ['itens' => $itens, 'pago' => $pago, 'prod' => (string) $t->vProd, 'desc' => (string) $t->vDesc, 'outro' => (string) $t->vOutro, 'nota' => (string) $t->vNF];
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    Http::fake();
    Queue::fake();
    config(['feature-flags.forced_on' => SellsV3Controller::FLAG_GRAVAR]);
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    expect($this->biz)->toBe(98);
    $this->loc = EstoqueFixture::locationId($this->biz, '-GVM');
    DB::table('business_locations')->where('id', $this->loc)->update(['state' => 'SC']);
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->delete();
    DB::table('nfe_business_configs')->insert([
        'business_id' => $this->biz, 'regime' => 'simples', 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5102', 'csosn' => '102']),
    ]);
    $this->user = $this->usuarioComPermissoes([
        'sell.create', 'sell.view', 'sell.update', 'sell.payments', 'edit_sell_payment', 'direct_sell.access', 'direct_sell.view', 'direct_sell.update',
        'view_cash_register', 'close_cash_register', 'access_all_locations', 'edit_product_price_from_sale_screen', 'edit_product_discount_from_sale_screen',
    ], $empresa);
    $this->cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente Fictícia GVM', 'mobile' => '48900000000', 'contact_id' => 'GVM-'.uniqid(),
        'tax_number' => '529.982.247-25', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', // pii-allowlist (documento fictício)
        'address_line_1' => 'Rua D', 'numero' => '5', 'neighborhood' => 'Centro', 'zip_code' => '88701000',
        'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $business = Business::findOrFail($this->biz);
    $business->date_format = 'd/m/Y';
    $business->time_format = 24;
    $this->actingAs($this->user);
    session([
        'user' => ['id' => (int) $this->user->id, 'business_id' => $this->biz], 'user.id' => (int) $this->user->id, 'user.business_id' => $this->biz, 'business' => $business,
        'currency' => ['id' => (int) $business->currency_id, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
    $this->lona = gvmProduto($this, 'Lona 440 g', 50);
    $this->adesivo = gvmProduto($this, 'Adesivo vinil', 50);
});

it('UC-V417 [V0] duas peças de medidas diferentes, em dinheiro: venda, estoque, gaveta e nota têm a mesma conta', function () {
    $this->post('/cash-register', ['amount' => '100,00', 'location_id' => $this->loc])->assertRedirect();
    $turno = (int) DB::table('cash_registers')->where('business_id', $this->biz)->where('user_id', $this->user->id)->where('status', 'open')->value('id');

    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50), gvmLinha($this->adesivo, 1, 80)], [GVM_LONA, GVM_ADESIVO], 339.50, 339.50);

    $v = DB::table('transactions')->where('id', $venda)->first();
    expect([$v->status, $v->payment_status, (float) $v->final_total])->toBe(['final', 'paid', 339.50]);
    $medidas = array_values(MedidasDaLinhaV3::daVenda($this->biz, $venda));
    expect($medidas)->toHaveCount(2);
    expect($medidas[0])->toMatchArray(GVM_LONA);
    expect($medidas[1])->toMatchArray(GVM_ADESIVO);
    expect(round(EstoqueFixture::currentStock($this->lona, 0, $this->loc), 4))->toBe(44.81);
    expect(EstoqueFixture::currentStock($this->adesivo, 0, $this->loc))->toBe(49.0);
    expect(gvmGaveta($turno))->toBe(439.50);

    expect(gvmNota($venda))->toMatchArray(['prod' => '339.50', 'desc' => '0.00', 'outro' => '0.00', 'nota' => '339.50']);
    expect(array_map(fn ($i) => [$i['q'], $i['u'], $i['total']], gvmNota($venda)['itens']))->toBe([['5.1900', '50', '259.50'], ['1.0000', '80', '80.00']]);
});

it('UC-V384 [V0] preço digitado na linha: vale o da venda, e o cadastro do produto não muda', function () {
    $antes = DB::table('variations')->where('product_id', $this->lona->productId)->value('sell_price_inc_tax');
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 47.5)], [GVM_LONA], 246.53, 246.53);

    expect((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(246.53);
    expect(DB::table('variations')->where('product_id', $this->lona->productId)->value('sell_price_inc_tax'))->toBe($antes);
    expect(gvmNota($venda))->toMatchArray(['prod' => '246.53', 'nota' => '246.53']);
});

it('UC-V417 [V0] a prazo e com desconto: não entra na gaveta, fica a receber e a nota leva o desconto', function () {
    $this->post('/cash-register', ['amount' => '100,00', 'location_id' => $this->loc])->assertRedirect();
    $turno = (int) DB::table('cash_registers')->where('business_id', $this->biz)->where('user_id', $this->user->id)->where('status', 'open')->value('id');

    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50), gvmLinha($this->adesivo, 1, 80)], [GVM_LONA, GVM_ADESIVO], 320, 0,
        ['discount_amount' => 19.50, 'pay_term_number' => 30]);

    $v = DB::table('transactions')->where('id', $venda)->first();
    expect([(float) $v->final_total, $v->payment_status, (int) $v->pay_term_number])->toBe([320.0, 'due', 30]);
    expect(gvmGaveta($turno))->toBe(100.0);
    expect(gvmNota($venda))->toMatchArray(['prod' => '339.50', 'desc' => '19.50', 'nota' => '320.00']);
});

it('UC-V420 [V0] mudar a medida de uma venda a prazo refaz total, estoque e nota', function () {
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50), gvmLinha($this->adesivo, 1, 80)], [GVM_LONA, GVM_ADESIVO], 339.50, 0, ['pay_term_number' => 30]);
    $ids = DB::table('transaction_sell_lines')->where('transaction_id', $venda)->orderBy('id')->pluck('id')->all();
    $nova = ['pecas' => 2, 'altura' => 0.73, 'largura' => 2.37, 'area' => 3.46]; // 2 × 1,7301 → 3,460; × 50 = 173,00; mais 80,00 = 253,00
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');
    $linha = fn ($p, $area, $preco, $id) => gvmLinha($p, $pt($area), $pt($preco), ['transaction_sell_lines_id' => $id, 'discount' => $pt(0), 'line_discount_amount' => $pt(0)]);

    $this->put("/pos/{$venda}", array_merge(app(BaseEdicaoVendaV3::class)->daVenda(Transaction::findOrFail($venda)), [
        'discount_type' => 'fixed', 'discount_amount' => 0, 'shipping_charges' => 0, 'sale_note' => '', 'additional_notes' => '', 'staff_note' => '',
        'commission_agent' => null, 'price_group' => null, 'default_price_group' => null, 'pay_term_number' => '30', 'pay_term_type' => 'days',
        'final_total' => 253.0, 'round_off_amount' => 0, 'origem_tela' => 'venda_v3', 'status' => 'final', 'invoice_no' => '',
        'products' => [$linha($this->lona, 3.46, 50, $ids[0]), $linha($this->adesivo, 1, 80, $ids[1])], 'producao_linhas' => [$nova, GVM_ADESIVO],
        'is_credit_sale' => 1,
    ]));

    expect((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(253.0, json_encode(session('status'), JSON_UNESCAPED_UNICODE));
    expect(MedidasDaLinhaV3::daLinha($this->biz, (int) $ids[0]))->toMatchArray($nova);
    expect(round(EstoqueFixture::currentStock($this->lona, 0, $this->loc), 4))->toBe(46.54);
    expect(gvmNota($venda))->toMatchArray(['prod' => '253.00', 'desc' => '0.00', 'nota' => '253.00']);
});

it('UC-VCAN-01 [V0] cancelar a venda por medida devolve o m² inteiro ao estoque', function () {
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['pay_term_number' => 30]);
    expect(round(EstoqueFixture::currentStock($this->lona, 0, $this->loc), 4))->toBe(44.81);
    app(CancelamentoDaVenda::class)->aplicar($this->biz, $venda, 'Cliente desistiu da compra');

    expect(DB::table('transactions')->where('id', $venda)->value('status'))->toBe('cancelled');
    expect(EstoqueFixture::currentStock($this->lona, 0, $this->loc))->toBe(50.0);
});

it('UC-V460 [V0] Pix quita a venda, não entra na gaveta de dinheiro e sai como Pix (código 20) na nota; boleto não é oferecido', function () {
    DB::table('business')->where('id', $this->biz)->update(['custom_labels' => json_encode(['payments' => ['custom_pay_4' => 'Vale troca', 'custom_pay_5' => 'Boleto loja']])]);
    $props = $this->get('/sells/create-v3')->assertOk()->viewData('page')['props'];
    expect($props['gravacao']['formasDePagamento'])->toBe([
        ['codigo' => 'bank_transfer', 'nome' => 'Transferência'], ['codigo' => 'custom_pay_1', 'nome' => 'PIX'], ['codigo' => 'custom_pay_4', 'nome' => 'Vale troca'],
    ]);
    $this->post('/cash-register', ['amount' => '100,00', 'location_id' => $this->loc])->assertRedirect();
    $turno = (int) DB::table('cash_registers')->where('business_id', $this->biz)->where('user_id', $this->user->id)->where('status', 'open')->value('id');

    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, [
        'payment' => [['amount' => 259.50, 'method' => 'custom_pay_1', 'paid_on' => '', 'account_id' => null, 'note' => '']],
    ]);
    expect(DB::table('transactions')->where('id', $venda)->value('payment_status'))->toBe('paid');
    expect(gvmGaveta($turno))->toBe(100.0);
    expect(gvmNota($venda)['pago'])->toBe([20 => '259.50']);
});

it('UC-V464 [V0] a mesma medida custa o mesmo no orçamento da gráfica e na venda: 259,50, e a área em 3 casas bate com a conta em inteiros', function () {
    $conta = fn (int $pecas, float $altura, float $largura, float $preco) => app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-12-31', 'validade_dias' => 10, 'cliente_id' => $this->cliente, 'itens' => [
        ['descricao' => 'Lona', 'largura_m' => $largura, 'altura_m' => $altura, 'quantidade' => $pecas, 'preco_unitario_m2' => $preco],
    ]], $this->biz)['itens'][0];
    $doOrcamento = $conta(3, 0.73, 2.37, 50);
    expect([(float) $doOrcamento['area_m2'], (float) $doOrcamento['subtotal']])->toBe([5.19, 259.5]);

    // O mesmo sorteio e a mesma conta em inteiros do teste da tela (sells-v3-centavo-e-tres-casas.test.tsx).
    $n = 7;
    $sorteia = function (int $max) use (&$n): int {
        $n = ($n * 48271) % 2147483647;

        return $n % $max + 1;
    };
    for ($i = 0; $i < 300; $i++) {
        [$p, $a, $l] = [$sorteia(40), $sorteia(6000), $sorteia(6000)]; // peças e milímetros
        $milesimos = intdiv($p * $a * $l + 500, 1000);
        $item = $conta($p, $a / 1000, $l / 1000, 12.50);
        expect((float) $item['area_m2'])->toBe((float) ($milesimos / 1000), "{$p} × {$a} × {$l} mm")
            ->and((float) $item['subtotal'])->toBe((float) (intdiv($milesimos * 1250 + 500, 1000) / 100), "{$p} × {$a} × {$l} mm a 12,50");
    }
});

it('UC-V465 [V0] três linhas de meio centavo: o papel soma o que mostra, e a nota e o título têm o mesmo total, sem desconto inventado', function () {
    // À mão: 0,31 × 0,50 = 0,155 m² a R$ 45,00 = 6,975 → 6,98 em cada linha; 3 × 6,98 = 20,94.
    gvmLigarOrdem($this);
    $peca = ['pecas' => 1, 'altura' => 0.5, 'largura' => 0.31, 'area' => 0.155];
    $linha = gvmLinha($this->lona, 0.155, 45);
    $venda = gvmVender($this, [$linha, $linha, $linha], [$peca, $peca, $peca], 20.94, 0, ['pay_term_number' => 30]);
    expect(gvmNota($venda))->toMatchArray(['prod' => '20.94', 'desc' => '0.00', 'outro' => '0.00', 'nota' => '20.94']);
    expect(gvmPapel($venda))->toContain('R$ 6,98')->toContain('Total R$ 20,94')->toContain('Falta receber R$ 20,94')->not->toContain('Outros valores');
    expect((float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_id', $venda)->sum('valor_total'))->toBe(20.94);
});

it('UC-V465 [V0] linha com 10% de desconto e linha com R$ 1,00 por m²: papel, nota e venda fecham no centavo', function () {
    // À mão: 5,190 × 47,50 = 246,525 − 10% (24,6525) = 221,8725 → 221,87 · 0,155 × (45,00 − 1,00) = 6,82 · soma 228,69.
    gvmLigarOrdem($this);
    $peca = ['pecas' => 1, 'altura' => 0.5, 'largura' => 0.31, 'area' => 0.155];
    $venda = gvmVender($this, [
        gvmLinha($this->lona, 5.19, 47.5, ['discount' => 10, 'line_discount_amount' => 10]),
        gvmLinha($this->lona, 0.155, 45, ['discount' => 1, 'line_discount_amount' => 1, 'discount_type' => 'fixed', 'line_discount_type' => 'fixed']),
    ], [GVM_LONA, $peca], 228.69, 228.69);
    expect(gvmNota($venda)['nota'])->toBe('228.69');
    expect(gvmPapel($venda))->toContain('R$ 221,87')->toContain('R$ 6,82')->toContain('Total R$ 228,69')->not->toContain('Outros valores');
});

it('R-NFE-024 [V0] venda gravada antes do UC-V465, que arredondava só a soma: a nota fecha com ela, e o centavo sai como desconto', function () {
    // À mão: 3 × 6,975 = 20,925 → 20,93 na venda. A nota arredonda item a item: 3 × 6,98 = 20,94. A diferença de 0,01 vira vDesc.
    $peca = ['pecas' => 1, 'altura' => 0.5, 'largura' => 0.31, 'area' => 0.155];
    $linha = gvmLinha($this->lona, 0.155, 45);
    $venda = gvmVender($this, [$linha, $linha, $linha], [$peca, $peca, $peca], 20.93, 20.93);
    expect(gvmNota($venda))->toMatchArray(['prod' => '20.94', 'desc' => '0.01', 'outro' => '0.00', 'nota' => '20.93']);
});

function gvmLigarOrdem(object $t, bool $ligada = true): void
{
    DB::table('comvis_recursos')->updateOrInsert(['business_id' => $t->biz, 'recurso' => 'ordem_de_entrega'], ['ligado' => $ligada, 'created_at' => now(), 'updated_at' => now()]);
}

/** O papel sem marcação: o texto que sai impresso, com os espaços juntos. */
function gvmPapel(int $venda): string
{
    $html = view(OrdemDeEntregaDaVendaEmPdf::VIEW, app(OrdemDeEntregaDaVendaEmPdf::class)->montar(Transaction::findOrFail($venda)))->render();

    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', preg_replace('/<style>.*?<\/style>/s', '', $html))))));
}

it('UC-V462 [V0] a ordem de entrega leva as peças, o que entrou no caixa e as parcelas, e a soma é o total da venda', function () {
    gvmLigarOrdem($this);
    // 339,50 = 100,00 na hora + parcelas de 79,84, 79,83 e 79,83 (239,50).
    $parcela = fn (int $n, string $valor = '79.83') => ['valor' => $valor, 'vencimento' => "2027-0{$n}-10", 'forma_pagamento' => 'boleto'];
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50), gvmLinha($this->adesivo, 1, 80)], [GVM_LONA, GVM_ADESIVO], 339.50, 100,
        ['parcelas_plano' => [$parcela(2, '79.84'), $parcela(3), $parcela(4)], 'shipping_address' => 'Rua da Entrega, 10', 'staff_note' => 'nota interna secreta']);

    $papel = gvmPapel($venda);
    foreach (['Lona 440 g', '0,730 × 2,370 m', '3 peças', '5,190 m²', 'R$ 259,50', '0,500 × 1,000 m', 'R$ 80,00', 'Total R$ 339,50', 'Rua da Entrega, 10', 'Cliente Fictícia GVM',
        'Dinheiro R$ 100,00', '1/3 10/02/2027 · Boleto R$ 79,84', '3/3 10/04/2027 · Boleto R$ 79,83', 'Falta receber R$ 239,50', 'Recebi os itens desta ordem'] as $trecho) {
        expect($papel)->toContain($trecho);
    }
    expect($papel)->not->toContain('nota interna secreta')->not->toContain('Outros valores');

    $r = $this->get("/sells/{$venda}/ordem-de-entrega.pdf");
    $r->assertOk();
    expect(substr((string) $r->getContent(), 0, 5))->toBe('%PDF-');
});

it('UC-V462 [V0] sem plano, a falta sai no prazo da venda; quitada, o papel diz que está quitada', function () {
    $prazo = gvmVender($this, [gvmLinha($this->adesivo, 1, 80)], [GVM_ADESIVO], 80, 0, ['pay_term_number' => 30]);
    $vence = \Illuminate\Support\Carbon::parse(DB::table('transactions')->where('id', $prazo)->value('transaction_date'))->addDays(30)->format('d/m/Y');
    expect(gvmPapel($prazo))->toContain('Nada recebido até agora.')->toContain("1/1 {$vence} R$ 80,00")->toContain('Falta receber R$ 80,00');

    $paga = gvmVender($this, [gvmLinha($this->adesivo, 1, 80)], [GVM_ADESIVO], 80, 80);
    expect(gvmPapel($paga))->toContain('Dinheiro R$ 80,00')->toContain('Venda quitada.')->not->toContain('Falta receber');
});

it('UC-V462 [T0] desligada, de outra empresa ou orçamento: não há papel nem o item no menu', function () {
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 259.50);
    $url = "/sells/{$venda}/ordem-de-entrega.pdf";

    gvmLigarOrdem($this, false);
    $this->get($url)->assertNotFound();
    $gaveta = $this->getJson("/sells/{$venda}/sheet-data")->assertOk();
    expect($gaveta->json('ordem_de_entrega'))->toBeNull()->and($gaveta->json('lines.0.medida'))->toBe('3 peças de 0,73 × 2,37 m')
        ->and($gaveta->json('lines.0.unidade'))->not->toBeNull(); // "5,19 m²" (UC-SIDX-47)

    gvmLigarOrdem($this);
    expect($this->getJson("/sells/{$venda}/sheet-data")->json('ordem_de_entrega'))->toBe($url);
    $this->get($url)->assertOk();

    DB::table('transactions')->where('id', $venda)->update(['status' => 'draft']);
    $this->get($url)->assertNotFound();
    DB::table('transactions')->where('id', $venda)->update(['status' => 'final', 'business_id' => (int) $this->seededSupportClientTenant()->id]);
    $this->get($url)->assertNotFound();
});

it('UC-V462 [V0] a edição de sempre trocou a quantidade: a medida antiga some do papel e da gaveta, a outra linha fica', function () {
    gvmLigarOrdem($this);
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50), gvmLinha($this->adesivo, 1, 80)], [GVM_LONA, GVM_ADESIVO], 339.50, 339.50);
    DB::table('transaction_sell_lines')->where('transaction_id', $venda)->where('product_id', $this->lona->productId)->update(['quantity' => 8]);

    $medidas = array_column($this->getJson("/sells/{$venda}/sheet-data")->json('lines'), 'medida');
    expect($medidas)->toBe([null, '2 peças de 0,50 × 1,00 m']);
    expect(gvmPapel($venda))->not->toContain('0,730 × 2,370 m')->toContain('0,500 × 1,000 m');
});

/** Baixa feita na tela do Financeiro, por quem tem a permissão. */
function gvmBaixar(object $t, int $venda, int $parcela, float $valor): void
{
    if (! DB::table('fin_contas_bancarias')->where('business_id', $t->biz)->whereNull('deleted_at')->exists()) {
        $conta = DB::table('accounts')->insertGetId(['business_id' => $t->biz, 'name' => 'Conta GVM', 'account_number' => '999', 'created_by' => $t->user->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('fin_contas_bancarias')->insert(['business_id' => $t->biz, 'account_id' => $conta, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '112',
            'beneficiario_documento' => '00000000000000', 'beneficiario_razao_social' => 'Gráfica Fictícia', 'created_at' => now(), 'updated_at' => now()]);
    }
    foreach (['financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'] as $p) {
        \Spatie\Permission\Models\Permission::findOrCreate($p, 'web');
        $t->user->givePermissionTo($p);
    }
    $titulo = DB::table('fin_titulos')->where('business_id', $t->biz)->where('origem', 'venda')->where('origem_id', $venda)->whereNull('deleted_at')
        ->get(['id', 'parcela_numero'])->first(fn ($x) => (int) ($x->parcela_numero ?? 1) === $parcela);
    $t->post("/financeiro/unificado/{$titulo->id}/baixar", ['valor_baixa' => number_format($valor, 2, '.', ''), 'meio_pagamento' => 'pix'])->assertRedirect()->assertSessionHasNoErrors();
}

/** Devolução pela tela de devoluções: `$metros` da primeira linha da venda. */
function gvmDevolver(object $t, int $venda, float $metros, array $financeiro = []): void
{
    \Spatie\Permission\Models\Permission::findOrCreate('access_sell_return', 'web');
    $t->user->givePermissionTo('access_sell_return');
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->orderBy('id')->value('id');
    $t->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['itens' => [['sell_line_id' => $linha, 'quantidade' => $metros, 'motivo' => 'desistencia']]] + ($financeiro === [] ? [] : ['financeiro' => $financeiro]))->assertOk();
}

/** O recibo de sempre (Imprimir > Recibo / fatura), em texto. */
function gvmRecibo(object $t, int $venda): string
{
    $html = (string) $t->getJson("/sells/{$venda}/print", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('receipt.html_content');

    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)))));
}

/** O que a gaveta e a página da venda recebem do servidor. */
function gvmCobranca(object $t, int $venda): array
{
    $so = fn (array $v): array => [$v['sem_cobranca'], (float) $v['devolvido'], (float) $v['a_descontar'], (float) $v['falta']];
    $gaveta = $so($t->getJson("/sells/{$venda}/sheet-data")->assertOk()->json());
    expect($so($t->flushHeaders()->get("/sells/{$venda}")->assertOk()->viewData('page')['props']['headline']))->toBe($gaveta);

    return $gaveta;
}

/** CONTA À MÃO: 259,50 em 3 de 86,50. Paga a 1ª, faltam 173,00 em duas; mais 40,00 na 2ª, restam 46,50 + 86,50 = 133,00. */
it('UC-V462 [V0] parcela já paga sai das que faltam, a paga em parte mostra só o resto, e a soma é o que falta receber', function () {
    gvmLigarOrdem($this);
    $parcela = fn (int $n) => ['valor' => '86.50', 'vencimento' => "2027-0{$n}-10", 'forma_pagamento' => 'boleto'];
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['parcelas_plano' => [$parcela(2), $parcela(3), $parcela(4)]]);
    expect(gvmPapel($venda))->toContain('1/3 10/02/2027')->toContain('Falta receber R$ 259,50');

    gvmBaixar($this, $venda, 1, 86.50);
    expect(gvmPapel($venda))->not->toContain('1/3')->toContain('2/3 10/03/2027 · Boleto R$ 86,50')->toContain('3/3 10/04/2027 · Boleto R$ 86,50')
        ->toContain('R$ 86,50 Parcelas a receber')->toContain('Falta receber R$ 173,00');

    gvmBaixar($this, $venda, 2, 40);
    expect(gvmPapel($venda))->not->toContain('1/3')->toContain('2/3 10/03/2027 · Boleto (resto) R$ 46,50')->toContain('3/3 10/04/2027 · Boleto R$ 86,50')
        ->toContain('Recebido R$ 126,50')->toContain('Falta receber R$ 133,00');
    expect(gvmCobranca($this, $venda))->toBe([false, 0.0, 0.0, 133.0]);

    gvmBaixar($this, $venda, 2, 46.50);
    gvmBaixar($this, $venda, 3, 86.50);
    expect(gvmPapel($venda))->toContain('Venda quitada.')->not->toContain('Falta receber')->not->toContain('3/3');
});

it('UC-V462 [V0] o pagamento lançado na própria venda também tira a parcela que ele cobriu', function () {
    gvmLigarOrdem($this);
    $parcela = fn (int $n) => ['valor' => '86.50', 'vencimento' => "2027-0{$n}-10", 'forma_pagamento' => 'boleto'];
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['parcelas_plano' => [$parcela(2), $parcela(3), $parcela(4)]]);
    \App\TransactionPayment::create(['transaction_id' => $venda, 'business_id' => $this->biz, 'amount' => 86.50, 'method' => 'cash', 'paid_on' => now(), 'payment_for' => $this->cliente, 'created_by' => $this->user->id]);
    $papel = gvmPapel($venda);
    preg_match_all('/\d\/3 \d\d\/\d\d\/2027 · Boleto(?: \(resto\))? R\$ ([\d,]+)/u', $papel, $m);
    expect(array_sum(array_map(fn (string $v) => (int) str_replace(',', '', $v), $m[1])))->toBe(17300)->and($m[1])->toHaveCount(2)
        ->and($papel)->toContain('Dinheiro R$ 86,50')->toContain('Falta receber R$ 173,00');
});

it('UC-VSHOW-49 [V0] bonificação não cobra em papel nenhum: ordem de entrega, recibo, gaveta e página; a venda igual, a prazo, cobra', function () {
    gvmLigarOrdem($this);
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['sub_type' => 'bonificacao', 'pay_term_number' => 30]);
    expect(gvmPapel($venda))->toContain('Total R$ 259,50')->toContain('Entrega sem cobrança.')->not->toContain('Falta receber')->not->toContain('Parcelas a receber')->not->toContain('quitada');
    expect(gvmCobranca($this, $venda))->toBe([true, 0.0, 0.0, 0.0]);

    $comum = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['pay_term_number' => 30]);
    expect(gvmCobranca($this, $comum))->toBe([false, 0.0, 0.0, 259.5]);
    DB::table('invoice_layouts')->where('business_id', $this->biz)->update(['total_due_label' => 'A pagar', 'invoice_heading' => 'Recibo', 'invoice_heading_not_paid' => 'EM ABERTO']);
    expect(gvmRecibo($this, $comum))->toContain('A pagar')->toContain('EM ABERTO')->and(gvmRecibo($this, $venda))->not->toContain('A pagar')->not->toContain('EM ABERTO')->toContain('259.50');

    // A janela antiga da venda: a bonificação não está pendente e nada resta; a comum, a prazo, segue cobrando.
    $janela = fn (int $id): string => trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $this->flushHeaders()->get("/sells/{$id}", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent())));
    $resta = __('sale.total_remaining').':';
    expect($janela($venda))->toContain('Bonificação, sem cobrança')->toContain("{$resta} 0 ");
    expect($janela($comum))->toContain(__('sale.payment_status').': '.__('lang_v1.due'))->not->toContain('Bonificação')->toContain("{$resta} 259.5 ");

    // A segunda via que o cliente abre pelo link: "Pagar" só na venda que cobra.
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['enable_payment_link' => 1])]);
    foreach ([[$venda, false], [$comum, true]] as [$id, $paga]) {
        DB::table('transactions')->where('id', $id)->update(['invoice_token' => $token = 'gvm'.$id]);
        expect(str_contains((string) $this->flushHeaders()->get("/invoice/{$token}")->assertOk()->getContent(), "pay/{$token}"))->toBe($paga);
    }
});

/** CONTA À MÃO: devolve uma peça, 1,73 m² × 50,00 = 86,50. A parcela da venda não muda (Luiz, 2026-12-10): faltam 259,50, menos 86,50 a descontar = 173,00.
 *  Com 100,00 na hora: 159,50 − 86,50 = 73,00. Paga inteira: não falta nada nem há o que descontar da venda. */
it('UC-VSHOW-49 [V0] o que o cliente devolveu aparece para descontar, com a mesma falta do Financeiro, em todos os papéis', function () {
    gvmLigarOrdem($this);
    DB::table('invoice_layouts')->where('business_id', $this->biz)->update(['show_payments' => 1, 'total_due_label' => 'A pagar', 'paid_label' => 'Pago']);
    foreach ([[0.0, 259.5, 'R$ 259,50', 'R$ 173,00'], [100.0, 159.5, 'R$ 159,50', 'R$ 73,00']] as [$naHora, $falta, $textoFalta, $fica]) {
        $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, $naHora, ['pay_term_number' => 30]);
        gvmDevolver($this, $venda, 1.73);
        expect(gvmCobranca($this, $venda))->toBe([false, 86.5, 86.5, $falta]);
        expect(gvmPapel($venda))->toContain('Total R$ 259,50 Já devolvido pelo cliente R$ 86,50')->toContain('devolvido: 1,73 m²')
            ->toContain("Falta receber {$textoFalta} Devolução a descontar R$ 86,50 Fica a pagar {$fica}");
        // Os seis modelos do recibo de sempre fecham a conta igual à ordem de entrega.
        $n = fn (string $v): string => str_replace(['R$ ', ','], ['', '.'], $v);
        foreach (['classic', 'slim', 'slim2', 'elegant', 'detailed', 'columnize-taxes'] as $modelo) {
            DB::table('invoice_layouts')->where('business_id', $this->biz)->update(['design' => $modelo]);
            expect((string) preg_replace('/(?:Lek|R\$)\s?/u', '', gvmRecibo($this, $venda)))->toContain("A pagar {$n($textoFalta)} Devolução a descontar 86.50 Fica a pagar {$n($fica)}");
        }
        // Sem a falta impressa não há o que fechar: a devolução segue entre os pagamentos.
        DB::table('invoice_layouts')->where('business_id', $this->biz)->update(['design' => 'classic', 'total_due_label' => null]);
        expect(gvmRecibo($this, $venda))->toContain('Devolução a descontar')->not->toContain('Fica a pagar');
        DB::table('invoice_layouts')->where('business_id', $this->biz)->update(['total_due_label' => 'A pagar']);
        // O resumo em PDF é o mesmo Blade; aqui sem o Chrome que faz o arquivo.
        $resumo = trim((string) preg_replace('/\s+/u', ' ', strip_tags(view('sells.transcript', ['venda' => ['final_total' => 259.5, 'total_paid' => $naHora, 'lines' => [], 'payments' => []] + app(\App\Services\Sells\CobrancaDaVenda::class)->de(\App\Transaction::findOrFail($venda))])->render())));
        expect($resumo)->toContain("{$textoFalta} a pagar R$ 86,50 de devolução a descontar Fica a pagar {$fica}");
        $aberto = (float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $venda)->whereNull('deleted_at')->sum('valor_aberto');
        expect($aberto)->toBe($falta); // segundo caminho: o que o Financeiro cobra
    }
    $paga = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 259.50);
    gvmDevolver($this, $paga, 1.73);
    expect(gvmCobranca($this, $paga))->toBe([false, 86.5, 0.0, 0.0])->and(gvmPapel($paga))->toContain('Venda quitada.')->not->toContain('a descontar');
});

it('UC-VSHOW-50 a página da venda e o recibo dizem a mesma medida da gaveta, e item sem medida fica como sempre', function () {
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50), gvmLinha($this->adesivo, 1, 80)], [GVM_LONA, null], 339.50, 339.50);
    $detalhe = $this->flushHeaders()->get("/sells/{$venda}", ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'Sells/Show', 'X-Inertia-Partial-Data' => 'detail', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->json('props.detail');
    expect(array_column($detalhe['lines'], 'medida'))->toBe(['3 peças de 0,73 × 2,37 m', null])
        ->and($detalhe['lines'][0]['unit'])->not->toBe('') // por medida diz a unidade, também no serviço
        ->and(array_column($this->flushHeaders()->getJson("/sells/{$venda}/sheet-data")->json('lines'), 'medida'))->toBe(['3 peças de 0,73 × 2,37 m', null]);

    // O recibo de sempre e a segunda via levam a medida, imprima a empresa a observação do item ou não; o item sem medida não ganha nada.
    DB::table('transaction_sell_lines')->where('transaction_id', $venda)->where('product_id', $this->lona->productId)->update(['sell_line_note' => 'Ilhós <b>dourado</b>']);
    foreach ([0, 1] as $observacao) {
        DB::table('invoice_layouts')->where('business_id', $this->biz)->update(['show_sale_description' => $observacao]);
        $recibo = (string) $this->getJson("/sells/{$venda}/print", ['X-Requested-With' => 'XMLHttpRequest'])->json('receipt.html_content');
        expect(substr_count($recibo, ' × '))->toBe(1)->and($recibo)->toContain('3 peças de 0,73 × 2,37 m')->and(str_contains($recibo, 'm<br>Ilhós &lt;b&gt;dourado'))->toBe($observacao === 1);
    }
});

it('UC-V463 [T0] gravou no balcão: volta à venda nova com a que saiu e o papel dela; outra origem segue indo à lista', function () {
    gvmLigarOrdem($this);
    $venda = gvmVender($this, [gvmLinha($this->adesivo, 1, 80)], [GVM_ADESIVO], 80, 80);
    expect(session('venda_salva'))->toBe($venda)
        ->and(session('status'))->toBe(['success' => 1]); // UC-V478: a faixa já diz; o aviso solto não repete
    $props = fn () => $this->get('/sells/create-v3')->assertOk()->viewData('page')['props'];
    $salva = $props()['vendaSalva'];
    expect($salva)->toMatchArray(['id' => $venda, 'ordemDeEntrega' => "/sells/{$venda}/ordem-de-entrega.pdf", 'recibo' => "/sells/{$venda}/print"])->and((float) $salva['total'])->toBe(80.0);
    expect($props()['vendaSalva'])->toBeNull(); // só na volta da gravação: abrir a tela de novo não repete

    // De outra empresa, nem número nem valor.
    DB::table('transactions')->where('id', $venda)->update(['business_id' => (int) $this->seededSupportClientTenant()->id]);
    session(['venda_salva' => $venda]);
    expect($props()['vendaSalva'])->toBeNull();

    session()->forget('venda_salva');
    gvmVender($this, [gvmLinha($this->adesivo, 1, 80)], [], 80, 80, ['origem_tela' => null]);
    expect(session('venda_salva'))->toBeNull()
        ->and(session('status')['msg'] ?? null)->toBe(trans('sale.pos_sale_added')); // na lista o aviso continua
});

it('UC-V478 o cliente padrão que nasceu "Walk-In Customer" aparece como "Consumidor final"; o renomeado e o cadastro não mudam', function () {
    $padrao = DB::table('contacts')->where('business_id', $this->biz)->where('is_default', 1)->value('id');
    expect($padrao)->not->toBeNull();
    $nome = fn () => $this->get('/sells/create-v3')->assertOk()->viewData('page')['props']['cena']['cliente']['nome'];
    DB::table('contacts')->where('id', $padrao)->update(['name' => 'Walk-In Customer']);
    expect($nome())->toBe('Consumidor final')->and(DB::table('contacts')->where('id', $padrao)->value('name'))->toBe('Walk-In Customer');
    DB::table('contacts')->where('id', $padrao)->update(['name' => 'Balcão da loja']);
    expect($nome())->toBe('Balcão da loja');
});

/** O PUT que a V3 manda ao salvar a venda fechada (gravacao-dominio.ts::montarPayloadEdicaoVenda, `fechada`). */
function gvmEditar(object $t, int $venda, array $linhas, array $producao, float $total, array $extra = []): string
{
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');
    $ids = DB::table('transaction_sell_lines')->where('transaction_id', $venda)->orderBy('id')->pluck('id')->all();
    $produtos = [];
    foreach ($linhas as $i => [$p, $area, $preco]) {
        $produtos[] = gvmLinha($p, $pt($area), $pt($preco), ['discount' => $pt(0), 'line_discount_amount' => $pt(0)] + (isset($ids[$i]) ? ['transaction_sell_lines_id' => $ids[$i]] : []));
    }
    $base = app(BaseEdicaoVendaV3::class)->daVenda(Transaction::findOrFail($venda));
    $t->put("/pos/{$venda}", array_merge($base, [
        'discount_type' => $base['discount_type'], 'price_group' => null, 'default_price_group' => null, 'final_total' => $total, 'round_off_amount' => 0,
        'origem_tela' => 'venda_v3', 'status' => 'final', 'products' => $produtos, 'producao_linhas' => $producao, 'is_credit_sale' => 1,
    ], $extra));

    return (string) (session('status')['msg'] ?? json_encode(session('errors')?->all()));
}

/** O que não pode mudar quando a edição é recusada. */
function gvmFoto(object $t, int $venda): array
{
    return [
        (array) DB::table('transactions')->where('id', $venda)->first(['final_total', 'status', 'payment_status', 'invoice_no', 'transaction_date', 'additional_notes', 'contact_id']),
        DB::table('transaction_sell_lines')->where('transaction_id', $venda)->orderBy('id')->get(['id', 'quantity', 'unit_price_inc_tax'])->map(fn ($l) => (array) $l)->all(),
        DB::table('transaction_payments')->where('transaction_id', $venda)->orderBy('id')->get(['id', 'amount', 'method'])->map(fn ($p) => (array) $p)->all(),
        DB::table('sell_parcelas')->where('transaction_id', $venda)->orderBy('numero')->get(['numero', 'valor', 'vencimento'])->map(fn ($p) => (array) $p)->all(),
        MedidasDaLinhaV3::daVenda($t->biz, $venda), round(EstoqueFixture::currentStock($t->lona, 0, $t->loc), 4),
    ];
}

const GVM_LONA_DUAS = ['pecas' => 2, 'altura' => 0.73, 'largura' => 2.37, 'area' => 3.46]; // 2 × 1,7301 → 3,460; × 50 = 173,00

it('UC-V467 [T0] a venda por medida já fechada abre na V3, pela gaveta e pelo Editar; sem a V3 gravando ou sem medida, fica no editor de sempre', function () {
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 100, ['pay_term_number' => 30]);
    $v3 = "/sells/{$venda}/edit-v3";
    // Um caminho só: o "Editar" já abre a V3, e a gaveta não oferece um segundo botão para o mesmo lugar.
    expect($this->getJson("/sells/{$venda}/sheet-data")->assertOk()->json('urls'))->toMatchArray(['edit' => "/sells/{$venda}/edit", 'editar_v3' => null]);
    $this->flushHeaders()->get("/sells/{$venda}/edit")->assertRedirect(url($v3));

    $e = $this->get($v3)->assertOk()->viewData('page')['props']['edicao'];
    expect([$e['status'], $e['fechada']['recebido'], $e['fechada']['trava']['itensValores'], $e['fechada']['trava']['tudo']])->toBe(['final', 100.0, true, false]);
    expect($e['fechada']['trava']['motivo'])->toContain('estorne o pagamento');

    $semMedida = gvmVender($this, [gvmLinha($this->lona, 1, 50)], [null], 50, 0, ['pay_term_number' => 30]);
    expect($this->getJson("/sells/{$semMedida}/sheet-data")->json('urls.editar_v3'))->toBeNull();
    $this->flushHeaders()->get("/sells/{$semMedida}/edit-v3")->assertRedirect(action([\App\Http\Controllers\SellController::class, 'edit'], [$semMedida, 'editor' => 'atual']));

    config(['feature-flags.forced_on' => '']);
    expect($this->getJson("/sells/{$venda}/sheet-data")->json('urls.editar_v3'))->toBeNull();
    $this->flushHeaders()->get($v3)->assertRedirect(action([\App\Http\Controllers\SellController::class, 'edit'], [$venda, 'editor' => 'atual']));

    config(['feature-flags.forced_on' => SellsV3Controller::FLAG_GRAVAR]);
    DB::table('transactions')->where('id', $venda)->update(['business_id' => (int) $this->seededSupportClientTenant()->id]);
    $this->get($v3)->assertNotFound();
});

it('UC-V467 [V0] mudar a medida da venda a prazo mantém número, data e situação, e estoque, total e nota acompanham', function () {
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50), gvmLinha($this->adesivo, 1, 80)], [GVM_LONA, GVM_ADESIVO], 339.50, 0, ['pay_term_number' => 30]);
    [$antes] = gvmFoto($this, $venda);
    gvmEditar($this, $venda, [[$this->lona, 3.46, 50], [$this->adesivo, 1, 80]], [GVM_LONA_DUAS, GVM_ADESIVO], 253);

    [$agora, , , , $medidas, $saldo] = gvmFoto($this, $venda);
    expect((float) $agora['final_total'])->toBe(253.0); // à mão: 173,00 + 80,00
    foreach (['status', 'payment_status', 'invoice_no', 'transaction_date'] as $campo) {
        expect($agora[$campo])->toBe($antes[$campo], $campo);
    }
    expect(array_values($medidas)[0])->toMatchArray(GVM_LONA_DUAS)->and($saldo)->toBe(46.54);
    expect(gvmNota($venda)['nota'])->toBe('253.00');
});

it('UC-V467 [V0] venda com dinheiro recebido: a observação muda e o valor não, e o recebido fica como está', function () {
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 100, ['pay_term_number' => 30]);
    $antes = gvmFoto($this, $venda);

    expect(gvmEditar($this, $venda, [[$this->lona, 3.46, 50]], [GVM_LONA_DUAS], 173))->toBe(App\Services\Sells\TravaDaVenda::MSG_PAGAMENTO);
    expect(gvmFoto($this, $venda))->toBe($antes);

    gvmEditar($this, $venda, [[$this->lona, 5.19, 50]], [GVM_LONA], 259.50, ['sale_note' => 'Entregar pela manhã', 'additional_notes' => 'Entregar pela manhã']);
    $antes[0]['additional_notes'] = 'Entregar pela manhã';
    expect(gvmFoto($this, $venda))->toBe($antes);
});

it('UC-V467 [V0] venda com nota autorizada: nada do que está na nota muda, só a observação', function () {
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['pay_term_number' => 30]);
    DB::table('nfe_emissoes')->insert([
        'business_id' => $this->biz, 'transaction_id' => $venda, 'modelo' => '55', 'serie' => '977', 'numero' => random_int(1, 99_000_000), 'chave_44' => str_repeat('4', 44),
        'status' => 'autorizada', 'valor_total' => 259.5, 'emitido_em' => now()->subHour(), 'metadata' => json_encode(['nProt' => '100000000000000']), 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect($this->get("/sells/{$venda}/edit-v3")->assertOk()->viewData('page')['props']['edicao']['fechada']['trava']['tudo'])->toBeTrue();
    $antes = gvmFoto($this, $venda);

    expect(gvmEditar($this, $venda, [[$this->lona, 3.46, 50]], [GVM_LONA_DUAS], 173))->toBe(App\Services\Sells\TravaDaVenda::MSG_NOTA);
    expect(gvmFoto($this, $venda))->toBe($antes);
    gvmEditar($this, $venda, [[$this->lona, 5.19, 50]], [GVM_LONA], 259.50, ['sale_note' => 'Portão dos fundos', 'additional_notes' => 'Portão dos fundos']);
    $antes[0]['additional_notes'] = 'Portão dos fundos';
    expect(gvmFoto($this, $venda))->toBe($antes);
});

it('UC-V467 [V0] venda com devolução, fora do prazo de edição ou cancelada não abre para editar', function () {
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['pay_term_number' => 30]);
    $abrir = fn () => $this->from('/sells')->get("/sells/{$venda}/edit-v3");
    session(['business.transaction_edit_days' => 5]);
    DB::table('transactions')->where('id', $venda)->update(['transaction_date' => now()->subDays(9)]);
    $abrir()->assertRedirect('/sells');
    expect(session('status')['success'])->toBe(0);
    DB::table('transactions')->where('id', $venda)->update(['transaction_date' => now()]);
    $abrir()->assertOk();

    $dev = DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'location_id' => $this->loc, 'type' => 'sell_return', 'status' => 'final', 'payment_status' => 'due',
        'return_parent_id' => $venda, 'transaction_date' => now(), 'total_before_tax' => 1, 'final_total' => 1, 'created_by' => $this->user->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $abrir()->assertRedirect('/sells');
    DB::table('transactions')->where('id', $dev)->delete();
    DB::table('transactions')->where('id', $venda)->update(['status' => 'cancelled']);
    $abrir()->assertRedirect('/sells');
    expect(session('status')['msg'])->toBe(App\Services\Sells\TravaDaVenda::MSG_CANCELADA);
});

it('UC-V467 [V0] venda em parcelas: mudar o total sem refazer é recusado; refeitas, a soma fecha no novo total em centavos', function () {
    $parcela = fn (int $n, string $valor) => ['valor' => $valor, 'vencimento' => "2027-0{$n}-10", 'forma_pagamento' => 'boleto'];
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['parcelas_plano' => [$parcela(2, '86.50'), $parcela(3, '86.50'), $parcela(4, '86.50')]]);
    $carne = $this->get("/sells/{$venda}/edit-v3")->assertOk()->viewData('page')['props']['edicao']['fechada']['carne'];
    expect(array_column($carne['parcelas'], 'valor'))->toBe([86.5, 86.5, 86.5]);
    $antes = gvmFoto($this, $venda);

    expect(gvmEditar($this, $venda, [[$this->lona, 3.46, 50]], [GVM_LONA_DUAS], 173))->toContain('refaça as parcelas');
    expect(gvmFoto($this, $venda))->toBe($antes);

    gvmEditar($this, $venda, [[$this->lona, 3.46, 50]], [GVM_LONA_DUAS], 173, ['refazer_parcelas' => ['quantidade' => 3, 'primeiro' => '2027-02-10']]);
    $plano = gvmFoto($this, $venda)[3];
    // À mão: 17300 centavos ÷ 3 = 5766, e a última leva a sobra: 57,66 + 57,66 + 57,68 = 173,00.
    expect(array_map(fn ($p) => [(float) $p['valor'], substr((string) $p['vencimento'], 0, 10)], $plano))->toBe([[57.66, '2027-02-10'], [57.66, '2027-03-10'], [57.68, '2027-04-10']]);
    expect((int) round(array_sum(array_map(fn ($p) => (float) $p['valor'] * 100, $plano))))->toBe(17300);
});

it('UC-V467 [V0] outra pessoa gravou com a tela aberta: a segunda é avisada e não passa por cima', function () {
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['pay_term_number' => 30]);
    $versao = $this->get("/sells/{$venda}/edit-v3")->assertOk()->viewData('page')['props']['edicao']['fechada']['versao'];
    gvmEditar($this, $venda, [[$this->lona, 3.46, 50]], [GVM_LONA_DUAS], 173, ['_versao' => $versao]);
    $depois = gvmFoto($this, $venda);
    expect((float) $depois[0]['final_total'])->toBe(173.0);
    gvmEditar($this, $venda, [[$this->lona, 5.19, 50]], [GVM_LONA], 259.50, ['_versao' => $versao]);
    expect(session('errors')->first('_versao'))->toContain('Outra pessoa mudou')->and(gvmFoto($this, $venda))->toBe($depois);
});

it('UC-SH-34 [V0] a gaveta mostra o total de cada linha como a cliente pagou, em % ou em reais por peça, e a soma é a da venda', function () {
    // À mão: 5,19 × 50,00 = 259,50 menos 10% = 233,55; 4 un × 80,00 menos 5,00 em cada = 300,00. Soma 533,55.
    $pct = gvmLinha($this->lona, 5.19, 50, ['line_discount_type' => 'percentage', 'line_discount_amount' => 10, 'discount' => 10]);
    $reais = gvmLinha($this->adesivo, 4, 80, ['line_discount_type' => 'fixed', 'line_discount_amount' => 5, 'discount' => 5, 'discount_type' => 'fixed']);
    $venda = gvmVender($this, [$pct, $reais], [GVM_LONA, null], 533.55, 533.55);
    $linhas = $this->getJson("/sells/{$venda}/sheet-data")->assertOk()->json('lines');
    expect(array_map(fn ($l) => (float) $l['subtotal'], $linhas))->toBe([233.55, 300.0]);

    $semDesconto = gvmVender($this, [gvmLinha($this->adesivo, 1, 80)], [GVM_ADESIVO], 80, 80);
    expect((float) $this->getJson("/sells/{$semDesconto}/sheet-data")->json('lines.0.subtotal'))->toBe(80.0);
});

/** As linhas de Ver a venda: [unitário, desconto da linha, subtotal]. */
function gvmContaNaPagina(object $t, int $venda): array
{
    $linhas = $t->flushHeaders()->get("/sells/{$venda}", ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'Sells/Show', 'X-Inertia-Partial-Data' => 'detail', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->json('props.detail.lines');

    return array_map(function (array $l): array {
        expect(round(round(round($l['quantity'] * $l['unit_price'], 6), 2) - $l['discount'], 2)) // 6 casas antes: no PHP 8.4, 0,15 × 49,90 chega como 7,48499999999999943
            ->toBe((float) $l['subtotal'], 'a conta da linha não fecha');

        return [(float) $l['unit_price'], (float) $l['discount'], (float) $l['subtotal']];
    }, $linhas);
}

// CONTA À MÃO: 5,19 m² × 50,00 = 259,50. 10% = 25,95 → 233,55. 5,00 por m² = 25,95 → 233,55. Ao lado, 1 × 80,00 sem desconto.
it('UC-VSHOW-53 [V0] em Ver a venda a linha com desconto fecha, em % e em reais por m², com a quantidade quebrada, e a sem desconto não muda', function (array $desconto) {
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50, $desconto), gvmLinha($this->adesivo, 1, 80)], [GVM_LONA, null], 313.55, 313.55);
    expect(gvmContaNaPagina($this, $venda))->toBe([[50.0, 25.95, 233.55], [80.0, 0.0, 80.0]])
        ->and(array_map('floatval', array_column($this->flushHeaders()->getJson("/sells/{$venda}/sheet-data")->json('lines'), 'subtotal')))->toBe([233.55, 80.0]);
})->with([
    'em %' => [['line_discount_type' => 'percentage', 'line_discount_amount' => 10, 'discount' => 10]],
    'em reais' => [['line_discount_type' => 'fixed', 'line_discount_amount' => 5, 'discount' => 5, 'discount_type' => 'fixed']],
]);

it('UC-VSHOW-53 [V0] desconto em reais da linha inteira, como na venda de sempre, e preço gravado já líquido, como no PDV antigo: a mesma conta', function () {
    // 4 × 80,00 = 320,00 menos 5,00 na linha = 315,00.
    $daLinha = gvmVender($this, [gvmLinha($this->adesivo, 4, 80, ['line_discount_type' => 'fixed', 'line_discount_amount' => 5, 'discount' => 5, 'discount_type' => 'fixed'])],
        [], 315, 315, ['origem_tela' => null]);
    expect(gvmContaNaPagina($this, $daLinha))->toBe([[80.0, 5.0, 315.0]]);

    $liquido = gvmVender($this, [gvmLinha($this->lona, 5.19, 50, ['line_discount_type' => 'percentage', 'line_discount_amount' => 10, 'discount' => 10])], [GVM_LONA], 233.55, 233.55);
    DB::table('transaction_sell_lines')->where('transaction_id', $liquido)->update(['unit_price_inc_tax' => 45, 'unit_price' => 45]);
    expect(gvmContaNaPagina($this, $liquido))->toBe([[50.0, 25.95, 233.55]]);
});

it('UC-VSHOW-53 [V0] na bonificação a linha também mostra o que vale depois do desconto', function () {
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50, ['line_discount_type' => 'percentage', 'line_discount_amount' => 10, 'discount' => 10]), gvmLinha($this->adesivo, 1, 80)],
        [GVM_LONA, null], 313.55, 0, ['sub_type' => 'bonificacao', 'pay_term_number' => 30]);
    expect(gvmContaNaPagina($this, $venda))->toBe([[50.0, 25.95, 233.55], [80.0, 0.0, 80.0]]);
});

/** O que a janela antiga da venda escreve no fim de cada linha: [desconto por unidade, preço pago, subtotal]. */
function gvmJanelaAntiga(object $t, int $venda): array
{
    $html = $t->flushHeaders()->get("/sells/{$venda}?classico=1", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
    $tabela = substr($html, (int) strpos($html, 'bg-green'), (int) strpos($html, '</table>', (int) strpos($html, 'bg-green')) - (int) strpos($html, 'bg-green'));
    $linhas = array_slice(explode('<tr>', $tabela), 1);

    return array_map(function (string $l): array {
        preg_match_all('/data-currency_symbol="true">\s*([\d.]+)\s*</', $l, $m); // unitário, desconto, imposto, preço com imposto, subtotal
        expect($m[1])->toHaveCount(5);

        return [round((float) $m[1][1], 4), round((float) $m[1][3], 4), (float) $m[1][4]];
    }, $linhas);
}

// CONTA À MÃO: 0,121 m² × 46,85 = 5,66885 → 5,67, menos 0,32 na linha = 5,35. Antes as telas diziam 5,67.
it('UC-VSHOW-54 [V0] menos de 1 m² com desconto em reais na linha: gaveta, Ver a venda, papel e janela antiga dizem os 5,35 pagos', function () {
    $venda = gvmVender($this, [gvmLinha($this->lona, 0.121, 46.85, ['line_discount_type' => 'fixed', 'line_discount_amount' => 0.32, 'discount' => 0.32, 'discount_type' => 'fixed'])],
        [], 5.35, 5.35, ['origem_tela' => null]);
    $gaveta = $this->getJson("/sells/{$venda}/sheet-data")->assertOk()->json('lines.0');
    expect([(float) $gaveta['subtotal'], (float) $gaveta['desconto_da_linha']])->toBe([5.35, 0.32])
        ->and(gvmContaNaPagina($this, $venda))->toBe([[46.85, 0.32, 5.35]])
        ->and(\App\Services\Sells\OrcamentoDaVendaEmPdf::montar(\App\Transaction::findOrFail($venda))['itens'][0]['total'])->toBe(5.35)
        ->and(gvmJanelaAntiga($this, $venda)[0][2])->toBe(5.35);
});

it('UC-VSHOW-54 [V0] a janela antiga mostra o item com desconto pelo que foi pago, e o sem desconto como sempre', function (array $desconto) {
    // 5,19 × 50,00 menos 10% (ou 5,00 por m²) = 233,55; ao lado, 1 × 80,00.
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50, $desconto), gvmLinha($this->adesivo, 1, 80)], [GVM_LONA, null], 313.55, 313.55);
    expect(gvmJanelaAntiga($this, $venda))->toBe([[5.0, 45.0, 233.55], [0.0, 80.0, 80.0]]);

    // Preço já gravado líquido, como no PDV antigo: nada muda.
    DB::table('transaction_sell_lines')->where('transaction_id', $venda)->where('line_discount_amount', '>', 0)->update(['unit_price_inc_tax' => 45, 'unit_price' => 45]);
    expect(gvmJanelaAntiga($this, $venda))->toBe([[5.0, 45.0, 233.55], [0.0, 80.0, 80.0]]);
})->with([
    'em %' => [['line_discount_type' => 'percentage', 'line_discount_amount' => 10, 'discount' => 10]],
    'em reais' => [['line_discount_type' => 'fixed', 'line_discount_amount' => 5, 'discount' => 5, 'discount_type' => 'fixed']],
]);

// CONTA À MÃO. Por m²: 0,95 × (10,00 − 0,30) = 9,215 → 9,22. Na linha: 9,50 − 0,30 = 9,20. As duas cabem na folga de 2 centavos.
// 0,05 × (80,00 − 0,20) = 3,99; o preço cheio dá 4,00, e também cabe.
it('UC-VSHOW-54 [V0] com menos de 1 m² e desconto pequeno, o item sai pelo centavo cobrado, e não pela primeira conta que cabe', function (float $area, float $preco, float $desconto, float $pago, ?string $origem) {
    $venda = gvmVender($this, [gvmLinha($this->lona, $area, $preco, ['line_discount_type' => 'fixed', 'line_discount_amount' => $desconto, 'discount' => $desconto, 'discount_type' => 'fixed'])],
        [], $pago, $pago, ['origem_tela' => $origem]);
    expect((float) $this->getJson("/sells/{$venda}/sheet-data")->assertOk()->json('lines.0.subtotal'))->toBe($pago)
        ->and(gvmContaNaPagina($this, $venda)[0][2])->toBe($pago)->and(gvmJanelaAntiga($this, $venda)[0][2])->toBe($pago);
})->with([
    'por m²' => [0.95, 10.0, 0.30, 9.22, 'venda_v3'],
    'na linha' => [0.95, 10.0, 0.30, 9.20, null],
    'um centavo, por m²' => [0.05, 80.0, 0.20, 3.99, 'venda_v3'],
]);

it('UC-VSHOW-54 [V0] meio centavo sobe em toda tela: a conta é a de inteiros, sem o resto do float', function () {
    $total = \App\Services\Loja\PrecoPagoDaLinha::total(...);
    // 0,15 × 49,90 = 7,485 → 7,49, e no float é 7,48499999999999943.
    expect($total(0.15, 49.90))->toBe(7.49)->and($total(1.005, 1.0))->toBe(1.01)->and($total(5.19, 50, 0.9))->toBe(233.55)->and($total(2, 0.0))->toBe(0.0);
    mt_srand(2701);
    for ($i = 0; $i < 20000; $i++) {
        [$milesimos, $centavos, $pct] = [mt_rand(1, 60000), mt_rand(1, 30000), mt_rand(0, 9000)]; // quantidade, preço e % em inteiros
        $certo = intdiv($milesimos * $centavos * (10000 - $pct) + 5000000, 10000000);
        $veio = (int) round($total($milesimos / 1000, $centavos / 100, 1 - ($pct / 100) / 100) * 100);
        if ($veio !== $certo) {
            test()->fail("{$milesimos} × {$centavos} − {$pct}: {$veio} no lugar de {$certo}");
        }
    }
    $venda = gvmVender($this, [gvmLinha($this->lona, 0.15, 49.90)], [], 7.49, 7.49);
    expect((float) $this->getJson("/sells/{$venda}/sheet-data")->json('lines.0.subtotal'))->toBe(7.49)
        ->and(gvmContaNaPagina($this, $venda))->toBe([[49.9, 0.0, 7.49]])->and(gvmJanelaAntiga($this, $venda)[0][2])->toBe(7.49);
});

// CONTA À MÃO: 259,50 a prazo; devolve 1,73 m² (86,50) abatendo da conta: falta 173,00, e ninguém entregou dinheiro.
it('UC-VSHOW-55 [V0] a devolução abatida da conta aparece como devolução, e não como dinheiro que entrou', function () {
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['pay_term_number' => 30]);
    expect((float) $this->getJson("/sells/{$venda}/sheet-data")->json('por_devolucao'))->toBe(0.0);
    gvmDevolver($this, $venda, 1.73, ['opcao' => 'abater']);

    expect(gvmCobranca($this, $venda))->toBe([false, 86.5, 0.0, 173.0]);
    $gaveta = $this->getJson("/sells/{$venda}/sheet-data")->json();
    expect([(float) $gaveta['total_paid'], (float) $gaveta['por_devolucao']])->toBe([86.5, 86.5])
        ->and((float) $this->flushHeaders()->get("/sells/{$venda}")->viewData('page')['props']['headline']['por_devolucao'])->toBe(86.5)
        ->and(DB::table('transaction_payments')->where('transaction_id', $venda)->count())->toBe(0);

    // Recebeu 100,00 depois: 186,50 quitados, dos quais 86,50 são da devolução.
    $parcela = DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'agrupamento')->whereIn('status', ['aberto', 'parcial'])->orderByDesc('id')->value('id');
    if ($parcela !== null) {
        $this->post("/financeiro/unificado/{$parcela}/baixar", ['valor_baixa' => '100.00', 'meio_pagamento' => 'pix'])->assertRedirect()->assertSessionHasNoErrors();
        $gaveta = $this->getJson("/sells/{$venda}/sheet-data")->json();
        expect([(float) $gaveta['total_paid'], (float) $gaveta['por_devolucao'], (float) $gaveta['falta']])->toBe([186.5, 86.5, 73.0]);
    }
});

it('UC-VSHOW-56 [V0] Ver a venda mostra as parcelas que faltam, como na ordem de entrega; a paga sai e a venda sem plano não repete a falta', function () {
    $detalhe = fn (int $id) => $this->flushHeaders()->get("/sells/{$id}", ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'Sells/Show', 'X-Inertia-Partial-Data' => 'detail', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->json('props.detail.parcelas_abertas');
    $plano = array_map(fn (int $n) => ['valor' => '86.50', 'vencimento' => "2027-0{$n}-10", 'forma_pagamento' => 'boleto'], [2, 3, 4]);
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['parcelas_plano' => $plano]);
    expect(array_column($detalhe($venda), 'numero'))->toBe(['1/3', '2/3', '3/3'])->and(array_sum(array_column($detalhe($venda), 'valor')))->toBe(259.5);
    gvmBaixar($this, $venda, 1, 86.5);
    expect(array_column($detalhe($venda), 'numero'))->toBe(['2/3', '3/3']);

    // Devolução abatida: as parcelas não explicam mais a falta, que a página já diz no alto. O papel segue dizendo.
    $devolvida = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['parcelas_plano' => $plano]);
    gvmDevolver($this, $devolvida, 0.5, ['opcao' => 'abater']);
    expect($detalhe($devolvida))->toBe([])->and(gvmCobranca($this, $devolvida)[3])->toBe(234.5);

    $semPlano = gvmVender($this, [gvmLinha($this->adesivo, 1, 80)], [], 80, 0, ['pay_term_number' => 30]);
    expect($detalhe($semPlano))->toBe([]);
});

it('UC-V480 [V0] limite de crédito zero não barra a bonificação, nem nova nem ao editar, e a bonificação não gasta o limite da próxima venda', function () {
    DB::table('contacts')->where('id', $this->cliente)->update(['credit_limit' => 0]);
    $brinde = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['sub_type' => 'bonificacao', 'pay_term_number' => 30]);
    gvmEditar($this, $brinde, [[$this->lona, 3.46, 50]], [GVM_LONA_DUAS], 173);
    expect((float) gvmFoto($this, $brinde)[0]['final_total'])->toBe(173.0);

    // A venda comum a prazo segue barrada, e quem diz "bonificação" ao editar uma venda comum não passa.
    $antes = (int) DB::table('transactions')->max('id');
    expect(fn () => gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['pay_term_number' => 30]))->toThrow(\PHPUnit\Framework\ExpectationFailedException::class);
    expect((int) DB::table('transactions')->max('id'))->toBe($antes);

    // Limite de 100,00: os 173,00 dados não contam, e uma venda de 100,00 cabe.
    DB::table('contacts')->where('id', $this->cliente)->update(['credit_limit' => 100]);
    expect(gvmVender($this, [gvmLinha($this->lona, 2, 50)], [], 100, 0, ['pay_term_number' => 30]))->toBeGreaterThan($antes);
});

it('UC-SIDX-48 [V0] na lista, a bonificação é "sem cobrança", a quantidade sai na unidade e o cliente padrão em português', function () {
    $m2 = (int) DB::table('units')->insertGetId(['business_id' => $this->biz, 'actual_name' => 'Metro quadrado', 'short_name' => 'm2', 'allow_decimal' => 1, 'created_by' => (int) $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('products')->where('id', $this->lona->productId)->update(['unit_id' => $m2]);
    $pago = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 259.50);
    $un = gvmVender($this, [gvmLinha($this->adesivo, 2, 80)], [], 160, 160);
    $dois = gvmVender($this, [gvmLinha($this->lona, 5.19, 50), gvmLinha($this->adesivo, 1, 80)], [GVM_LONA], 339.50, 339.50); // UC-SIDX-50: um a mais é "item"
    $brinde = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['sub_type' => 'bonificacao', 'pay_term_number' => 30]);
    DB::table('transactions')->where('id', $brinde)->update(['transaction_date' => now()->subDays(60)]);
    DB::table('contacts')->where('id', $this->cliente)->update(['name' => 'Walk-In Customer', 'supplier_business_name' => null]);
    $lista = fn (array $q = []) => collect($this->getJson('/sells-list-json?'.http_build_query($q + ['per_page' => 100]))->assertOk()->json('data'))->keyBy('id');
    $todas = $lista();
    expect($todas[$pago]['items_summary'])->toEndWith(' · 5,19 m²')->and($todas[$un]['items_summary'])->toEndWith(' · 2un')
        ->and($todas[$dois]['items_summary'])->toEndWith(' (+1 item)')
        ->and($todas[$pago]['customer_name'])->toBe('Consumidor final')
        ->and([$todas[$pago]['bonificacao'], $todas[$brinde]['bonificacao'], $todas[$brinde]['is_overdue'], $todas[$brinde]['days_to_due']])->toBe([false, true, false, null])
        ->and($lista(['payment_status' => 'due'])->has($brinde))->toBeFalse()->and($lista(['payment_status' => 'overdue'])->has($brinde))->toBeFalse();

    // Abatida por devolução não é dinheiro que entrou; a recebida no Financeiro diz a forma.
    $devolvida = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['pay_term_number' => 30]);
    gvmDevolver($this, $devolvida, 1.73, ['opcao' => 'abater']);
    $todas = $lista();
    expect([(float) $todas[$devolvida]['total_paid'], $todas[$devolvida]['payment_method_label'], $todas[$devolvida]['abatida_por_devolucao'], $todas[$pago]['abatida_por_devolucao']])
        ->toBe([86.5, null, true, false]);

    $q = \App\Services\Sells\QuantidadeNaLista::texto(...);
    expect([$q(5.0, 'm²'), $q(3.182, 'm2'), $q(1.5, 'kg'), $q(3.0, 'kg'), $q(200.0, 'Pc(s)'), $q(0.1215, null), $q(1250.5, 'M')])
        ->toBe(['5 m²', '3,182 m²', '1,50 kg', '3un', '200un', '0,1215 un', '1.250,50 m']);
});

/** A Venda V3 como a pessoa abre: a loja, as lojas oferecidas e as permissões. */
function gvmAbrir(object $t, string $query = ''): array
{
    return $t->flushHeaders()->get('/sells/create-v3'.$query)->assertOk()->viewData('page')['props']['gravacao'];
}

/** Outra pessoa da mesma empresa, com as permissões da venda e o que vier a mais. */
function gvmEntrar(object $t, array $permissoes): void
{
    $u = $t->usuarioComPermissoes(['sell.create', 'sell.view', 'direct_sell.access', 'direct_sell.view', 'direct_sell.update', 'sell.payments',
        'edit_product_price_from_sale_screen', 'edit_product_discount_from_sale_screen', ...$permissoes], Business::findOrFail($t->biz));
    $u->givePermissionTo(array_values(array_filter($permissoes, fn (string $p): bool => str_starts_with($p, 'location.')))); // a loja é da pessoa, não do papel
    $t->actingAs($u);
    session(['user' => ['id' => (int) $u->id, 'business_id' => $t->biz], 'user.id' => (int) $u->id, 'user.business_id' => $t->biz]);
}

/** CONTA À MÃO: 50 m² em cada loja; 5,19 m² vendidos na segunda → 50,00 na primeira e 44,81 na segunda. */
it('UC-V470 [V0][T0] quem vende em duas lojas escolhe a da venda: a baixa sai dela, a próxima venda começa nela, e a loja alheia não abre', function () {
    $outra = EstoqueFixture::locationId($this->biz, '-GVM2');
    EstoqueFixture::setStock($this->lona, 0, $outra, 50);
    $compra = (array) DB::table('transactions as t')->join('purchase_lines as l', 'l.transaction_id', '=', 't.id')->where('l.product_id', $this->lona->productId)->first(['t.*']);
    $linha = (array) DB::table('purchase_lines')->where('transaction_id', $compra['id'])->first();
    unset($compra['id'], $linha['id']);
    $linha['transaction_id'] = (int) DB::table('transactions')->insertGetId(['location_id' => $outra] + $compra);
    DB::table('purchase_lines')->insert($linha);
    $inicio = gvmAbrir($this);
    expect(array_column($inicio['lojas'], 'id'))->toContain($this->loc, $outra);

    expect(gvmAbrir($this, "?loja={$outra}")['locationId'])->toBe($outra);
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['location_id' => $outra, 'pay_term_number' => 30]);
    expect((int) DB::table('transactions')->where('id', $venda)->value('location_id'))->toBe($outra)
        ->and(round(EstoqueFixture::currentStock($this->lona, 0, $this->loc), 4))->toBe(50.0)
        ->and(round(EstoqueFixture::currentStock($this->lona, 0, $outra), 4))->toBe(44.81)
        ->and(gvmAbrir($this)['locationId'])->toBe($outra);

    // Na venda gravada a loja só aparece.
    $e = $this->get("/sells/{$venda}/edit-v3")->assertOk()->viewData('page')['props']['gravacao'];
    expect($e['locationId'])->toBe($outra);

    $alheia = EstoqueFixture::locationId((int) $this->seededSupportClientTenant()->id, '-GVM3');
    expect(gvmAbrir($this, "?loja={$alheia}")['locationId'])->not->toBe($alheia);

    gvmEntrar($this, ["location.{$this->loc}"]);
    $so = gvmAbrir($this, "?loja={$outra}");
    expect($so['locationId'])->toBe($this->loc)->and(array_column($so['lojas'], 'id'))->toBe([$this->loc]);
});

it('UC-V471 [T0] o número digitado vale para quem tem a permissão e não se repete na empresa; sem ela, o sistema numera', function () {
    $linhas = [gvmLinha($this->adesivo, 1, 80)];
    $vender = fn (string $numero, array $mais = []) => gvmVender($this, $linhas, [GVM_ADESIVO], 80, 80, ['invoice_no' => $numero] + $mais);
    $gravadas = fn (): int => DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->count();
    $numero = 'GVM-'.uniqid();

    expect(gvmAbrir($this)['permissoes']['numeroDaVenda'])->toBeFalse();
    $antes = $gravadas();
    expect(fn () => $vender($numero))->toThrow(\PHPUnit\Framework\ExpectationFailedException::class, 'não muda o número da venda')->and($gravadas())->toBe($antes);
    expect((string) DB::table('transactions')->where('id', $vender(''))->value('invoice_no'))->not->toBe('');

    // Na vizinha o mesmo número não atrapalha.
    DB::table('transactions')->where('id', $vender(''))->update(['business_id' => (int) $this->seededSupportClientTenant()->id, 'invoice_no' => $numero]);
    gvmEntrar($this, ['access_all_locations', 'edit_invoice_number']);
    expect(gvmAbrir($this)['permissoes']['numeroDaVenda'])->toBeTrue();
    $venda = $vender($numero);
    expect((string) DB::table('transactions')->where('id', $venda)->value('invoice_no'))->toBe($numero);
    expect(fn () => $vender($numero))->toThrow(\PHPUnit\Framework\ExpectationFailedException::class, "Já existe uma venda com o número {$numero}.");

    // Ao editar: o mesmo número passa, outro que já existe não.
    $outra = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['pay_term_number' => 30]);
    $foto = gvmFoto($this, $outra);
    expect(gvmEditar($this, $outra, [[$this->lona, 5.19, 50]], [GVM_LONA], 259.50, ['invoice_no' => $numero]))->toContain('Já existe uma venda')->and(gvmFoto($this, $outra))->toBe($foto);
    gvmEditar($this, $outra, [[$this->lona, 5.19, 50]], [GVM_LONA], 259.50, ['invoice_no' => $numero.'-B']);
    expect((string) DB::table('transactions')->where('id', $outra)->value('invoice_no'))->toBe($numero.'-B');
});

/** CONTA À MÃO: 5,190 m² × 50,00 = 259,50, como na venda; sai do estoque (50 − 5,19 = 44,81) e não há conta a receber. A venda igual, a prazo, deixa 259,50. */
it('UC-V472 [V0] bonificação por medida: mesmo valor e mesma baixa da venda, sem conta a receber, e continua bonificação ao editar', function () {
    $titulos = fn (int $id): float => (float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $id)->whereNull('deleted_at')
        ->where('status', '<>', 'cancelado')->sum('valor_total');
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['sub_type' => 'bonificacao', 'pay_term_number' => 30]);
    $t = DB::table('transactions')->where('id', $venda)->first(['sub_type', 'final_total', 'status']);
    expect([$t->sub_type, round((float) $t->final_total, 2), $t->status])->toBe(['bonificacao', 259.50, 'final'])
        ->and(round(EstoqueFixture::currentStock($this->lona, 0, $this->loc), 4))->toBe(44.81)->and($titulos($venda))->toBe(0.0);

    $e = $this->get("/sells/{$venda}/edit-v3")->assertOk()->viewData('page')['props']['edicao'];
    expect($e['bonificacao'])->toBeTrue();
    gvmEditar($this, $venda, [[$this->lona, 3.46, 50]], [GVM_LONA_DUAS], 173);
    $t = DB::table('transactions')->where('id', $venda)->first(['sub_type', 'final_total']);
    expect([$t->sub_type, round((float) $t->final_total, 2)])->toBe(['bonificacao', 173.0])->and($titulos($venda))->toBe(0.0)
        ->and(round(EstoqueFixture::currentStock($this->lona, 0, $this->loc), 4))->toBe(46.54);

    $comum = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['pay_term_number' => 30]);
    expect($titulos($comum))->toBe(259.50)
        ->and($this->get("/sells/{$comum}/edit-v3")->viewData('page')['props']['edicao']['bonificacao'])->toBeFalse();
});

it('UC-V473 [V0][T0] duplicar a venda por medida abre a cópia na V3, com medidas e preços e sem mexer em estoque nem dinheiro; sem medida ou sem a V3, o editor de sempre', function () {
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 100, ['pay_term_number' => 30]);
    $estoque = round(EstoqueFixture::currentStock($this->lona, 0, $this->loc), 4);
    $duplicar = function (int $id): int {
        $this->flushHeaders()->get("/sells/duplicate/{$id}");

        return (int) DB::table('transactions')->where('duplicated_from_id', $id)->max('id');
    };
    $copia = $duplicar($venda);
    $this->get("/sells/duplicate/{$venda}")->assertRedirect(url('/sells/'.($copia + 1).'/edit-v3'));

    $p = $this->get("/sells/{$copia}/edit-v3")->assertOk()->viewData('page')['props'];
    $origem = (string) DB::table('transactions')->where('id', $venda)->value('invoice_no');
    expect($p['edicao']['status'])->toBe('draft')->and($p['edicao']['duplicadaDe'])->toBe(['id' => $venda, 'numero' => $origem])->and((float) $p['edicao']['valores']['total'])->toBe(259.50)
        ->and((float) $p['cena']['itens'][0]['dimensoes']['altura'])->toBe(0.73)->and($p['cena']['itens'][0]['preco'])->toStartWith('50,00')
        ->and(DB::table('transaction_payments')->where('transaction_id', $copia)->count())->toBe(0)
        ->and(round(EstoqueFixture::currentStock($this->lona, 0, $this->loc), 4))->toBe($estoque);

    // Virou venda: só então sai do estoque, e com número próprio. 44,81 − 5,19 = 39,62.
    gvmEditar($this, $copia, [[$this->lona, 5.19, 50]], [GVM_LONA], 259.50, ['invoice_no' => '']);
    $t = DB::table('transactions')->where('id', $copia)->first(['status', 'invoice_no', 'final_total']);
    expect([$t->status, round((float) $t->final_total, 2)])->toBe(['final', 259.50])->and($t->invoice_no)->not->toBe($origem)
        ->and(round(EstoqueFixture::currentStock($this->lona, 0, $this->loc), 4))->toBe(39.62);

    $semMedida = gvmVender($this, [gvmLinha($this->lona, 1, 50)], [null], 50, 50);
    expect((string) $this->flushHeaders()->get("/sells/duplicate/{$semMedida}")->headers->get('Location'))->toEndWith('/edit');
    config(['feature-flags.forced_on' => '']);
    expect((string) $this->get("/sells/duplicate/{$venda}")->headers->get('Location'))->toEndWith('/edit');
});

it('UC-V477 [V0] o acréscimo da venda entra igual no total, na conta a receber, no papel e nas duas notas, e pode mudar ou sair depois', function () {
    gvmLigarOrdem($this);
    DB::table('nfe_naturezas_produto')->insert(['business_id' => $this->biz, 'product_id' => $this->lona->productId, 'natureza' => 'servico', 'codigo_servico' => '24.01',
        'fonte' => 'teste', 'created_at' => now(), 'updated_at' => now()]);
    $titulo = fn (int $id) => (float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $id)->whereNull('deleted_at')->value('valor_total');

    // À mão: 259,50 + 80,00 + 20,00 = 359,50. Na nota, 20,00 × 259,50 ÷ 339,50 = 15,29 no serviço e 4,71 na mercadoria.
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50), gvmLinha($this->adesivo, 1, 80)], [GVM_LONA, GVM_ADESIVO], 359.50, 0,
        ['pay_term_number' => 30, 'additional_expense_key_1' => 'Urgência', 'additional_expense_value_1' => 20]);
    $t = DB::table('transactions')->where('id', $venda)->first();
    expect([(float) $t->final_total, $t->additional_expense_key_1, (float) $t->additional_expense_value_1, $titulo($venda)])->toBe([359.5, 'Urgência', 20.0, 359.5]);
    expect(gvmPapel($venda))->toContain('Urgência R$ 20,00')->toContain('Total R$ 359,50')->not->toContain('Outros valores');
    $notas = app(SeparacaoNotasDaVenda::class)->separar($this->biz, $venda);
    expect([$notas['servico']['total'], $notas['mercadoria']['total']])->toBe([274.79, 84.71]);

    // Reaberta: a tela recebe o acréscimo para mudar. Trocado para 30,00, tudo acompanha.
    $inicio = fn () => $this->get("/sells/{$venda}/edit-v3")->assertOk()->viewData('page')['props']['edicao']['inicio']['acrescimo'];
    expect($inicio())->toBe(['valor' => '20,00', 'motivo' => 'Urgência']);
    gvmEditar($this, $venda, [[$this->lona, 5.19, 50], [$this->adesivo, 1, 80]], [GVM_LONA, GVM_ADESIVO], 369.50, ['additional_expense_key_1' => 'Urgência', 'additional_expense_value_1' => 30]);
    expect([(float) DB::table('transactions')->where('id', $venda)->value('final_total'), $titulo($venda)])->toBe([369.5, 369.5]);
    gvmEditar($this, $venda, [[$this->lona, 5.19, 50], [$this->adesivo, 1, 80]], [GVM_LONA, GVM_ADESIVO], 339.50, ['additional_expense_key_1' => '', 'additional_expense_value_1' => 0]);
    expect([$inicio(), $titulo($venda)])->toBe([['valor' => '0,00', 'motivo' => ''], 339.5]);

    // O valor à parte que veio da OS não é acréscimo: a nota o separa pelo nome, então a tela só mostra.
    DB::table('transactions')->where('id', $venda)->update(['additional_expense_key_1' => 'Mão de obra da OS', 'additional_expense_value_1' => 50]);
    expect($inicio())->toBeNull();
});

it('UC-V474 [V0][T0] placa sob encomenda é serviço e etiqueta para revenda é mercadoria: a venda por medida leva as duas naturezas até as notas, nova, editada e duplicada', function () {
    $natureza = fn (int $biz, object $p, string $n, ?string $codigo) => DB::table('nfe_naturezas_produto')->insert([
        'business_id' => $biz, 'product_id' => $p->productId, 'natureza' => $n, 'codigo_servico' => $codigo, 'fonte' => 'teste', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $natureza($this->biz, $this->lona, 'servico', '24.01');
    $natureza($this->biz, $this->adesivo, 'mercadoria', null);
    $partes = function (int $venda): array {
        $r = app(SeparacaoNotasDaVenda::class)->separar($this->biz, $venda);
        $linhas = fn (string $parte): array => array_map(fn (array $l): array => [$l['product_id'], $l['codigo_servico'], round($l['quantidade'], 4)], $r[$parte]['linhas']);

        return ['servico' => [$r['servico']['total'], $linhas('servico')], 'mercadoria' => [$r['mercadoria']['total'], $linhas('mercadoria')]];
    };
    $lona = $this->lona->productId;
    $adesivo = $this->adesivo->productId;

    // À mão: 5,190 m² × 50,00 = 259,50 de serviço; 1 m² × 80,00 = 80,00 de mercadoria.
    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50), gvmLinha($this->adesivo, 1, 80)], [GVM_LONA, GVM_ADESIVO], 339.50, 0, ['pay_term_number' => 30]);
    expect($partes($venda))->toBe(['servico' => [259.50, [[$lona, '24.01', 5.19]]], 'mercadoria' => [80.0, [[$adesivo, null, 1.0]]]]);

    // Medida nova: 3,460 × 50,00 = 173,00; a mercadoria não muda.
    gvmEditar($this, $venda, [[$this->lona, 3.46, 50], [$this->adesivo, 1, 80]], [GVM_LONA_DUAS, GVM_ADESIVO], 253);
    expect($partes($venda))->toBe(['servico' => [173.0, [[$lona, '24.01', 3.46]]], 'mercadoria' => [80.0, [[$adesivo, null, 1.0]]]]);

    $this->flushHeaders()->get("/sells/duplicate/{$venda}");
    $copia = (int) DB::table('transactions')->where('duplicated_from_id', $venda)->max('id');
    expect($partes($copia))->toBe($partes($venda));

    // Desconto de 25,30 (10%) vai proporcional: 173,00 − 17,30 e 80,00 − 8,00.
    $comDesconto = gvmVender($this, [gvmLinha($this->lona, 3.46, 50), gvmLinha($this->adesivo, 1, 80)], [GVM_LONA_DUAS, GVM_ADESIVO], 227.70, 0, ['pay_term_number' => 30, 'discount_amount' => 25.30]);
    expect([$partes($comDesconto)['servico'][0], $partes($comDesconto)['mercadoria'][0]])->toBe([155.70, 72.0]);

    // Na tela: o serviço diz que é NFS-e; a mercadoria segue com a prévia da NF-e; produto de outra empresa é 404.
    $aba = fn (int $produto) => $this->getJson("/sells/create-v3/produtos/{$produto}/impostos?quantidade=1&valor_unitario=50");
    expect($aba($lona)->assertOk()->json())->toBe(['natureza' => 'servico', 'codigo_servico' => '24.01'])
        ->and($aba($adesivo)->assertOk()->json('cfop'))->toBe('5102');
    $outra = (int) $this->seededSupportClientTenant()->id;
    $alheio = EstoqueFixture::singleProduct($outra);
    $natureza($outra, $alheio, 'servico', '24.01');
    $aba($alheio->productId)->assertNotFound();
});

it('UC-VCAN-20 [V0] cancelar no fluxo pronto da gráfica desfaz a venda inteira: estoque, situação, conta a receber e OS; com dinheiro recebido, recusa e nada muda', function () {
    app(\App\Domain\Fsm\Modelos\AplicarModelo::class)->aplicar($this->biz, 'grafica', null, null, (int) $this->user->id);
    $gerente = \Spatie\Permission\Models\Role::where('name', 'vendas.gerente#'.$this->biz)->firstOrFail();
    $enviar = \Spatie\Permission\Models\Role::where('name', 'vendas.enviar#'.$this->biz)->firstOrFail();
    $this->user->assignRole($gerente, $enviar);
    $titulo = fn (int $id) => DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $id)->whereNull('deleted_at')->value('status');
    $etapa = fn (int $id) => DB::table('transactions as t')->join('sale_process_stages as s', 's.id', '=', 't.current_stage_id')->where('t.id', $id)->value('s.key');

    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['pay_term_number' => 30]);
    expect($etapa($venda))->toBe('aprovado')->and($titulo($venda))->toBe('aberto')->and(round(EstoqueFixture::currentStock($this->lona, 0, $this->loc), 4))->toBe(44.81);
    $acao = collect($this->getJson("/api/sells/{$venda}/fsm-actions")->assertOk()->json('actions'))->firstWhere('key', 'cancelar');
    expect([$acao['can_execute'], $acao['has_side_effect']])->toBe([true, true]);
    // UC-SIDX-48: o menu da lista diz o mesmo que a gaveta, para quem pode e para quem não pode.
    $naLista = fn () => collect($this->getJson('/sells-list-json?per_page=100')->assertOk()->json('data'))->firstWhere('id', $venda)['pode_cancelar'];
    expect($naLista())->toBeTrue();
    $this->user->removeRole($gerente);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $this->user->unsetRelation('roles');
    expect($naLista())->toBe(collect($this->getJson("/api/sells/{$venda}/fsm-actions")->json('actions'))->firstWhere('key', 'cancelar')['can_execute'])->toBeFalse();
    $this->user->assignRole($gerente);

    $this->postJson("/sells/{$venda}/fsm-action", ['action_key' => 'cancelar', 'payload' => ['motivo' => 'Cliente desistiu']])->assertOk();
    expect([$etapa($venda), DB::table('transactions')->where('id', $venda)->value('status'), $titulo($venda)])->toBe(['cancelado', 'cancelled', 'cancelado'])
        ->and(round(EstoqueFixture::currentStock($this->lona, 0, $this->loc), 4))->toBe(50.0);
    Queue::assertNotPushed(\Modules\Whatsapp\Jobs\NotificarClienteCancelamentoJob::class);

    $paga = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 100, ['pay_term_number' => 30]);
    $r = $this->postJson("/sells/{$paga}/fsm-action", ['action_key' => 'cancelar', 'payload' => ['motivo' => 'Teste']]);
    expect($r->status())->toBeGreaterThanOrEqual(400)->and($r->getContent())->toContain('100,00')
        ->and([$etapa($paga), DB::table('transactions')->where('id', $paga)->value('status')])->toBe(['aprovado', 'final'])
        ->and(round(EstoqueFixture::currentStock($this->lona, 0, $this->loc), 4))->toBe(44.81);
});

it('UC-V481 [V0] a venda repetida entra nas etapas e vai para a produção ao virar venda, como a venda nova', function () {
    app(\App\Domain\Fsm\Modelos\AplicarModelo::class)->aplicar($this->biz, 'grafica', null, null, (int) $this->user->id);
    $this->user->assignRole(...\Spatie\Permission\Models\Role::whereIn('name', ['vendas.gerente#'.$this->biz, 'vendas.enviar#'.$this->biz])->get()->all());
    $etapa = fn (int $id) => DB::table('transactions as t')->leftJoin('sale_process_stages as s', 's.id', '=', 't.current_stage_id')->where('t.id', $id)->value('s.key');

    $venda = gvmVender($this, [gvmLinha($this->lona, 5.19, 50)], [GVM_LONA], 259.50, 0, ['pay_term_number' => 30]);
    $this->flushHeaders()->get("/sells/duplicate/{$venda}");
    $copia = (int) DB::table('transactions')->where('duplicated_from_id', $venda)->max('id');
    expect([$etapa($venda), $etapa($copia)])->toBe(['aprovado', null]);

    gvmEditar($this, $copia, [[$this->lona, 5.19, 50]], [GVM_LONA], 259.50, ['invoice_no' => '']);
    expect($etapa($copia))->toBe('aprovado')->and(DB::table('transactions')->where('id', $copia)->value('status'))->toBe('final')
        ->and(DB::table('sale_stage_history')->where('transaction_id', $copia)->count())->toBe(DB::table('sale_stage_history')->where('transaction_id', $venda)->count());

    // Salva antes como rascunho, ela espera na etapa de orçamento; transformada em venda, é aprovada do mesmo jeito.
    $this->flushHeaders()->get("/sells/duplicate/{$venda}");
    $guardada = (int) DB::table('transactions')->where('duplicated_from_id', $venda)->max('id');
    gvmEditar($this, $guardada, [[$this->lona, 5.19, 50]], [GVM_LONA], 259.50, ['invoice_no' => '', 'status' => 'draft']);
    expect([$guardada > $copia, $etapa($guardada), DB::table('transactions')->where('id', $guardada)->value('status')])->toBe([true, 'orcamento', 'draft']);
    gvmEditar($this, $guardada, [[$this->lona, 5.19, 50]], [GVM_LONA], 259.50, ['invoice_no' => '']);
    expect([$etapa($guardada), DB::table('transactions')->where('id', $guardada)->value('status')])->toBe(['aprovado', 'final'])
        ->and(DB::table('sale_stage_history')->where('transaction_id', $guardada)->count())->toBe(DB::table('sale_stage_history')->where('transaction_id', $copia)->count());

    // Editar de novo não repete a etapa nem volta a venda.
    $passos = DB::table('sale_stage_history')->where('transaction_id', $copia)->count();
    gvmEditar($this, $copia, [[$this->lona, 3.46, 50]], [GVM_LONA_DUAS], 173);
    expect($etapa($copia))->toBe('aprovado')->and(DB::table('sale_stage_history')->where('transaction_id', $copia)->count())->toBe($passos);
});
