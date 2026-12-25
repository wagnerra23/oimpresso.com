<?php

declare(strict_types=1);

// @covers-us US-RB-073
// @covers-us US-RB-077

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\RecurringBilling\Http\Presenters\SubscriptionIndexPresenter;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Repositories\InvoiceRepository;
use Modules\RecurringBilling\Repositories\SubscriptionRepository;
use Modules\RecurringBilling\Services\AssinaturaService;
use Modules\RecurringBilling\Tests\Feature\Concerns\ContratoFicticio;

uses(Tests\TestCase::class, DatabaseTransactions::class, ContratoFicticio::class);

/** UC-RBSUB-25..31 e UC-RBFAT-36..39 — defeitos da carteira e do gerador. Cada caso falhava no código de antes. */
beforeEach(function () {
    $this->prepararCarteira();
    $u = $this->usuarioComPermissoes(['recurringbilling.access', 'recurringbilling.subscriptions.manage', 'recurringbilling.plans.manage'], $this->seededTenant());
    $this->actingAs($u)->withSession(['user.business_id' => $this->biz, 'user.id' => $u->id, 'business.id' => $this->biz]);
    $this->nova = fn (array $x) => $x + ['valor' => 171.11, 'ciclo' => 'mensal', 'data_proxima_cobranca' => '2031-01-20', 'gateway' => 'inter', 'forma_pagamento' => 'boleto'];
    $this->kpis = fn () => SubscriptionIndexPresenter::computeKpis(Subscription::query()->where('business_id', $this->biz)->with('plan')->get());
});
afterEach(fn () => Carbon::setTestNow());

it('UC-RBSUB-25 · fatura vencida tira o contrato de "em dia"; paga, cancelada ou a vencer, não', function () {
    $s = $this->contrato();
    foreach ([['2031-01-10', 'open'], ['2030-12-01', 'paid'], ['2030-12-02', 'canceled']] as [$d, $st]) { $this->fatura($s, $d, ['status' => $st]); }
    expect(SubscriptionIndexPresenter::deriveVisualStatus($s->fresh()))->toBe('em_dia');
    $this->fatura($s, '2031-01-09');
    expect(SubscriptionIndexPresenter::deriveVisualStatus($s->fresh()))->toBe('atrasada')->and(($this->kpis)()['status_counts']['atrasada'])->toBe(1);
});

it('UC-RBSUB-26 · clique duplo em criar grava um contrato só; outro formulário grava outro', function () {
    $c = $this->cliente();
    $chave = (string) Str::uuid();
    $this->post('/recurring-billing', ($this->nova)(['contact_id' => $c, 'envio_chave' => $chave]))->assertSessionHasNoErrors();
    $this->post('/recurring-billing', ($this->nova)(['contact_id' => $c, 'envio_chave' => $chave]))->assertSessionHasNoErrors();
    expect(DB::table('rb_subscriptions')->where('contact_id', $c)->count())->toBe(1);
    $this->post('/recurring-billing', ($this->nova)(['contact_id' => $c, 'envio_chave' => (string) Str::uuid()]));
    expect(DB::table('rb_subscriptions')->where('contact_id', $c)->count())->toBe(2);
});

it('UC-RBSUB-27 · plano com dias grátis nasce em teste só na empresa que ligou', function () {
    $p = $this->plano(['trial_days' => 15, 'valor' => '171.11']);
    [$a, $b] = [$this->cliente(), $this->cliente()];
    $this->post('/recurring-billing', ($this->nova)(['contact_id' => $a, 'plan_id' => $p]));
    $this->ligar(['teste_gratis']);
    $this->post('/recurring-billing', ($this->nova)(['contact_id' => $b, 'plan_id' => $p]));
    $ler = fn (int $c) => array_map(fn ($v) => substr((string) $v, 0, 10), (array) DB::table('rb_subscriptions')->where('contact_id', $c)->first(['status', 'next_due_date', 'trial_ends_at']));
    expect($ler($a))->toBe(['status' => 'active', 'next_due_date' => '2031-01-20', 'trial_ends_at' => ''])->and($ler($b))->toBe(['status' => 'trialing', 'next_due_date' => '2031-01-25', 'trial_ends_at' => '2031-01-25']);
});

it('UC-RBSUB-28 · valor combinado igual ao de um plano desativado não prende o contrato nele', function () {
    $this->plano(['valor' => '163.19', 'ativo' => 0]);
    $c = $this->cliente();
    $this->post('/recurring-billing', ($this->nova)(['contact_id' => $c, 'valor' => 163.19]));
    expect(DB::table('rb_subscriptions')->where('contact_id', $c)->value('plan_id'))->toBeNull();
});

it('UC-RBSUB-29 · a receita mensal não conta quem está em teste, e soma cada prazo por mês', function () {
    $this->contrato();
    $this->contrato(['status' => 'trialing']);
    foreach ([['quarterly', '300.00'], ['semiannual', '600.00'], ['yearly', '1200.00']] as [$ciclo, $v]) { $this->contrato(['plan_id' => $this->plano(['ciclo' => $ciclo, 'valor' => $v])]); }
    $this->contrato(['preco_proprio' => 1, 'plan_id' => $this->plano(['ciclo' => 'custom', 'ciclo_dias' => 45, 'valor' => '150.00'])]);
    expect(($this->kpis)()['mrr'])->toBe(500.0);
});

it('UC-RBSUB-30 · cancelamento do mês divide por quem estava ativo no começo do mês', function () {
    $this->contrato();
    $this->contrato(['status' => 'canceled', 'canceled_at' => '2031-01-05 10:00:00']);
    foreach (range(1, 8) as $_) { $this->contrato(['status' => 'canceled', 'canceled_at' => '2028-01-10 10:00:00', 'start_date' => '2027-01-01']); }
    expect(($this->kpis)()['churn_rate'])->toBe(50.0);
});

it('UC-RBSUB-32 · a receita do cartão soma item e desconto de toda fatura e o preço por licença, igual ao painel da plataforma', function () {
    $this->ligar(['licencas']);
    $item = fn ($s, array $x) => DB::table('rb_lancamentos')->insert($x + ['business_id' => $this->biz, 'subscription_id' => $s->id, 'tipo' => 'desconto', 'descricao' => 'Ficticio', 'valor_centavos' => 0, 'usadas' => 0, 'consumido_centavos' => 0, 'aguarda_aprovacao' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $extra = $this->contrato(['next_due_date' => '2031-01-11']);
    $item($extra, ['tipo' => 'item', 'valor_centavos' => 3000]);
    $item($extra, ['valor_centavos' => 1000]);
    $item($extra, ['valor_centavos' => 9000, 'vezes' => 2]);
    $item($this->contrato(), ['percentual' => 100]);
    $this->contrato(['licencas_contratadas' => 4, 'preco_por_licenca_centavos' => 5000]);
    $this->contrato(['licencas_contratadas' => 5, 'plan_id' => $this->plano(['ciclo' => 'yearly', 'metadata' => json_encode(['faixas' => [['ate' => 3, 'preco_centavos' => 90000], ['ate' => null, 'preco_centavos' => 60000]]])])]);
    $k = SubscriptionIndexPresenter::computeKpis(app(SubscriptionRepository::class)->allForKpis($this->biz));
    // 100 + 30 - 10; cortesia vale zero; 4 × 50; 5 × 600 por ano ÷ 12.
    expect([$k['mrr'], $k['active_count'], $k['paying_count'], $k['next_charge_value']])->toBe([570.0, 4, 3, 120.0])
        ->and(app(SubscriptionRepository::class)->mrrBaselineCached($this->biz))->toBe(570.0);
});

it('UC-RBSUB-33 · teste grátis que desistiu e contrato novo do mês não mexem na taxa de cancelamento', function () {
    foreach (range(1, 4) as $_) { $this->contrato(); }
    foreach (range(1, 3) as $_) { $this->contrato(['status' => 'trialing', 'start_date' => '2030-12-20', 'trial_ends_at' => '2031-01-25'])->update(['status' => 'canceled', 'canceled_at' => now()]); }
    // Sem data de fim, ou com o teste já vencido e ainda não encerrado pela rotina: também nunca pagou.
    $this->contrato(['status' => 'trialing'])->update(['status' => 'canceled', 'canceled_at' => now()]);
    $this->contrato(['status' => 'trialing', 'trial_ends_at' => '2031-01-02'])->update(['status' => 'canceled', 'canceled_at' => now()]);
    $this->contrato(['start_date' => '2031-01-05']);
    $k = ($this->kpis)();
    expect([$k['churn_count'], $k['churn_rate'], $k['mrr']])->toBe([0, 0.0, 500.0]);
    $this->contrato(['status' => 'canceled', 'canceled_at' => '2031-01-06 10:00:00', 'trial_ends_at' => '2030-08-01']);
    $k = ($this->kpis)();
    expect([$k['churn_count'], $k['churn_rate']])->toBe([1, 20.0])->and(Subscription::query()->where('business_id', $this->biz)->queForamClientes()->count())->toBe(1);
});

it('UC-RBSUB-34 · cada linha diz quanto o contrato cobra e quanto entra no mês; o valor que se edita continua o combinado', function () {
    $this->ligar(['licencas']);
    $anual = $this->contrato(['plan_id' => $this->plano(['valor' => '1200.00', 'ciclo' => 'yearly'])]);
    $licencas = $this->contrato(['licencas_contratadas' => 4, 'preco_por_licenca_centavos' => 5000]);
    $teste = $this->contrato(['status' => 'trialing', 'trial_ends_at' => '2031-02-01']);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Inertia-Partial-Component' => 'RecurringBilling/Index', 'X-Inertia-Partial-Data' => 'subscriptions'])->get('/recurring-billing')->assertOk();
    $l = collect($r->json('props.subscriptions.data'))->keyBy('id')->map(fn ($s) => [(float) $s['next_value'], (float) $s['cobra'], (float) $s['por_mes']]);
    expect([$l[$anual->id], $l[$licencas->id], $l[$teste->id]])->toBe([[1200.0, 1200.0, 100.0], [100.0, 200.0, 200.0], [100.0, 100.0, 0.0]]);
});

it('UC-RBSUB-31 · criado em 31/01 vence em 28/02, não em março', function () {
    expect(app(AssinaturaService::class)->calcularProximoVencimento('2031-01-31', 'mensal'))->toBe('2031-02-28')
        ->and(app(AssinaturaService::class)->calcularProximoVencimento('2032-02-29', 'anual'))->toBe('2033-02-28');
});

it('UC-RBFAT-36 · o filtro Atrasada acha a fatura vencida, e Pendente não a repete', function () {
    $s = $this->contrato();
    $v = $this->fatura($s, '2031-01-09');
    $a = $this->fatura($s, '2031-01-10');
    $ids = fn (string $st) => collect(app(InvoiceRepository::class)->paginatedForIndex($this->biz, ['status' => $st, 'gateway' => 'all', 'periodo' => 'all', 'busca' => ''], 50)->items())->pluck('id')->all();
    expect($ids('overdue'))->toBe([$v])->and($ids('open'))->toBe([$a]);
});

it('UC-RBFAT-37 · mensal, trimestral, semestral, anual e a cada 45 dias saem na data certa', function () {
    $casos = ['monthly' => ['2031-01-20', '2031-02-20', '2031-03-20'], 'quarterly' => ['2031-01-20', '2031-04-20', '2031-07-20'], 'semiannual' => ['2031-01-20', '2031-07-20', '2032-01-20'],
        'yearly' => ['2031-01-20', '2032-01-20', '2033-01-20'], 'custom' => ['2031-01-20', '2031-03-06', '2031-04-20']];
    foreach ($casos as $ciclo => $datas) {
        $s = $this->contrato(['preco_proprio' => 1, 'plan_id' => $this->plano(['ciclo' => $ciclo, 'ciclo_dias' => $ciclo === 'custom' ? 45 : null])]);
        foreach ($datas as $d) { app(\Modules\RecurringBilling\Services\InvoiceGeneratorService::class)->run($this->biz, $d, false, 0, [$s->id]); }
        expect([$ciclo, array_column($this->faturas($s), 0)])->toBe([$ciclo, $datas]);
    }
});

it('UC-RBFAT-38 · fatura cancelada não trava o mês: sai outra, com número próprio', function () {
    // Contrato novo. O de antes segue parado até alguém mandar voltar (UC-RBCTR-77).
    $s = $this->contrato(['preco_proprio' => 1]);
    $this->gerar('2031-01-20');
    DB::table('rb_invoices')->where('subscription_id', $s->id)->update(['status' => 'canceled']);
    $s->fresh()->update(['next_due_date' => '2031-01-20']);
    expect($this->gerar('2031-01-20')['errors'])->toBe(0)->and($this->faturas($s))->toBe([['2031-01-20', '100.00']])
        ->and(DB::table('rb_invoices')->where('subscription_id', $s->id)->distinct()->count('numero_documento'))->toBe(2);
});

it('UC-RBFAT-39 · dois contratos do mesmo cliente têm uma fatura cada, e muitos contratos saem todos, uma vez', function () {
    $c = $this->cliente();
    [$a, $b] = [$this->contrato(['contact_id' => $c]), $this->contrato(['contact_id' => $c, 'plan_id' => $this->plano(['valor' => '40.00'])])];
    $plano = $this->plano();
    $linha = ['business_id' => $this->biz, 'plan_id' => $plano, 'contact_id' => $c, 'status' => 'active', 'payment_method' => 'boleto', 'start_date' => '2030-06-20', 'next_due_date' => '2031-01-20',
        'billing_anchor_date' => '2030-06-20', 'metadata' => '{}', 'created_at' => now(), 'updated_at' => now()];
    DB::table('rb_subscriptions')->insert(array_fill(0, 300, $linha));
    // Parou no meio: roda parte, depois tudo, depois tudo de novo.
    $parte = DB::table('rb_subscriptions')->where('plan_id', $plano)->orderBy('id')->limit(120)->pluck('id')->map(fn ($i) => (int) $i)->all();
    app(\Modules\RecurringBilling\Services\InvoiceGeneratorService::class)->run($this->biz, '2031-01-20', false, 0, $parte);
    $r = $this->gerar('2031-01-20');
    $this->gerar('2031-01-20');
    expect($r)->toMatchArray(['generated' => 182, 'errors' => 0])->and($this->faturas($a))->toBe([['2031-01-20', '100.00']])->and($this->faturas($b))->toBe([['2031-01-20', '40.00']])
        ->and(DB::table('rb_invoices')->where('contact_id', $c)->count())->toBe(302);
});

it('UC-RBPNE-05 · faixa de licença e franquia do plano gravam pela tela, só mudam quem confirma e não somem', function () {
    $this->ligar(['licencas', 'valor_do_contrato']);
    $p = $this->plano(['name' => 'Ficticio', 'slug' => 'fic', 'valor' => '10.00']);
    $s = $this->contrato(['plan_id' => $p, 'licencas_contratadas' => 4]);
    $base = ['name' => 'Ficticio', 'slug' => 'fic', 'valor' => 10, 'ciclo' => 'monthly'];
    $faixas = [['ate' => 3, 'preco_centavos' => 9000], ['ate' => null, 'preco_centavos' => 7000]];
    $this->put("/recurring-billing/planos/{$p}", $base + ['faixas' => $faixas])->assertSessionHasErrors('confirmar_contratos');
    $this->put("/recurring-billing/planos/{$p}", $base + ['faixas' => $faixas, 'confirmar_contratos' => true])->assertSessionHasNoErrors();
    expect($this->contratos()->mensalidade($s->fresh()))->toBe(28000);
    $this->put("/recurring-billing/planos/{$p}", ['name' => 'Outro nome'] + $base + ['franquia' => 10])->assertSessionHasErrors('preco_excedente_centavos');
    $this->put("/recurring-billing/planos/{$p}", ['name' => 'Outro nome'] + $base)->assertSessionHasNoErrors();
    expect($this->contratos()->mensalidade($s->fresh()))->toBe(28000);
});
