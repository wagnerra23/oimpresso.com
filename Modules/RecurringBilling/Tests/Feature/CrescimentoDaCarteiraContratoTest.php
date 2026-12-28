<?php

declare(strict_types=1);

// @covers-us US-RB-077

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Ai\Agents\ConselheiroDaCarteiraAgent;
use Modules\RecurringBilling\Http\Presenters\SubscriptionIndexPresenter;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Models\SubscriptionEvent;
use Modules\RecurringBilling\Repositories\SubscriptionRepository;
use Modules\RecurringBilling\Services\ContratoDaMensalidade;
use Modules\RecurringBilling\Services\CrescimentoDaCarteira;
use Modules\RecurringBilling\Services\IaDaCarteira;
use Modules\RecurringBilling\Services\NumerosDosContratos;
use Modules\RecurringBilling\Services\RotinaDosContratos;
use Modules\RecurringBilling\Tests\Feature\Concerns\ContratoFicticio;

uses(Tests\TestCase::class, DatabaseTransactions::class, ContratoFicticio::class);

/** UC-RBCTR-42..48 — quem saiu, quem voltou, quanto vale um cliente, quanto custa trazer outro, e a ajuda da IA. */
beforeEach(function () {
    $this->prepararCarteira();
    $this->n = app(NumerosDosContratos::class);
    $this->c = app(CrescimentoDaCarteira::class);
    $this->foto = fn (string $mes, array $linhas) => DB::table('rb_carteira_mensal')->insert(array_map(fn ($l) => ['business_id' => $this->biz, 'mes' => $mes, 'subscription_id' => $l[0]->id, 'contact_id' => $l[0]->contact_id,
        'situacao' => $l[1] > 0 ? 'active' : 'canceled', 'mensal_centavos' => $l[1]], $linhas));
});
afterEach(fn () => Carbon::setTestNow());

it('UC-RBCTR-42 · no painel da plataforma e na tela, anual entra por mês, e teste, cortesia e pausado não somam', function () {
    $this->contrato();
    $this->contrato(['plan_id' => $this->plano(['valor' => '1200.00', 'ciclo' => 'yearly'])]);
    $this->contrato(['plan_id' => null, 'metadata' => json_encode(['valor' => '600.00', 'ciclo' => 'semestral'])]);
    $this->contrato(['status' => 'trialing']);
    $this->contrato(['status' => 'paused']);
    $this->contrato(['plan_id' => null, 'metadata' => json_encode(['valor' => '0.00', 'ciclo' => 'mensal'])]);
    $tela = SubscriptionIndexPresenter::computeKpis(Subscription::query()->where('business_id', $this->biz)->with('plan')->get())['mrr'];
    expect(app(SubscriptionRepository::class)->mrrBaselineCached($this->biz))->toBe(300.0)->and($tela)->toBe(300.0);
});

it('UC-RBCTR-43 · começo mais entrada, volta, aumento, redução e saída dá o fim; perda em clientes e em receita', function () {
    [$fica, $volta, $sai, $sobe, $novo, $extra] = [$this->contrato(), $this->contrato(), $this->contrato(), $this->contrato(), $this->contrato(), null];
    $extra = $this->contrato(['contact_id' => $fica->contact_id]);
    ($this->foto)('2030-09', [[$fica, 10000], [$volta, 9000], [$sai, 10000]]);
    ($this->foto)('2030-10', [[$fica, 10000], [$volta, 0], [$sai, 20000], [$sobe, 10000]]);
    ($this->foto)('2030-11', [[$fica, 10000], [$volta, 9000], [$sai, 0], [$sobe, 15000], [$novo, 5000], [$extra, 1000]]);
    $m = $this->n->movimento($this->biz, '2030-11');
    expect($m)->toBe(['inicio' => 40000, 'nova' => 6000, 'volta' => 9000, 'ampliada' => 5000, 'reduzida' => 0, 'perdida' => 20000, 'fim' => 40000, 'clientes_inicio' => 3, 'clientes_sairam' => 1, 'perda_clientes' => 33.3, 'perda_receita' => 50.0])
        ->and($m['inicio'] + $m['nova'] + $m['volta'] + $m['ampliada'] - $m['reduzida'] - $m['perdida'])->toBe($m['fim']);
});

it('UC-RBCTR-44 · valor médio e tempo médio por cliente; quem entrou em cada mês e quantos ficaram', function () {
    $dois = $this->cliente();
    $this->contrato(['contact_id' => $dois, 'start_date' => '2030-10-05']);
    $this->contrato(['contact_id' => $dois, 'start_date' => '2030-12-05', 'plan_id' => $this->plano(['valor' => '50.00'])]);
    $this->contrato(['start_date' => '2030-10-20', 'status' => 'canceled', 'canceled_at' => '2030-12-15 10:00']);
    $this->contrato(['start_date' => '2030-11-20', 'status' => 'trialing']);
    $this->contrato(['start_date' => '2031-01-02']);
    $this->contrato(['start_date' => '2030-01-02'], $this->vizinho);
    $m = $this->c->medias($this->biz, Carbon::today());
    expect([$m['clientes'], $m['por_cliente'], $m['meses_de_quem_saiu']])->toBe([2, 12500, 1.9]);
    expect($this->c->permanencia($this->biz, Carbon::today()))->toBe([['mes' => '2030-10', 'entraram' => 2, 'ficaram' => [2, 2, 1]], ['mes' => '2031-01', 'entraram' => 1, 'ficaram' => []]]);
});

it('UC-RBCTR-83 · quem desiste no teste grátis não é cliente: fora do tempo médio, da permanência, do custo e do valor que saiu', function () {
    $this->contrato(['start_date' => '2030-12-03']);
    $this->contrato(['start_date' => '2030-11-20', 'trial_ends_at' => '2030-12-05']); // virou cliente no fim do teste
    $saiu = $this->contrato(['start_date' => '2030-08-10', 'status' => 'canceled', 'canceled_at' => '2030-12-10 00:00', 'churn_reason' => 'preço']);
    foreach (range(1, 2) as $_) { $this->contrato(['start_date' => '2030-12-01', 'status' => 'trialing', 'trial_ends_at' => '2031-01-15'])->update(['status' => 'canceled', 'canceled_at' => '2030-12-12 10:00', 'churn_reason' => 'preço']); }
    [$de, $ate] = [Carbon::parse('2030-12-01'), Carbon::parse('2030-12-31')];
    $custo = $this->c->custoPorCliente($this->biz, $de, $ate, 90000);
    expect([$custo['novos'], $custo['custo'], $custo['por_mes']])->toBe([2, 45000, 10000])
        ->and($this->c->medias($this->biz, Carbon::today())['meses_de_quem_saiu'])->toBe(4.0)
        ->and($this->c->permanencia($this->biz, Carbon::today()))->toBe([['mes' => '2030-08', 'entraram' => 1, 'ficaram' => [1, 1, 1, 1, 0]], ['mes' => '2030-12', 'entraram' => 2, 'ficaram' => [2]]])
        ->and($this->n->motivos($this->biz, $de, $ate))->toBe([['motivo' => 'preço', 'quantidade' => 3, 'centavos' => 10000]])
        ->and(array_column($this->n->porEntrada($this->biz), 'entraram', 'mes'))->toBe(['2030-08' => 1, '2030-12' => 2]);
});

it('UC-RBCTR-84 · quem sai e volta fica fora nos meses em que esteve fora, e o motivo da saída não some', function () {
    $this->ligar(['vigencia']);
    $mesmo = $this->contrato(['start_date' => '2030-08-05', 'status' => 'canceled', 'canceled_at' => '2030-09-10 10:00', 'churn_reason' => 'preço']);
    $outro = $this->contrato(['start_date' => '2030-08-05', 'status' => 'canceled', 'canceled_at' => '2030-09-10 10:00', 'churn_reason' => 'preço']);
    $this->contrato(['start_date' => '2030-08-05']);
    $antes = $this->c->permanencia($this->biz, Carbon::today());
    $motivos = fn () => $this->n->motivos($this->biz, Carbon::parse('2030-09-01'), Carbon::parse('2030-09-30'));
    expect($antes)->toBe([['mes' => '2030-08', 'entraram' => 3, 'ficaram' => [3, 1, 1, 1, 1]]])->and($motivos()[0]['quantidade'])->toBe(2);
    app(ContratoDaMensalidade::class)->reabrir($this->biz, $mesmo->id, '2031-01-20', $this->usuario);
    $this->contrato(['contact_id' => $outro->contact_id, 'start_date' => '2031-01-10']);
    expect($this->c->permanencia($this->biz, Carbon::today()))->toBe($antes)->and($motivos()[0])->toBe(['motivo' => 'preço', 'quantidade' => 2, 'centavos' => 20000]);
    Carbon::setTestNow('2031-02-10 09:00:00');
    expect($this->c->permanencia($this->biz, Carbon::today())[0]['ficaram'])->toBe([3, 1, 1, 1, 1, 3]);
    // Saiu de novo: a primeira ausência segue no lugar.
    $mesmo->fresh()->update(['status' => 'canceled', 'canceled_at' => now()]);
    Carbon::setTestNow('2031-03-10 09:00:00');
    expect($this->c->permanencia($this->biz, Carbon::today())[0]['ficaram'])->toBe([3, 1, 1, 1, 1, 3, 2]);
});

it('UC-RBCTR-85 · a previsão usa o valor combinado para uma data a partir da fatura daquele dia, também por licença', function () {
    $this->ligar(['vigencia', 'valor_do_contrato', 'licencas']);
    $s = $this->contrato();
    $l = $this->contrato(['licencas_contratadas' => 4, 'preco_por_licenca_centavos' => 5000]);
    $c = app(ContratoDaMensalidade::class);
    $c->agendarValor($this->biz, $s->id, '2031-03-20', 15000);
    $c->agendarValor($this->biz, $s->id, '2031-05-01', 18000);
    $c->agendarValor($this->biz, $l->id, '2031-04-01', 6000);
    $p = $this->n->previsao($this->biz, Carbon::today());
    expect([$p['2031-02'], $p['2031-03'], $p['2031-04'], $p['2031-05'], $p['2031-12']])->toBe([30000, 35000, 39000, 42000, 42000]);
    // A fatura de março sai pelo valor previsto.
    Carbon::setTestNow('2031-03-20 03:00:00');
    DB::table('rb_subscriptions')->where('id', $s->id)->update(['next_due_date' => '2031-03-20']);
    app(RotinaDosContratos::class)->rodar($this->biz, Carbon::today());
    $this->gerar('2031-03-20');
    expect($this->faturas($s))->toBe([['2031-03-20', '150.00']]);
});

it('UC-RBCTR-86 · sem a função de teste grátis, reabrir volta pagando, como antes', function () {
    $s = $this->contrato(['status' => 'trialing', 'trial_ends_at' => '2031-01-24', 'next_due_date' => '2031-01-24']);
    $s->update(['status' => 'canceled', 'canceled_at' => now()]);
    $this->ligar(['vigencia']);
    app(ContratoDaMensalidade::class)->reabrir($this->biz, $s->id, '2031-01-15', $this->usuario);
    expect([$s->fresh()->status, $s->fresh()->next_due_date->toDateString()])->toBe(['active', '2031-01-15']);
});

it('UC-RBCTR-86 · quem desiste no teste grátis e volta antes do fim continua em teste; voltou depois, passa a pagar', function () {
    $this->ligar(['teste_gratis', 'vigencia']);
    $sai = function (string $fim) { $s = $this->contrato(['status' => 'trialing', 'trial_ends_at' => $fim, 'next_due_date' => $fim]); $s->update(['status' => 'canceled', 'canceled_at' => now()]); return $s; };
    $s = $sai('2031-01-24');
    app(ContratoDaMensalidade::class)->reabrir($this->biz, $s->id, '2031-01-11', $this->usuario);
    $s = $s->fresh();
    expect([$s->status, $s->trial_ends_at->toDateString(), $s->next_due_date->toDateString(), $s->desistiuNoTeste()])->toBe(['trialing', '2031-01-24', '2031-01-24', false])
        ->and(DB::table('rb_subscription_events')->where('subscription_id', $s->id)->latest('id')->value('body'))->toBe('Contrato reaberto, ainda no teste grátis. Próxima cobrança em 24/01/2031.');
    $tarde = $sai('2031-01-10');
    app(ContratoDaMensalidade::class)->reabrir($this->biz, $tarde->id, '2031-01-11', $this->usuario);
    expect([$tarde->fresh()->status, $tarde->fresh()->next_due_date->toDateString()])->toBe(['active', '2031-01-11']);
});

it('UC-RBCTR-87 · mudar o dia de um contrato novo, antes da primeira fatura, só muda a data; depois dela, acerta os dias', function () {
    $this->ligar(['proporcional']);
    $novo = $this->contrato(['start_date' => '2031-01-10', 'next_due_date' => '2031-01-20']);
    expect($this->contratos()->simularDia($this->biz, $novo->id, 25))->toBe(['de' => '2031-01-20', 'para' => '2031-01-25', 'dias' => 5, 'acerto' => 0]);
    $antigo = $this->contrato(['start_date' => '2030-06-20', 'next_due_date' => '2031-01-20']);
    expect($this->contratos()->simularDia($this->biz, $antigo->id, 25)['acerto'])->toBe(1667);
    $this->fatura($novo, '2031-01-20', ['status' => 'paid']);
    DB::table('rb_subscriptions')->where('id', $novo->id)->update(['next_due_date' => '2031-02-20']);
    expect($this->contratos()->simularDia($this->biz, $novo->id, 25)['acerto'])->toBe(1667);
});

it('UC-RBCTR-90 · trocar o dia de quem está em teste grátis vale depois do fim dele, e a fatura sai na data prometida', function () {
    $this->ligar(['proporcional', 'teste_gratis']);
    $s = $this->contrato(['status' => 'trialing', 'start_date' => '2031-01-10', 'trial_ends_at' => '2031-01-25', 'next_due_date' => '2031-01-25', 'billing_anchor_date' => '2031-01-25']);
    expect($this->contratos()->mudarDia($this->biz, $s->id, 15))->toBe(['de' => '2031-01-25', 'para' => '2031-02-15', 'dias' => 21, 'acerto' => 0]);
    foreach (['2031-01-25', '2031-02-15', '2031-03-15'] as $d) {
        Carbon::setTestNow("{$d} 03:00:00");
        app(RotinaDosContratos::class)->rodar($this->biz, Carbon::today());
        $this->gerar($d);
    }
    expect($this->faturas($s))->toBe([['2031-02-15', '100.00'], ['2031-03-15', '100.00']]);
    Carbon::setTestNow('2031-01-10 09:00:00');
    $depois = $this->contrato(['status' => 'trialing', 'start_date' => '2031-01-10', 'trial_ends_at' => '2031-01-12', 'next_due_date' => '2031-01-25']);
    expect($this->contratos()->simularDia($this->biz, $depois->id, 15)['para'])->toBe('2031-01-15');
});

it('UC-RBCTR-91 · voltar atrás na troca do dia, antes da primeira fatura, tira o que a troca tinha lançado', function () {
    $this->ligar(['proporcional', 'itens']);
    $s = $this->contrato(['start_date' => '2031-01-10', 'next_due_date' => '2031-01-20']);
    $outro = $this->contrato();
    DB::table('rb_lancamentos')->insert(['business_id' => $this->biz, 'subscription_id' => $outro->id, 'tipo' => 'unico', 'origem' => 'acerto:x', 'descricao' => 'Ficticio', 'valor_centavos' => 500, 'vezes' => 1, 'usadas' => 0, 'consumido_centavos' => 0, 'aguarda_aprovacao' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->contratos()->lancar($this->biz, $s->id, ['tipo' => 'unico', 'descricao' => 'Implantacao ficticia', 'valor_centavos' => 1000], $this->usuario);
    $muda = fn (int $dia) => $this->contratos()->mudarDia($this->biz, $s->id, $dia);
    expect($muda(5))->toBe(['de' => '2031-01-20', 'para' => '2031-02-05', 'dias' => 16, 'acerto' => 0]);
    // Só passa do mês livre quem espera a data chegar: antes disso, o dia 28 seria 28/01 (UC-RBCTR-94).
    Carbon::setTestNow('2031-02-05 09:00:00');
    expect($muda(28))->toBe(['de' => '2031-02-05', 'para' => '2031-02-28', 'dias' => 23, 'acerto' => 7667])
        ->and($muda(25)['acerto'])->toBe(-1000);
    $volta = $this->contratos()->simularDia($this->biz, $s->id, 5);
    expect($volta)->toBe(['de' => '2031-02-25', 'para' => '2031-02-05', 'dias' => -20, 'acerto' => 0, 'desfaz' => 6667])->and($muda(5))->toBe($volta)
        ->and(DB::table('rb_subscription_events')->where('subscription_id', $s->id)->orderByDesc('id')->value('body'))->toContain('66,67 da troca anterior deixou de valer');
    $this->gerar('2031-02-05');
    expect($this->faturas($s))->toBe([['2031-02-05', '110.00']])
        ->and(DB::table('rb_lancamentos')->where('subscription_id', $outro->id)->value('encerrado_em'))->toBeNull();
});

it('UC-RBCTR-94 · ir e voltar na troca do dia, quantas vezes for, não muda a primeira cobrança', function (string $status, ?string $teste, string $hoje, string $primeira, array $trocas) {
    $this->ligar(['proporcional', 'teste_gratis']);
    Carbon::setTestNow("{$hoje} 09:00:00");
    $s = $this->contrato(['status' => $status, 'start_date' => $hoje, 'trial_ends_at' => $teste, 'next_due_date' => $primeira, 'billing_anchor_date' => $primeira]);
    foreach ($trocas as [$dia, $para]) {
        expect($this->contratos()->mudarDia($this->biz, $s->id, $dia))->toMatchArray(['para' => $para, 'acerto' => 0])
            ->and($s->fresh()->next_due_date->toDateString())->toBe($para);
    }
    if ($status === 'paused') { app(\Modules\RecurringBilling\Services\AssinaturaService::class)->retomar($this->biz, $s->id); }
    Carbon::setTestNow(end($trocas)[1].' 03:00:00');
    app(RotinaDosContratos::class)->rodar($this->biz, Carbon::today());
    $this->gerar(end($trocas)[1]);
    expect($this->faturas($s))->toBe([[end($trocas)[1], '100.00']]);
})->with([
    'no teste, três voltas' => ['trialing', '2031-01-12', '2031-01-10', '2031-01-12', [[5, '2031-02-05'], [12, '2031-01-12'], [5, '2031-02-05'], [12, '2031-01-12'], [5, '2031-02-05'], [12, '2031-01-12']]],
    'no teste, por outro dia no meio' => ['trialing', '2031-01-12', '2031-01-10', '2031-01-12', [[5, '2031-02-05'], [20, '2031-01-20'], [3, '2031-02-03'], [13, '2031-01-13'], [12, '2031-01-12']]],
    'pausado no teste' => ['paused', '2031-01-12', '2031-01-10', '2031-01-12', [[5, '2031-02-05'], [12, '2031-01-12']]],
    'virada de ano, no teste' => ['trialing', '2030-12-31', '2030-12-16', '2030-12-31', [[10, '2031-01-10'], [31, '2030-12-31'], [30, '2031-01-30'], [31, '2030-12-31']]],
    'virada de ano, sem teste' => ['active', null, '2030-12-28', '2030-12-30', [[5, '2031-01-05'], [30, '2030-12-30'], [5, '2031-01-05'], [31, '2030-12-31'], [30, '2030-12-30']]],
    'do dia 31, passando por fevereiro' => ['active', null, '2031-01-30', '2031-01-31', [[28, '2031-02-28'], [31, '2031-01-31'], [28, '2031-02-28'], [31, '2031-01-31']]],
]);

it('UC-RBCTR-94 · a data combinada que já passou não volta, e a data que outra tela gravou vale', function () {
    $this->ligar(['proporcional']);
    $s = $this->contrato(['start_date' => '2031-01-10', 'next_due_date' => '2031-01-12']);
    $this->contratos()->mudarDia($this->biz, $s->id, 5);
    Carbon::setTestNow('2031-01-13 09:00:00');
    expect($this->contratos()->simularDia($this->biz, $s->id, 12))->toMatchArray(['para' => '2031-02-12', 'acerto' => 0]);
    // Outra tela combinou 10/03: trocar o dia parte dela, não da primeira data.
    $outra = $this->contrato(['start_date' => '2031-01-10', 'next_due_date' => '2031-01-20']);
    $this->contratos()->mudarDia($this->biz, $outra->id, 15);
    $outra->fresh()->update(['next_due_date' => '2031-03-10']);
    expect($this->contratos()->simularDia($this->biz, $outra->id, 20)['para'])->toBe('2031-03-20');
    // Começo gravado antes do cadastro, primeira cobrança dentro do primeiro mês: voltar também não custa nada.
    $antes = $this->contrato(['start_date' => '2030-12-20', 'next_due_date' => '2031-01-18']);
    $this->contratos()->mudarDia($this->biz, $antes->id, 5);
    expect($this->contratos()->simularDia($this->biz, $antes->id, 18))->toMatchArray(['para' => '2031-01-18', 'acerto' => 0]);
});

it('UC-RBCTR-94 · mês já acertado sem fatura no contrato não é cobrado de novo por trocar o dia', function (string $como) {
    $this->ligar(['proporcional', 'itens', 'fatura_unica', 'vigencia']);
    $m = $this->contrato(['start_date' => '2031-01-10', 'next_due_date' => '2031-01-12']);
    $s = $this->contrato(['start_date' => '2031-01-10', 'next_due_date' => '2031-01-12', 'plan_id' => $this->plano(['valor' => '40.00'])] + ($como === 'matriz' ? ['contrato_principal_id' => $m->id] : []));
    if ($como === 'desconto') {
        $this->contratos()->lancar($this->biz, $s->id, ['tipo' => 'desconto', 'descricao' => 'Primeiro mes ficticio', 'percentual' => 100.0, 'vezes' => 1], $this->usuario);
    }
    // Foi ao dia 5 e voltou ao 12 antes de janeiro ser acertado.
    foreach ([5, 12] as $dia) { $this->contratos()->mudarDia($this->biz, $s->id, $dia); }
    expect($s->fresh()->next_due_date->toDateString())->toBe('2031-01-12');
    // A rotina gera antes do vencimento: em 11/01, janeiro já está acertado, e o dia 20 de janeiro ainda não passou.
    Carbon::setTestNow('2031-01-11 09:00:00');
    $this->gerar('2031-01-12');
    expect($this->faturas($s))->toBe([])->and($s->fresh()->next_due_date->toDateString())->toBe('2031-02-12')
        ->and($this->faturas($m))->toBe([['2031-01-12', $como === 'matriz' ? '140.00' : '100.00']]);
    expect($this->contratos()->mudarDia($this->biz, $s->id, 20)['para'])->toBe('2031-02-20')
        ->and($this->contratos()->mudarDia($this->biz, $s->id, 25)['para'])->toBe('2031-02-25')
        ->and($this->contratos()->mudarDia($this->biz, $s->id, 12)['para'])->toBe('2031-02-12');
    expect(Artisan::call('rb:regras-novas', ['--business' => $this->biz]))->toBe(0);
    expect(collect(explode("\n", Artisan::output()))->first(fn ($l) => str_contains($l, 'mais de uma vez')))->toMatch('/\|\s+0\s+\|/');
})->with(['cobrado na fatura da matriz' => ['matriz'], 'coberto por 100% de desconto' => ['desconto']]);

it('UC-RBCTR-94 · a conferência acha, só lendo, quem ganhou um mês por ir e voltar', function () {
    $meta = fn (int $dia, string $primeira) => ['metadata' => json_encode(['valor' => '100.00', 'ciclo' => 'mensal', 'dia_do_vencimento' => $dia, 'primeira_combinada' => $primeira])];
    $troca = fn (Subscription $s, int $vezes) => collect(range(1, $vezes))->each(fn () => SubscriptionEvent::anotar($s, 'Vencimento passou para o dia 5. Próxima cobrança: 05/02/2031.'));
    $ganhou = $this->contrato(['next_due_date' => '2031-02-12'] + $meta(12, '2031-01-12'));
    $cobrado = $this->contrato(['next_due_date' => '2031-03-12'] + $meta(12, '2031-01-12'));
    $this->fatura($cobrado, '2031-02-12');
    $certo = $this->contrato(['next_due_date' => '2031-01-12'] + $meta(12, '2031-01-12'));
    $antes = $this->contrato(['next_due_date' => '2031-02-05'] + $meta(5, '2031-01-12'));
    $umaVez = $this->contrato(['next_due_date' => '2031-02-12'] + $meta(12, '2031-01-12'));
    $vizinho = $this->contrato(['next_due_date' => '2031-02-12'] + $meta(12, '2031-01-12'), $this->vizinho);
    foreach ([[$ganhou, 2], [$cobrado, 2], [$certo, 2], [$antes, 2], [$umaVez, 1], [$vizinho, 2]] as [$s, $n]) { $troca($s, $n); }
    $foto = fn () => [DB::table('rb_subscriptions')->orderBy('id')->get()->toJson(), DB::table('rb_subscription_events')->count(), DB::table('rb_lancamentos')->count()];
    $de = $foto();
    expect(Artisan::call('rb:regras-novas', ['--business' => $this->biz]))->toBe(0);
    $linha = array_map('trim', explode('|', (string) collect(explode("\n", Artisan::output()))->first(fn ($l) => str_contains($l, 'mais de uma vez'))));
    expect(array_slice($linha, 3, 2))->toBe(['2', "{$ganhou->id} (12/01/2031 foi para 12/02/2031), {$cobrado->id} (12/01/2031 foi para 12/02/2031)"])->and($foto())->toBe($de);
});

it('UC-RBCTR-92 · pausado no meio do teste grátis, o dia trocado também vale depois do fim dele', function () {
    $this->ligar(['proporcional', 'teste_gratis']);
    $s = $this->contrato(['status' => 'paused', 'start_date' => '2031-01-10', 'trial_ends_at' => '2031-01-25', 'next_due_date' => '2031-01-25', 'billing_anchor_date' => '2031-01-25']);
    expect($this->contratos()->mudarDia($this->biz, $s->id, 15)['para'])->toBe('2031-02-15');
    app(\Modules\RecurringBilling\Services\AssinaturaService::class)->retomar($this->biz, $s->id);
    foreach (['2031-01-25', '2031-02-15', '2031-03-15'] as $d) {
        Carbon::setTestNow("{$d} 03:00:00");
        app(RotinaDosContratos::class)->rodar($this->biz, Carbon::today());
        $this->gerar($d);
    }
    expect($this->faturas($s))->toBe([['2031-02-15', '100.00'], ['2031-03-15', '100.00']]);
});

it('UC-RBCTR-92 · quem ficou parado e volta numa data nova pode mudar o dia sem pagar por isso', function () {
    $this->ligar(['proporcional']);
    $s = $this->contrato(['start_date' => '2031-01-10', 'next_due_date' => '2031-01-20']);
    $this->contratos()->mudarDia($this->biz, $s->id, 25);
    $s->fresh()->update(['status' => 'paused']);
    Carbon::setTestNow('2031-05-01 09:00:00');
    app(\Modules\RecurringBilling\Services\AssinaturaService::class)->retomar($this->biz, $s->id);
    expect($this->contratos()->mudarDia($this->biz, $s->id, 28))->toBe(['de' => '2031-05-25', 'para' => '2031-05-28', 'dias' => 3, 'acerto' => 0]);
});

it('UC-RBCTR-93 · a planilha não cria contrato abaixo do limite de desconto do plano, e diz por quê', function () {
    $this->ligar(['segunda_aprovacao'], ['desconto_sem_aprovacao' => 10]);
    $this->plano(['name' => 'Plano da planilha', 'valor' => '350.00']);
    $this->cliente(['name' => 'Ana Ficticia']);
    $csv = "cliente;plano;valor;ciclo;vencimento\n".implode("\n", array_map(fn ($l) => "Ana Ficticia;{$l};20/02/2031",
        ['Plano da planilha;50,00;mensal', 'Plano da planilha;50,00;mensal', 'Plano da planilha;350,00;trimestral', 'Plano da planilha;320,00;mensal', 'Plano da planilha;1050,00;trimestral', ';50,00;mensal']));
    $p = app(\Modules\RecurringBilling\Services\PlanilhaDeContratos::class);
    $r = $p->importar($this->biz, $csv, true);
    expect(array_column($r['linhas'], 'situacao'))->toBe(['erro', 'erro', 'erro', 'ok', 'ok', 'ok'])->and($r['criadas'])->toBe(3)
        ->and($r['linhas'][0]['motivo'])->toContain('passa do limite sem aprovação')->and($r['linhas'][2]['motivo'])->toContain('1.050,00')
        ->and((int) Subscription::query()->where('business_id', $this->biz)->where('metadata->valor', '320.00')->sole()->metadata['valor_cheio'])->toBe(35000)
        ->and(array_column($p->importar($this->biz, $csv, true)['linhas'], 'situacao'))->toBe(['erro', 'erro', 'erro', 'repetida', 'repetida', 'repetida']);
});

it('UC-RBCTR-87 · a primeira cobrança combinada para longe também só muda de data, mas empurrar além de um mês cobra os dias', function () {
    $this->ligar(['proporcional']);
    $longe = $this->contrato(['start_date' => '2031-01-10', 'next_due_date' => '2031-02-25']);
    expect($this->contratos()->simularDia($this->biz, $longe->id, 28))->toBe(['de' => '2031-02-25', 'para' => '2031-02-28', 'dias' => 3, 'acerto' => 0]);
    $anual = $this->contrato(['start_date' => '2031-01-10', 'next_due_date' => '2031-01-11', 'plan_id' => $this->plano(['valor' => '1200.00', 'ciclo' => 'yearly'])]);
    $muda = function (string $hoje, int $dia) use ($anual) { Carbon::setTestNow("{$hoje} 09:00:00"); return $this->contratos()->mudarDia($this->biz, $anual->id, $dia); };
    expect($muda('2031-01-10', 9))->toMatchArray(['para' => '2031-02-09', 'acerto' => 0])
        ->and($muda('2031-02-09', 8)['para'])->toBe('2031-03-08')
        ->and((int) DB::table('rb_lancamentos')->where('subscription_id', $anual->id)->sum('valor_centavos'))->toBe(9000);
    // Fatura apagada também conta: o contrato já foi cobrado uma vez.
    Carbon::setTestNow('2031-01-10 09:00:00');
    $apagada = $this->contrato(['start_date' => '2031-01-10', 'next_due_date' => '2031-01-20']);
    $this->fatura($apagada, '2031-01-15', ['deleted_at' => now()]);
    expect($this->contratos()->simularDia($this->biz, $apagada->id, 25)['acerto'])->toBe(1667);
});

it('UC-RBCTR-45 · custo de trazer um cliente e em quantos meses ele se paga; sem gasto, não há número', function () {
    foreach (['2030-12-03', '2030-12-20'] as $d) { $this->contrato(['start_date' => $d]); }
    $this->contrato(['start_date' => '2030-12-21', 'status' => 'trialing']);
    [$de, $ate] = [Carbon::parse('2030-12-01'), Carbon::parse('2030-12-31')];
    expect($this->c->custoPorCliente($this->biz, $de, $ate, 60000))->toBe(['novos' => 2, 'gasto' => 60000, 'custo' => 30000, 'por_mes' => 10000, 'meses_para_pagar' => 3.0])
        ->and($this->c->custoPorCliente($this->biz, $de, $ate)['custo'])->toBeNull();
    $conta = fn (int $biz) => (int) DB::table('fin_planos_conta')->insertGetId(['business_id' => $biz, 'codigo' => '9.9.'.random_int(100, 999), 'nome' => 'Anuncio ficticio', 'tipo' => 'despesa', 'nivel' => 3, 'natureza' => 'debito', 'aceita_lancamento' => 1, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $minha = $conta($this->biz);
    foreach ([['aberto', '400.00', '2030-12'], ['quitado', '100.00', '2030-12'], ['cancelado', '999.00', '2030-12'], ['aberto', '999.00', '2030-11']] as $k => [$st, $v, $mes]) {
        DB::table('fin_titulos')->insert(['business_id' => $this->biz, 'numero' => 'CC'.$k, 'tipo' => 'pagar', 'status' => $st, 'valor_total' => $v, 'valor_aberto' => $v, 'emissao' => '2030-12-01', 'vencimento' => '2030-12-10', 'competencia_mes' => $mes,
            'origem' => 'manual', 'plano_conta_id' => $minha, 'created_by' => $this->usuario, 'created_at' => now(), 'updated_at' => now()]);
    }
    expect($this->c->custoPorCliente($this->biz, $de, $ate, null, $minha)['custo'])->toBe(25000)
        ->and(fn () => $this->c->custoPorCliente($this->biz, $de, $ate, null, $conta($this->vizinho)))->toThrow(DomainException::class, 'nesta empresa');
});

it('UC-RBCTR-46 · a previsão separa o assinado do que só se supõe, e a soma é a mesma', function () {
    $this->contrato(['vigencia_fim' => '2031-03-20', 'renovacao' => 'automatica']);
    $this->contrato(['vigencia_fim' => '2031-03-20', 'renovacao' => 'encerra']);
    $this->contrato();
    $this->contrato(['status' => 'trialing', 'vigencia_fim' => '2032-12-31']);
    $p = $this->n->previsaoSeparada($this->biz, Carbon::today());
    expect([$p['2031-01'], $p['2031-02'], $p['2031-03']])->toBe([['contratado' => 20000, 'suposto' => 20000], ['contratado' => 20000, 'suposto' => 20000], ['contratado' => 0, 'suposto' => 30000]])
        ->and($this->n->previsao($this->biz, Carbon::today())['2031-02'])->toBe(40000);
});

it('UC-RBCTR-47 · sinal de queda de uso e de atendimento sem resposta entram no risco de sair', function () {
    config(['officeimpresso.mensalidade_business_id' => $this->biz]);
    DB::table('business')->where('id', $this->vizinho)->update(['cnpj' => '11222333000181']);
    $parado = $this->contrato(['contact_id' => $this->cliente(['tax_number' => '11.222.333/0001-81'])]); // pii-allowlist — fictício
    DB::table('licenca_computador')->where('business_id', $this->vizinho)->delete();
    DB::table('licenca_computador')->insert(['business_id' => $this->vizinho, 'hd' => 'HD-1', 'bloqueado' => 0, 'dt_ultimo_acesso' => '2030-12-01 10:00:00']);
    $espera = $this->contrato();
    $canal = (int) DB::table('channels')->insertGetId(['business_id' => $this->biz] + ['label' => 'Ficticio', 'type' => 'whatsapp_baileys', 'channel_uuid' => (string) Illuminate\Support\Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
    $conversa = ['business_id' => $this->biz, 'channel_id' => $canal, 'contact_id' => $espera->contact_id, 'customer_external_id' => uniqid(), 'created_at' => now(), 'updated_at' => now()];
    DB::table('conversations')->insert($conversa + ['status' => 'open', 'last_inbound_at' => '2031-01-07 10:00', 'last_outbound_at' => '2031-01-06 10:00']);
    $r = collect($this->n->risco($this->biz, Carbon::today()))->pluck('motivos', 'id')->all();
    expect($r)->toBe([$parado->id => ['não abre o sistema há 40 dias'], $espera->id => ['atendimento aberto sem resposta há 3 dias']]);
    DB::table('conversations')->update(['last_outbound_at' => '2031-01-08 10:00']);
    expect(array_column($this->n->risco($this->biz, Carbon::today()), 'id'))->toBe([$parado->id]);
});

it('UC-RBCTR-48 · a IA só fala de quem os sinais apontam, sem nome fora do sistema, sem número inventado e dentro do limite', function () {
    $s = $this->contrato(['contact_id' => $this->cliente(['name' => 'Zulmira Ficticia'])]);
    $this->fatura($s, '2030-11-01');
    $this->fatura($s, '2030-12-01');
    $ia = fn () => app(IaDaCarteira::class);
    expect(fn () => $ia()->risco($this->biz, Carbon::today()))->toThrow(DomainException::class, 'desligada');
    $this->ligar(['ia']);
    $limite = new class implements LimiteDeIa
    {
        public array $usos = [];
        public bool $acabou = false;

        public function estado(int $businessId): array
        {
            return ['respostas' => 0, 'franquia' => 1, 'parada' => $this->acabou, 'conversa_parada' => false, 'volta_em' => '2031-02-01'];
        }

        public function usar(int $businessId, string $funcao, callable $chamada, ?int $userId = null): mixed
        {
            if ($this->acabou) {
                throw new LimiteDeIaAtingido($this->estado($businessId));
            }
            $this->usos[] = [$businessId, $funcao];

            return $chamada();
        }
    };
    app()->instance(LimiteDeIa::class, $limite);

    ConselheiroDaCarteiraAgent::fake([['clientes' => [['numero' => 1, 'por_que' => 'Tem 2 faturas vencidas.', 'fazer' => 'Ligue hoje.'], ['numero' => 7, 'por_que' => 'Não existe.', 'fazer' => 'x']]]]);
    $r = $ia()->risco($this->biz, Carbon::today());
    expect($r)->toHaveCount(1)->and([$r[0]['cliente'], $r[0]['por_que'], $r[0]['fazer']])->toBe(['Zulmira Ficticia', 'Tem 2 faturas vencidas.', 'Ligue hoje.']);
    ConselheiroDaCarteiraAgent::assertPrompted(fn ($p) => ! str_contains($p->prompt, 'Zulmira') && str_contains($p->prompt, '2 faturas vencidas'));

    ConselheiroDaCarteiraAgent::fake([['clientes' => [['numero' => 1, 'por_que' => 'Deve há 90 dias.', 'fazer' => 'Dê 30% de desconto.']]]]);
    $r = $ia()->risco($this->biz, Carbon::today());
    expect([$r[0]['por_que'], $r[0]['fazer']])->toBe(['2 faturas vencidas', '']);

    $pronta = app(\Modules\RecurringBilling\Services\MensagensDoContrato::class)->preparar($this->biz, $s, 'cobranca');
    ConselheiroDaCarteiraAgent::fake([['texto' => str_replace(['Zulmira', 'Oi, '], ['[cliente]', 'Olá, '], $pronta)]]);
    expect($ia()->reescrever($this->biz, $s, 'cobranca'))->toStartWith('Olá, Zulmira!')->toContain('200,00');
    ConselheiroDaCarteiraAgent::assertPrompted(fn ($p) => ! str_contains($p->prompt, 'Zulmira') && str_contains($p->prompt, '[cliente]'));
    ConselheiroDaCarteiraAgent::fake([['texto' => 'Olá, [cliente]! Pague 150,00 até amanhã.']]);
    expect(fn () => $ia()->reescrever($this->biz, $s, 'cobranca'))->toThrow(DomainException::class, 'mudou um valor');
    expect($limite->usos)->toBe([[$this->biz, 'mensalidade.risco'], [$this->biz, 'mensalidade.risco'], [$this->biz, 'mensalidade.mensagem'], [$this->biz, 'mensalidade.mensagem']]);
    $limite->acabou = true;
    expect(fn () => $ia()->risco($this->biz, Carbon::today()))->toThrow(LimiteDeIaAtingido::class);
});
