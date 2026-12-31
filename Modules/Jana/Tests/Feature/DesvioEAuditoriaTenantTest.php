<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Jana\Events\CopilotoDesvioDetectado;
use Modules\Jana\Listeners\NotificarDesvioListener;
use Modules\Jana\Notifications\MetaDesvioNotification;
use Modules\Jana\Services\JanaAuditService;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tier 0 (ADR 0093): assíncrono sempre leva a empresa. Auditoria Jana 2026-12-22, lote L3 · P4.1/P4.2.
 *
 * - O evento de desvio carrega `business_id`; o listener (fila, sem sessão) só notifica quando a
 *   meta é daquela empresa e o responsável também.
 * - `JanaAuditService::register` não cai mais para a sessão: a empresa é parâmetro obrigatório.
 *
 * TENANT: 98 (ADR 0358), adversário 99. NUNCA biz=4, NUNCA biz=1. Nenhuma sessão é montada de
 * propósito: o listener tem que acertar sem ela.
 */

function desvioTenants(): array
{
    if (DB::getDriverName() !== 'mysql') {
        test()->markTestSkipped('Precisa do schema MySQL (business/users/jana_metas).');
    }

    try {
        $b98 = test()->seededTenant();
        $b99 = test()->seededSupportClientTenant();
    } catch (\Throwable $e) {
        test()->markTestSkipped('Tenants 98/99 indisponíveis: '.$e->getMessage());
    }

    $u98 = User::factory()->create(['business_id' => $b98->id]);
    $u99 = User::factory()->create(['business_id' => $b99->id]);

    return [$b98, $b99, $u98, $u99];
}

function desvioMeta(?int $businessId, int $criadaPor): int
{
    return (int) DB::table('jana_metas')->insertGetId([
        'business_id' => $businessId,
        'slug' => 'teste-desvio-'.uniqid(),
        'nome' => 'Meta de teste de desvio',
        'unidade' => 'qtd',
        'tipo_agregacao' => 'soma',
        'ativo' => true,
        'criada_por_user_id' => $criadaPor,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function desvioEvento(?int $businessId, int $metaId): CopilotoDesvioDetectado
{
    return new CopilotoDesvioDetectado(
        business_id: $businessId,
        meta_id: $metaId,
        desvio_pct: -30.0,
        severidade: 'alta',
        data_ref: '2001-01-15',
    );
}

it('o listener notifica o responsável quando a meta é da empresa do evento', function () {
    [$b98, , $u98] = desvioTenants();
    Notification::fake();

    $meta = desvioMeta($b98->id, $u98->id);
    (new NotificarDesvioListener())->handle(desvioEvento($b98->id, $meta));

    Notification::assertSentTo($u98, MetaDesvioNotification::class, function ($n) use ($b98) {
        return $n->toDatabase($n)['business_id'] === $b98->id;
    });
});

it('o listener não notifica quando o evento diz outra empresa (meta do 98, evento do 99)', function () {
    [$b98, $b99, $u98] = desvioTenants();
    Notification::fake();

    $meta = desvioMeta($b98->id, $u98->id);
    (new NotificarDesvioListener())->handle(desvioEvento($b99->id, $meta));

    Notification::assertNothingSent();
});

it('o listener não notifica responsável de outra empresa (meta do 98 criada por usuário do 99)', function () {
    [$b98, , , $u99] = desvioTenants();
    Notification::fake();

    $meta = desvioMeta($b98->id, $u99->id);
    (new NotificarDesvioListener())->handle(desvioEvento($b98->id, $meta));

    Notification::assertNothingSent();
});

it('register() exige a empresa: sem o argumento não há chamada válida', function () {
    $param = collect((new ReflectionMethod(JanaAuditService::class, 'register'))->getParameters())
        ->firstWhere('name', 'businessId');

    expect($param)->not->toBeNull()
        ->and($param->isOptional())->toBeFalse();

    foreach (['lgpdEliminacao', 'llmCallCaro', 'superadminOverride'] as $helper) {
        $p = collect((new ReflectionMethod(JanaAuditService::class, $helper))->getParameters())->firstWhere('name', 'businessId');
        expect($p->isOptional())->toBeFalse("{$helper} ainda aceita omitir a empresa");
    }
});

it('register() não pega a empresa da sessão: grava a que foi passada', function () {
    [$b98, $b99] = desvioTenants();
    session(['user.business_id' => $b99->id]);

    app(JanaAuditService::class)->register('teste.l3.tenant', ['x' => 1], $b98->id);

    $props = DB::table('activity_log')->where('log_name', 'jana_audit')
        ->where('description', 'jana.teste.l3.tenant')->latest('id')->value('properties');

    expect(json_decode((string) $props, true)['business_id'] ?? null)->toBe($b98->id);
});

it('register() recusa empresa inválida em vez de gravar em silêncio', function () {
    expect(fn () => app(JanaAuditService::class)->register('teste.l3.invalido', [], 0))
        ->toThrow(InvalidArgumentException::class);
});
