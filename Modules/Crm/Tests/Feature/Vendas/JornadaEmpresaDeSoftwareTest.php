<?php

declare(strict_types=1);

// @covers-us US-CRM-107

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;
use Tests\Support\EstoqueFixture;

require_once __DIR__.'/_ajuda.php';
uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * O roteiro de demonstração da empresa de software, do primeiro contato à mensalidade recebida, pelas rotas que as telas usam.
 * Cada etapa começa do que a anterior gravou. Empresa fictícia 98; nada sai para fora (Http falso, canal sem aparelho).
 *
 * Contas: 390,00 + 2 × 45,00 = 480,00 por mês; implantação 1.200,00; negócio 1.680,00.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa do MySQL.');
    }
    vdEmpresas();
    config(['inertia.ssr.enabled' => false]);
    Http::preventStrayRequests();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    vdLigar(['negocio_completo', 'proposta_com_itens', 'fechamento', 'implantacao', 'mensalidade_do_contrato', 'link_da_implantacao']);
    config(['recurringbilling.titulo_no_financeiro' => true]);
    app(\Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento::class)->definir(98, ['contratos', 'prazos']);
    app(\App\Services\Gestao\FuncoesDaGestao::class)->mudar(98, ['lucro_cliente' => true]);
    $this->marcos = vdPessoa('marcos', ['crm.funil.ver', 'crm.funil.editar', 'crm.vendas.gerir', 'crm.implantacao.ver', 'crm.implantacao.editar', 'financeiro.access', 'financeiro.dashboard.view',
        'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar', 'whatsapp.access', 'whatsapp.send', 'profit_loss_report.view', 'essentials.view_all_payroll', 'sell.create', 'direct_sell.access', 'sell.payments', 'direct_sell.view', 'access_all_locations']);
    $this->clara = vdContato(['name' => 'Clara Exemplo']);
    $this->flushSession();
    $this->actingAs($this->marcos);
});

it('UC-VDJOR-01 · do primeiro contato à mensalidade recebida, e o lucro do cliente fecha no centavo', function () {
    // 1. Primeiro contato vira negócio no funil.
    $this->post('/crm/funil', ['titulo' => 'Sistema para a Papelaria Exemplo', 'contact_id' => $this->clara, 'valor_estimado' => 1500])->assertSessionHasNoErrors();
    $n = (int) DB::table('crm_deals')->where('contact_id', $this->clara)->value('id');

    // 2. Proposta com itens; a conta é do servidor.
    $this->post("/crm/negocios/{$n}/proposta", vdProposta(['opcoes' => [['nome' => 'Loja', 'itens' => [
        ['descricao' => 'Plano Loja', 'tipo' => 'mensal', 'quantidade' => 1, 'preco' => 390, 'desconto_pct' => 0],
        ['descricao' => 'Usuário extra', 'tipo' => 'mensal', 'quantidade' => 2, 'preco' => 45, 'desconto_pct' => 0],
        ['descricao' => 'Implantação', 'tipo' => 'unico', 'quantidade' => 1, 'preco' => 1200, 'desconto_pct' => 0, 'horas' => 10],
    ]]]]))->assertSessionHasNoErrors();
    $oferta = (int) DB::table('crm_ofertas')->where('deal_id', $n)->value('id');
    $token = substr(app(\Modules\Crm\Services\Vendas\OfertaService::class)->link(98, $oferta, (int) $this->marcos->id)['url'], -48);

    // 3. A cliente aceita pelo link, sem login.
    auth()->logout();
    $this->get("/proposta/{$token}")->assertOk();
    $this->post("/proposta/{$token}/aceitar", ['opcao' => 1, 'nome' => 'Clara Exemplo', 'cargo' => 'Dona', 'li' => true])->assertSessionHasNoErrors();
    expect((float) vdD($n)->valor_estimado)->toBe(1680.0);

    // 4. Ganho: contrato, implantação com tarefas e mensalidade no valor aceito.
    $this->actingAs($this->marcos)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'ganho', 'prometido' => 'Importar os 400 produtos'])->assertSessionHasNoErrors();
    $dia = today()->addDays(5)->toDateString();
    $this->post("/crm/negocios/{$n}/mensalidade", ['primeira_cobranca' => $dia])->assertSessionHasNoErrors();
    $assinatura = DB::table('rb_subscriptions')->where('contact_id', $this->clara)->first();
    expect(json_decode($assinatura->metadata, true)['valor'])->toBe('480.00');

    // 4b. A implantação é cobrada uma vez, por uma venda em nome da cliente, já paga em Pix: assim ela entra no lucro dela.
    $conta = (int) DB::table('accounts')->insertGetId(['business_id' => 98, 'name' => 'Conta Demonstração', 'account_number' => '0', 'created_by' => $this->marcos->id, 'created_at' => now(), 'updated_at' => now()]);
    $banco = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => 98, 'account_id' => $conta, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '112', 'beneficiario_documento' => '00000000000000', 'beneficiario_razao_social' => 'Empresa fictícia', 'created_at' => now(), 'updated_at' => now()]);
    $loja = EstoqueFixture::locationId(98, '-VDJ');
    $servico = EstoqueFixture::singleProduct(98, false);
    DB::table('products')->where('id', $servico->productId)->update(['name' => 'Implantação']);
    $this->post('/pos', [
        'location_id' => $loja, 'contact_id' => $this->clara, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final',
        'invoice_scheme_id' => null, 'invoice_no' => '', 'pay_term_number' => '', 'pay_term_type' => 'days', 'tax_rate_id' => null,
        'products' => [['product_id' => $servico->productId, 'variation_id' => (int) $servico->variations[0]['variation_id'], 'quantity' => 1,
            'unit_price' => 1200, 'unit_price_inc_tax' => 1200, 'item_tax' => 0, 'tax_id' => null, 'line_discount_type' => 'fixed',
            'line_discount_amount' => 0, 'enable_stock' => 0, 'product_type' => 'single', 'imei_number' => '']],
        'payment' => [['amount' => 1200, 'method' => 'pix', 'paid_on' => now()->format('d/m/Y H:i'), 'account_id' => $conta, 'note' => '']],
        'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00', 'is_direct_sale' => 1, 'is_recurring' => 0,
        'commission_agent' => null, 'sale_note' => '', 'staff_note' => '', 'shipping_details' => '', 'shipping_address' => '', 'shipping_charges' => 0,
        'shipping_status' => '', 'delivered_to' => '', 'final_total' => 1200,
    ])->assertSessionHasNoErrors();
    expect((int) data_get(session('status'), 'success', 0))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE));
    $venda = DB::table('transactions')->where('business_id', 98)->where('type', 'sell')->where('contact_id', $this->clara)->sole();
    expect([(float) $venda->final_total, $venda->payment_status])->toBe([1200.0, 'paid']);
    $lucroHoje = fn () => collect(app(\App\Services\Gestao\LucroPorCliente::class)->noPeriodo(98, now()->toImmutable()->startOfMonth(), now()->toImmutable()->endOfDay())['clientes'])->firstWhere('id', $this->clara);

    // 5. Implantação: a equipe faz a parte dela, a cliente a dela pelo link, e o aceite encerra.
    $i = (int) DB::table('crm_implantacoes')->where('deal_id', $n)->value('id');
    $link = substr($this->postJson("/crm/implantacoes/{$i}/link")->assertOk()->json('url'), -48);
    $tarefas = fn () => collect(app(\Modules\Crm\Services\Vendas\ImplantacaoService::class)->tarefas(98, $i));
    for ($volta = 0; $volta < 60 && ($t = $tarefas()->first(fn ($x) => empty($x['feita_em']) && $x['liberada'])) !== null; $volta++) {
        $t['de_quem'] === 'cliente'
            ? $this->post("/implantacao/{$link}/tarefas/{$t['id']}", ['nome' => 'Clara Exemplo'])->assertSessionHasNoErrors()
            : $this->post("/crm/implantacoes/{$i}/tarefas/{$t['id']}", ['feita' => true])->assertSessionHasNoErrors();
    }
    expect($tarefas()->whereNull('feita_em'))->toHaveCount(0);
    $this->post("/implantacao/{$link}/aceitar", ['nome' => 'Clara Exemplo'])->assertSessionHasNoErrors();
    expect(DB::table('crm_implantacoes')->where('id', $i)->value('situacao'))->toBe('concluida');

    // 6. Atendimento: a dúvida vira chamado e meia hora de trabalho anotada.
    $canal = \Modules\Whatsapp\Entities\Channel::query()->withoutGlobalScopes()->forceCreate(['business_id' => 98, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Suporte', 'type' => 'whatsapp_whatsmeow',
        'status' => 'active', 'display_identifier' => '+55 47 3000-'.random_int(1000, 9999), 'config_json' => ['whatsmeow_user_token' => 'falso']]);
    DB::table('channel_user_access')->insert(['business_id' => 98, 'user_id' => $this->marcos->id, 'channel_id' => $canal->id, 'created_at' => now(), 'updated_at' => now()]);
    $c = (int) DB::table('conversations')->insertGetId(['business_id' => 98, 'channel_id' => $canal->id, 'contact_id' => $this->clara, 'customer_external_id' => random_int(10 ** 9, 10 ** 10).'@lid', 'contact_name' => 'Clara Exemplo',
        'status' => 'open', 'is_blocked' => false, 'created_at' => now(), 'updated_at' => now()]);
    $this->postJson("/atendimento/conversas/{$c}/chamado", ['texto' => 'A importação da planilha para no item 212'])->assertOk();
    $this->postJson("/atendimento/conversas/{$c}/tempo", ['minutos' => 30, 'descricao' => 'Ajuste da planilha'])->assertOk();
    expect(DB::table('whatsapp_atendimentos')->where('conversation_id', $c)->value('chamado_id'))->not->toBeNull();

    // 6b. A última tela do roteiro, no mesmo dia: 1.200,00 da implantação menos meia hora a 60,00.
    DB::table('users')->where('id', $this->marcos->id)->update(['essentials_salary' => 13200, 'essentials_pay_period' => 'month']);
    $c1 = $lucroHoje();
    expect([$c1['receita'], $c1['minutos'], $c1['custo_horas'], $c1['lucro']])->toEqual([1200.0, 30, 30.0, 1170.0]);

    // 7. A mensalidade vira fatura e título, e a baixa em Financeiro marca a fatura paga uma vez.
    app(InvoiceGeneratorService::class)->run(98, $dia, somenteSubscriptions: [(int) $assinatura->id]);
    $fatura = DB::table('rb_invoices')->where('subscription_id', $assinatura->id)->first();
    $titulo = DB::table('fin_titulos')->where('business_id', 98)->where('origem', 'recurring')->where('origem_id', $fatura->id)->first();
    expect((float) $fatura->valor)->toBe(480.0)->and((float) $titulo->valor_total)->toBe(480.0);
    $chave = (string) Str::uuid();
    foreach ([1, 2] as $x) { // o segundo clique não recebe de novo
        $this->post("/financeiro/unificado/{$titulo->id}/baixar", ['idempotency_key' => $chave, 'conta_bancaria_id' => $banco])->assertSessionMissing('error');
    }
    expect((float) DB::table('fin_titulo_baixas')->where('titulo_id', $titulo->id)->sum('valor_baixa'))->toBe(480.0)
        ->and(DB::table('rb_invoices')->where('id', $fatura->id)->value('status'))->toBe('paid');

    // 8. Lucro do cliente com o mês seguinte: 1.200,00 + 480,00, com a meia hora do suporte.
    $lucro = collect(app(\App\Services\Gestao\LucroPorCliente::class)->noPeriodo(98, now()->toImmutable()->startOfMonth(), now()->toImmutable()->addMonth()->endOfMonth())['clientes'])->firstWhere('id', $this->clara);
    expect($lucro['receita'])->toEqual(1680.0)->and($lucro['minutos'])->toBe(30);
});
