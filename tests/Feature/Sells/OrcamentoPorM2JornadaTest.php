<?php

// @covers-us US-SELL-087
// @covers-us US-COMVIS-002

declare(strict_types=1);

use App\Contracts\Grafica\PrecoPorMedida;
use App\Http\Controllers\SellsV3Controller;
use App\Services\Sells\BaseEdicaoVendaV3;
use App\Services\Sells\MedidasDaLinhaV3;
use App\Services\Sells\OrcamentoDaVendaEmPdf;
use App\Transaction;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Modules\Producao\Services\FichaDaOrdem;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\EstoqueFixture;
use Tests\Support\WithSeededTenant;

/**
 * Orçamento por m² na Venda V3, de ponta a ponta (UC-V443 a UC-V448 em CreateV3.casos.md).
 *
 * Âncora: pedido do [W] em 2026-12-21, "cadastrar material, orçar com medidas e acabamento, gerar o PDF,
 * virar venda e OS. Confira os valores com 3 casas decimais". Pelas rotas que as telas chamam, no tenant
 * fictício 98 isolado do 99 (ADR 0358). Nada sai para fora e nenhuma nota é emitida.
 *
 * Conta à mão:
 *   Lona, 50,00/m², perda 5%: 2 peças de 1,250 × 1,000 m → 1,250 × 1,05 × 2 = 2,625 m² × 50,00 = 131,25
 *     + 8 ilhoses × 1,50 = 12,00 → 143,25 → unitário 143,25 ÷ 2,625 = 54,5714 (volta: 143,2499 → 143,25)
 *   Adesivo, 40,00/m², mínimo 0,500 m²: 3 peças de 0,777 × 0,333 m = 0,776 m² → cobra 0,500 × 3 = 1,500 m²
 *     × 40,00 = 60,00 + bainha no perímetro 2 × (0,777 + 0,333) × 3 = 6,660 m × 2,00 = 13,32 → 73,32
 *     → unitário 73,32 ÷ 1,500 = 48,88
 *   Venda: 143,25 + 73,32 = 216,57. Estoque: 50 − 2,625 = 47,375 e 50 − 1,500 = 48,500.
 *   Emenda: lona 4,000 × 5,000 m em bobina de 3,200 → 1 emenda × 5,000 m × 4,00 = 20,00;
 *     20 × 1,05 = 21,000 m² × 50,00 = 1.050,00 → 1.070,00 → unitário 50,95238.
 *
 * Não roda local (proibicoes.md): lane `Pest (Sells · MySQL)`.
 */
uses(DatabaseTransactions::class, WithSeededTenant::class);

function om2Produto(object $t, string $nome, float $estoque): object
{
    $unidade = (int) DB::table('units')->insertGetId(['business_id' => $t->biz, 'actual_name' => 'Metro quadrado', 'short_name' => 'm2',
        'allow_decimal' => 1, 'created_by' => $t->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $produto = EstoqueFixture::singleProduct($t->biz);
    DB::table('products')->where('id', $produto->productId)->update(['name' => $nome, 'unit_id' => $unidade]);
    EstoqueFixture::setStock($produto, 0, $t->loc, $estoque);
    // Lastro de compra: sem ele o update recusa ao virar venda.
    $compra = (int) DB::table('transactions')->insertGetId([
        'business_id' => $t->biz, 'type' => 'purchase', 'status' => 'received', 'location_id' => $t->loc,
        'payment_status' => 'paid', 'transaction_date' => now()->subDay(), 'total_before_tax' => 0, 'final_total' => 0,
        'created_by' => $t->user->id, 'essentials_duration' => 0, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
    ]);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compra, 'product_id' => $produto->productId, 'variation_id' => $produto->variations[0]['variation_id'],
        'quantity' => $estoque, 'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 0, 'purchase_price_inc_tax' => 0, 'item_tax' => 0, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
    ]);

    return $produto;
}

/** Linha no formato de gravacao-dominio.ts. */
function om2Linha(object $produto, float|string $qtd, float|string $preco, float|string $zero = 0): array
{
    return [
        'product_id' => $produto->productId, 'variation_id' => (int) $produto->variations[0]['variation_id'],
        'name' => 'x', 'variation' => null, 'sku' => 'x', 'quantity' => $qtd, 'unit_price' => $preco,
        'discount' => $zero, 'discount_type' => 'percentage', 'imei_number' => '', 'unit_price_inc_tax' => $preco,
        'item_tax' => 0, 'tax_id' => null, 'line_discount_type' => 'percentage', 'line_discount_amount' => $zero,
        'enable_stock' => 1, 'product_type' => 'single',
    ];
}

function om2Producao(array $medida, array $conta, array $escolhas): array
{
    return ['pecas' => $medida['pecas'], 'altura' => $medida['altura_m'], 'largura' => $medida['largura_m'], 'area' => $conta['area_m2'],
        'tipo_impressao' => null, 'local_aplicacao' => null, 'funcionario_id' => null,
        'composicao' => ['preco_m2' => $conta['preco_m2'], 'acabamentos' => $escolhas]];
}

function om2Orcamento(object $t, array $linhas, array $producao, float $total): array
{
    return [
        'location_id' => $t->loc, 'contact_id' => $t->cliente, 'transaction_date' => now()->format('d/m/Y H:i'),
        'status' => 'quotation', 'invoice_no' => '', 'pay_term_number' => '', 'pay_term_type' => 'days', 'sinal_minimo_pct' => null,
        'commission_agent' => null, 'price_group' => null, 'default_price_group' => null, 'tax_rate_id' => null, 'vehicle_id' => null,
        'products' => $linhas, 'payment' => [['amount' => 0, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']],
        'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00',
        'sale_note' => 'Arte por conta do cliente', 'additional_notes' => 'Arte por conta do cliente', 'staff_note' => 'nota interna sigilosa',
        'is_recurring' => 0, 'customer_secondary_address' => '', 'shipping_details' => '', 'shipping_address' => '',
        'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '', 'is_direct_sale' => 1, 'is_save_and_print' => 0,
        'final_total' => $total, 'origem_tela' => 'venda_v3', 'producao_linhas' => $producao,
    ];
}

function om2Sessao(object $t): void
{
    $t->actingAs($t->user);
    session(['user.business_id' => $t->biz, 'user.id' => $t->user->id, 'business' => $t->business, 'currency' => $t->moeda]);
}

function om2Conta(object $t, object $produto, array $medida, array $escolhas): \Illuminate\Testing\TestResponse
{
    om2Sessao($t);

    return $t->postJson('/comunicacao-visual/api/venda/preco-da-linha', ['product_id' => $produto->productId, 'acabamentos' => $escolhas] + $medida);
}

/** Cadastra pelas APIs da tela de Materiais e guarda ids em $t. */
function om2Cadastrar(object $t): void
{
    om2Sessao($t);
    $s = $t->sufixo;
    $material = fn (array $d) => (int) $t->postJson('/comunicacao-visual/api/materiais', $d)->assertCreated()->json('material.id');
    $t->matLona = $material(['nome' => "Lona $s", 'categoria' => 'lona', 'unidade' => 'm2', 'preco_venda_m2' => 50, 'preco_custo_m2' => 21,
        'perda_pct' => 5, 'largura_bobina_m' => 3.2, 'preco_solda_m' => 4, 'product_id' => $t->lona->productId]);
    $t->matAdesivo = $material(['nome' => "Adesivo $s", 'categoria' => 'vinil', 'unidade' => 'm2', 'preco_venda_m2' => 40,
        'minimo_m2' => 0.5, 'product_id' => $t->adesivo->productId]);
    $acabamento = fn (array $d) => (int) $t->postJson('/comunicacao-visual/api/acabamentos', $d)->assertCreated()->json('acabamento.id');
    $t->ilhos = $acabamento(['nome' => "Ilhós $s", 'tipo' => 'unitario', 'preco' => 1.5]);
    $t->bainha = $acabamento(['nome' => "Bainha $s", 'tipo' => 'm_linear', 'preco' => 2]);
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasColumn('comvis_materiais', 'product_id') || ! Schema::hasColumn('sell_line_producao', 'composicao')) {
        $this->markTestSkipped('Schema UltimatePOS/ComunicacaoVisual ausente — roda na lane MySQL.');
    }
    $this->biz = EstoqueFixture::businessId();
    expect($this->biz)->toBe(98); // tenant fictício; nunca 4 nem 1
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    expect($this->outra)->toBe(99);
    $this->sufixo = substr(uniqid(), -6);

    $this->partialMock(ModuleUtil::class, function ($m) {
        $m->shouldReceive('hasThePermissionInSubscription')->byDefault()->passthru();
        $m->shouldReceive('isQuotaAvailable')->byDefault()->passthru();
        $m->shouldReceive('isQuotaAvailable')->withSomeOfArgs('products')->andReturn(true);
        foreach (['producao_module', 'comunicacao_visual_module'] as $pacote) {
            $m->shouldReceive('hasThePermissionInSubscription')->withSomeOfArgs($pacote)->andReturn(true);
        }
    });
    config(['feature-flags.forced_on' => SellsV3Controller::FLAG_GRAVAR]);
    $ssr = rtrim((string) config('inertia.ssr.url'), '/');
    $this->saidas = new ArrayObject;
    Http::fake(function ($r) use ($ssr) {
        if ($ssr === '' || ! str_starts_with($r->url(), $ssr)) {
            $this->saidas->append(parse_url($r->url(), PHP_URL_HOST));
        }

        return Http::response('', 599);
    });
    Mail::fake();
    Notification::fake();

    $this->loc = EstoqueFixture::locationId($this->biz, '-OM2');
    $this->user = User::where('business_id', $this->biz)->orderBy('id')->firstOrFail();
    $this->business = \App\Business::findOrFail($this->biz);
    $this->business->date_format = 'd/m/Y';
    $this->business->time_format = 24;
    $moeda = DB::table('currencies')->where('id', $this->business->currency_id)->first();
    $this->moeda = ['id' => (int) ($moeda->id ?? 1), 'code' => (string) ($moeda->code ?? 'BRL'), 'symbol' => (string) ($moeda->symbol ?? 'R$'),
        'thousand_separator' => (string) ($moeda->thousand_separator ?? '.'), 'decimal_separator' => (string) ($moeda->decimal_separator ?? ',')];
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    foreach (['sell.create', 'sell.update', 'sell.view', 'direct_sell.access', 'direct_sell.view', 'direct_sell.update',
        'access_all_locations', 'producao.access', 'fluxos.configurar', 'comvis.material.manage'] as $nome) {
        Permission::findOrCreate($nome, 'web');
        $this->user->givePermissionTo($nome);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente Teste M2',
        'contact_id' => 'OM2-'.uniqid(), 'mobile' => '', 'is_default' => 0, 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    if (! DB::table('contacts')->where('business_id', $this->biz)->where('is_default', 1)->whereIn('type', ['customer', 'both'])->exists()) {
        DB::table('contacts')->insert(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Consumidor final', 'contact_id' => 'OM2-CF-'.uniqid(),
            'mobile' => '', 'is_default' => 1, 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    $this->lona = om2Produto($this, 'Lona impressa '.$this->sufixo, 50);
    $this->adesivo = om2Produto($this, 'Adesivo recortado '.$this->sufixo, 50);
    $this->medLona = ['pecas' => 2, 'altura_m' => 1.25, 'largura_m' => 1.0];
    $this->medAdesivo = ['pecas' => 3, 'altura_m' => 0.777, 'largura_m' => 0.333];
});

it('UC-V447 · material, orçamento com medida e acabamento, PDF, venda e OS fecham no centavo, com 3 casas na medida', function () {
    om2Sessao($this);
    $this->post('/fluxos/modelo', ['modelo' => 'grafica'])->assertRedirect();
    $this->user->assignRole(Role::firstOrCreate(['name' => 'vendas.enviar#'.$this->biz, 'guard_name' => 'web', 'business_id' => $this->biz]));
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $roteiro = 'Padrão OM2 '.$this->sufixo;
    $this->post('/producao/roteiros', ['familia' => 'Comunicação visual', 'nome' => $roteiro, 'etapas' => [['nome' => 'Impressão', 'horas' => 1]]])->assertSessionHasNoErrors();
    $roteiroId = (int) DB::table('pcp_roteiros')->where('business_id', $this->biz)->where('nome', $roteiro)->value('id');
    $this->put("/producao/roteiros/{$roteiroId}/padrao", ['padrao' => true])->assertSessionHasNoErrors();
    $nfe = Schema::hasTable('nfe_emissoes') ? DB::table('nfe_emissoes')->count() : 0;

    // 1. Cadastro pela tela de Materiais; a V3 recebe o preço do material no lugar do preço do produto.
    om2Cadastrar($this);
    $grafica = $this->get('/sells/create-v3')->assertOk()->viewData('page')['props']['gravacao']['porMedida'];
    expect((float) $grafica['materiais'][$this->lona->productId]['preco'])->toBe(50.0)
        ->and(array_column($grafica['acabamentos'], 'id'))->toContain($this->ilhos, $this->bainha);

    // 2. A conta da linha (UC-V443), igual à conta à mão do cabeçalho.
    $escLona = [['acabamento_id' => $this->ilhos, 'quantidade' => 8]];
    $escAdesivo = [['acabamento_id' => $this->bainha]];
    $a = om2Conta($this, $this->lona, $this->medLona, $escLona)->assertOk()->json();
    $b = om2Conta($this, $this->adesivo, $this->medAdesivo, $escAdesivo)->assertOk()->json();
    expect([(float) $a['area_m2'], (float) $a['quantidade'], (float) $a['subtotal'], (float) $a['valor_acabamentos'], (float) $a['total'], $a['unitario']])
        ->toBe([2.5, 2.625, 131.25, 12.0, 143.25, '54.5714']);
    expect([(float) $b['area_m2'], (float) $b['quantidade'], (float) $b['subtotal'], (float) $b['valor_acabamentos'], (float) $b['total'], $b['unitario']])
        ->toBe([0.776, 1.5, 60.0, 13.32, 73.32, '48.88']);
    expect((float) $b['acabamentos'][0]['base'])->toBe(6.66);
    $emenda = om2Conta($this, $this->lona, ['pecas' => 1, 'altura_m' => 4, 'largura_m' => 5], [])->assertOk()->json();
    expect([(float) $emenda['quantidade'], (float) $emenda['subtotal'], (float) $emenda['valor_acabamentos'], (float) $emenda['total'], $emenda['unitario']])
        ->toBe([21.0, 1050.0, 20.0, 1070.0, '50.95238']);

    // 3. Orçamento gravado (UC-V444): quantidade × unitário fecha no total e o retrato fica na linha.
    $producao = [om2Producao($this->medLona, $a, $escLona), om2Producao($this->medAdesivo, $b, $escAdesivo)];
    $this->post('/pos', om2Orcamento($this, [om2Linha($this->lona, 2.625, 54.5714), om2Linha($this->adesivo, 1.5, 48.88)], $producao, 216.57));
    $vendaId = (int) DB::table('transaction_sell_lines')->where('product_id', $this->lona->productId)->value('transaction_id');
    expect($vendaId)->toBeGreaterThan(0, 'o orçamento não foi gravado: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));
    $linhas = DB::table('transaction_sell_lines')->where('transaction_id', $vendaId)->get()->keyBy('product_id');
    $linhaLona = $linhas[$this->lona->productId];
    $linhaAdesivo = $linhas[$this->adesivo->productId];
    expect((float) $linhaLona->quantity)->toBe(2.625)->and((float) $linhaAdesivo->quantity)->toBe(1.5);
    expect(round($linhaLona->quantity * $linhaLona->unit_price_inc_tax, 2))->toBe(143.25)
        ->and(round($linhaAdesivo->quantity * $linhaAdesivo->unit_price_inc_tax, 2))->toBe(73.32)
        ->and((float) DB::table('transactions')->where('id', $vendaId)->value('final_total'))->toBe(216.57);
    $medidas = MedidasDaLinhaV3::daVenda($this->biz, $vendaId);
    expect($medidas[(int) $linhaAdesivo->id])->toMatchArray(['pecas' => 3, 'altura' => 0.777, 'largura' => 0.333, 'area' => 0.776]);
    expect((float) $medidas[(int) $linhaLona->id]['composicao']['total'])->toBe(143.25);
    expect(EstoqueFixture::currentStock($this->lona, 0, $this->loc))->toBe(50.0); // orçamento não baixa

    // 4. PDF (UC-V446): medida e área em 3 casas, acabamento pelo nome, sem nada interno.
    om2Sessao($this);
    $pdf = $this->get("/sells/{$vendaId}/orcamento.pdf")->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf')->and(substr((string) $pdf->getContent(), 0, 5))->toBe('%PDF-');
    $papel = view(OrcamentoDaVendaEmPdf::VIEW, OrcamentoDaVendaEmPdf::montar(Transaction::findOrFail($vendaId)))->render();
    $papel = preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $papel))) ?? '';
    foreach (['1,250 × 1,000 m', '2 peças', '2,500 m²', "Ilhós {$this->sufixo}: 8 un", '0,777 × 0,333 m', '0,776 m²', "Bainha {$this->sufixo}: 6,660 m",
        'R$ 143,25', 'R$ 73,32', 'R$ 216,57', 'Cliente Teste M2', 'Arte por conta do cliente'] as $texto) {
        expect($papel)->toContain($texto);
    }
    foreach (['nota interna sigilosa', '2,625', 'perda', '54,57', 'Outros valores'] as $texto) {
        expect($papel)->not->toContain($texto);
    }

    // 5. O preço do cadastro sobe depois; o orçamento reaberto mantém o preço do dia (UC-V445).
    $this->putJson("/comunicacao-visual/api/materiais/{$this->matLona}", ['preco_venda_m2' => 80])->assertOk();
    $itens = collect($this->get("/sells/{$vendaId}/edit-v3")->assertOk()->viewData('page')['props']['cena']['itens'])->keyBy('sellLineId');
    expect((float) $itens[(int) $linhaLona->id]['composicao']['preco_m2'])->toBe(50.0)
        ->and((float) $itens[(int) $linhaLona->id]['ids']['precoVenda'])->toBe(50.0);

    // 6. Vira venda pelo PUT de sempre, com os números em texto pt-BR, como a tela manda.
    $base = app(BaseEdicaoVendaV3::class)->daVenda(Transaction::findOrFail($vendaId));
    $this->put("/pos/{$vendaId}", array_merge($base, [
        'discount_type' => 'fixed', 'discount_amount' => 0, 'shipping_charges' => 0, 'sale_note' => '', 'additional_notes' => '', 'staff_note' => '',
        'commission_agent' => null, 'price_group' => null, 'default_price_group' => null, 'pay_term_number' => '', 'pay_term_type' => 'days',
        'final_total' => 216.57, 'round_off_amount' => 0, 'origem_tela' => 'venda_v3', 'status' => 'final', 'invoice_no' => '', 'is_credit_sale' => 1,
        'products' => [
            om2Linha($this->lona, '2,6250', '54,5714', '0,0000') + ['transaction_sell_lines_id' => (int) $linhaLona->id],
            om2Linha($this->adesivo, '1,5000', '48,8800', '0,0000') + ['transaction_sell_lines_id' => (int) $linhaAdesivo->id],
        ],
        'producao_linhas' => $producao,
    ]));
    $venda = DB::table('transactions')->where('id', $vendaId)->first();
    expect($venda->status)->toBe('final', json_encode(session('status'), JSON_UNESCAPED_UNICODE))->and((float) $venda->final_total)->toBe(216.57);
    expect(EstoqueFixture::currentStock($this->lona, 0, $this->loc))->toEqualWithDelta(47.375, 0.00001)
        ->and(EstoqueFixture::currentStock($this->adesivo, 0, $this->loc))->toEqualWithDelta(48.5, 0.00001);

    // 7. Uma OS por item, com a medida das peças e os acabamentos sem preço (UC-PCROT-15 · UC-PCOSF-13).
    $ordens = DB::table('pcp_ordens')->where('business_id', $this->biz)->where('transaction_id', $vendaId)->get()->keyBy('transaction_sell_line_id');
    expect($ordens)->toHaveCount(2);
    $osLona = $ordens[(int) $linhaLona->id];
    $osAdesivo = $ordens[(int) $linhaAdesivo->id];
    expect([(int) $osLona->pecas, (float) $osLona->altura, (float) $osLona->largura, (float) $osLona->area, $osLona->acabamentos])
        ->toBe([2, 1.25, 1.0, 2.5, "Ilhós {$this->sufixo} 8 un"]);
    expect([(int) $osAdesivo->pecas, (float) $osAdesivo->altura, (float) $osAdesivo->largura, (float) $osAdesivo->area, $osAdesivo->acabamentos])
        ->toBe([3, 0.777, 0.333, 0.776, "Bainha {$this->sufixo} 6,66 m"]);
    expect(app(FichaDaOrdem::class)->montar($this->biz, (int) $osLona->id)['os']['acabamentos'])->toBe("Ilhós {$this->sufixo} 8 un");

    // 8. Venda fechada não sai mais como orçamento; nada foi enviado e nenhuma nota nasceu.
    $this->get("/sells/{$vendaId}/orcamento.pdf")->assertNotFound();
    expect($this->saidas->getArrayCopy())->toBe([]);
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();
    if (Schema::hasTable('nfe_emissoes')) {
        expect(DB::table('nfe_emissoes')->count())->toBe($nfe);
    }
});

it('UC-V444 · o servidor refaz a conta e recusa a venda inteira quando preço, área ou acabamento não conferem', function () {
    om2Cadastrar($this);
    $escolhas = [['acabamento_id' => $this->ilhos, 'quantidade' => 8]];
    $conta = om2Conta($this, $this->lona, $this->medLona, $escolhas)->assertOk()->json();
    $boa = om2Producao($this->medLona, $conta, $escolhas);
    $casos = [
        'unitário menor que a conta' => [2.625, 50.0, $boa, 131.25],
        'área menor que a cobrada' => [2.5, 54.5714, $boa, 136.43],
        'acabamento que não existe' => [2.625, 54.5714, array_replace_recursive($boa, ['composicao' => ['acabamentos' => [['acabamento_id' => 999999999]]]]), 143.25],
    ];
    foreach ($casos as $caso => [$qtd, $preco, $producao, $total]) {
        om2Sessao($this);
        $this->post('/pos', om2Orcamento($this, [om2Linha($this->lona, $qtd, $preco)], [$producao], $total));
        expect(DB::table('transaction_sell_lines')->where('product_id', $this->lona->productId)->count())->toBe(0, $caso);
        expect(json_encode(session('status'), JSON_UNESCAPED_UNICODE))->toContain('não foi gravada');
    }
    // Controle: a mesma linha, certa, grava.
    om2Sessao($this);
    $this->post('/pos', om2Orcamento($this, [om2Linha($this->lona, 2.625, 54.5714)], [$boa], 143.25));
    expect(DB::table('transaction_sell_lines')->where('product_id', $this->lona->productId)->count())->toBe(1);
});

it('UC-V443 · [T0] material, acabamento e orçamento da empresa 99 não entram na conta, na lista nem no PDF da 98', function () {
    om2Cadastrar($this);
    $ilhosAlheio = (int) DB::table('cv_acabamentos')->insertGetId(['business_id' => $this->outra, 'nome' => 'Ilhós alheio '.$this->sufixo,
        'tipo' => 'unitario', 'preco' => 1, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
    $produtoAlheio = EstoqueFixture::singleProduct($this->outra);
    $materialAlheio = (int) DB::table('comvis_materiais')->insertGetId(['business_id' => $this->outra, 'nome' => 'Lona alheia '.$this->sufixo, 'categoria' => 'lona',
        'unidade' => 'm2', 'preco_custo_m2' => 1, 'preco_venda_m2' => 7, 'ativo' => true, 'product_id' => $produtoAlheio->productId, 'created_at' => now(), 'updated_at' => now()]);

    om2Conta($this, $produtoAlheio, $this->medLona, [])->assertNotFound();
    om2Conta($this, $this->lona, $this->medLona, [['acabamento_id' => $ilhosAlheio, 'quantidade' => 1]])->assertStatus(422);
    $this->putJson("/comunicacao-visual/api/materiais/{$this->matLona}", ['product_id' => $produtoAlheio->productId])->assertStatus(422);

    $servico = app(PrecoPorMedida::class);
    $da98 = $servico->catalogo($this->biz);
    $da99 = $servico->catalogo($this->outra);
    expect(array_column($da98['materiais'], 'id'))->toContain($this->matLona)->not->toContain($materialAlheio)
        ->and(array_column($da98['acabamentos'], 'id'))->not->toContain($ilhosAlheio)
        ->and(array_column($da99['materiais'], 'id'))->toContain($materialAlheio)->not->toContain($this->matLona);
    expect($servico->calcular($this->outra, $this->lona->productId, $this->medLona))->toBeNull();

    $orcamentoAlheio = (int) DB::table('transactions')->insertGetId(['business_id' => $this->outra, 'type' => 'sell', 'status' => 'draft', 'is_quotation' => 1,
        'payment_status' => 'due', 'transaction_date' => now(), 'total_before_tax' => 1, 'final_total' => 1, 'created_by' => $this->user->id,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    om2Sessao($this);
    $this->get("/sells/{$orcamentoAlheio}/orcamento.pdf")->assertNotFound();
});

it('UC-V448 · do catálogo pronto ao PDF do cliente sem reabrir: salvo, o orçamento fica na tela com o link e o texto', function () {
    // Conta à mão: 2 peças de 1,250 × 1,000 m com 5% de perda = 2,625 m² × 40,00 = 105,00 (mínimo 0,500 não pega).
    Permission::findOrCreate('product.create', 'web');
    $this->user->givePermissionTo('product.create');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    DB::table('comvis_materiais')->where('business_id', $this->biz)->where('nome', 'Lona Mesh Perfurada')->delete();
    DB::table('contacts')->where('id', $this->cliente)->update(['mobile' => '48999990000']);
    om2Sessao($this);
    $this->postJson('/comunicacao-visual/api/materiais/catalogo-pronto', ['materiais' => [['nome' => 'Lona Mesh Perfurada', 'preco' => 40]], 'acabamentos' => []])
        ->assertOk()->assertJson(['materiais' => 1, 'produtos' => 1]);
    $produtoId = (int) DB::table('comvis_materiais')->where('business_id', $this->biz)->where('nome', 'Lona Mesh Perfurada')->value('product_id');
    $produto = (object) ['productId' => $produtoId, 'variations' => [['variation_id' => (int) DB::table('variations')->where('product_id', $produtoId)->value('id')]]];
    $conta = om2Conta($this, $produto, $this->medLona, [])->assertOk()->json();
    expect([(float) $conta['quantidade'], (float) $conta['total']])->toBe([2.625, 105.0]);
    $corpo = om2Orcamento($this, [array_merge(om2Linha($produto, 2.625, 40), ['enable_stock' => 0])], [om2Producao($this->medLona, $conta, [])], 105);

    // Salvo pela V3: abre o próprio orçamento, com o aviso só na primeira vez.
    om2Sessao($this);
    $pagina = $this->followingRedirects()->post('/pos', $corpo)->assertOk()->viewData('page');
    $vendaId = (int) DB::table('transaction_sell_lines')->where('product_id', $produtoId)->value('transaction_id');
    expect($vendaId)->toBeGreaterThan(0, 'o orçamento não foi gravado: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));
    expect($pagina['component'])->toBe('Sells/CreateV3')->and($pagina['props']['edicao']['saleId'])->toBe($vendaId)
        ->and($pagina['props']['edicao']['recemSalvo'])->toBeTrue();
    $envio = $pagina['props']['edicao']['envio'];
    $token = (string) DB::table('transactions')->where('id', $vendaId)->value('invoice_token');
    expect($token)->not->toBe('')->and($envio['pdf'])->toEndWith("/quote/{$token}/orcamento.pdf")
        ->and($envio['texto'])->toContain('Cliente Teste M2')->toContain('105,00')->toContain($envio['pdf'])
        ->and($envio['celular'])->toBe('48999990000')->and($envio['autorizado'])->toBeTrue();
    $denovo = $this->get("/sells/{$vendaId}/edit-v3")->assertOk()->viewData('page')['props']['edicao'];
    expect($denovo['recemSalvo'])->toBeFalse()->and($denovo['envio']['pdf'])->toBe($envio['pdf']);
    DB::table('contacts')->where('id', $this->cliente)->update(['whatsapp_consent' => 0]);
    expect($this->get("/sells/{$vendaId}/edit-v3")->viewData('page')['props']['edicao']['envio']['autorizado'])->toBeFalse();

    // O cliente abre sem login: o papel dele, contado no termômetro da proposta. Token errado não abre nada.
    auth()->logout();
    $pdf = $this->get("/quote/{$token}/orcamento.pdf")->assertOk();
    expect(substr((string) $pdf->getContent(), 0, 5))->toBe('%PDF-')->and($pdf->headers->get('x-robots-tag'))->toContain('noindex');
    expect((int) DB::table('transaction_quote_accesses')->where('business_id', $this->biz)->where('transaction_id', $vendaId)->value('open_count'))->toBe(1);
    $this->get('/quote/'.str_repeat('x', 64).'/orcamento.pdf')->assertNotFound();
    DB::table('transactions')->where('id', $vendaId)->update(['status' => 'final']);
    $this->get("/quote/{$token}/orcamento.pdf")->assertRedirect(route('show_invoice', ['token' => $token]));

    // Nada saiu para fora.
    expect($this->saidas->getArrayCopy())->toBe([]);
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();
});
