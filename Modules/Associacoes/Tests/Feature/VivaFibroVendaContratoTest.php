<?php

declare(strict_types=1);
// @covers-us US-ASSOC-018
// @covers-us US-ASSOC-033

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
 * PR C1 — "Vender sozinho (associação)" · lista fechada C1-01..C1-08, C1-03b, C1-04b..d, C1-06b..e, C1-07b, C1-07c, C1-07d, C1-11 (ADR 0476).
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

it('C1-01 · UC-VFCAD-01 · cadastro cria empresa, usuário Admin, pacotes do plano e teste grátis (prazo em config/vivafibro.php)', function () {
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
        // teste grátis (prazo em config/vivafibro.php), sem cartão: a cobrança começa no fim do prazo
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

    // A associação passa a ter mais associados ativos que o limite da 1ª faixa no meio do ciclo: a fatura
    // já emitida não muda.
    $fichaPropria = (int) DB::table('assoc_associacoes')->where('business_id', $c['empresa'])->value('id');
    $acima = (int) Planos::faixas()[0] + 1;
    foreach (range(1, $acima) as $i) {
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

it('C1-03b associados que entram durante o teste já põem a 1ª fatura na faixa nova (mensal e anual)', function () {
    foreach (['mensal', 'anual'] as $ciclo) {
        $c = vfCadastrar($this, ['ciclo' => $ciclo]);
        $ficha = (int) DB::table('assoc_associacoes')->where('business_id', $c['empresa'])->value('id');
        foreach (range(1, (int) Planos::faixas()[0] + 1) as $i) {
            $contato = DB::table('contacts')->insertGetId(['business_id' => $c['empresa'], 'type' => 'customer', 'name' => "Associada Fixture {$ciclo} {$i}", 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
            Associada::withoutGlobalScopes()->create(['business_id' => $c['empresa'], 'associacao_id' => $ficha, 'contact_id' => $contato, 'entrou_em' => now()->toDateString(), 'situacao' => 'ativa']);
        }
        $f = vfPrimeiraFatura($c);
        $esperado = (float) (Planos::mensal('associacao', 1) * Planos::meses($ciclo));
        expect((float) $f->valor)->toBe($esperado, "1ª fatura {$ciclo} na faixa 2")
            ->and((float) (json_decode((string) DB::table('rb_subscriptions')->where('id', $c['sub']->id)->value('metadata'), true)['valor'] ?? 0))->toBe($esperado);
    }
});

it('C1-04 · UC-VFCAD-04 · anual com desconto (multiplicador em config/vivafibro.php); mensal cobra o mês cheio; nenhum valor fora da tabela aprovada', function () {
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
        ->where('mesesAnual', (int) config('vivafibro.ciclos.anual'))
        ->where('planos.1.faixas.2.mensal', 399)
        ->where('planos.1.faixas.2.anual', 3990)
        ->has('documentos', 4));

    // Ponta a ponta: o cadastro anual gera fatura com o multiplicador do anual (trava: tabela aprovada).
    $c = vfCadastrar($this, ['plano' => 'premium', 'ciclo' => 'anual']);
    expect((float) vfPrimeiraFatura($c)->valor)->toBe(199.0 * 10);

    // Nenhum preço fixo fora da config: os serviços não carregam a tabela.
    foreach (['Modules/Associacoes/Services/CobrancaVivaFibro.php', 'app/Services/VivaFibro/Planos.php', 'resources/js/Pages/Site/CadastroVivaFibro.tsx', 'resources/vivafibro/home.html',
        'Modules/Associacoes/Resources/js/Pages/Associacoes/Dossie.tsx', 'Modules/Associacoes/Http/Controllers/DossieController.php'] as $arq) {
        $fonte = (string) file_get_contents(base_path($arq));
        foreach ([79, 139, 219, 199, 279, 399] as $preco) {
            expect(preg_match('/(?<![\d.])'.$preco.'(?![\d.])/', $fonte))->toBe(0, "{$arq} tem o preço {$preco} fixo");
        }
        // nem prazo do teste, nem multiplicador do anual, nem limite da última faixa escritos à mão
        $trial = (int) config('vivafibro.trial_dias');
        $anual = (int) config('vivafibro.ciclos.anual');
        $ultima = (int) last(config('vivafibro.faixas'));
        foreach (["/(?<!\\d){$trial} dias grátis/u", "/teste de {$trial} dias/u", "/(?<!\\d){$anual} (meses|mensalidades)/u", "/[Aa]cima de {$ultima}(?!\\d)/u", "/(?<!\\d){$ultima} associados/u"] as $re) {
            expect(preg_match($re, $fonte))->toBe(0, "{$arq} escreve à mão o que mora na config ({$re})");
        }
    }
});

it('C1-04b o anual é cobrado uma vez por ano e o mensal todo mês (ciclo no vocabulário do RecurringBilling)', function () {
    // anual: o plano grava 'yearly' e a próxima cobrança fica um ano depois do vencimento da 1ª
    $a = vfCadastrar($this, ['ciclo' => 'anual']);
    $fa = vfPrimeiraFatura($a);
    $subA = DB::table('rb_subscriptions')->where('id', $a['sub']->id)->first();
    expect(DB::table('rb_plans')->where('id', $subA->plan_id)->value('ciclo'))->toBe('yearly')
        ->and(DB::table('rb_plans')->where('id', $subA->plan_id)->value('fiscal_type'))->toBe('nfse')
        ->and(Carbon::parse((string) $subA->next_due_date)->toDateString())->toBe(Carbon::parse((string) $fa->vencimento)->addYearNoOverflow()->toDateString());

    // mensal: 'monthly', e a 2ª fatura vence um mês depois da 1ª
    $m = vfCadastrar($this);
    $fm = vfPrimeiraFatura($m);
    $subM = DB::table('rb_subscriptions')->where('id', $m['sub']->id)->first();
    expect(DB::table('rb_plans')->where('id', $subM->plan_id)->value('ciclo'))->toBe('monthly');
    DB::table('rb_invoices')->where('id', $fm->id)->update(['status' => 'paid', 'pago_em' => now()]);
    app(InvoiceGeneratorService::class)->run(VF_VENDEDORA, (string) $subM->next_due_date, false, 0, [(int) $m['sub']->id]);
    $fm2 = DB::table('rb_invoices')->where('subscription_id', $m['sub']->id)->orderByDesc('id')->first();
    expect((int) $fm2->id)->not->toBe((int) $fm->id)
        ->and(Carbon::parse((string) $fm2->vencimento)->toDateString())->toBe(Carbon::parse((string) $fm->vencimento)->addMonthNoOverflow()->toDateString());

    // plano antigo gravado com ciclo errado é corrigido quando o plano é usado de novo
    DB::table('rb_plans')->where('id', $subA->plan_id)->update(['ciclo' => 'monthly']);
    app(CobrancaVivaFibro::class)->planoDaFaixa(VF_VENDEDORA, 'associacao', 0, 'anual');
    expect(DB::table('rb_plans')->where('id', $subA->plan_id)->value('ciclo'))->toBe('yearly');
});

it('C1-04c a migration de correção conserta planos VivaFibro com ciclo inválido e é idempotente', function () {
    $base = ['business_id' => VF_VENDEDORA, 'valor' => 1, 'trial_days' => 0, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()];
    $anual = DB::table('rb_plans')->insertGetId($base + ['name' => 'VivaFibro fixture anual', 'slug' => 'vivafibro-fixture-f0-anual', 'ciclo' => 'custom']);
    $mensal = DB::table('rb_plans')->insertGetId($base + ['name' => 'VivaFibro fixture mensal', 'slug' => 'vivafibro-fixture-f0-mensal', 'ciclo' => 'yearly']);
    $outro = DB::table('rb_plans')->insertGetId($base + ['name' => 'Outro plano fixture', 'slug' => 'outro-fixture-anual', 'ciclo' => 'custom']);
    $arquivo = base_path('Modules/Associacoes/Database/Migrations/2026_12_03_000301_corrige_ciclo_dos_planos_vivafibro.php');

    (require $arquivo)->up();
    (require $arquivo)->up(); // idempotente

    expect(DB::table('rb_plans')->where('id', $anual)->value('ciclo'))->toBe('yearly')
        ->and(DB::table('rb_plans')->where('id', $mensal)->value('ciclo'))->toBe('monthly')
        ->and(DB::table('rb_plans')->where('id', $anual)->value('fiscal_type'))->toBe('nfse')
        ->and(DB::table('rb_plans')->where('id', $outro)->value('ciclo'))->toBe('custom'); // só mexe no VivaFibro
});

it('C1-05 pagamento confirmado (webhook Pix e boleto) libera a assinatura e emite a NFS-e', function () {
    Bus::fake([EmitirNfseJob::class]);
    // Pix (Inter) na associação A
    $a = vfCadastrar($this);
    $fa = vfPrimeiraFatura($a);
    DB::table('rb_invoices')->where('id', $fa->id)->update(['gateway' => 'inter', 'gateway_ref' => 'TXIDVFA'.str_pad((string) $fa->id, 20, '0', STR_PAD_LEFT)]);
    $hojeVencido = Carbon::parse((string) $fa->vencimento)->addDays((int) config('vivafibro.carencia_dias') + 1);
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

it('C1-06b sem configuração de NFS-e a fatura não fica marcada (tenta de novo); com configuração, uma nota só', function () {
    Bus::fake([EmitirNfseJob::class]);
    $c = vfCadastrar($this);
    $f = vfPrimeiraFatura($c);
    DB::table('rb_invoices')->where('id', $f->id)->update(['status' => 'paid', 'pago_em' => now()]);
    $config = (array) DB::table('nfse_provider_configs')->where('business_id', VF_VENDEDORA)->first();
    DB::table('nfse_provider_configs')->where('business_id', VF_VENDEDORA)->delete();
    $pago = fn () => event(new \Modules\RecurringBilling\Events\InvoicePaid(VF_VENDEDORA, (string) $f->numero_documento, (float) $f->valor, now()->toDateString()));
    $marca = fn () => (json_decode((string) DB::table('rb_invoices')->where('id', $f->id)->value('metadata'), true) ?: [])['nfse_despachada_em'] ?? null;

    // sem configuração: não emite e NÃO marca
    $pago();
    expect($marca())->toBeNull();
    Bus::assertNotDispatched(EmitirNfseJob::class);

    // configurada: o vivafibro:ciclo da madrugada emite a nota pendente (sem redisparo manual do evento),
    // uma vez só; rodar de novo não emite a segunda
    DB::table('nfse_provider_configs')->insert($config);
    $this->artisan('vivafibro:ciclo')->assertSuccessful();
    $this->artisan('vivafibro:ciclo')->assertSuccessful();
    expect($marca())->not->toBeNull();
    Bus::assertDispatchedTimes(EmitirNfseJob::class, 1);
});

it('C1-06e NFS-e cujo job falhou de vez volta a ser tentada pelo vivafibro:ciclo; emitida ou em processamento, não', function () {
    Bus::fake([EmitirNfseJob::class]);
    $c = vfCadastrar($this);
    $f = vfPrimeiraFatura($c);
    DB::table('rb_invoices')->where('id', $f->id)->update(['status' => 'paid', 'pago_em' => now()]);
    $this->artisan('vivafibro:ciclo')->assertSuccessful();
    Bus::assertDispatchedTimes(EmitirNfseJob::class, 1);
    $chave = (string) ((json_decode((string) DB::table('rb_invoices')->where('id', $f->id)->value('metadata'), true) ?: [])['nfse_idempotency'] ?? '');
    expect($chave)->not->toBe('')
        ->and($chave)->toBe(Bus::dispatched(EmitirNfseJob::class)->first()->payload->idempotencyKey());

    // o job falhou de vez: a linha da nota fica `erro` (fixture, sem nota real)
    $linha = new \Modules\NFSe\Models\NfseEmissao;
    $linha->forceFill(['business_id' => VF_VENDEDORA, 'competencia' => now()->startOfMonth()->toDateString(), 'tomador_nome' => 'Associação Fixture', 'descricao' => 'fixture', 'valor_servicos' => (float) $f->valor, 'status' => 'processando', 'idempotency_key' => $chave])->save();

    // em processamento (pode ter sido aceita): não reenvia
    $this->artisan('vivafibro:ciclo')->assertSuccessful();
    Bus::assertDispatchedTimes(EmitirNfseJob::class, 1);

    // erro terminal: o ciclo tenta de novo, uma vez, com a mesma chave
    \Modules\NFSe\Models\NfseEmissao::withoutGlobalScopes()->where('idempotency_key', $chave)->update(['status' => 'erro']);
    $this->artisan('vivafibro:ciclo')->assertSuccessful();
    Bus::assertDispatchedTimes(EmitirNfseJob::class, 2);
    expect(Bus::dispatched(EmitirNfseJob::class)->last()->payload->idempotencyKey())->toBe($chave);
});

it('C1-06c duas mensalidades pagas da mesma assinatura, de mesmo valor, saem em duas NFS-e distintas', function () {
    Bus::fake([EmitirNfseJob::class]);
    $c = vfCadastrar($this);
    $f1 = vfPrimeiraFatura($c);
    // 2ª mensalidade do mesmo plano (mesmo valor), como o C1-03 gera o ciclo seguinte
    DB::table('rb_invoices')->where('id', $f1->id)->update(['status' => 'paid', 'pago_em' => now()]);
    $proximo = Carbon::parse((string) DB::table('rb_subscriptions')->where('id', $c['sub']->id)->value('next_due_date'));
    app(CobrancaVivaFibro::class)->virarCiclo(VF_VENDEDORA, $proximo->copy()->subDay());
    app(InvoiceGeneratorService::class)->run(VF_VENDEDORA, $proximo->toDateString(), false, 0, [(int) $c['sub']->id]);
    $f2 = DB::table('rb_invoices')->where('subscription_id', $c['sub']->id)->orderByDesc('id')->first();
    expect((int) $f2->id)->not->toBe((int) $f1->id)
        ->and((float) $f2->valor)->toBe((float) $f1->valor);
    // as duas pagas no mesmo dia, nenhuma com nota
    DB::table('rb_invoices')->whereIn('id', [$f1->id, $f2->id])->update(['status' => 'paid', 'pago_em' => now()]);

    $this->artisan('vivafibro:ciclo')->assertSuccessful();

    Bus::assertDispatchedTimes(EmitirNfseJob::class, 2);
    $chaves = Bus::dispatched(EmitirNfseJob::class)->map(fn (EmitirNfseJob $j) => $j->payload->idempotencyKey())->unique();
    expect($chaves)->toHaveCount(2);
    foreach ([$f1->id, $f2->id] as $id) {
        $meta = json_decode((string) DB::table('rb_invoices')->where('id', $id)->value('metadata'), true) ?: [];
        expect($meta['nfse_despachada_em'] ?? null)->not->toBeNull();
    }
});

it('C1-06d a mensalidade VivaFibro (plano de serviço) não gera NF-e de produto no NfeBrasil', function () {
    $c = vfCadastrar($this);
    $f = vfPrimeiraFatura($c);
    config(['nfebrasil.auto_emission_on_invoice_paid' => true]);
    \Illuminate\Support\Facades\Log::spy();
    $svc = Mockery::mock(\Modules\NfeBrasil\Services\NfeService::class);
    $svc->shouldNotReceive('emitirParaInvoice');

    // empresa com emissão automática de NF-e LIGADA: só o tipo fiscal do plano decide
    DB::table('nfe_business_configs')->updateOrInsert(['business_id' => VF_VENDEDORA], ['regime' => 'simples', 'tributacao_default' => '{}', 'auto_emission_enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $pago = new \Modules\RecurringBilling\Events\InvoicePaid(VF_VENDEDORA, (string) $f->numero_documento, (float) $f->valor, now()->toDateString());

    (new \Modules\NfeBrasil\Listeners\EmitirNFeAoReceberPagamento($svc))->handle($pago);
    \Illuminate\Support\Facades\Log::shouldHaveReceived('info')->withArgs(fn ($msg) => str_contains((string) $msg, 'assinatura sem NF-e de produto'));

    // controle negativo: o mesmo pagamento num plano de PRODUTO (fiscal_type=nfe) continua emitindo NF-e
    $planoId = (int) DB::table('rb_subscriptions')->where('id', $c['sub']->id)->value('plan_id');
    DB::table('rb_plans')->where('id', $planoId)->update(['fiscal_type' => 'nfe']);
    $emissao = new \Modules\NfeBrasil\Models\NfeEmissao;
    $emissao->id = 1;
    $emissao->business_id = VF_VENDEDORA;
    $emissao->status = 'rejeitada';
    $emissao->cstat = '999';
    $svcProduto = Mockery::mock(\Modules\NfeBrasil\Services\NfeService::class);
    $svcProduto->shouldReceive('emitirParaInvoice')->once()->andReturn($emissao);
    (new \Modules\NfeBrasil\Listeners\EmitirNFeAoReceberPagamento($svcProduto))->handle($pago);

    config(['nfebrasil.auto_emission_on_invoice_paid' => false]);
});

it('C1-07c a carência depois do vencimento separa a fatura em aberto do só leitura', function () {
    $c = vfCadastrar($this);
    $f = vfPrimeiraFatura($c);
    $carencia = (int) config('vivafibro.carencia_dias');
    $venc = Carbon::parse((string) $f->vencimento);
    expect($carencia)->toBeGreaterThan(0)
        ->and(app(SituacaoAssinatura::class)->calcular($c['empresa'], $venc->copy()->addDays($carencia))['situacao'])->not->toBe(SituacaoAssinatura::SOMENTE_LEITURA)
        ->and(app(SituacaoAssinatura::class)->calcular($c['empresa'], $venc->copy()->addDays($carencia + 1))['situacao'])->toBe(SituacaoAssinatura::SOMENTE_LEITURA);
});

it('C1-07d atrasada e pausada só param depois da carência; cancelada para no fim do período pago, com aviso próprio', function () {
    $c = vfCadastrar($this, ['plano' => 'premium']);
    $f = vfPrimeiraFatura($c);
    $carencia = (int) config('vivafibro.carencia_dias');
    $sit = app(SituacaoAssinatura::class);

    // atrasada (past_due) com a fatura ainda dentro da carência: não para
    DB::table('rb_subscriptions')->where('id', $c['sub']->id)->update(['status' => 'past_due']);
    $venc = Carbon::parse((string) $f->vencimento);
    expect($sit->calcular($c['empresa'], $venc->copy()->addDays($carencia))['situacao'])->not->toBe(SituacaoAssinatura::SOMENTE_LEITURA)
        ->and($sit->calcular($c['empresa'], $venc->copy()->addDays($carencia + 1))['situacao'])->toBe(SituacaoAssinatura::SOMENTE_LEITURA);

    // pausada: conta da pausa
    DB::table('rb_invoices')->where('id', $f->id)->update(['status' => 'paid', 'pago_em' => now()]);
    DB::table('rb_subscriptions')->where('id', $c['sub']->id)->update(['status' => 'paused', 'paused_at' => now()]);
    expect($sit->calcular($c['empresa'], Carbon::today())['situacao'])->not->toBe(SituacaoAssinatura::SOMENTE_LEITURA)
        ->and($sit->calcular($c['empresa'], Carbon::today()->addDays($carencia + 1))['situacao'])->toBe(SituacaoAssinatura::SOMENTE_LEITURA);

    // cancelada com período já pago: grava até o fim do período pago (sem carência)
    $fimPago = Carbon::today()->addDays(10);
    DB::table('rb_subscriptions')->where('id', $c['sub']->id)->update(['status' => 'canceled', 'canceled_at' => now(), 'next_due_date' => $fimPago->toDateString()]);
    expect($sit->calcular($c['empresa'], Carbon::today())['situacao'])->toBe(SituacaoAssinatura::ATIVA)
        ->and($sit->calcular($c['empresa'], $fimPago->copy())['situacao'])->toBe(SituacaoAssinatura::SOMENTE_LEITURA);

    // terminado o período pago: só leitura, e o aviso não fala em "regularizar pagamento"
    DB::table('rb_subscriptions')->where('id', $c['sub']->id)->update(['next_due_date' => Carbon::today()->subDay()->toDateString()]);
    $sit->esquecer();
    // ler nunca para: o dossiê da associação abre mesmo com a assinatura cancelada
    $dono = \App\User::find((int) DB::table('business')->where('id', $c['empresa'])->value('owner_id'));
    $ficha = (int) DB::table('assoc_associacoes')->where('business_id', $c['empresa'])->value('id');
    $this->actingAs($dono);
    session(['user.business_id' => $c['empresa'], 'user' => ['business_id' => $c['empresa'], 'id' => $dono->id]]);
    $this->get("/associacoes/{$ficha}/dossie")->assertOk();
    expect($sit->calcular($c['empresa'], Carbon::today())['motivo'])->toBe('assinatura_canceled')
        ->and($sit->aviso($c['empresa']))->toBe(SituacaoAssinatura::AVISO_CANCELADA)
        ->and(SituacaoAssinatura::AVISO_CANCELADA)->not->toContain('regularize')
        ->and(SituacaoAssinatura::AVISO_PAUSADA)->toContain('pausada');
});

it('C1-12b empresa com dado de saúde (VivaFibro) não carrega o Clarity; empresa comum carrega', function () {
    $c = vfCadastrar($this);
    $dono = \App\User::find((int) DB::table('business')->where('id', $c['empresa'])->value('owner_id'));
    config(['services.clarity.enabled' => true, 'services.clarity.project_id' => 'fixture-clarity']);
    \App\Support\Saude\AnaliseDeTerceiros::esquecer();
    $clarity = function (\App\User $u) {
        $req = \Illuminate\Http\Request::create('/home', 'GET', [], [(string) config('services.consent.cookie_name', 'oimpresso_consent_v1') => json_encode(['analytics' => true])]);
        $req->setUserResolver(fn () => $u);
        $m = new ReflectionMethod(\App\Http\Middleware\HandleInertiaRequests::class, 'clarityShare');
        $m->setAccessible(true);

        return $m->invoke(app(\App\Http\Middleware\HandleInertiaRequests::class), $req);
    };

    expect(\App\Support\Saude\AnaliseDeTerceiros::bloqueada($c['empresa']))->toBeTrue()
        ->and($clarity($dono))->toBeNull();

    // controle: o mesmo pedido numa empresa sem dado de saúde carrega (a primeira fixture que não é
    // associação, clínica nem VivaFibro; as fixtures do lote podem ter ligado o espaço em alguma)
    $livre = collect([$this->seededSupportClientTenant(), $this->seededTenant(), \App\Business::find(1)])->filter()
        ->first(fn ($b) => ! \App\Support\Saude\AnaliseDeTerceiros::bloqueada((int) $b->id));
    if ($livre === null) {
        $motivos = collect([$this->seededSupportClientTenant(), $this->seededTenant(), \App\Business::find(1)])->filter()
            ->map(fn ($b) => $b->id.'='.\App\Support\Saude\AnaliseDeTerceiros::motivo((int) $b->id))->implode(', ');
        $this->markTestIncomplete("Nenhuma fixture sem dado de saúde para o controle positivo ({$motivos}).");
    }
    $comum = $this->usuarioComPermissoes([], $livre);
    $comum->user_type = 'user';
    expect($clarity($comum))->not->toBeNull("controle: empresa {$livre->id} sem dado de saúde deveria carregar o Clarity");
});

it('C1-12c empresa com dado de saúde não manda conversa do WhatsApp a provedor de IA; pacote Fisio também conta', function () {
    $c = vfCadastrar($this);
    $dono = \App\User::find((int) DB::table('business')->where('id', $c['empresa'])->value('owner_id'));
    \App\Support\Saude\AnaliseDeTerceiros::esquecer();

    // Áudio recebido: desde a decisão [W] 2026-12-11 (US-WA-330) quem decide a transcrição é o CANAL de
    // atendimento, que nasce desligado e é cobrado por uso — não o pacote da empresa ("não misture os
    // módulos": a WR2 tem o Fisio só para teste e treino). Este teste trava que o job NÃO voltou a ler
    // AnaliseDeTerceiros; a regra do canal tem contrato próprio em TranscricaoPorCanalContratoTest.
    expect(\App\Support\Saude\AnaliseDeTerceiros::bloqueada($c['empresa']))->toBeTrue();
    $livre = collect([$this->seededSupportClientTenant(), $this->seededTenant(), \App\Business::find(1)])->filter()
        ->first(fn ($b) => ! \App\Support\Saude\AnaliseDeTerceiros::bloqueada((int) $b->id));
    if ($livre === null) {
        $this->markTestIncomplete('Nenhuma fixture sem dado de saúde para o controle positivo.');
    }
    $download = (string) file_get_contents(base_path('Modules/Whatsapp/Jobs/DownloadMediaJob.php'));
    $transcricao = (string) file_get_contents(base_path('Modules/Whatsapp/Jobs/TranscribeAudioJob.php'));
    expect($download)->toContain('TranscribeAudioJob::canalTranscreve($this->businessId, (int) $message->conversation_id)')
        ->and($transcricao)->not->toContain('AnaliseDeTerceiros')
        ->and($download)->not->toContain('AnaliseDeTerceiros');

    // resumir/perguntar/sugerir da caixa: 403 com mensagem humana. A empresa da associação nem chega à
    // caixa (o espaço da associação esconde o WhatsApp: 404); para medir o 403 da IA, uma empresa comum
    // ganha o pacote Fisio (dado de saúde, fora do espaço) e tenta resumir.
    // assinatura ativa fictícia (some com a transação) com o pacote Fisio, mantendo o que a empresa já tinha
    $atual = DB::table('subscriptions')->where('business_id', (int) $livre->id)->where('status', 'approved')
        ->whereDate('start_date', '<=', now()->toDateString())->whereDate('end_date', '>=', now()->toDateString())->orderByDesc('id')->first();
    $det = $atual ? (json_decode((string) $atual->package_details, true) ?: []) : [];
    DB::table('subscriptions')->insert([
        'business_id' => (int) $livre->id, 'package_id' => (int) ($atual->package_id ?? 1), 'start_date' => now()->toDateString(),
        'end_date' => now()->addYear()->toDateString(), 'package_price' => 0, 'package_details' => json_encode($det + ['fisio_module' => '1']),
        'created_id' => 1, 'paid_via' => 'fixture', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
    ]);
    \App\Support\Saude\AnaliseDeTerceiros::esquecer();
    expect(\App\Support\Saude\AnaliseDeTerceiros::motivo((int) $livre->id))->toBe('fisio');
    $atendente = $this->usuarioComPermissoes(['whatsapp.access', 'whatsapp.send'], $livre);
    $this->actingAs($atendente);
    session(['user.business_id' => (int) $livre->id, 'user' => ['business_id' => (int) $livre->id, 'id' => $atendente->id]]);
    $r = $this->postJson(route('atendimento.inbox.ai.summarize', 999999999));
    expect($r->status())->toBe(403)
        ->and((string) $r->json('message'))->toContain('dado de saúde');

    // empresa com o pacote Fisio (prontuário de fisioterapia) também não manda nada a terceiros
    $sub = DB::table('subscriptions')->where('business_id', $c['empresa'])->orderByDesc('id')->first();
    $detalhes = json_decode((string) $sub->package_details, true) ?: [];
    DB::table('subscriptions')->where('id', $sub->id)->update(['package_details' => json_encode($detalhes + ['fisio_module' => '1'])]);
    \App\Support\Saude\AnaliseDeTerceiros::esquecer();
    expect(\App\Support\Saude\AnaliseDeTerceiros::motivo($c['empresa']))->toBe('fisio');
});

it('C1-04e reativar ou trocar fora do teste não cobra retroativo; com mensalidade em aberto, recusa', function () {
    $c = vfCadastrar($this);
    $ficha = (int) $c['ficha']->id;
    $usuario = (int) DB::table('users')->where('business_id', VF_VENDEDORA)->orderBy('id')->value('id');
    $cobranca = app(CobrancaVivaFibro::class);
    $hoje = Carbon::today()->toDateString();

    // cancelada no teste: sem novo teste, começa hoje
    DB::table('rb_subscriptions')->where('id', $c['sub']->id)->update(['status' => 'canceled', 'canceled_at' => now()]);
    $s1 = $cobranca->assinar(VF_VENDEDORA, $ficha, 'associacao', 'mensal', $usuario);
    $r1 = DB::table('rb_subscriptions')->where('id', $s1)->first();
    expect($r1->status)->toBe('active')->and(Carbon::parse((string) $r1->next_due_date)->toDateString())->toBe($hoje);

    // pausada (ou cancelada fora do teste): ciclo novo vencendo hoje, nada herdado
    DB::table('rb_subscriptions')->where('id', $s1)->update(['status' => 'paused', 'paused_at' => now(), 'next_due_date' => Carbon::today()->subMonths(2)->toDateString()]);
    $s2 = $cobranca->assinar(VF_VENDEDORA, $ficha, 'premium', 'mensal', $usuario);
    expect(Carbon::parse((string) DB::table('rb_subscriptions')->where('id', $s2)->value('next_due_date'))->toDateString())->toBe($hoje);

    // atrasada: recusa
    DB::table('rb_subscriptions')->where('id', $s2)->update(['status' => 'past_due']);
    expect(fn () => $cobranca->assinar(VF_VENDEDORA, $ficha, 'associacao', 'mensal', $usuario))->toThrow(RuntimeException::class);

    // ativa com mensalidade em aberto: recusa
    DB::table('rb_subscriptions')->where('id', $s2)->update(['status' => 'active', 'next_due_date' => $hoje]);
    app(InvoiceGeneratorService::class)->run(VF_VENDEDORA, $hoje, false, 0, [$s2]);
    expect(DB::table('rb_invoices')->where('subscription_id', $s2)->where('status', 'open')->exists())->toBeTrue()
        ->and(fn () => $cobranca->assinar(VF_VENDEDORA, $ficha, 'associacao', 'mensal', $usuario))->toThrow(RuntimeException::class);
});

it('C1-04d trocar de plano não reabre o teste grátis', function () {
    $c = vfCadastrar($this);
    $ficha = (int) $c['ficha']->id;
    $usuario = (int) DB::table('users')->where('business_id', VF_VENDEDORA)->orderBy('id')->value('id');
    $cobranca = app(CobrancaVivaFibro::class);

    // em teste: troca mantém o fim do teste original
    $fim = now()->addDays(5)->toDateString();
    DB::table('rb_subscriptions')->where('id', $c['sub']->id)->update(['start_date' => $fim]);
    $nova = $cobranca->assinar(VF_VENDEDORA, $ficha, 'premium', 'mensal', $usuario);
    $s = DB::table('rb_subscriptions')->where('id', $nova)->first();
    expect($s->status)->toBe('trialing')->and(Carbon::parse((string) $s->start_date)->toDateString())->toBe($fim);

    // fora do teste: a nova entra ativa, com o próximo vencimento da anterior
    DB::table('rb_subscriptions')->where('id', $nova)->update(['status' => 'active', 'next_due_date' => now()->addDays(12)->toDateString()]);
    $outra = $cobranca->assinar(VF_VENDEDORA, $ficha, 'associacao', 'mensal', $usuario);
    $s2 = DB::table('rb_subscriptions')->where('id', $outra)->first();
    expect($s2->status)->toBe('active')
        ->and(Carbon::parse((string) $s2->next_due_date)->toDateString())->toBe(now()->addDays(12)->toDateString());
});

it('C1-07 fim do teste sem pagamento: leitura e exportação funcionam, escrita volta 403 com aviso', function () {
    $c = vfCadastrar($this);
    $dono = \App\User::find((int) DB::table('business')->where('id', $c['empresa'])->value('owner_id'));
    // o teste acabou há mais dias que a carência e ninguém pagou
    DB::table('rb_subscriptions')->where('id', $c['sub']->id)->update(['start_date' => now()->subDays((int) config('vivafibro.carencia_dias') + 1)->toDateString()]);

    $this->actingAs($dono);
    session(['user.business_id' => $c['empresa'], 'user' => ['business_id' => $c['empresa'], 'id' => $dono->id]]);

    $this->get('/associacoes')->assertStatus(200);
    // exportar de verdade (CSV das mensalidades) continua funcionando em só leitura
    $this->get(route('associacoes.mensalidades.exportar'))->assertOk();
    $this->postJson('/associacoes/associadas', ['nome' => 'Associada Fixture'])
        ->assertStatus(403)->assertJson(['message' => SituacaoAssinatura::AVISO, 'bloqueio' => 'somente_leitura']);
    // visita Inertia (a tela): volta para a página com o aviso no flash de erro, em vez de JSON
    $this->withHeaders(['X-Inertia' => 'true'])->from('/associacoes')->post('/associacoes/associadas', ['nome' => 'Associada Fixture'])
        ->assertRedirect('/associacoes')->assertSessionHas('status.msg', SituacaoAssinatura::AVISO);
    $this->flushHeaders();
    // sair da conta continua liberado
    $this->post('/logout')->assertRedirect();

    // pago, volta a gravar: a mesma escrita deixa de ser barrada pelo bloqueio
    $f = vfPrimeiraFatura(['sub' => DB::table('rb_subscriptions')->where('id', $c['sub']->id)->first()] + $c, Carbon::today());
    DB::table('rb_invoices')->where('id', $f->id)->update(['status' => 'paid', 'pago_em' => now()]);
    app(SituacaoAssinatura::class)->esquecer();
    $this->actingAs($dono);
    session(['user.business_id' => $c['empresa'], 'user' => ['business_id' => $c['empresa'], 'id' => $dono->id]]);
    $r = $this->postJson('/associacoes/associadas', ['nome' => 'Associada Fixture']);
    expect($r->status())->not->toBe(403)
        ->and($r->json('bloqueio'))->toBeNull();
});

it('C1-07b só leitura nunca para o prontuário: ler e registrar atendimento passam, o resto da escrita continua 403', function () {
    $c = vfCadastrar($this);
    $empresa = $c['empresa'];
    $dono = \App\User::find((int) DB::table('business')->where('id', $empresa)->value('owner_id'));
    // o teste acabou há mais dias que a carência e ninguém pagou
    DB::table('rb_subscriptions')->where('id', $c['sub']->id)->update(['start_date' => now()->subDays((int) config('vivafibro.carencia_dias') + 1)->toDateString()]);
    app(SituacaoAssinatura::class)->esquecer();
    expect(app(SituacaoAssinatura::class)->somenteLeitura($empresa))->toBeTrue();

    // A empresa fictícia com o pacote Medicina (+ LinhaCuidado, de que ele depende), como nos testes do Medicina.
    $fake = Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => (int) $biz === $empresa && in_array($perm, ['medicina_module', 'linhacuidado_module', 'fisio_module', 'associacoes_module'], true));
    app()->instance(\App\Utils\ModuleUtil::class, $fake);

    $this->actingAs($dono);
    session(['user.business_id' => $empresa, 'user' => ['business_id' => $empresa, 'id' => $dono->id]]);

    // ler o prontuário não para
    expect($this->get('/medicina')->status())->toBeIn([200, 302]);

    // registrar atendimento (SOAP) não é barrado pelo só leitura: o plano não existe, então quem responde
    // é o próprio prontuário (404) — nunca o 403 do bloqueio. Texto fictício.
    $r = $this->postJson('/medicina/planos/999999999/registros', ['subjetivo' => 'Texto fictício de teste']);
    expect($r->status())->not->toBe(403)
        ->and($r->json('bloqueio'))->toBeNull();

    // agendar, desmarcar e marcar o atendimento na agenda, emitir e assinar documento clínico também não
    // param (alvos inexistentes: responde o próprio módulo, nunca o 403 do bloqueio)
    foreach ([
        ['/fisio/agenda/atendimentos', ['paciente_id' => 999999999]],
        ['/fisio/agenda/atendimentos/999999999/cancelar', ['por' => 'clinica']],
        ['/fisio/agenda/atendimentos/999999999/status', ['status' => 'realizado']],
        ['/fisio/meu-certificado', []],
        // anexar exame ao paciente, registrar atendimento na Clínica e ajustar o plano de cuidado
        ['/fisio/pacientes/999999999/documentos', []],
        ['/clinica/pacientes/999999999/atendimentos', []],
        ['/linha-cuidado/planos/999999999/metas', []],
        // proteção do paciente: retirar a autorização LGPD de um associado
        ['/associacoes/associadas/999999999/consentimentos/whatsapp/revogar', []],
        ['/juridico/autorizacoes/999999999/revogar', []],
        // renovar a conferência do registro no conselho
        ['/linha-cuidado/profissionais/registros', []],
        // equipe do plano de cuidado, pedido de questionário ao paciente e saída de estudo (revogação)
        ['/linha-cuidado/planos/999999999/equipe', []],
        ['/fisio/pacientes/999999999/questionarios/pedidos', []],
        ['/fisio/pesquisa/estudos/999999999/participantes/999999999/saida', []],
        // revogar convite ao profissional e exportações via POST
        ['/nucleo-paciente/convites/999999999/revogar', []],
        ['/fisio/fiscal/lote-receita-saude', []],
        // cálculo e prévia sem gravar
        [route('direitos.simulador.calcular'), []],
        [route('associacoes.associados.importar.previa'), []],
        // criar o plano de cuidado
        ['/linha-cuidado', []],
        // DiagnosticoFibro: assinar a avaliação
        ['/diagnostico-fibro/avaliacoes/999999999/assinatura', []],
        ['/fisio/pacientes/999999999/documentos-clinica', ['tipo' => 'atestado']],
        // assinatura ICP-Brasil de documento clínico (LinhaCuidado) e termo de telessaúde da TO
        ['/assinaturas/medicina-registro/999999999', []],
        ['/terapia-ocupacional/planos/999999999/termo', []],
        // revogar autorização na Psicologia é proteção do paciente
        ['/psicologia/autorizacoes/999999999/revogar', []],
        // o profissional que atende em várias associações troca de associação
        ['/profissional/empresas/999999999/entrar', []],
    ] as [$url, $corpo]) {
        $r = $this->postJson($url, $corpo);
        expect($r->json('bloqueio'))->toBeNull()
            ->and($r->json('message'))->not->toBe(SituacaoAssinatura::AVISO);
    }

    // cadastros, financeiro e configurações continuam parados — inclusive no próprio módulo clínico
    $this->putJson('/fisio/configuracoes/agendamento', [])
        ->assertStatus(403)->assertJson(['bloqueio' => 'somente_leitura']);
    $this->postJson('/fisio/pacientes', ['nome' => 'Paciente Fixture'])
        ->assertStatus(403)->assertJson(['bloqueio' => 'somente_leitura']);
    $this->postJson('/medicina/medicos', ['user_id' => (int) $dono->id])
        ->assertStatus(403)->assertJson(['bloqueio' => 'somente_leitura']);
    $this->postJson('/associacoes/associadas', ['nome' => 'Associada Fixture'])
        ->assertStatus(403)->assertJson(['bloqueio' => 'somente_leitura']);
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

it('UC-VFMOD-10 · com a mensalidade vencida, a pessoa ainda confirma o acesso, troca a senha vencida e chega ao prontuário', function () {
    $c = vfCadastrar($this);
    $dono = \App\User::find((int) DB::table('business')->where('id', $c['empresa'])->value('owner_id'));
    DB::table('rb_subscriptions')->where('id', $c['sub']->id)->update(['start_date' => now()->subDays((int) config('vivafibro.carencia_dias') + 1)->toDateString()]);
    app(\App\Services\Acesso\RegrasDaEmpresa::class)->salvar($c['empresa'], ['senha_validade_dias' => 30]);
    $this->travel(31)->days();

    $this->actingAs($dono);
    session(['user.business_id' => $c['empresa'], 'user' => ['business_id' => $c['empresa'], 'id' => $dono->id]]);
    $this->get('/associacoes')->assertRedirect(route('acesso.passo.ver'));
    $this->post('/acesso/confirmar/senha', ['atual' => $c['dados']['senha'], 'nova' => 'Outra-fixture-456', 'nova_confirmation' => 'Outra-fixture-456'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->get('/associacoes')->assertOk();
    // o resto da escrita continua parado
    $this->postJson('/associacoes/associadas', ['nome' => 'Associada Fixture'])->assertStatus(403)->assertJson(['bloqueio' => 'somente_leitura']);
});

it('UC-VFCAD-06 · o cadastro recusa senha curta, óbvia ou igual ao usuário, com o motivo no campo', function () {
    config(['acesso.senha_em_todo_cadastro' => true]);
    $empresas = DB::table('business')->count();
    foreach (['1234567', '12345678', null] as $senha) {
        $d = vfDados();
        $d['senha'] = $senha ?? $d['usuario'];
        $this->from('/cadastro/vivafibro')->post('/cadastro/vivafibro', $d)->assertRedirect('/cadastro/vivafibro')->assertSessionHasErrors('senha');
    }

    expect(DB::table('business')->count())->toBe($empresas);

    // desligada, vale só o mínimo de sempre
    config(['acesso.senha_em_todo_cadastro' => false]);
    $this->post('/cadastro/vivafibro', vfDados(['senha' => '12345678']))->assertSessionHasNoErrors();
    expect(DB::table('business')->count())->toBe($empresas + 1);
    config(['acesso.senha_em_todo_cadastro' => true]);

    // a empresa criada pela rede, no dossiê da associação, segue a mesma regra
    $adm = $this->usuarioComPermissoes(['superadmin'], \App\Business::find(VF_VENDEDORA));
    $ficha = DB::table('assoc_associacoes')->insertGetId(['business_id' => VF_VENDEDORA, 'nome' => 'Rede Fixture '.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($adm);
    session(['user.business_id' => VF_VENDEDORA, 'user.id' => $adm->id]);
    $this->from('/associacoes')->post("/associacoes/{$ficha}/empresa", ['nome' => 'Fixture', 'email' => uniqid().'@exemplo.test', 'usuario' => 'fx'.uniqid(), 'senha' => '12345678'])
        ->assertSessionHasErrors('senha')->assertSessionDoesntHaveErrors(['email', 'usuario', 'nome']);
});
