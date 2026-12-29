<?php

declare(strict_types=1);
// Cobre UC-CIDX-51 (Index.casos.md) — a aba Assinaturas da gaveta mostra a mensalidade da
// Cobrança Recorrente (rb_subscriptions + faturas + NFS-e), ao lado da recorrência antiga.

/*
 * GET /cliente/{id}/mensalidades-json — ContactController::mensalidadesJson →
 * Modules/RecurringBilling/Services/AssinaturasDoContato.
 *
 * Forma de cada caso: a asserção de ausência ("não aparece", "sem bloco") vem sempre depois da
 * prova de que o mesmo pedido, com a condição liberada, traz o dado (anti-vácuo, §5 2026-07-24).
 *
 * O pacote é fixado por mock do ModuleUtil (padrão RecurringBillingPacoteGateTest): no CI o
 * ModuleUtil real libera qualquer pacote, e sem o mock o "sem pacote" não provaria nada.
 *
 * Tenants fictícios 98 × 99 (ADR 0358). Nunca biz=4. Fora do MySQL pula: leia as assertions.
 */

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\RecurringBilling\Http\Middleware\RecurringBillingLiberado;

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql'
        || ! Schema::hasTable('rb_subscriptions') || ! Schema::hasTable('nfse_emissoes')) {
        $this->markTestSkipped('Schema real da Recorrência e da NFS-e (MySQL).');
    }

    $this->b98 = $this->seededTenant();
    $this->b99 = $this->seededSupportClientTenant();
    $this->u98 = $this->usuarioComPermissoes(['customer.view', 'recurringbilling.access'], $this->b98);
    $this->u99 = $this->usuarioComPermissoes(['customer.view', 'recurringbilling.access'], $this->b99);

    $this->pacote = true;
    $this->partialMock(ModuleUtil::class)
        ->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $permissao = null, ...$resto) => $permissao === RecurringBillingLiberado::PACOTE ? $this->pacote : true);

    $this->como = fn (\App\User $u) => $this->actingAs($u)->withSession([
        'user.business_id' => $u->business_id,
        'user.id'          => $u->id,
        'business.id'      => $u->business_id,
    ]);
});

function cmrContato(int $biz, int $autor): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'CMR '.uniqid(), 'mobile' => '',
        'contact_id' => 'CMR-'.uniqid(), 'created_by' => $autor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function cmrPlano(int $biz, string $fiscal = 'nfse'): int
{
    return (int) DB::table('rb_plans')->insertGetId([
        'business_id' => $biz, 'name' => 'Suporte mensal '.uniqid(), 'slug' => 'cmr-'.uniqid(),
        'valor' => '180.00', 'ciclo' => 'monthly', 'fiscal_type' => $fiscal, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function cmrAssinatura(int $biz, int $contato, ?int $plano, array $metadata = [], string $status = 'active'): int
{
    return (int) DB::table('rb_subscriptions')->insertGetId([
        'business_id' => $biz, 'plan_id' => $plano, 'contact_id' => $contato, 'status' => $status,
        'start_date' => '2031-01-05', 'next_due_date' => '2031-05-05', 'billing_anchor_date' => '2031-05-05',
        'metadata' => json_encode($metadata), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function cmrFatura(int $biz, int $sub, int $contato, string $status, string $vencimento): int
{
    return (int) DB::table('rb_invoices')->insertGetId([
        'business_id' => $biz, 'subscription_id' => $sub, 'contact_id' => $contato,
        'numero_documento' => 'CMR-'.uniqid(), 'valor' => '180.00', 'status' => $status, 'vencimento' => $vencimento,
        'pago_em' => $status === 'paid' ? now() : null, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function cmrNfse(int $biz, int $fatura, string $status, ?string $numero = null): int
{
    return (int) DB::table('nfse_emissoes')->insertGetId([
        'business_id' => $biz, 'numero' => $numero, 'competencia' => '2031-04-01',
        'tomador_nome' => 'Tomador sintético', 'descricao' => 'Mensalidade', 'valor_servicos' => '180.00',
        'status' => $status, 'idempotency_key' => 'cmr-'.uniqid('', true), 'recurring_invoice_id' => $fatura,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** @return array<string, mixed> */
function cmrPorId(array $assinaturas, int $id): array
{
    $achada = collect($assinaturas)->firstWhere('id', $id);
    expect($achada)->not->toBeNull("a assinatura {$id} deveria estar na lista");

    return $achada;
}

test('UC-CIDX-51 · lista as assinaturas do contato com faturas e a NFS-e de cada uma', function () {
    $contato = cmrContato($this->b98->id, $this->u98->id);
    $plano = cmrPlano($this->b98->id, 'nfse');
    $comPlano = cmrAssinatura($this->b98->id, $contato, $plano);
    $negociada = cmrAssinatura($this->b98->id, $contato, null, ['valor' => '230.50', 'ciclo' => 'mensal', 'nota' => ['tipo' => 'none']]);

    $hoje = Carbon::today();
    $paga = cmrFatura($this->b98->id, $comPlano, $contato, 'paid', $hoje->copy()->subDays(60)->toDateString());
    $pagaSemNota = cmrFatura($this->b98->id, $comPlano, $contato, 'paid', $hoje->copy()->subDays(30)->toDateString());
    $vencida = cmrFatura($this->b98->id, $comPlano, $contato, 'open', $hoje->copy()->subDays(5)->toDateString());
    $cancelada = cmrFatura($this->b98->id, $comPlano, $contato, 'canceled', $hoje->copy()->subDays(90)->toDateString());
    $aberta = cmrFatura($this->b98->id, $comPlano, $contato, 'open', $hoje->copy()->addDays(20)->toDateString());
    $comErro = cmrFatura($this->b98->id, $negociada, $contato, 'paid', $hoje->copy()->subDays(10)->toDateString());
    cmrNfse($this->b98->id, $paga, 'emitida', '9001');
    cmrNfse($this->b98->id, $comErro, 'erro');

    $resp = ($this->como)($this->u98)->getJson("/cliente/{$contato}/mensalidades-json")->assertOk();

    expect($resp->json('disponivel'))->toBeTrue()
        ->and($resp->json('assinaturas'))->toHaveCount(2);

    $a = cmrPorId($resp->json('assinaturas'), $comPlano);
    expect($a['valor'])->toEqual(180.0)
        ->and($a['valor_origem'])->toBe('plano')
        ->and($a['ciclo'])->toBe('mensal')
        ->and($a['proxima_cobranca'])->toBe('2031-05-05')
        ->and($a['situacao'])->toBe('ativa')
        ->and($a['tipo_nota'])->toBe('nfse');

    $faturas = collect($a['faturas'])->keyBy('id');
    expect($faturas)->toHaveCount(5)
        ->and($faturas[$paga]['situacao'])->toBe('paga')
        ->and($faturas[$paga]['nfse']['situacao'])->toBe('emitida')
        ->and($faturas[$paga]['nfse']['numero'])->toBe('9001')
        ->and($faturas[$paga]['nfse']['url'])->toEndWith('/nfse/'.$faturas[$paga]['nfse']['id'])
        ->and($faturas[$pagaSemNota]['nfse']['situacao'])->toBe('pendente')
        ->and($faturas[$vencida]['situacao'])->toBe('vencida')
        ->and($faturas[$vencida]['nfse'])->toBeNull()
        ->and($faturas[$cancelada]['situacao'])->toBe('cancelada')
        ->and($faturas[$aberta]['situacao'])->toBe('em aberto');
    // Mais recente primeiro.
    expect(array_column($a['faturas'], 'id')[0])->toBe($aberta);

    $b = cmrPorId($resp->json('assinaturas'), $negociada);
    expect($b['valor'])->toEqual(230.5)
        ->and($b['valor_origem'])->toBe('negociado')
        ->and($b['plano'])->toBeNull()
        ->and($b['tipo_nota'])->toBe('none')
        ->and($b['faturas'][0]['nfse']['situacao'])->toBe('erro');
});

test('UC-CIDX-51 · Tier 0: a 99 não vê o contato da 98, e linha da 99 apontando para ele não entra', function () {
    $contato = cmrContato($this->b98->id, $this->u98->id);
    $sub98 = cmrAssinatura($this->b98->id, $contato, cmrPlano($this->b98->id));
    $fatura98 = cmrFatura($this->b98->id, $sub98, $contato, 'paid', Carbon::today()->subDays(3)->toDateString());

    // Linhas forjadas na 99 que apontam para o contato e a fatura da 98.
    $sub99 = cmrAssinatura($this->b99->id, $contato, cmrPlano($this->b99->id));
    cmrFatura($this->b99->id, $sub98, $contato, 'open', Carbon::today()->toDateString());
    cmrNfse($this->b99->id, $fatura98, 'emitida', '7777');

    $lista = ($this->como)($this->u98)->getJson("/cliente/{$contato}/mensalidades-json")->assertOk()->json('assinaturas');
    // Controle positivo: a da 98 está lá, com a própria fatura.
    $a = cmrPorId($lista, $sub98);
    expect(array_column($lista, 'id'))->not->toContain($sub99)
        ->and($a['faturas'])->toHaveCount(1)
        ->and($a['faturas'][0]['id'])->toBe($fatura98)
        // A NFS-e da 99 não vira a nota da fatura da 98: sem nota da própria empresa, pendente.
        ->and($a['faturas'][0]['nfse']['situacao'])->toBe('pendente')
        ->and($a['faturas'][0]['nfse']['numero'])->toBeNull();

    ($this->como)($this->u99)->getJson("/cliente/{$contato}/mensalidades-json")->assertNotFound();
});

test('UC-CIDX-51 · sem o pacote da Recorrência ou sem a permissão, o bloco não vem', function () {
    $contato = cmrContato($this->b98->id, $this->u98->id);
    cmrAssinatura($this->b98->id, $contato, cmrPlano($this->b98->id));

    // Controle positivo com o mesmo contato.
    $com = ($this->como)($this->u98)->getJson("/cliente/{$contato}/mensalidades-json")->assertOk();
    expect($com->json('disponivel'))->toBeTrue()->and($com->json('assinaturas'))->toHaveCount(1);

    $this->pacote = false;
    $semPacote = ($this->como)($this->u98)->getJson("/cliente/{$contato}/mensalidades-json")->assertOk();
    expect($semPacote->json('disponivel'))->toBeFalse()->and($semPacote->json('assinaturas'))->toBe([]);

    $this->pacote = true;
    $semPermissao = $this->usuarioComPermissoes(['customer.view'], $this->b98);
    $resp = ($this->como)($semPermissao)->getJson("/cliente/{$contato}/mensalidades-json")->assertOk();
    expect($resp->json('disponivel'))->toBeFalse()->and($resp->json('assinaturas'))->toBe([]);
});

test('UC-CIDX-51 · a recorrência antiga do UltimatePOS segue em subscriptions-json, separada', function () {
    $contato = cmrContato($this->b98->id, $this->u98->id);
    $rb = cmrAssinatura($this->b98->id, $contato, cmrPlano($this->b98->id));
    $local = (int) DB::table('business_locations')->where('business_id', $this->b98->id)->value('id');
    if ($local === 0) {
        $this->markTestSkipped('Sem business_location no seed do tenant 98.');
    }
    $antiga = \App\Transaction::withoutEvents(fn () => \App\Transaction::create([
        'business_id' => $this->b98->id, 'location_id' => $local, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'contact_id' => $contato, 'transaction_date' => now()->toDateTimeString(),
        'final_total' => 50, 'created_by' => $this->u98->id, 'invoice_no' => 'CMR-'.uniqid(),
        'is_recurring' => 1, 'recur_interval' => 1, 'recur_interval_type' => 'months', 'subscription_no' => 'CMR-SUB-1',
    ]));

    $legado = ($this->como)($this->u98)->getJson("/cliente/{$contato}/subscriptions-json")->assertOk()->json();
    expect(array_column($legado, 'id'))->toBe([(int) $antiga->id])
        ->and($legado[0]['subscription_no'])->toBe('CMR-SUB-1');

    $novas = ($this->como)($this->u98)->getJson("/cliente/{$contato}/mensalidades-json")->assertOk()->json('assinaturas');
    expect(array_column($novas, 'id'))->toBe([$rb]);
});
