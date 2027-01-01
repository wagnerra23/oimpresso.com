<?php

// @covers-us US-SELL-081
// @covers-us US-SELL-082

declare(strict_types=1);
// Cobre UC-V422 (resources/js/Pages/Sells/CreateV3.casos.md) — transformar o orçamento em venda aprova no processo do modelo.

use App\Domain\Fsm\Modelos\AplicarModelo;
use App\Domain\Fsm\Models\SaleProcessStage;
use App\Services\Sells\BaseEdicaoVendaV3;
use App\Transaction;
use App\User;
use App\Utils\ModuleUtil;
use Database\Seeders\FsmProcessoVendaComProducaoSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\EstoqueFixture;

/**
 * "Transformar em venda" na V3 aprova o orçamento no processo do modelo (UC-V422).
 *
 * Âncora: a lacuna medida no passo 4 da gráfica virtual (UC-V421, GraficaVirtualJornadaTest) — "Transformar
 * em venda não avança o processo do modelo: a venda final fica na etapa Orçamento até alguém aprovar". A
 * conversão passa a rodar a MESMA ação de aprovar do botão (a da etapa atual com destino "aprovado", a que o
 * GET /api/sells/{id}/fsm-actions lista), pelo mesmo motor (ExecuteStageActionService), e o gancho do
 * ProducaoServiceProvider cria 1 OS por item depois do commit, como no botão.
 *
 * Caminho sob teste, o de produção: POST /pos (orçamento da V3) e PUT /pos/{id} com `origem_tela=venda_v3`
 * (SellPosController@update → AprovarOrcamentoConvertidoV3). O payload do PUT é o que a V3 monta
 * (montarPayloadEdicaoVenda): a base do BaseEdicaoVendaV3 + linhas em texto pt-BR + `producao_linhas`.
 *
 * Valor (REGRA MESTRE), conta à mão: 12 × 10,00 + 2 × 5,00 = 130,00. Nada de valor muda aqui.
 *
 * ⛔ Tenant fictício 98 (ADR 0358). Nunca biz=4 nem biz=1.
 * Não roda local (proibicoes.md): lane `Pest (Sells · MySQL)` (sells-pest.yml), que tem as tabelas do PCP.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente (sqlite :memory: ou DB vazio) — roda na lane MySQL.');
    }

    $this->bizId = EstoqueFixture::businessId();
    expect($this->bizId)->toBe(98); // tenant fictício; nunca 4 nem 1
    $this->locationId = EstoqueFixture::locationId($this->bizId);
    $this->contactId = (int) DB::table('contacts')->where('business_id', $this->bizId)->orderBy('id')->value('id');
    $this->user = User::where('business_id', $this->bizId)->orderBy('id')->first();
    if (! $this->user || $this->contactId === 0) {
        $this->markTestSkipped('Sem user ou contato no business semeado.');
    }
    $this->actingAs($this->user);

    $business = \App\Business::findOrFail($this->bizId);
    $business->date_format = 'd/m/Y';
    $business->time_format = 24;
    $currency = DB::table('currencies')
        ->where('id', DB::table('business')->where('id', $this->bizId)->value('currency_id'))->first();
    session([
        'user.business_id' => $this->bizId,
        'user.id' => $this->user->id,
        'business' => $business,
        'currency' => [
            'id' => (int) ($currency->id ?? 1), 'code' => (string) ($currency->code ?? 'BRL'),
            'symbol' => (string) ($currency->symbol ?? 'R$'),
            'thousand_separator' => (string) ($currency->thousand_separator ?? '.'),
            'decimal_separator' => (string) ($currency->decimal_separator ?? ','),
        ],
    ]);
    v3aprPermitir($this->user, ['sell.create', 'sell.update', 'direct_sell.access', 'direct_sell.update', 'access_all_locations']);

    // Cliente padrão da empresa (getWalkInCustomer): sem ele a V3 não monta a gravação.
    if (! DB::table('contacts')->where('business_id', $this->bizId)->where('is_default', 1)->whereIn('type', ['customer', 'both'])->exists()) {
        DB::table('contacts')->where('id', $this->contactId)->update(['is_default' => 1, 'type' => 'customer']);
    }
    // Producao no pacote (como no GraficaVirtualJornadaTest).
    $this->partialMock(ModuleUtil::class, function ($m) {
        $m->shouldReceive('hasThePermissionInSubscription')->byDefault()->passthru();
        $m->shouldReceive('hasThePermissionInSubscription')->withSomeOfArgs('producao_module')->andReturn(true);
    });
    config(['feature-flags.forced_on' => '']);
});

function v3aprPermitir(User $user, array $nomes): void
{
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    foreach ($nomes as $nome) {
        Permission::findOrCreate($nome, 'web');
        $user->givePermissionTo($nome);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
}

/** Papel que avança o processo de venda do modelo (o AplicarModelo cria; o teste dá ou tira). */
function v3aprPapel(object $test): string
{
    return 'vendas.enviar#'.$test->bizId;
}

function v3aprDarPapel(object $test): void
{
    $test->user->assignRole(Role::firstOrCreate(['name' => v3aprPapel($test), 'guard_name' => 'web', 'business_id' => $test->bizId]));
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
}

/** Empresa no modelo `grafica`, com o roteiro padrão da casa: todo item vira OS ao aprovar. */
function v3aprGrafica(object $test): void
{
    app(AplicarModelo::class)->aplicar($test->bizId, 'grafica');
    DB::table('pcp_roteiros')->where('business_id', $test->bizId)->update(['padrao' => false]);
    $roteiro = (int) DB::table('pcp_roteiros')->insertGetId(['business_id' => $test->bizId, 'familia' => 'Comunicação visual',
        'nome' => 'Padrão V3APR '.uniqid(), 'ativo' => true, 'padrao' => true, 'created_at' => now(), 'updated_at' => now()]);
    $etapa = fn ($bloco, $nome, $horas) => ['business_id' => $test->bizId, 'roteiro_id' => $roteiro, 'bloco' => $bloco, 'trilha' => 0, 'ordem' => 0,
        'nome' => $nome, 'horas' => $horas, 'created_at' => now(), 'updated_at' => now()];
    DB::table('pcp_roteiro_etapas')->insert([$etapa(1, 'Impressão', 1), $etapa(2, 'Acabamento', 0.5)]);
    $test->roteiro = $roteiro;
}

/** Produto com estoque e lastro de compra (sem lastro o update recusa ao virar venda). */
function v3aprProduto(object $test, float $estoque = 30): object
{
    $produto = EstoqueFixture::singleProduct($test->bizId);
    EstoqueFixture::setStock($produto, 0, $test->locationId, $estoque);
    $compraId = (int) DB::table('transactions')->insertGetId([
        'business_id' => $test->bizId, 'type' => 'purchase', 'status' => 'received',
        'location_id' => $test->locationId, 'payment_status' => 'paid',
        'transaction_date' => now()->subDay(), 'total_before_tax' => 0, 'final_total' => 0,
        'created_by' => $test->user->id, 'essentials_duration' => 0,
        'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
    ]);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compraId, 'product_id' => $produto->productId,
        'variation_id' => $produto->variations[0]['variation_id'], 'quantity' => $estoque,
        'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 0, 'purchase_price_inc_tax' => 0, 'item_tax' => 0,
        'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
    ]);

    return $produto;
}

/** Linha no formato da V3 (gravacao-dominio.ts::montarPayloadVenda), desconto em %. */
function v3aprLinha(object $produto, float|string $qtd, float|string $preco): array
{
    return [
        'product_id' => $produto->productId, 'variation_id' => (int) $produto->variations[0]['variation_id'],
        'name' => 'x', 'variation' => null, 'sku' => 'x', 'quantity' => $qtd, 'unit_price' => $preco,
        'discount' => 0, 'discount_type' => 'percentage', 'imei_number' => '', 'unit_price_inc_tax' => $preco,
        'item_tax' => 0, 'tax_id' => null, 'line_discount_type' => 'percentage', 'line_discount_amount' => 0,
        'enable_stock' => 1, 'product_type' => 'single',
    ];
}

/** 2 peças de 3 × 2 m = 12 m² na linha A; B sem medida. */
function v3aprProducao(object $test): array
{
    return [['pecas' => 2, 'altura' => 3, 'largura' => 2, 'area' => 12, 'tipo_impressao' => 'Digital — UV',
        'local_aplicacao' => 'Fachada', 'funcionario_id' => $test->user->id], null];
}

/** Orçamento da V3 pelo store: A = 12 m² × 10,00, B = 2 × 5,00 (130,00). */
function v3aprOrcamento(object $test): array
{
    $a = v3aprProduto($test);
    $b = v3aprProduto($test);
    $response = $test->post('/pos', [
        'location_id' => $test->locationId, 'contact_id' => $test->contactId,
        'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'quotation', 'invoice_no' => '',
        'pay_term_number' => '', 'pay_term_type' => 'days', 'sinal_minimo_pct' => null,
        'commission_agent' => null, 'price_group' => null, 'default_price_group' => null,
        'tax_rate_id' => null, 'vehicle_id' => null,
        'products' => [v3aprLinha($a, 12, 10), v3aprLinha($b, 2, 5)],
        'payment' => [['amount' => 0, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']],
        'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00',
        'sale_note' => '', 'additional_notes' => '', 'staff_note' => '', 'is_recurring' => 0,
        'customer_secondary_address' => '', 'shipping_details' => '', 'shipping_address' => '',
        'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '',
        'is_direct_sale' => 1, 'is_save_and_print' => 0, 'final_total' => 130,
        'origem_tela' => 'venda_v3', 'producao_linhas' => v3aprProducao($test),
    ]);

    $id = (int) DB::table('transaction_sell_lines')->where('product_id', $a->productId)->value('transaction_id');
    \PHPUnit\Framework\Assert::assertGreaterThan(0, $id, 'store() não gravou o orçamento. status='.$response->status()
        .' erros='.json_encode(session('errors')?->getBag('default')->all() ?? [], JSON_UNESCAPED_UNICODE));
    $venda = DB::table('transactions')->where('id', $id)->first();
    \PHPUnit\Framework\Assert::assertSame(['draft', 1], [$venda->status, (int) $venda->is_quotation]);

    return [
        'id' => $id, 'a' => $a, 'b' => $b,
        'linhaA' => (int) DB::table('transaction_sell_lines')->where('transaction_id', $id)->where('product_id', $a->productId)->value('id'),
        'linhaB' => (int) DB::table('transaction_sell_lines')->where('transaction_id', $id)->where('product_id', $b->productId)->value('id'),
    ];
}

/** O PUT que a V3 manda: `$converter` = "Transformar em venda"; sem ele, regrava com o status da venda. */
function v3aprSalvar(object $test, array $o, bool $converter): void
{
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');
    $base = app(BaseEdicaoVendaV3::class)->daVenda(Transaction::findOrFail($o['id']));
    $linhas = [];
    foreach ([[$o['a'], 12, 10, $o['linhaA']], [$o['b'], 2, 5, $o['linhaB']]] as [$produto, $qtd, $preco, $sellLineId]) {
        $linha = v3aprLinha($produto, $pt($qtd), $pt($preco));
        $linha['discount'] = $pt(0);
        $linha['line_discount_amount'] = $pt(0);
        $linha['transaction_sell_lines_id'] = $sellLineId;
        $linhas[] = $linha;
    }
    $test->put("/pos/{$o['id']}", array_merge($base, [
        'contact_id' => $base['contact_id'], 'discount_type' => 'fixed', 'discount_amount' => 0,
        'shipping_charges' => 0, 'sale_note' => '', 'additional_notes' => '', 'staff_note' => '',
        'commission_agent' => null, 'price_group' => null, 'default_price_group' => null,
        'pay_term_number' => '', 'pay_term_type' => 'days', 'final_total' => 130.0, 'round_off_amount' => 0,
        'origem_tela' => 'venda_v3',
        'status' => $converter ? 'final' : $base['status'],
        'products' => $linhas,
        'producao_linhas' => v3aprProducao($test),
        'is_credit_sale' => 1,
    ], $converter ? ['invoice_no' => ''] : []));
}

function v3aprEtapa(int $txId): ?string
{
    $stageId = DB::table('transactions')->where('id', $txId)->value('current_stage_id');

    return $stageId === null ? null : SaleProcessStage::find($stageId)?->key;
}

/** Transições da venda que entraram em "aprovado" (cada aprovação deixa uma). */
function v3aprAprovacoes(object $test, int $txId)
{
    return DB::table('sale_stage_history as h')
        ->join('sale_process_stages as para', 'para.id', '=', 'h.to_stage_id')
        ->leftJoin('sale_process_stages as de', 'de.id', '=', 'h.from_stage_id')
        ->leftJoin('sale_stage_actions as a', 'a.id', '=', 'h.action_id')
        ->where('h.business_id', $test->bizId)->where('h.transaction_id', $txId)->where('para.key', 'aprovado')
        ->get(['h.action_id', 'a.key as acao', 'a.target_stage_id', 'para.id as para_id', 'de.key as de', 'h.user_id']);
}

function v3aprOrdens(object $test, int $txId)
{
    return DB::table('pcp_ordens')->where('business_id', $test->bizId)->where('transaction_id', $txId)->orderBy('id')->get();
}

it('UC-V422 · transformar o orçamento em venda roda a ação de aprovar do processo do modelo e cria 1 OS por item', function () {
    v3aprGrafica($this);
    v3aprDarPapel($this);
    $o = v3aprOrcamento($this);
    expect(v3aprEtapa($o['id']))->toBe('orcamento');
    expect(v3aprAprovacoes($this, $o['id']))->toHaveCount(0);

    v3aprSalvar($this, $o, true);

    $venda = DB::table('transactions')->where('id', $o['id'])->first();
    expect($venda->status)->toBe('final')->and((int) $venda->is_quotation)->toBe(0)
        ->and((float) $venda->final_total)->toBe(130.0)->and((int) $venda->business_id)->toBe($this->bizId);
    expect(v3aprEtapa($o['id']))->toBe('aprovado');

    // A mesma ação do botão: uma da etapa Orçamento com destino Aprovado, pelo motor (histórico com a ação e o usuário).
    $aprovacoes = v3aprAprovacoes($this, $o['id']);
    expect($aprovacoes)->toHaveCount(1);
    expect($aprovacoes[0]->action_id)->not->toBeNull()
        ->and((int) $aprovacoes[0]->target_stage_id)->toBe((int) $aprovacoes[0]->para_id)
        ->and($aprovacoes[0]->de)->toBe('orcamento')
        ->and((int) $aprovacoes[0]->user_id)->toBe((int) $this->user->id);

    // O gancho do ProducaoServiceProvider, depois do commit: 1 OS por item, com o roteiro padrão.
    $ordens = v3aprOrdens($this, $o['id']);
    expect($ordens)->toHaveCount(2);
    expect($ordens->pluck('transaction_sell_line_id')->map(fn ($i) => (int) $i)->all())->toEqualCanonicalizing([$o['linhaA'], $o['linhaB']]);
    expect($ordens->pluck('roteiro_id')->map(fn ($i) => (int) $i)->unique()->values()->all())->toBe([$this->roteiro]);
    $daLinhaA = $ordens->firstWhere('transaction_sell_line_id', $o['linhaA']);
    expect([(int) $daLinhaA->pecas, (float) $daLinhaA->area, $daLinhaA->local_aplicacao])->toBe([2, 12.0, 'Fachada']);
});

it('UC-V422 · venda final editada de novo não aprova de novo, e quem não pode aprovar converte sem avançar a etapa', function () {
    v3aprGrafica($this);

    // 1) Convertida e aprovada; salvar de novo a venda final não roda a ação outra vez nem cria OS.
    v3aprDarPapel($this);
    $o = v3aprOrcamento($this);
    v3aprSalvar($this, $o, true);
    expect(v3aprEtapa($o['id']))->toBe('aprovado');
    $ordensAntes = v3aprOrdens($this, $o['id'])->pluck('id')->all();
    expect($ordensAntes)->toHaveCount(2);

    v3aprSalvar($this, $o, false);
    expect(DB::table('transactions')->where('id', $o['id'])->value('status'))->toBe('final');
    expect(v3aprEtapa($o['id']))->toBe('aprovado');
    expect(v3aprAprovacoes($this, $o['id']))->toHaveCount(1);
    expect(v3aprOrdens($this, $o['id'])->pluck('id')->all())->toBe($ordensAntes);

    // 2) Sem o papel que aprova, a conversão grava a venda e a etapa fica em Orçamento (a policy do botão diz não).
    $this->user->removeRole(v3aprPapel($this));
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $semPapel = v3aprOrcamento($this);
    v3aprSalvar($this, $semPapel, true);
    expect(DB::table('transactions')->where('id', $semPapel['id'])->value('status'))->toBe('final');
    expect(v3aprEtapa($semPapel['id']))->toBe('orcamento');
    expect(v3aprAprovacoes($this, $semPapel['id']))->toHaveCount(0);
    expect(v3aprOrdens($this, $semPapel['id']))->toHaveCount(0);

    // Depois, com o papel, editar a venda final não aprova: ela não era orçamento antes desta gravação.
    v3aprDarPapel($this);
    v3aprSalvar($this, $semPapel, false);
    expect(v3aprEtapa($semPapel['id']))->toBe('orcamento');
    expect(v3aprAprovacoes($this, $semPapel['id']))->toHaveCount(0);
    expect(v3aprOrdens($this, $semPapel['id']))->toHaveCount(0);
});

it('UC-V422 · empresa sem processo, ou no venda_com_producao, converte o orçamento sem mexer na etapa', function () {
    // Sem modelo de gráfica: a V3 usa o venda_com_producao (UC-V400).
    if (Schema::hasTable('fsm_modelos_empresa')) {
        DB::table('fsm_modelos_empresa')->where('business_id', $this->bizId)->delete();
    }
    v3aprDarPapel($this);
    (new FsmProcessoVendaComProducaoSeeder())->runForBusiness($this->bizId);
    $processo = fn (bool $ativo) => DB::table('sale_processes')->where('business_id', $this->bizId)->where('key', 'venda_com_producao')->update(['active' => $ativo]);

    // 1) Processo desativado pela empresa: o orçamento nasce fora do pipeline e a conversão não cria etapa.
    $processo(false);
    $sem = v3aprOrcamento($this);
    expect(DB::table('transactions')->where('id', $sem['id'])->value('current_stage_id'))->toBeNull();
    v3aprSalvar($this, $sem, true);
    $venda = DB::table('transactions')->where('id', $sem['id'])->first();
    expect($venda->status)->toBe('final')->and($venda->current_stage_id)->toBeNull();
    expect(DB::table('sale_stage_history')->where('business_id', $this->bizId)->where('transaction_id', $sem['id'])->count())->toBe(0);
    expect(v3aprOrdens($this, $sem['id']))->toHaveCount(0);

    // 2) No venda_com_producao (etapas quote_*, sem "orcamento"): a etapa fica a mesma e nada é aprovado.
    $processo(true);
    $legado = v3aprOrcamento($this);
    $etapaAntes = DB::table('transactions')->where('id', $legado['id'])->value('current_stage_id');
    expect($etapaAntes)->not->toBeNull()->and(v3aprEtapa($legado['id']))->not->toBe('orcamento');
    v3aprSalvar($this, $legado, true);
    expect(DB::table('transactions')->where('id', $legado['id'])->value('status'))->toBe('final');
    expect(DB::table('transactions')->where('id', $legado['id'])->value('current_stage_id'))->toEqual($etapaAntes);
    expect(v3aprAprovacoes($this, $legado['id']))->toHaveCount(0);
    expect(v3aprOrdens($this, $legado['id']))->toHaveCount(0);
});

/** Venda de balcão da V3, já fechada: A = 12 m² × 10,00, B = 2 × 5,00 (130,00). Devolve o id. */
function v3aprBalcao(object $test, float $dinheiro, ?string $origem = 'venda_v3'): int
{
    config(['feature-flags.forced_on' => \App\Http\Controllers\SellsV3Controller::FLAG_GRAVAR]);
    v3aprPermitir($test->user, ['sell.payments']);
    $a = v3aprProduto($test);
    $b = v3aprProduto($test);
    $response = $test->post('/pos', [
        'location_id' => $test->locationId, 'contact_id' => $test->contactId, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final', 'invoice_no' => '',
        'pay_term_number' => '', 'pay_term_type' => 'days', 'sinal_minimo_pct' => null, 'commission_agent' => null, 'price_group' => null, 'default_price_group' => null,
        'tax_rate_id' => null, 'vehicle_id' => null, 'products' => [v3aprLinha($a, 12, 10), v3aprLinha($b, 2, 5)],
        'payment' => [['amount' => $dinheiro, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']],
        'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00', 'sale_note' => '', 'additional_notes' => '', 'staff_note' => '',
        'is_recurring' => 0, 'customer_secondary_address' => '', 'shipping_details' => '', 'shipping_address' => '', 'shipping_charges' => 0, 'shipping_status' => '',
        'delivered_to' => '', 'is_direct_sale' => 1, 'is_save_and_print' => 0, 'final_total' => 130, 'origem_tela' => $origem, 'producao_linhas' => v3aprProducao($test),
    ]);
    $id = (int) DB::table('transaction_sell_lines')->where('product_id', $a->productId)->value('transaction_id');
    \PHPUnit\Framework\Assert::assertGreaterThan(0, $id, 'a venda não gravou. status='.$response->status().' '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));

    return $id;
}

it('UC-V466 · a venda de balcão que já nasce fechada vai para a produção: uma OS por item, uma vez só, com as medidas', function (float $dinheiro, string $pago) {
    v3aprGrafica($this);
    v3aprDarPapel($this);
    $id = v3aprBalcao($this, $dinheiro);

    $venda = DB::table('transactions')->where('id', $id)->first();
    expect([$venda->status, $venda->payment_status, (float) $venda->final_total])->toBe(['final', $pago, 130.0]);
    expect(v3aprEtapa($id))->toBe('aprovado')->and(v3aprAprovacoes($this, $id))->toHaveCount(1);
    $ordens = v3aprOrdens($this, $id);
    expect($ordens)->toHaveCount(2);
    expect([(int) $ordens[0]->pecas, (float) $ordens[0]->altura, (float) $ordens[0]->largura, (float) $ordens[0]->area, $ordens[0]->local_aplicacao])->toBe([2, 3.0, 2.0, 12.0, 'Fachada']);
    expect($this->get('/sells/create-v3')->assertOk()->viewData('page')['props']['vendaSalva']['producao'])->toBe('aprovada');

    // O botão "1 OS por produto" depois não duplica.
    $this->postJson("/producao/vendas/{$id}/criar-os")->assertOk()->assertJson(['created_count' => 0, 'existing_count' => 2]);
    expect(v3aprOrdens($this, $id))->toHaveCount(2);
})->with(['paga em dinheiro' => [130.0, 'paid'], 'a prazo' => [0.0, 'due']]);

it('UC-V466 · quem não pode aprovar vende do mesmo jeito, a OS não abre e a tela diz que falta aprovar', function () {
    v3aprGrafica($this);
    $this->user->removeRole(Role::firstOrCreate(['name' => v3aprPapel($this), 'guard_name' => 'web', 'business_id' => $this->bizId]));
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $id = v3aprBalcao($this, 130);

    expect(DB::table('transactions')->where('id', $id)->value('status'))->toBe('final');
    expect(v3aprEtapa($id))->toBe('orcamento')->and(v3aprOrdens($this, $id))->toHaveCount(0);
    expect($this->get('/sells/create-v3')->assertOk()->viewData('page')['props']['vendaSalva']['producao'])->toBe('aguarda');
});

it('UC-V466 · orçamento salvo não abre OS, e empresa sem produção por OS segue como estava', function () {
    v3aprGrafica($this);
    v3aprDarPapel($this);
    $o = v3aprOrcamento($this);
    expect(v3aprEtapa($o['id']))->toBe('orcamento')->and(v3aprOrdens($this, $o['id']))->toHaveCount(0);

    DB::table('fsm_modelos_empresa')->updateOrInsert(['business_id' => $this->bizId], ['modelo' => 'legado', 'updated_at' => now()]);
    $id = v3aprBalcao($this, 130);
    expect(v3aprEtapa($id))->not->toBe('aprovado')->and(v3aprOrdens($this, $id))->toHaveCount(0);
    expect($this->get('/sells/create-v3')->assertOk()->viewData('page')['props']['vendaSalva']['producao'])->toBeNull();
});

/** A V3 salvando a venda de balcão já fechada: linhas `[sell_line_id|null, produto, quantidade, preço]` com a produção de cada uma. */
function v3aprEditarFechada(object $test, int $id, array $linhas, array $producao, float $total): string
{
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');
    $produtos = [];
    foreach ($linhas as [$sellLine, $produto, $qtd, $preco]) {
        $l = v3aprLinha($produto, $pt($qtd), $pt($preco));
        $l['discount'] = $l['line_discount_amount'] = $pt(0);
        $produtos[] = $l + ($sellLine ? ['transaction_sell_lines_id' => $sellLine] : []);
    }
    session()->forget('status');
    $test->put("/pos/{$id}", array_merge(app(BaseEdicaoVendaV3::class)->daVenda(Transaction::findOrFail($id)), [
        'price_group' => null, 'default_price_group' => null, 'final_total' => $total, 'round_off_amount' => 0, 'origem_tela' => 'venda_v3', 'status' => 'final',
        'products' => $produtos, 'producao_linhas' => $producao, 'is_credit_sale' => 1,
    ]));

    return (string) (session('status')['msg'] ?? '');
}

/** @return array{0: int, 1: list<object>} a venda de balcão a prazo e as linhas dela, com a OS de cada uma aberta */
function v3aprFechadaComOs(object $test): array
{
    v3aprGrafica($test);
    v3aprDarPapel($test);
    $id = v3aprBalcao($test, 0);
    expect(v3aprOrdens($test, $id))->toHaveCount(2);

    return [$id, DB::table('transaction_sell_lines')->where('transaction_id', $id)->orderBy('id')->get(['id', 'product_id', 'variation_id'])->all()];
}

$v3aprComoProduto = fn (object $l): object => (object) ['productId' => $l->product_id, 'variations' => [['variation_id' => $l->variation_id]]];

it('UC-V467 · mudou a medida da venda fechada e ninguém começou: a OS acompanha, o item tirado cancela a dele e o novo abre a sua', function () use ($v3aprComoProduto) {
    [$id, [$a, $b]] = v3aprFechadaComOs($this);
    $nova = ['pecas' => 1, 'altura' => 3, 'largura' => 2, 'area' => 6, 'tipo_impressao' => 'Digital — UV', 'local_aplicacao' => 'Vitrine', 'funcionario_id' => $this->user->id];
    $c = v3aprProduto($this);
    // À mão: 6 × 10,00 + 3 × 4,00 = 72,00.
    v3aprEditarFechada($this, $id, [[$a->id, $v3aprComoProduto($a), 6, 10], [null, $c, 3, 4]], [$nova, null], 72);

    expect((float) DB::table('transactions')->where('id', $id)->value('final_total'))->toBe(72.0);
    $porProduto = v3aprOrdens($this, $id)->keyBy('product_id');
    expect($porProduto)->toHaveCount(3);
    $os = $porProduto[$a->product_id];
    expect([(int) $os->pecas, (float) $os->area, (float) $os->quantidade, $os->local_aplicacao])->toBe([1, 6.0, 6.0, 'Vitrine']);
    expect(SaleProcessStage::find($porProduto[$b->product_id]->current_stage_id)->key)->toBe('cancelada');
    expect(DB::table('pcp_programacoes')->where('os_id', $porProduto[$b->product_id]->id)->where('os_tipo', 'pcp_ordem')->where('status', '<>', 'cancelada')->count())->toBe(0);
    expect((float) $porProduto[$c->productId]->quantidade)->toBe(3.0);
});

it('UC-V467 · a OS já começou: mudar ou tirar o item é recusado e nada grava; a instrução de produção segue livre', function () use ($v3aprComoProduto) {
    [$id, [$a, $b]] = v3aprFechadaComOs($this);
    $os = v3aprOrdens($this, $id)->firstWhere('product_id', $a->product_id);
    DB::table('pcp_programacoes')->where('os_id', $os->id)->where('os_tipo', 'pcp_ordem')->orderBy('bloco')->limit(1)->update(['status' => 'iniciada']);
    [$velha] = v3aprProducao($this);
    $foto = fn () => [(string) DB::table('transactions')->where('id', $id)->value('final_total'), DB::table('transaction_sell_lines')->where('transaction_id', $id)->orderBy('id')->pluck('quantity', 'id')->all(),
        v3aprOrdens($this, $id)->map(fn ($o) => [$o->id, $o->area, $o->quantidade, $o->current_stage_id])->all()];
    $antes = $foto();
    $linhaB = [$b->id, $v3aprComoProduto($b), 2, 5];

    expect(v3aprEditarFechada($this, $id, [[$a->id, $v3aprComoProduto($a), 6, 10], $linhaB], [['pecas' => 1, 'area' => 6] + $velha, null], 70))->toContain("a OS {$os->id} já começou");
    expect($foto())->toEqual($antes);
    expect(v3aprEditarFechada($this, $id, [$linhaB], [null], 10))->toContain('Não dá para tirar');
    expect($foto())->toEqual($antes);

    v3aprEditarFechada($this, $id, [[$a->id, $v3aprComoProduto($a), 12, 10], $linhaB], [['local_aplicacao' => 'Muro'] + $velha, null], 130);
    expect($foto())->toEqual($antes);
    expect(v3aprOrdens($this, $id)->firstWhere('product_id', $a->product_id)->local_aplicacao)->toBe('Muro');
});
