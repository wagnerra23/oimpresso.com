<?php
// @covers-us US-RB-002

declare(strict_types=1);
// Cobre UC-RBSUB-10 e UC-RBSUB-11 (resources/js/Pages/RecurringBilling/Index.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Http\Presenters\SubscriptionIndexPresenter;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Repositories\SubscriptionRepository;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Filtro em linha da carteira de assinaturas ([W] 2026-12-10: "em linha, igual ao financeiro").
 *
 * O filtro de situação virou multi-select (OR entre os chips marcados) e ganhou o filtro por
 * plano. Retentando × Falharam vêm do mesmo `past_due`: a consulta tem de separar os dois pela
 * MESMA regra do presenter (última fatura com tentativa >= 3), senão o chip "Falharam 1" traz
 * linhas "Retentando" — por isso o teste confere a consulta contra `deriveVisualStatus`.
 *
 * Tenant 98 contra o 99 (ADR 0358), nunca o 4. ⚠️ SKIP fora do MySQL: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do RecurringBilling (MySQL).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
});

function filPlano(int $biz, string $nome): int
{
    return (int) DB::table('rb_plans')->insertGetId(['business_id' => $biz, 'name' => $nome.' '.uniqid(),
        'slug' => 'fil-'.uniqid(), 'valor' => '100.00', 'ciclo' => 'monthly', 'created_at' => now(), 'updated_at' => now()]);
}

/** Assinatura no status do banco dado; `$tentativas` > 0 grava a última fatura com essa tentativa. */
function filAssinatura(int $biz, int $plano, string $status, int $tentativas = 0): int
{
    $owner = (int) DB::table('business')->where('id', $biz)->value('owner_id');
    $contato = DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer',
        'name' => 'Cliente FIL '.uniqid(), 'mobile' => '', 'contact_id' => 'FIL-'.uniqid(),
        'created_by' => $owner, 'created_at' => now(), 'updated_at' => now()]);
    $sub = (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $biz, 'plan_id' => $plano,
        'contact_id' => $contato, 'status' => $status, 'start_date' => '2031-01-01', 'next_due_date' => '2031-04-01',
        'billing_anchor_date' => '2031-01-01', 'metadata' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
    if ($tentativas > 0) {
        $fatura = DB::table('rb_invoices')->insertGetId(['business_id' => $biz, 'subscription_id' => $sub,
            'contact_id' => $contato, 'numero_documento' => 'FIL-'.uniqid(), 'valor' => '100.00', 'status' => 'open',
            'vencimento' => '2031-03-01', 'created_at' => now(), 'updated_at' => now()]);
        for ($n = 1; $n <= $tentativas; $n++) {
            DB::table('rb_charge_attempts')->insert(['business_id' => $biz, 'invoice_id' => $fatura,
                'gateway' => 'inter', 'attempt_n' => $n, 'status' => 'failed', 'created_at' => now()]);
        }
    }

    return $sub;
}

/** @return list<int> ids devolvidos pela consulta da tela com o filtro dado */
function filIds(int $biz, array $filtros): array
{
    $ids = collect(app(SubscriptionRepository::class)->paginatedForIndex($biz, $filtros, 200)->items())
        ->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();

    return $ids;
}

it('UC-RBSUB-10 · situação multi-select: Retentando e Falharam se separam pela regra do presenter e somam com OR', function () {
    $plano = filPlano($this->b98, 'Plano A');
    $emDia = filAssinatura($this->b98, $plano, 'active');
    $retentando = filAssinatura($this->b98, $plano, 'past_due', 2);
    $falhou = filAssinatura($this->b98, $plano, 'past_due', 3);
    $pausada = filAssinatura($this->b98, $plano, 'paused');

    // A consulta concorda com o rótulo que a linha mostra.
    foreach ([$retentando => 'retentando', $falhou => 'falhou'] as $id => $esperado) {
        expect(SubscriptionIndexPresenter::deriveVisualStatus(Subscription::query()->findOrFail($id)))->toBe($esperado);
    }

    expect(filIds($this->b98, ['status_visual' => 'falhou']))->toBe([$falhou])
        ->and(filIds($this->b98, ['status_visual' => 'retentando']))->toBe([$retentando])
        ->and(filIds($this->b98, ['status_visual' => 'retentando,falhou']))->toBe([$retentando, $falhou])
        ->and(filIds($this->b98, ['status_visual' => 'em_dia,pausada']))->toBe([$emDia, $pausada]);

    // Nenhum chip (ou valor fora do vocabulário) = todas; o lixo não chega ao SQL.
    expect(filIds($this->b98, ['status_visual' => '']))->toBe([$emDia, $retentando, $falhou, $pausada])
        ->and(filIds($this->b98, ['status_visual' => "x' OR 1=1 --"]))->toBe([$emDia, $retentando, $falhou, $pausada]);
});

it('UC-RBSUB-11 · filtro por plano traz só as assinaturas do plano e não enxerga outra empresa', function () {
    $planoA = filPlano($this->b98, 'Plano A');
    $planoB = filPlano($this->b98, 'Plano B');
    $a1 = filAssinatura($this->b98, $planoA, 'active');
    $a2 = filAssinatura($this->b98, $planoA, 'past_due', 3);
    filAssinatura($this->b98, $planoB, 'active');

    $planoDa99 = filPlano($this->b99, 'Plano 99');
    filAssinatura($this->b99, $planoDa99, 'active');

    expect(filIds($this->b98, ['plan_id' => $planoA]))->toBe([$a1, $a2])
        ->and(filIds($this->b98, ['plan_id' => $planoA, 'status_visual' => 'falhou']))->toBe([$a2])
        // Plano de outra empresa na URL: lista vazia, nada da 99 aparece na 98.
        ->and(filIds($this->b98, ['plan_id' => $planoDa99]))->toBe([]);
});

it('UC-RBSUB-10 · status_counts dos chips sai do mesmo mapa da linha (e failed/retrying batem com ele)', function () {
    $plano = filPlano($this->b98, 'Plano A');
    filAssinatura($this->b98, $plano, 'active');
    filAssinatura($this->b98, $plano, 'past_due', 1);
    filAssinatura($this->b98, $plano, 'past_due', 4);
    filAssinatura($this->b98, $plano, 'canceled');

    $kpis = SubscriptionIndexPresenter::computeKpis(app(SubscriptionRepository::class)->allForKpis($this->b98));
    $esperado = ['em_dia' => 0, 'atrasada' => 0, 'retentando' => 0, 'falhou' => 0, 'pausada' => 0, 'cancelada' => 0];
    foreach (Subscription::query()->where('business_id', $this->b98)->get() as $s) {
        $esperado[SubscriptionIndexPresenter::deriveVisualStatus($s)]++;
    }

    expect($kpis['status_counts'])->toBe($esperado)
        ->and($kpis['failed_count'])->toBe($esperado['falhou'])
        ->and($kpis['retrying_count'])->toBe($esperado['retentando']);
});
