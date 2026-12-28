<?php

// @covers-us US-FIN-097

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateway\Tests\Support\CobrancaFicticia;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\AssinaturaService;
use Modules\RecurringBilling\Support\DiaDoVencimento;

/**
 * US-FIN-097 — quem vence no dia 31 volta ao dia 31 depois de fevereiro, e a assinatura "pausada até" uma data
 * volta quando a data chega (desligado por empresa), sem cobrar os meses parados. Empresas 98 e 99, fictícias.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    // A pest de módulos roda em sqlite sem estas tabelas; quem executa este arquivo é a "RecurringBilling · MySQL".
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Schema real do RecurringBilling e do Financeiro (MySQL).');
    }
    $this->f = new CobrancaFicticia($this);
    config(['recurringbilling_pausas.retomar_business_ids' => []]);
    $this->assinatura = fn (string $vence, array $x = []): int => (int) DB::table('rb_subscriptions')->insertGetId(array_merge([
        'business_id' => $this->f->biz, 'plan_id' => null, 'contact_id' => $this->f->contato, 'status' => 'active',
        'start_date' => '2030-01-01', 'next_due_date' => $vence, 'billing_anchor_date' => $vence, 'payment_method' => 'boleto',
        'metadata' => json_encode(['valor' => 100.0, 'ciclo' => 'mensal']), 'created_at' => now(), 'updated_at' => now(),
    ], $x));
    $this->fatura = fn (int $sub, string $vence): int => (int) DB::table('rb_invoices')->insertGetId([
        'business_id' => $this->f->biz, 'subscription_id' => $sub, 'contact_id' => $this->f->contato, 'valor' => '100.00', 'status' => 'paid',
        'numero_documento' => 'RB-'.$sub.'-'.substr($vence, 0, 7), 'vencimento' => $vence, 'created_at' => now(), 'updated_at' => now()]);
    /** Roda o gerador agendado às 3h de um dia, só nesta empresa. */
    $this->madrugada = function (string $dia): string {
        $this->travelTo("{$dia} 03:00:00");
        Artisan::call('rb:generate-invoices', ['--business' => $this->f->biz]);

        return Artisan::output();
    };
    $this->vencimentos = fn (int $sub): array => DB::table('rb_invoices')->where('subscription_id', $sub)->orderBy('vencimento')
        ->pluck('vencimento')->map(fn ($v) => substr((string) $v, 0, 10))->all();
    $this->proxima = fn (int $sub): string => substr((string) DB::table('rb_subscriptions')->where('id', $sub)->value('next_due_date'), 0, 10);
    DB::table('rb_subscriptions')->where('business_id', $this->f->biz)->update(['status' => 'canceled']);
});

it('US-FIN-097 · quem vence no fim do mês volta ao seu dia depois do mês curto', function (string $ciclo, array $dias) {
    $s = ($this->assinatura)($dias[0], ['metadata' => json_encode(['valor' => 100.0, 'ciclo' => $ciclo])]);
    foreach ($dias as $dia) {
        ($this->madrugada)($dia);
        ($this->madrugada)($dia); // a segunda rodada do dia não cria outra
    }
    expect(($this->vencimentos)($s))->toBe($dias)
        // Segundo caminho: cada fatura virou uma conta de 100,00 no mesmo vencimento.
        ->and((float) DB::table('fin_titulos')->where('business_id', $this->f->biz)->where('origem', 'recurring')
            ->whereIn('origem_id', DB::table('rb_invoices')->where('subscription_id', $s)->pluck('id'))->whereIn('vencimento', $dias)->sum('valor_total'))
        ->toBe(100.0 * count($dias));
})->with([
    'dia 31' => ['mensal', ['2031-01-31', '2031-02-28', '2031-03-31', '2031-04-30', '2031-05-31']],
    'dia 30' => ['mensal', ['2031-01-30', '2031-02-28', '2031-03-30']],
    'dia 29 em ano bissexto' => ['mensal', ['2032-01-29', '2032-02-29', '2032-03-29']],
    'trimestral dia 31' => ['trimestral', ['2031-08-31', '2031-11-30', '2032-02-29', '2032-05-31']],
    'anual em 29 de fevereiro' => ['anual', ['2028-02-29', '2029-02-28', '2030-02-28', '2031-02-28', '2032-02-29']],
    'dia 10 não muda' => ['mensal', ['2031-01-10', '2031-02-10', '2031-03-10']],
    'dia 28 não muda' => ['mensal', ['2031-01-28', '2031-02-28', '2031-03-28']],
]);

it('US-FIN-097 · quem já escorregou só volta se as faturas provam o dia da âncora', function (string $ancora, array $faturas, string $vence, ?int $dia, string $seguinte) {
    $s = ($this->assinatura)($vence, ['billing_anchor_date' => $ancora]);
    foreach ($faturas as $f) {
        ($this->fatura)($s, $f);
    }
    expect(DiaDoVencimento::de(Subscription::withoutGlobalScopes()->findOrFail($s)))->toBe($dia);

    // A lista de antes de publicar mostra só quem muda, e não grava.
    $this->travelTo("{$vence} 02:00:00");
    Artisan::call('rb:conferir-assinaturas', ['--business' => $this->f->biz]);
    expect(str_contains(Artisan::output(), "| {$seguinte} "))->toBe($dia !== null)->and(($this->proxima)($s))->toBe($vence);

    // O que está gravado (o vencimento de agora) não muda: só o seguinte.
    ($this->madrugada)($vence);
    expect(($this->vencimentos)($s))->toBe([...$faturas, $vence])->and(($this->proxima)($s))->toBe($seguinte);
})->with([
    'escorregou em fevereiro' => ['2031-01-31', ['2031-01-31', '2031-02-28', '2031-03-28'], '2031-04-28', 31, '2031-05-31'],
    'a primeira fatura já foi a de fevereiro' => ['2031-01-31', ['2031-02-28', '2031-03-28'], '2031-04-28', 31, '2031-05-31'],
    'âncora em lote, cliente do dia 28' => ['2030-12-30', ['2031-01-28', '2031-02-28', '2031-03-28'], '2031-04-28', null, '2031-05-28'],
    'âncora em lote, cliente do dia 15' => ['2030-12-30', ['2031-02-15', '2031-03-15'], '2031-04-15', null, '2031-05-15'],
    'as faturas nunca saíram no dia da âncora' => ['2030-12-30', ['2031-01-31'], '2031-02-28', null, '2031-03-28'],
]);

it('US-FIN-097 · reativar à mão também volta ao dia do cliente', function () {
    $s = ($this->assinatura)('2031-02-28', ['billing_anchor_date' => '2031-01-31', 'status' => 'paused', 'paused_at' => '2031-02-10']);
    ($this->fatura)($s, '2031-01-31');
    $this->actingAs($this->f->pessoa)->withSession($this->f->sessao())->post("/recurring-billing/{$s}/reativar");
    // Hoje é 15/06: 28/02, 31/03, 30/04 e 31/05 ficaram parados; o próximo é 30/06.
    expect(($this->proxima)($s))->toBe('2031-06-30')->and(($this->vencimentos)($s))->toBe(['2031-01-31']);
});

it('US-FIN-097 · pausada até uma data: desligada não volta; ligada volta no dia, sem cobrar os meses parados', function (bool $ligada) {
    $s = ($this->assinatura)('2031-04-20', ['status' => 'paused', 'paused_at' => '2031-04-01', 'paused_until' => '2031-06-10']);
    $semData = ($this->assinatura)('2031-04-20', ['status' => 'paused', 'paused_at' => '2031-04-01']);
    config(['recurringbilling_pausas.retomar_business_ids' => $ligada ? [$this->f->biz] : [$this->f->vizinha]]);
    $status = fn (int $id): string => (string) DB::table('rb_subscriptions')->where('id', $id)->value('status');

    ($this->madrugada)('2031-06-09');
    expect($status($s))->toBe('paused');

    ($this->madrugada)('2031-06-10');
    expect($status($s))->toBe($ligada ? 'active' : 'paused')->and(($this->vencimentos)($s))->toBe([]);

    ($this->madrugada)('2031-06-20');
    ($this->madrugada)('2031-06-21');
    // À mão: abril e maio ficaram parados; só a de 20/06, de 100,00.
    expect(($this->vencimentos)($s))->toBe($ligada ? ['2031-06-20'] : [])
        ->and((float) DB::table('rb_invoices')->where('subscription_id', $s)->sum('valor'))->toBe($ligada ? 100.0 : 0.0)
        ->and(($this->proxima)($s))->toBe($ligada ? '2031-07-20' : '2031-04-20')
        ->and(DB::table('rb_subscription_events')->where('subscription_id', $s)->where('kind', 'event-status')->count())->toBe($ligada ? 1 : 0)
        ->and($status($semData))->toBe('paused');
})->with(['ligada' => [true], 'desligada' => [false]]);

it('US-FIN-097 · a lista e a simulação mostram quem voltaria da pausa sem mexer em nada', function () {
    config(['recurringbilling_pausas.retomar_business_ids' => [$this->f->biz]]);
    $s = ($this->assinatura)('2031-04-20', ['status' => 'paused', 'paused_until' => '2031-06-10']);
    ($this->assinatura)('2031-04-20', ['status' => 'paused', 'paused_until' => '2031-08-10']);
    Artisan::call('rb:conferir-assinaturas', ['--business' => $this->f->biz]);
    expect(Artisan::output())->toContain('1 pausada(s) com a data de volta vencida')->toContain("| {$s} ")->toContain('2031-06-20')->toContain('100,00');

    Artisan::call('rb:generate-invoices', ['--business' => $this->f->biz, '--dry-run' => true]);
    expect(DB::table('rb_subscriptions')->where('id', $s)->value('status'))->toBe('paused')->and(($this->proxima)($s))->toBe('2031-04-20');
});

it('US-FIN-097 [T0] · ligar numa empresa não reativa nem fatura a assinatura de outra', function () {
    config(['recurringbilling_pausas.retomar_business_ids' => [$this->f->biz]]);
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->f->vizinha, 'type' => 'customer', 'name' => 'Vizinho', 'mobile' => '',
        'contact_id' => 'DVP-'.uniqid(), 'created_by' => $this->f->pessoa->id, 'created_at' => now(), 'updated_at' => now()]);
    $outra = ($this->assinatura)('2031-06-10', ['business_id' => $this->f->vizinha, 'contact_id' => $contato, 'status' => 'paused', 'paused_until' => '2031-06-10']);
    ($this->madrugada)('2031-06-20');
    expect(app(AssinaturaService::class)->retomarVencidas($this->f->vizinha))->toBe(['retomadas' => 0, 'erros' => 0])
        ->and(DB::table('rb_subscriptions')->where('id', $outra)->value('status'))->toBe('paused')
        ->and(($this->vencimentos)($outra))->toBe([]);
});

it('US-FIN-097 · cancelada ou pausada não fatura', function (string $status) {
    $s = ($this->assinatura)('2031-06-15', ['status' => $status]);
    ($this->madrugada)('2031-06-15');
    ($this->madrugada)('2031-07-15');
    expect(($this->vencimentos)($s))->toBe([]);
})->with(['canceled', 'paused']);
