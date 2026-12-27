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
    $this->linhas = fn (string $dado = 'subscriptions') => $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'RecurringBilling/Index', 'X-Inertia-Partial-Data' => $dado])->get('/recurring-billing')->assertOk();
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
    // 100 + 30 - 10; cortesia vale zero; 4 × 50; 5 × 600 por ano ÷ 12. A próxima fatura abate também os 90 de duas vezes.
    expect([$k['mrr'], $k['active_count'], $k['paying_count'], $k['next_charge_value']])->toBe([570.0, 4, 3, 30.0])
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
    $r = ($this->linhas)();
    $l = collect($r->json('props.subscriptions.data'))->keyBy('id')->map(fn ($s) => [(float) $s['next_value'], (float) $s['cobra'], (float) $s['por_mes']]);
    expect([$l[$anual->id], $l[$licencas->id], $l[$teste->id]])->toBe([[1200.0, 1200.0, 100.0], [100.0, 200.0, 200.0], [100.0, 100.0, 0.0]]);
});

it('UC-RBPLN-04 · a receita da tela Planos é a mesma da tela Assinaturas, e teste grátis não entra', function () {
    $p = $this->plano(['valor' => '350.00']);
    $this->contrato(['plan_id' => $p]);
    $this->contrato(['plan_id' => $p, 'preco_proprio' => 1, 'metadata' => json_encode(['valor' => '300.00', 'ciclo' => 'mensal'])]);
    $this->contrato(['plan_id' => $p, 'status' => 'trialing', 'trial_ends_at' => '2031-02-01']);
    $this->contrato(['plan_id' => $this->plano(['valor' => '2400.00', 'ciclo' => 'yearly'])]);
    $this->contrato([], $this->vizinho);
    $k = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'RecurringBilling/Planos/Index', 'X-Inertia-Partial-Data' => 'kpis'])->get('/recurring-billing/planos')->assertOk()->json('props.kpis');
    expect([(float) $k['receita_por_mes'], (float) $k['ticket_medio']])->toBe([850.0, 283.33])->and((float) ($this->kpis)()['mrr'])->toBe(850.0);
});

it('UC-RBSUB-35 · a próxima fatura mostrada é a que o gerador faz: desconto que acaba, item único, valor combinado; pausado e de saída não têm', function () {
    $this->ligar(['itens', 'vigencia', 'valor_do_contrato']);
    $casos = ['simples' => $this->contrato(), 'desconto' => $this->contrato(), 'unico' => $this->contrato(), 'futuro' => $this->contrato(), 'usado' => $this->contrato(), 'espera' => $this->contrato()];
    $lanca = fn ($s, array $x) => DB::table('rb_lancamentos')->insert($x + ['business_id' => $this->biz, 'subscription_id' => $s->id, 'descricao' => 'Ficticio', 'valor_centavos' => 0, 'usadas' => 0, 'consumido_centavos' => 0, 'aguarda_aprovacao' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $lanca($casos['desconto'], ['tipo' => 'desconto', 'percentual' => 20, 'vezes' => 1]);
    $lanca($casos['unico'], ['tipo' => 'unico', 'valor_centavos' => 3000, 'vezes' => 1]);
    $lanca($casos['unico'], ['tipo' => 'unico', 'valor_centavos' => 7000, 'vezes' => 1, 'a_partir_de' => '2031-02-15']);
    $lanca($casos['usado'], ['tipo' => 'desconto', 'percentual' => 50, 'vezes' => 1, 'usadas' => 1]);
    $lanca($casos['espera'], ['tipo' => 'desconto', 'percentual' => 50, 'aguarda_aprovacao' => 1]);
    $this->contratos()->agendarValor($this->biz, $casos['futuro']->id, '2031-01-20', 15000);
    $pausado = $this->contrato(['status' => 'paused']);
    $sai = $this->contrato(['cancelar_em' => '2031-01-20']);
    $lidos = collect(($this->linhas)()->json('props.subscriptions.data'))->keyBy('id')->map(fn ($s) => $s['proxima_fatura']);
    expect([$lidos[$pausado->id], $lidos[$sai->id]])->toBe([null, null]);
    Carbon::setTestNow('2031-01-20 03:00:00');
    app(\Modules\RecurringBilling\Services\RotinaDosContratos::class)->rodar($this->biz, Carbon::today());
    $this->gerar('2031-01-20');
    foreach (['simples' => 100, 'desconto' => 80, 'unico' => 130, 'futuro' => 150, 'usado' => 100, 'espera' => 100] as $nome => $valor) {
        expect([$nome, (float) $lidos[$casos[$nome]->id], (float) ($this->faturas($casos[$nome])[0][1] ?? -1)])->toBe([$nome, (float) $valor, (float) $valor]);
    }
});

it('UC-RBSUB-36 · o cartão Próxima cobrança acha a próxima data com fatura, e conta à parte quem está em teste', function () {
    expect(($this->kpis)()['next_charge_when'])->toBe('sem cobrança próxima');
    $this->contrato(['next_due_date' => '2031-01-20']);
    $this->contrato(['next_due_date' => '2031-01-20', 'status' => 'trialing', 'trial_ends_at' => '2031-01-20']);
    $this->contrato(['next_due_date' => '2031-01-25']);
    $this->contrato(['next_due_date' => '2031-01-12', 'status' => 'paused']);
    $this->contrato(['next_due_date' => '2031-01-13', 'cancelar_em' => '2031-01-13']);
    $k = ($this->kpis)();
    expect([$k['next_charge_when'], $k['next_charge_value'], $k['next_charge_count'], $k['active_count'], $k['trialing_count']])->toBe(['20/01/2031', 200.0, 2, 4, 1]);
    $this->contrato(['next_due_date' => '2031-01-11']);
    expect(($this->kpis)()['next_charge_when'])->toBe('amanhã');
    $this->contrato(['next_due_date' => '2031-01-10']);
    expect(($this->kpis)()['next_charge_when'])->toBe('hoje');
});

it('UC-RBSUB-37 · criar, pausar e reativar ficam no histórico, com a data; o plano diz os dias grátis só com a função ligada', function () {
    $p = $this->plano(['trial_days' => 15]);
    $dias = fn () => collect(($this->linhas)('plans')->json('props.plans'))->firstWhere('id', $p)['dias_gratis'];
    expect($dias())->toBe(0);
    $this->ligar(['teste_gratis']);
    expect($dias())->toBe(15);
    $c = $this->cliente();
    $this->post('/recurring-billing', ($this->nova)(['contact_id' => $c, 'plan_id' => $p, 'valor' => 100]))->assertSessionHasNoErrors();
    $s = Subscription::query()->where('contact_id', $c)->sole();
    $texto = fn () => DB::table('rb_subscription_events')->where('subscription_id', $s->id)->orderBy('id')->pluck('body')->all();
    expect($texto())->toBe(['Contrato criado. Teste grátis; a primeira cobrança vence em 25/01/2031.']);
    $this->post("/recurring-billing/{$s->id}/pausar", ['paused_until' => '2031-02-10'])->assertSessionHasNoErrors();
    $this->post("/recurring-billing/{$s->id}/reativar")->assertSessionHasNoErrors();
    expect($texto()[1])->toBe('Pausada até 10/02/2031. Nenhuma fatura nova sai.')->and($texto()[2])->toBe('Reativada, ainda no teste grátis. Próxima cobrança em 25/01/2031.');
});

it('UC-RBSUB-38 · nascer muito abaixo do plano segue o limite sem aprovação; sem a função, nada muda', function () {
    $p = $this->plano();
    $cria = fn (float $valor, string $ciclo = 'mensal') => $this->post('/recurring-billing', ($this->nova)(['contact_id' => $this->cliente(), 'plan_id' => $p, 'valor' => $valor, 'ciclo' => $ciclo]));
    $cria(50)->assertSessionHasNoErrors();
    $this->ligar(['segunda_aprovacao'], ['desconto_sem_aprovacao' => 10]);
    $antes = DB::table('rb_subscriptions')->where('plan_id', $p)->count();
    $cria(80)->assertSessionHasErrors('valor');
    expect(DB::table('rb_subscriptions')->where('plan_id', $p)->count())->toBe($antes);
    session()->forget('errors');
    $cria(92)->assertSessionHasNoErrors();
    $cria(120)->assertSessionHasNoErrors();
    // Baixar aos poucos conta do preço do plano, não do valor em que nasceu.
    expect((int) Subscription::query()->where('plan_id', $p)->where('metadata->valor', 92)->sole()->metadata['valor_cheio'])->toBe(10000);
});

it('UC-RBSUB-40 · criar noutro prazo compara com o plano trazido para ele, e a recusa aponta um caminho que existe', function () {
    $this->ligar(['segunda_aprovacao'], ['desconto_sem_aprovacao' => 10]);
    [$mensal, $anual] = [$this->plano(['valor' => '350.00']), $this->plano(['valor' => '2400.00', 'ciclo' => 'yearly'])];
    $cria = function (int $p, float $valor, string $ciclo) {
        session()->forget('errors');

        return $this->post('/recurring-billing', ($this->nova)(['contact_id' => $this->cliente(), 'plan_id' => $p, 'valor' => $valor, 'ciclo' => $ciclo]));
    };
    $cria($mensal, 350, 'trimestral')->assertSessionHasErrors('valor');
    expect(session('errors')->first('valor'))->toContain('R$ '.'1.050,00')->toContain('Ligue "Itens e descontos"');
    $this->ligar(['itens']);
    $cria($anual, 50, 'mensal')->assertSessionHasErrors('valor');
    expect(session('errors')->first('valor'))->toContain('R$ '.'200,00')->toContain('Lance como desconto');
    foreach ([[$mensal, 1050, 'trimestral'], [$mensal, 950, 'trimestral'], [$anual, 200, 'mensal'], [$anual, 1200, 'semestral']] as [$p, $v, $c]) {
        $cria($p, $v, $c)->assertSessionHasNoErrors();
    }
    expect((int) Subscription::query()->where('plan_id', $mensal)->where('metadata->valor', 950)->sole()->metadata['valor_cheio'])->toBe(105000);
});

it('UC-RBSUB-41 · pausar e reativar no meio do teste grátis continua o teste; depois dele, volta pagando', function () {
    $this->ligar(['teste_gratis']);
    $ida = function ($s) { $this->post("/recurring-billing/{$s->id}/pausar")->assertSessionHasNoErrors(); $this->post("/recurring-billing/{$s->id}/reativar")->assertSessionHasNoErrors(); return $s->fresh(); };
    $s = $ida($this->contrato(['status' => 'trialing', 'trial_ends_at' => '2031-01-25', 'next_due_date' => '2031-01-25']));
    expect([$s->status, $s->trial_ends_at->toDateString(), $s->next_due_date->toDateString(), ($this->kpis)()['mrr']])->toBe(['trialing', '2031-01-25', '2031-01-25', 0.0]);
    $pago = $ida($this->contrato(['trial_ends_at' => '2030-12-25']));
    expect([$pago->status, ($this->kpis)()['mrr']])->toBe(['active', 100.0]);
    $this->post("/recurring-billing/{$s->id}/pausar");
    Carbon::setTestNow('2031-02-03 09:00:00');
    $this->post("/recurring-billing/{$s->id}/reativar");
    expect([$s->fresh()->status, $s->fresh()->next_due_date->toDateString()])->toBe(['active', '2031-02-25']);
});

it('UC-RBSUB-42 · contrato de antes que sai pelo preço do plano mostra o preço do plano, igual à fatura, na lista, no cartão e em Planos', function () {
    $antigo = $this->contrato(['plan_id' => $this->plano(['valor' => '120.00']), 'metadata' => json_encode(['valor' => '100.00', 'ciclo' => 'mensal'])]);
    $prazo = $this->contrato(['plan_id' => $this->plano(['valor' => '1200.00', 'ciclo' => 'yearly']), 'metadata' => json_encode(['valor' => '100.00', 'ciclo' => 'mensal'])]);
    $novo = $this->contrato(['preco_proprio' => 1, 'plan_id' => $antigo->plan_id, 'metadata' => json_encode(['valor' => '100.00', 'ciclo' => 'mensal'])]);
    $ler = fn () => collect(($this->linhas)()->json('props.subscriptions.data'))->keyBy('id')->map(fn ($s) => [(float) $s['proxima_fatura'], (float) $s['por_mes'], (float) $s['next_value']]);
    $l = $ler();
    expect([$l[$antigo->id], $l[$prazo->id], $l[$novo->id]])->toBe([[120.0, 120.0, 100.0], [1200.0, 100.0, 100.0], [100.0, 100.0, 100.0]])
        ->and(($this->kpis)()['mrr'])->toBe(320.0)->and(app(SubscriptionRepository::class)->mrrBaselineCached($this->biz))->toBe(320.0);
    $this->ligar(['valor_do_contrato']);
    expect($ler()[$antigo->id])->toBe([100.0, 100.0, 100.0]);
    app(\Modules\RecurringBilling\Services\FuncoesDaMensalidade::class)->definir($this->biz, ['valor_do_contrato' => false]);
    $this->gerar('2031-01-20');
    expect([$this->faturas($antigo)[0][1], $this->faturas($prazo)[0][1], $this->faturas($novo)[0][1]])->toBe(['120.00', '1200.00', '100.00']);
});

it('UC-RBSUB-45 · contrato de antes em plano anual entra um doze avos por mês também na aba Números, e uma vez por ano na previsão', function () {
    $s = $this->contrato(['plan_id' => $this->plano(['valor' => '1200.00', 'ciclo' => 'yearly']), 'metadata' => json_encode(['valor' => '1200.00', 'ciclo' => 'mensal'])]);
    $n = app(\Modules\RecurringBilling\Services\NumerosDosContratos::class);
    expect($n->porMes($s))->toBe(10000)->and(array_sum($n->previsao($this->biz, Carbon::today())))->toBe(120000)->and(($this->kpis)()['mrr'])->toBe(100.0);
});

it('UC-RBSUB-45 · fatura única junta pelo prazo em que se cobra, não pelo gravado: a anual não entra na mensal, e a tela diz o mesmo', function () {
    $this->ligar(['fatura_unica', 'ciclo_em_dias']);
    $matriz = $this->contrato();
    $anual = $this->contrato(['contrato_principal_id' => $matriz->id, 'plan_id' => $this->plano(['valor' => '1200.00', 'ciclo' => 'yearly']), 'metadata' => json_encode(['valor' => '1200.00', 'ciclo' => 'mensal'])]);
    $dias = $this->contrato(['contrato_principal_id' => $matriz->id, 'plan_id' => $this->plano(['valor' => '50.00', 'ciclo' => 'custom', 'ciclo_dias' => 45]), 'metadata' => json_encode(['valor' => '50.00', 'ciclo' => 'mensal'])]);
    $junta = $this->contrato(['contrato_principal_id' => $matriz->id, 'metadata' => json_encode(['valor' => '100.00', 'ciclo' => 'anual'])]);
    expect(SubscriptionIndexPresenter::computeKpis(app(SubscriptionRepository::class)->allForKpis($this->biz))['next_charge_count'])->toBe(3);
    $l = collect(($this->linhas)()->json('props.subscriptions.data'))->keyBy('id')->map(fn ($s) => $s['fatura_junta']);
    expect($l[$matriz->id])->toEqual(['contratos' => 2, 'total' => 200])->and($l[$anual->id])->toBeNull()->and($l[$dias->id])->toBeNull()->and($l[$junta->id])->toBe(['principal' => $matriz->id]);
    $this->gerar('2031-01-20');
    $this->gerar('2031-02-20');
    expect($this->faturas($anual))->toBe([['2031-01-20', '1200.00']])->and($this->faturas($matriz))->toBe([['2031-01-20', '200.00'], ['2031-02-20', '200.00']])
        ->and($this->faturas($dias))->toBe([['2031-01-20', '50.00']]);
});

it('UC-RBSUB-43 · fatura única conta uma cobrança e a lateral mostra o total; fatura toda coberta por desconto não ocupa o cartão', function () {
    $this->ligar(['fatura_unica', 'itens']);
    $matriz = $this->contrato();
    $filial = $this->contrato(['contrato_principal_id' => $matriz->id, 'contact_id' => $matriz->contact_id]);
    $outroDia = $this->contrato(['contrato_principal_id' => $matriz->id, 'next_due_date' => '2031-01-25']);
    $gratis = $this->contrato(['next_due_date' => '2031-01-12']);
    DB::table('rb_lancamentos')->insert(['business_id' => $this->biz, 'subscription_id' => $gratis->id, 'tipo' => 'desconto', 'percentual' => 100, 'descricao' => 'Ficticio', 'valor_centavos' => 0, 'usadas' => 0, 'consumido_centavos' => 0, 'aguarda_aprovacao' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $k = SubscriptionIndexPresenter::computeKpis(app(SubscriptionRepository::class)->allForKpis($this->biz));
    expect([$k['next_charge_when'], $k['next_charge_value'], $k['next_charge_count']])->toBe(['20/01/2031', 200.0, 1]);
    $l = collect(($this->linhas)()->json('props.subscriptions.data'))->keyBy('id')->map(fn ($s) => $s['fatura_junta']);
    expect($l[$matriz->id])->toEqual(['contratos' => 2, 'total' => 200])->and($l[$filial->id])->toBe(['principal' => $matriz->id])->and($l[$outroDia->id])->toBeNull();
    $this->gerar('2031-01-20');
    expect($this->faturas($matriz))->toBe([['2031-01-20', '200.00']])->and($this->faturas($filial))->toBe([]);
});

it('UC-RBSUB-44 · a carteira por licença lê a função da empresa uma vez, não uma por contrato', function () {
    $this->ligar(['licencas']);
    $conta = function (): int {
        $subs = Subscription::query()->where('business_id', $this->biz)->with('plan')->get();
        DB::flushQueryLog(); DB::enableQueryLog();
        \Modules\RecurringBilling\Services\ReceitaMensal::porMes($subs);
        \Modules\RecurringBilling\Services\ReceitaMensal::proximaFatura($subs);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    foreach (range(1, 2) as $_) { $this->contrato(['licencas_contratadas' => 2, 'preco_por_licenca_centavos' => 5000]); }
    $dois = $conta();
    foreach (range(1, 6) as $_) { $this->contrato(['licencas_contratadas' => 2, 'preco_por_licenca_centavos' => 5000]); }
    expect($conta())->toBe($dois);
    $emDias = $this->plano(['ciclo' => 'custom', 'ciclo_dias' => 45]);
    $this->contrato(['plan_id' => $emDias]);
    $um = $conta();
    foreach (range(1, 6) as $_) { $this->contrato(['plan_id' => $emDias]); }
    expect($conta())->toBe($um);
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
