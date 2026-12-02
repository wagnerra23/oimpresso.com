<?php

declare(strict_types=1);
// @covers-us US-ASSOC-018
// @covers-us US-ASSOC-028

use App\Models\VivaFibro\Aceite;
use App\Services\VivaFibro\Documentos;
use App\Services\VivaFibro\Planos;
use App\Services\VivaFibro\SituacaoAssinatura;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\CobrancaVivaFibro;
use Modules\NFSe\Jobs\EmitirNfseJob;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;
use Modules\Superadmin\Entities\Package;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * PR C1 — "Vender sozinho (associação)" · lista fechada C1-01..C1-08, C1-11 (ADR 0471).
 * Contrato: resources/js/Pages/Site/CadastroVivaFibro.casos.md.
 *
 * A empresa que VENDE é a 98 (tenant fictício canônico, ADR 0358). Cada cadastro cria uma empresa
 * nova (fictícia, some com a transação). Cobrança em sandbox: credenciais `ambiente=sandbox`,
 * webhooks simulados no endpoint real, NFS-e só DESPACHADA (Bus::fake) — nunca chega a prefeitura.
 * Nenhum dado de paciente real: só nomes "Fixture".
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + triggers. A lane é verticais-pest (MySQL).
 */
const VF_VENDEDORA = 98;
const VF_SEGREDO_INTER = 'segredo-inter-sandbox-fixture';
const VF_SEGREDO_ASAAS = 'segredo-asaas-sandbox-fixture';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('vivafibro_aceites') || ! Schema::hasColumn('assoc_associacoes', 'assinatura_id')) {
        $this->markTestSkipped('Exige MySQL com as migrations do C1 (ADR 0358).');
    }
    $this->seededTenant();
    $this->withoutVite();
    config(['vivafibro.empresa_vendedora' => VF_VENDEDORA]);
    // Permissões que o cadastro padrão de empresa dá ao papel Caixa (BusinessUtil::newBusinessDefaultResources).
    foreach (['sell.view', 'sell.create', 'sell.update', 'sell.delete', 'access_all_locations', 'view_cash_register', 'close_cash_register'] as $p) {
        \Spatie\Permission\Models\Permission::findOrCreate($p, 'web');
    }

    // Pacote Associações (preço 0: a cobrança é no RecurringBilling, não no pacote do ERP).
    Package::create([
        'name' => 'VivaFibro Associações (fixture)', 'description' => 'fixture', 'location_count' => 0,
        'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0, 'interval' => 'years',
        'interval_count' => 99, 'trial_days' => 0, 'price' => 0, 'created_by' => 1, 'is_active' => 1,
        'custom_permissions' => ['associacoes_module' => '1'],
    ]);
    DB::table('nfse_provider_configs')->insert([
        'business_id' => VF_VENDEDORA, 'provider' => 'sn_nfse', 'municipio_codigo_ibge' => '4218707',
        'serie_default' => '1', 'lc116_codigo_default' => '1.05', 'aliquota_iss' => 0.02,
        'ambiente' => 'homologacao', 'created_at' => now(), 'updated_at' => now(),
    ]);
    foreach ([['inter', VF_SEGREDO_INTER], ['asaas', VF_SEGREDO_ASAAS]] as [$gw, $segredo]) {
        PaymentGatewayCredential::create([
            'business_id' => VF_VENDEDORA, 'gateway_key' => $gw, 'ambiente' => 'sandbox', 'ativo' => true,
            'config_json' => ['webhook_secret' => $segredo],
        ]);
    }
});

/** CNPJ válido aleatório (fictício). */
function vfCnpj(): string
{
    $n = array_map('intval', str_split(str_pad((string) random_int(10_000_000, 99_999_999), 8, '0').'0001'));
    foreach ([[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $pesos) {
        $s = 0;
        foreach ($pesos as $i => $p) {
            $s += $n[$i] * $p;
        }
        $r = $s % 11;
        $n[] = $r < 2 ? 0 : 11 - $r;
    }

    return implode('', $n);
}

/** @return array<string, mixed> */
function vfDados(array $o = []): array
{
    $u = substr(uniqid(), -7);

    return array_replace([
        'associacao' => "Associação Fixture {$u}", 'cnpj' => vfCnpj(), 'cidade' => 'Cidade Fixture', 'uf' => 'SC',
        'nome' => 'Pessoa Fixture', 'email' => "fixture.{$u}@exemplo.test", 'usuario' => "fixture.{$u}",
        'senha' => 'senha-fixture-123', 'plano' => 'associacao', 'ciclo' => 'mensal',
        'aceites' => ['termos' => true, 'privacidade' => true, 'operador' => true],
    ], $o);
}

/** @return array{empresa: int, ficha: object, sub: object} */
function vfCadastrar($t, array $o = []): array
{
    $d = vfDados($o);
    $t->post('/cadastro/vivafibro', $d)->assertRedirect(route('login.vivafibro'))->assertSessionHasNoErrors();
    $ficha = DB::table('assoc_associacoes')->where('business_id', VF_VENDEDORA)->where('nome', $d['associacao'])->first();
    $sub = DB::table('rb_subscriptions')->where('business_id', VF_VENDEDORA)->where('id', (int) $ficha->assinatura_id)->first();

    return ['empresa' => (int) $ficha->empresa_id, 'ficha' => $ficha, 'sub' => $sub, 'dados' => $d];
}

/** Põe a assinatura na 1ª mensalidade (fim do teste) e gera a fatura como o cron das 03:00. */
function vfPrimeiraFatura(array $c, ?Carbon $hoje = null): object
{
    $hoje ??= Carbon::parse((string) $c['sub']->start_date);
    app(CobrancaVivaFibro::class)->virarCiclo(VF_VENDEDORA, $hoje);
    app(InvoiceGeneratorService::class)->run(VF_VENDEDORA, $hoje->toDateString(), false, 0, [(int) $c['sub']->id]);
    $f = DB::table('rb_invoices')->where('business_id', VF_VENDEDORA)->where('subscription_id', (int) $c['sub']->id)->orderByDesc('id')->first();
    expect($f)->not->toBeNull();

    return $f;
}

it('C1-01 · UC-VFCAD-01 · cadastro cria empresa, usuário Admin, pacotes do plano e teste de 30 dias', function () {
    $c = vfCadastrar($this, ['plano' => 'premium']);
    $biz = DB::table('business')->where('id', $c['empresa'])->first();
    $dono = \App\User::find((int) $biz->owner_id);

    expect($c['empresa'])->toBeGreaterThan(0)
        ->and($dono->business_id)->toBe($c['empresa'])
        ->and($dono->username)->toBe($c['dados']['usuario'])
        ->and($dono->hasRole('Admin#'.$c['empresa']))->toBeTrue()
        // pacote Associações assinado na empresa nova (sem cobrança do ERP)
        ->and(DB::table('subscriptions')->where('business_id', $c['empresa'])->where('status', 'approved')->exists())->toBeTrue()
        // o plano vale na empresa da associação (Premium abre o dossiê)
        ->and(DB::table('assoc_associacoes')->where('business_id', $c['empresa'])->value('plano'))->toBe('premium')
        // 30 dias grátis, sem cartão: assinatura em teste com a cobrança começando em 30 dias
        ->and($c['sub']->status)->toBe('trialing')
        ->and($c['sub']->payment_method)->not->toBe('cartao')
        ->and(Carbon::parse((string) $c['sub']->start_date)->toDateString())->toBe(now()->addDays((int) config('vivafibro.trial_dias'))->toDateString())
        ->and(app(SituacaoAssinatura::class)->calcular($c['empresa'], Carbon::today())['situacao'])->toBe(SituacaoAssinatura::TESTE);
});

it('C1-02 · UC-VFCAD-02 · cadastro repetido (mesmo CNPJ ou e-mail) é recusado com mensagem clara', function () {
    $c = vfCadastrar($this);
    $empresas = DB::table('business')->count();

    $this->from('/cadastro/vivafibro')->post('/cadastro/vivafibro', vfDados(['cnpj' => $c['dados']['cnpj']]))
        ->assertSessionHasErrors(['cnpj' => 'Este CNPJ já tem cadastro na VivaFibro. Entre com o usuário da sua associação ou fale com a gente.']);
    $this->from('/cadastro/vivafibro')->post('/cadastro/vivafibro', vfDados(['email' => strtoupper($c['dados']['email'])]))
        ->assertSessionHasErrors(['email' => 'Este e-mail já tem cadastro. Use "Esqueci a senha" na tela de entrada.']);

    expect(DB::table('business')->count())->toBe($empresas);
});

it('C1-03 plano por faixa: o preço segue os associados ativos e muda de faixa no ciclo seguinte', function () {
    $c = vfCadastrar($this);
    $inicio = Carbon::parse((string) $c['sub']->start_date);
    $f1 = vfPrimeiraFatura($c, $inicio);
    expect((float) $f1->valor)->toBe((float) Planos::mensal('associacao', 0));

    // A associação passa a ter 51 associados ativos no meio do ciclo: a fatura já emitida não muda.
    $fichaPropria = (int) DB::table('assoc_associacoes')->where('business_id', $c['empresa'])->value('id');
    foreach (range(1, 51) as $i) {
        $contato = DB::table('contacts')->insertGetId(['business_id' => $c['empresa'], 'type' => 'customer', 'name' => "Associada Fixture {$i}", 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Associada::withoutGlobalScopes()->create(['business_id' => $c['empresa'], 'associacao_id' => $fichaPropria, 'contact_id' => $contato, 'entrou_em' => now()->toDateString(), 'situacao' => 'ativa']);
    }
    expect((float) DB::table('rb_invoices')->where('id', $f1->id)->value('valor'))->toBe((float) Planos::mensal('associacao', 0));

    // Perto do próximo vencimento, a virada confere a faixa; a fatura do ciclo seguinte sai na faixa nova.
    DB::table('rb_invoices')->where('id', $f1->id)->update(['status' => 'paid', 'pago_em' => now()]);
    $proximo = Carbon::parse((string) DB::table('rb_subscriptions')->where('id', $c['sub']->id)->value('next_due_date'));
    $r = app(CobrancaVivaFibro::class)->virarCiclo(VF_VENDEDORA, $proximo->copy()->subDay());
    app(InvoiceGeneratorService::class)->run(VF_VENDEDORA, $proximo->toDateString(), false, 0, [(int) $c['sub']->id]);
    $f2 = DB::table('rb_invoices')->where('subscription_id', $c['sub']->id)->orderByDesc('id')->first();

    expect($r['reajustadas'])->toBe(1)
        ->and((int) $f2->id)->not->toBe((int) $f1->id)
        ->and((float) $f2->valor)->toBe((float) Planos::mensal('associacao', 1));
});

it('C1-04 · UC-VFCAD-04 · anual cobra 10 meses; mensal cobra o mês cheio; nenhum valor fora da tabela aprovada', function () {
    $tabela = ['associacao' => [79, 139, 219], 'premium' => [199, 279, 399]]; // aprovada por [W] 2026-12-02
    foreach ($tabela as $plano => $mensais) {
        expect(config("vivafibro.planos.{$plano}.mensal"))->toBe($mensais);
        foreach ([0 => 0, 1 => 51, 2 => 201] as $faixa => $ativos) {
            expect(CobrancaVivaFibro::valor($plano, $ativos, 'mensal'))->toBe((float) $mensais[$faixa])
                ->and(CobrancaVivaFibro::valor($plano, $ativos, 'anual'))->toBe((float) ($mensais[$faixa] * 10));
        }
    }
    expect(config('vivafibro.faixas'))->toBe([50, 200, 500])
        ->and(CobrancaVivaFibro::valor('premium', 501, 'mensal'))->toBeNull()
        ->and(CobrancaVivaFibro::valor('inventado', 10, 'mensal'))->toBeNull();

    // A tela recebe a tabela da config (nada fixo no .tsx).
    $this->get('/cadastro/vivafibro')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $p) => $p
        ->component('Site/CadastroVivaFibro', false)
        ->where('trialDias', (int) config('vivafibro.trial_dias'))
        ->where('planos.1.faixas.2.mensal', 399)
        ->where('planos.1.faixas.2.anual', 3990)
        ->has('documentos', 4));

    // Ponta a ponta: o cadastro anual gera fatura de 10 mensalidades.
    $c = vfCadastrar($this, ['plano' => 'premium', 'ciclo' => 'anual']);
    expect((float) vfPrimeiraFatura($c)->valor)->toBe(199.0 * 10);

    // Nenhum preço fixo fora da config: os serviços não carregam a tabela.
    foreach (['Modules/Associacoes/Services/CobrancaVivaFibro.php', 'app/Services/VivaFibro/Planos.php', 'resources/js/Pages/Site/CadastroVivaFibro.tsx'] as $arq) {
        $fonte = (string) file_get_contents(base_path($arq));
        foreach ([79, 139, 219, 199, 279, 399] as $preco) {
            expect(preg_match('/(?<![\d.])'.$preco.'(?![\d.])/', $fonte))->toBe(0, "{$arq} tem o preço {$preco} fixo");
        }
    }
});

it('C1-05 pagamento confirmado (webhook Pix e boleto) libera a assinatura e emite a NFS-e', function () {
    Bus::fake([EmitirNfseJob::class]);
    // Pix (Inter) na associação A
    $a = vfCadastrar($this);
    $fa = vfPrimeiraFatura($a);
    DB::table('rb_invoices')->where('id', $fa->id)->update(['gateway' => 'inter', 'gateway_ref' => 'TXIDVFA'.str_pad((string) $fa->id, 20, '0', STR_PAD_LEFT)]);
    $hojeVencido = Carbon::parse((string) $fa->vencimento)->addDay();
    expect(app(SituacaoAssinatura::class)->calcular($a['empresa'], $hojeVencido)['situacao'])->toBe(SituacaoAssinatura::SOMENTE_LEITURA);

    $this->withHeaders(['X-Inter-Webhook-Secret' => VF_SEGREDO_INTER])->postJson('/webhooks/inter/pix/'.VF_VENDEDORA, ['pix' => [[
        'endToEndId' => 'E2EVFA'.$fa->id, 'txid' => DB::table('rb_invoices')->where('id', $fa->id)->value('gateway_ref'),
        'valor' => number_format((float) $fa->valor, 2, '.', ''), 'horario' => now()->toIso8601String(),
    ]]])->assertOk();

    // Boleto (Asaas) na associação B
    $b = vfCadastrar($this);
    $fb = vfPrimeiraFatura($b);
    $this->withHeaders(['asaas-access-token' => VF_SEGREDO_ASAAS])->postJson('/api/webhooks/asaas/'.VF_VENDEDORA, [
        'id' => 'evt_vf_'.$fb->id, 'event' => 'PAYMENT_RECEIVED',
        'payment' => ['id' => 'pay_vf_'.$fb->id, 'billingType' => 'BOLETO', 'externalReference' => $fb->numero_documento, 'value' => (float) $fb->valor, 'paymentDate' => now()->toDateString()],
    ])->assertOk();

    foreach ([[$a, $fa], [$b, $fb]] as [$c, $f]) {
        expect(DB::table('rb_invoices')->where('id', $f->id)->value('status'))->toBe('paid')
            ->and(app(SituacaoAssinatura::class)->calcular($c['empresa'], $hojeVencido)['situacao'])->toBe(SituacaoAssinatura::ATIVA);
    }
    Bus::assertDispatchedTimes(EmitirNfseJob::class, 2);
});

it('C1-06 webhook repetido ou com assinatura inválida não cobra nem libera duas vezes', function () {
    Bus::fake([EmitirNfseJob::class]);
    $c = vfCadastrar($this);
    $f = vfPrimeiraFatura($c);
    $evento = [
        'id' => 'evt_vf_rep_'.$f->id, 'event' => 'PAYMENT_RECEIVED',
        'payment' => ['id' => 'pay_vf_rep_'.$f->id, 'externalReference' => $f->numero_documento, 'value' => (float) $f->valor, 'paymentDate' => now()->toDateString()],
    ];

    // assinatura inválida: recusado, nada muda
    $this->withHeaders(['asaas-access-token' => 'segredo-errado'])->postJson('/api/webhooks/asaas/'.VF_VENDEDORA, $evento)->assertStatus(401);
    expect(DB::table('rb_invoices')->where('id', $f->id)->value('status'))->toBe('open');
    Bus::assertNotDispatched(EmitirNfseJob::class);

    // válido duas vezes: paga uma vez, uma NFS-e
    $this->withHeaders(['asaas-access-token' => VF_SEGREDO_ASAAS])->postJson('/api/webhooks/asaas/'.VF_VENDEDORA, $evento)->assertOk();
    $this->withHeaders(['asaas-access-token' => VF_SEGREDO_ASAAS])->postJson('/api/webhooks/asaas/'.VF_VENDEDORA, $evento)->assertOk()->assertJson(['skipped' => 'duplicate']);
    // e o mesmo pagamento reentregue com outro id de evento também não emite a 2ª nota
    event(new \Modules\RecurringBilling\Events\InvoicePaid(VF_VENDEDORA, (string) $f->numero_documento, (float) $f->valor, now()->toDateString()));

    expect(DB::table('rb_invoices')->where('id', $f->id)->value('status'))->toBe('paid');
    Bus::assertDispatchedTimes(EmitirNfseJob::class, 1);
});

it('C1-07 fim do teste sem pagamento: leitura e exportação funcionam, escrita volta 403 com aviso', function () {
    $c = vfCadastrar($this);
    $dono = \App\User::find((int) DB::table('business')->where('id', $c['empresa'])->value('owner_id'));
    // o teste acabou ontem e ninguém pagou
    DB::table('rb_subscriptions')->where('id', $c['sub']->id)->update(['start_date' => now()->subDay()->toDateString()]);

    $this->actingAs($dono);
    session(['user.business_id' => $c['empresa'], 'user' => ['business_id' => $c['empresa'], 'id' => $dono->id]]);

    $this->get('/associacoes')->assertStatus(200);
    $this->postJson('/associacoes/associadas', ['nome' => 'Associada Fixture'])
        ->assertStatus(403)->assertJson(['message' => SituacaoAssinatura::AVISO, 'bloqueio' => 'somente_leitura']);
    // sair da conta continua liberado
    $this->post('/logout')->assertRedirect();

    // pago, volta a gravar: a mesma escrita deixa de ser barrada pelo bloqueio
    $f = vfPrimeiraFatura(['sub' => DB::table('rb_subscriptions')->where('id', $c['sub']->id)->first()] + $c, Carbon::today());
    DB::table('rb_invoices')->where('id', $f->id)->update(['status' => 'paid', 'pago_em' => now()]);
    app(SituacaoAssinatura::class)->esquecer();
    $this->actingAs($dono);
    session(['user.business_id' => $c['empresa'], 'user' => ['business_id' => $c['empresa'], 'id' => $dono->id]]);
    $r = $this->postJson('/associacoes/associadas', ['nome' => 'Associada Fixture']);
    expect($r->json('bloqueio'))->toBeNull();
});

it('C1-08 · UC-VFCAD-03 · sem aceite dos termos, do contrato de operador e da privacidade não há empresa; o aceite fica gravado com versão e data', function () {
    $empresas = DB::table('business')->count();
    foreach (['termos', 'privacidade', 'operador'] as $falta) {
        $aceites = ['termos' => true, 'privacidade' => true, 'operador' => true];
        unset($aceites[$falta]);
        $this->from('/cadastro/vivafibro')->post('/cadastro/vivafibro', vfDados(['aceites' => $aceites]))->assertSessionHasErrors('aceites');
    }
    expect(DB::table('business')->count())->toBe($empresas);

    $c = vfCadastrar($this);
    $aceites = Aceite::withoutGlobalScopes() // SUPERADMIN: teste confere a empresa recém-criada.
        ->where('business_id', $c['empresa'])->get()->keyBy('documento');
    expect($aceites->keys()->sort()->values()->all())->toBe(['operador', 'privacidade', 'termos']);
    foreach ($aceites as $doc => $a) {
        expect($a->versao)->toBe((string) config("vivafibro.documentos.{$doc}.versao"))
            ->and($a->sha256)->toBe(Documentos::sha256($doc))
            ->and($a->aceito_em)->not->toBeNull();
    }
    // append-only
    expect(fn () => $aceites['termos']->update(['versao' => 'outra']))->toThrow(LogicException::class);
    // e o RIPD está publicado no site
    $this->get('https://vivafibro.com.br/documentos/ripd')->assertOk()->assertSee('Relatório de impacto', false);
});

it('C1-11 a empresa A não vê nada da B (suíte de isolamento do T1 continua verde)', function () {
    $a = vfCadastrar($this);
    $b = vfCadastrar($this);
    $fichaB = (int) DB::table('assoc_associacoes')->where('business_id', $b['empresa'])->value('id');
    $contato = DB::table('contacts')->insertGetId(['business_id' => $b['empresa'], 'type' => 'customer', 'name' => 'Associada Fixture B', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
    Associada::withoutGlobalScopes()->create(['business_id' => $b['empresa'], 'associacao_id' => $fichaB, 'contact_id' => $contato, 'entrou_em' => now()->toDateString(), 'situacao' => 'ativa']);

    $donoA = \App\User::find((int) DB::table('business')->where('id', $a['empresa'])->value('owner_id'));
    $this->actingAs($donoA);
    session(['user.business_id' => $a['empresa'], 'user' => ['business_id' => $a['empresa'], 'id' => $donoA->id]]);

    expect(Associada::query()->count())->toBe(0)
        ->and(Aceite::query()->pluck('business_id')->unique()->all())->toBe([$a['empresa']])
        ->and(app(SituacaoAssinatura::class)->calcular($a['empresa'], Carbon::today())['situacao'])->toBe(SituacaoAssinatura::TESTE);
    // A suíte do T1 (todo Model dos módulos da linha: 98 não vê 99) segue na mesma lane.
    expect(is_file(base_path('Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoIsolamentoEntreAssociacoesContratoTest.php')))->toBeTrue();
});
