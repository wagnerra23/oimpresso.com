<?php
// @covers-us US-RB-002

declare(strict_types=1);
// Cobre UC-RBSUB-16 e UC-RBSUB-17 (resources/js/Pages/RecurringBilling/Index.casos.md).

use App\Http\Middleware\HandleInertiaRequests;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Http\Presenters\SubscriptionIndexPresenter;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * A carteira /recurring-billing pela ROTA, com a pilha inteira de middleware.
 *
 * UC-RBSUB-16 — os 5 cenários HTTP que o charter prometia desde a v1 e que nunca existiram
 * (registro "Prometido e ausente" do Index.charter.md, correção factual de 2026-07-28):
 *   1. a rota responde e renderiza `RecurringBilling/Index` para quem tem `recurringbilling.access`
 *      (e 403 para quem não tem — o controle que impede o verde por tudo liberado);
 *   2. a assinatura da 98 não aparece para a 99, e aparece para a 98 (controle positivo);
 *   3. o reload parcial `only: subscriptions` devolve só essa prop (o `Inertia::defer` funciona);
 *   4. o filtro de situação (`status=retentando,falhou`, os dois `past_due`) recorta pela empresa;
 *   5. os KPIs batem com a lista (soma das situações = total, e a assinatura nova mexe os dois).
 *
 * UC-RBSUB-17 — histórico de faturas dos últimos 12 meses no payload de cada assinatura:
 * só o que existe em `rb_invoices`, uma consulta para a página (sem N+1), e a fatura da 99
 * nunca entra no histórico da 98, nem quando aponta para a assinatura da 98.
 *
 * Datas no futuro (2031) para não colidir com dado semeado; o relógio é travado em 15/06/2031.
 * Conta à mão do histórico: janela = jul/2030 a jun/2031 (12 meses pelo vencimento).
 *
 * Tenants fictícios 98 × 99 (ADR 0358). Nunca biz=4. Nenhuma flag é ligada: Pix Automático e
 * cartão recorrente seguem com o padrão (desligados). ⚠️ Fora do MySQL pula: leia as assertions (LC-13).
 */
const RB_CART_PERMISSOES = ['recurringbilling.access'];

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Pilha completa de middleware e schema real do RecurringBilling (MySQL).');
    }
    $this->travelTo('2031-06-15 09:00:00');

    $this->b98 = $this->seededTenant();
    $this->b99 = $this->seededSupportClientTenant();

    // Pacote ligado para as duas empresas: o que separa 98 de 99 tem de ser a empresa.
    $this->partialMock(ModuleUtil::class)
        ->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $permissao = null, ...$resto) => true);

    $this->u98 = $this->usuarioComPermissoes(RB_CART_PERMISSOES, $this->b98);
    $this->u99 = $this->usuarioComPermissoes(RB_CART_PERMISSOES, $this->b99);

    $this->como = fn (\App\User $u) => $this->actingAs($u)->withSession([
        'user.business_id' => $u->business_id,
        'user.id'          => $u->id,
        'business.id'      => $u->business_id,
    ]);

    /** Requisição Inertia; `$parcial` = props pedidas no reload parcial (null = visita inteira). */
    $this->inertia = function (\App\User $u, ?string $parcial = null, string $query = '') {
        $headers = [
            'X-Requested-With'  => 'XMLHttpRequest',
            'X-Inertia'         => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ];
        if ($parcial !== null) {
            $headers['X-Inertia-Partial-Component'] = 'RecurringBilling/Index';
            $headers['X-Inertia-Partial-Data'] = $parcial;
        }

        return ($this->como)($u)->withHeaders($headers)->get('/recurring-billing'.($query !== '' ? '?'.$query : ''));
    };
});

function rbCartAssinatura(int $biz, string $status = 'active', int $tentativas = 0): int
{
    $owner = (int) DB::table('business')->where('id', $biz)->value('owner_id');
    $contato = DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente CART '.uniqid(),
        'mobile' => '', 'contact_id' => 'CART-'.uniqid(), 'created_by' => $owner, 'created_at' => now(), 'updated_at' => now()]);
    $plano = (int) DB::table('rb_plans')->insertGetId(['business_id' => $biz, 'name' => 'Plano CART '.uniqid(),
        'slug' => 'cart-'.uniqid(), 'valor' => '100.00', 'ciclo' => 'monthly', 'created_at' => now(), 'updated_at' => now()]);
    $sub = (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $biz, 'plan_id' => $plano, 'contact_id' => $contato,
        'status' => $status, 'start_date' => '2031-01-01', 'next_due_date' => '2031-07-05', 'billing_anchor_date' => '2031-01-05',
        'metadata' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
    if ($tentativas > 0) {
        $fatura = rbCartFatura($biz, $sub, 'open', '2031-06-05');
        for ($n = 1; $n <= $tentativas; $n++) {
            DB::table('rb_charge_attempts')->insert(['business_id' => $biz, 'invoice_id' => $fatura,
                'gateway' => 'inter', 'attempt_n' => $n, 'status' => 'failed', 'created_at' => now()]);
        }
    }

    return $sub;
}

function rbCartFatura(int $biz, int $sub, string $status, string $vencimento): int
{
    $contato = (int) (DB::table('rb_subscriptions')->where('id', $sub)->value('contact_id')
        ?? DB::table('contacts')->where('business_id', $biz)->value('id'));

    return (int) DB::table('rb_invoices')->insertGetId(['business_id' => $biz, 'subscription_id' => $sub,
        'contact_id' => $contato, 'numero_documento' => 'CART-'.uniqid(), 'valor' => '100.00', 'status' => $status,
        'vencimento' => $vencimento, 'created_at' => now(), 'updated_at' => now()]);
}

// ─── UC-RBSUB-16 · os 5 cenários HTTP do charter ───────────────────────────────

it('UC-RBSUB-16 · 1 · a rota renderiza RecurringBilling/Index com as props caras deferidas; sem permissão é 403', function () {
    $r = ($this->inertia)($this->u98)->assertOk();

    expect($r->json('component'))->toBe('RecurringBilling/Index')
        ->and($r->json('props.filters.when'))->toBe('any')
        // Props caras não vêm na primeira visita: chegam pelo defer (RUNBOOK-inertia-defer-pattern).
        ->and($r->json('props.subscriptions'))->toBeNull()
        ->and($r->json('props.kpis'))->toBeNull()
        ->and(collect($r->json('deferredProps') ?? [])->flatten()->all())->toContain('subscriptions', 'kpis', 'plans');

    // Controle: a mesma empresa, sem a permissão, não entra.
    $semPermissao = $this->usuarioComPermissoes([], $this->b98);
    ($this->inertia)($semPermissao)->assertForbidden();
});

it('[T0] UC-RBSUB-16 · 2 · a assinatura da 98 não aparece na lista da 99; a 98 vê a sua', function () {
    $sub98 = rbCartAssinatura($this->b98->id);
    $sub99 = rbCartAssinatura($this->b99->id);

    $ids99 = collect(($this->inertia)($this->u99, 'subscriptions')->assertOk()->json('props.subscriptions.data'))->pluck('id');
    $ids98 = collect(($this->inertia)($this->u98, 'subscriptions')->assertOk()->json('props.subscriptions.data'))->pluck('id');

    expect($ids99->contains($sub98))->toBeFalse()
        ->and($ids99->contains($sub99))->toBeTrue()
        ->and($ids98->contains($sub98))->toBeTrue()
        ->and($ids98->contains($sub99))->toBeFalse();
});

it('UC-RBSUB-16 · 3 · o reload parcial `only: subscriptions` devolve só essa prop deferida', function () {
    rbCartAssinatura($this->b98->id);

    $props = ($this->inertia)($this->u98, 'subscriptions')->assertOk()->json('props');

    expect($props)->toHaveKey('subscriptions')
        ->and($props['subscriptions']['meta']['total'])->toBeGreaterThanOrEqual(1)
        ->and(array_key_exists('kpis', $props))->toBeFalse()
        ->and(array_key_exists('plans', $props))->toBeFalse();
});

it('[T0] UC-RBSUB-16 · 4 · o filtro status=retentando,falhou traz só os past_due da empresa da sessão', function () {
    $emDia = rbCartAssinatura($this->b98->id, 'active');
    $pausada = rbCartAssinatura($this->b98->id, 'paused');
    $retentando = rbCartAssinatura($this->b98->id, 'past_due', 1);
    $falhou = rbCartAssinatura($this->b98->id, 'past_due', 3);
    $daVizinha = rbCartAssinatura($this->b99->id, 'past_due', 1);

    $linhas = collect(($this->inertia)($this->u98, 'subscriptions', 'status=retentando,falhou')
        ->assertOk()->json('props.subscriptions.data'))->keyBy('id');

    expect($linhas->has($retentando))->toBeTrue()
        ->and($linhas->get($retentando)['status'])->toBe('retentando')
        ->and($linhas->has($falhou))->toBeTrue()
        ->and($linhas->get($falhou)['status'])->toBe('falhou')
        ->and($linhas->has($emDia))->toBeFalse()
        ->and($linhas->has($pausada))->toBeFalse()
        ->and($linhas->has($daVizinha))->toBeFalse()
        ->and($linhas->pluck('status')->unique()->diff(['retentando', 'falhou'])->all())->toBe([]);
});

it('UC-RBSUB-16 · 5 · os KPIs batem com a lista: soma das situações = total, e a assinatura nova mexe os dois', function () {
    $ler = function () {
        $props = ($this->inertia)($this->u98, 'subscriptions,kpis')->assertOk()->json('props');

        return [$props['kpis'], $props['subscriptions']['meta']['total']];
    };

    [$kpisAntes, $totalAntes] = $ler();
    expect(array_sum($kpisAntes['status_counts']))->toBe($totalAntes);

    $nova = rbCartAssinatura($this->b98->id, 'past_due', 3);
    rbCartAssinatura($this->b99->id, 'past_due', 3); // a da vizinha não pode mexer nos números da 98

    [$kpisDepois, $totalDepois] = $ler();
    expect(array_sum($kpisDepois['status_counts']))->toBe($totalDepois)
        ->and($totalDepois)->toBe($totalAntes + 1)
        ->and($kpisDepois['failed_count'])->toBe($kpisAntes['failed_count'] + 1)
        ->and($kpisDepois['status_counts']['falhou'])->toBe($kpisAntes['status_counts']['falhou'] + 1)
        ->and($kpisDepois['active_count'])->toBe($kpisAntes['active_count'] + 1);

    $linha = collect(($this->inertia)($this->u98, 'subscriptions', 'status=falhou')->json('props.subscriptions.data'))
        ->firstWhere('id', $nova);
    expect($linha['status'])->toBe('falhou');
});

// ─── UC-RBSUB-17 · histórico real dos últimos 12 meses ─────────────────────────

it('UC-RBSUB-17 · historico12Meses: 12 meses pelo vencimento, situação por fatura, conta à mão', function () {
    $f = fn (string $status, string $venc) => (object) ['status' => $status, 'vencimento' => $venc];
    $hist = collect(SubscriptionIndexPresenter::historico12Meses([
        $f('paid', '2031-05-10'),
        $f('open', '2031-06-10'),     // antes de hoje (15/06) → vencida
        $f('open', '2031-06-20'),     // hoje ou depois → em aberto
        $f('overdue', '2031-04-05'),
        $f('paid', '2031-04-20'),
        $f('canceled', '2031-03-01'),
        $f('refunded', '2031-02-01'),
        $f('paid', '2030-06-30'),     // fora da janela (jul/2030 a jun/2031)
        $f('paid', '2031-07-01'),     // fora da janela
    ], Carbon::parse('2031-06-15')))->keyBy('mes');

    expect($hist->keys()->all())->toBe([
        '2030-07', '2030-08', '2030-09', '2030-10', '2030-11', '2030-12',
        '2031-01', '2031-02', '2031-03', '2031-04', '2031-05', '2031-06',
    ])
        ->and($hist['2031-06'])->toBe(['mes' => '2031-06', 'estado' => 'vencida', 'pagas' => 0, 'vencidas' => 1, 'abertas' => 1, 'canceladas' => 0])
        ->and($hist['2031-05'])->toBe(['mes' => '2031-05', 'estado' => 'paga', 'pagas' => 1, 'vencidas' => 0, 'abertas' => 0, 'canceladas' => 0])
        ->and($hist['2031-04'])->toBe(['mes' => '2031-04', 'estado' => 'vencida', 'pagas' => 1, 'vencidas' => 1, 'abertas' => 0, 'canceladas' => 0])
        ->and($hist['2031-03']['estado'])->toBe('cancelada')
        ->and($hist['2031-02']['canceladas'])->toBe(1)
        ->and($hist['2030-07']['estado'])->toBe('sem')
        ->and($hist->sum('pagas'))->toBe(2);
});

it('[T0] UC-RBSUB-17 · o histórico da 98 é o das faturas dela; a fatura da 99 nunca entra, nem apontando para a assinatura da 98', function () {
    $sub98 = rbCartAssinatura($this->b98->id);
    $sub99 = rbCartAssinatura($this->b99->id);
    rbCartFatura($this->b98->id, $sub98, 'paid', '2031-05-05');
    rbCartFatura($this->b98->id, $sub98, 'open', '2031-06-20');
    rbCartFatura($this->b99->id, $sub99, 'overdue', '2031-05-05');
    // Vínculo corrompido: fatura da 99 com o id da assinatura da 98 (e o inverso).
    rbCartFatura($this->b99->id, $sub98, 'overdue', '2031-03-05');
    rbCartFatura($this->b98->id, $sub99, 'paid', '2031-03-05');

    $lista = fn (\App\User $u) => collect(($this->inertia)($u, 'subscriptions')->assertOk()->json('props.subscriptions.data'))->keyBy('id');

    $h98 = collect($lista($this->u98)->get($sub98)['historico'])->keyBy('mes');
    expect($h98)->toHaveCount(12)
        ->and($h98['2031-05']['estado'])->toBe('paga')
        ->and($h98['2031-06']['estado'])->toBe('aberta')
        ->and($h98['2031-03']['estado'])->toBe('sem')   // a vencida da 99 não entrou
        ->and($h98->sum('vencidas'))->toBe(0);

    $da99 = $lista($this->u99);
    $h99 = collect($da99->get($sub99)['historico'])->keyBy('mes');
    expect($da99->has($sub98))->toBeFalse()
        ->and($h99['2031-05']['estado'])->toBe('vencida')
        ->and($h99['2031-03']['estado'])->toBe('sem')   // a paga da 98 não entrou
        ->and($h99->sum('pagas'))->toBe(0);

    // O payload do histórico não leva valor.
    expect(array_keys($h98['2031-05']))->toBe(['mes', 'estado', 'pagas', 'vencidas', 'abertas', 'canceladas']);
});

it('UC-RBSUB-17 · uma consulta de histórico para a página inteira (sem N+1)', function () {
    foreach (range(1, 3) as $i) {
        $sub = rbCartAssinatura($this->b98->id);
        rbCartFatura($this->b98->id, $sub, 'paid', '2031-05-0'.$i);
    }

    $consultas = [];
    DB::listen(function ($q) use (&$consultas) {
        if (str_contains($q->sql, 'rb_invoices') && str_contains($q->sql, 'between')) {
            $consultas[] = $q->sql;
        }
    });

    $linhas = ($this->inertia)($this->u98, 'subscriptions')->assertOk()->json('props.subscriptions.data');

    expect(count($linhas))->toBeGreaterThanOrEqual(3)
        ->and($consultas)->toHaveCount(1);
});
