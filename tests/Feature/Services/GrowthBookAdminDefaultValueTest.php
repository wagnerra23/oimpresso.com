<?php

declare(strict_types=1);

/**
 * `flag:default` / GrowthBookAdminService::setDefaultValue — muda o PADRÃO da feature
 * ([W] 2026-12-17: empresas novas também abrem o React). DB-less: Http::fake; a auditoria
 * falha silenciosa sem a tabela (contrato do audit()), então roda na lane sqlite.
 */

use App\Services\GrowthBookAdminService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    putenv('GROWTHBOOK_ADMIN_API_TOKEN=secret_admin_test_xxx');
    putenv('GROWTHBOOK_ADMIN_API_HOST=https://growthbook.test.local/api/v1');
});

afterEach(function () {
    putenv('GROWTHBOOK_ADMIN_API_TOKEN=');
    putenv('GROWTHBOOK_ADMIN_API_HOST=');
});

function gbFeature(string $default, array $rules = []): array
{
    return ['feature' => [
        'id' => 'useV2Teste',
        'defaultValue' => $default,
        'environments' => ['production' => ['enabled' => true, 'rules' => $rules]],
    ]];
}

it('manda só o defaultValue: não mexe nas regras por empresa nem no environment', function () {
    $regra = ['id' => 'biz-4', 'type' => 'force', 'value' => 'false', 'condition' => '{"business_id":4}'];
    Http::fake([
        'growthbook.test.local/api/v1/features/useV2Teste' => Http::sequence()
            ->push(gbFeature('false', [$regra]), 200)
            ->push(gbFeature('true', [$regra]), 200),
    ]);

    (new GrowthBookAdminService())->setDefaultValue('useV2Teste', true);

    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->data() === ['defaultValue' => 'true']);
    Http::assertSentCount(2);
});

it('padrão já igual não faz POST', function () {
    Http::fake([
        'growthbook.test.local/api/v1/features/useV2Teste' => Http::response(gbFeature('true'), 200),
    ]);

    (new GrowthBookAdminService())->setDefaultValue('useV2Teste', true);

    Http::assertSentCount(1);
    Http::assertNotSent(fn ($r) => $r->method() === 'POST');
});

it('feature inexistente e HTTP de erro viram falha clara', function () {
    Http::fake([
        'growthbook.test.local/api/v1/features/useV2Nada' => Http::response(['message' => 'Could not find a feature with that key'], 400),
    ]);
    expect(fn () => (new GrowthBookAdminService())->setDefaultValue('useV2Nada', true))
        ->toThrow(RuntimeException::class, 'não existe');

    Http::fake([
        'growthbook.test.local/api/v1/features/useV2Teste' => Http::sequence()
            ->push(gbFeature('false'), 200)
            ->push(['message' => 'boom'], 500),
    ]);
    expect(fn () => (new GrowthBookAdminService())->setDefaultValue('useV2Teste', true))
        ->toThrow(RuntimeException::class, 'HTTP 500');
});

it('o comando exige --value e devolve falha sem ele', function () {
    $this->artisan('flag:default', ['key' => 'useV2Teste'])->assertFailed();
});

it('o comando liga o padrão', function () {
    Http::fake([
        'growthbook.test.local/api/v1/features/useV2Teste' => Http::sequence()
            ->push(gbFeature('false'), 200)
            ->push(gbFeature('true'), 200),
    ]);

    $this->artisan('flag:default', ['key' => 'useV2Teste', '--value' => 'true'])->assertSuccessful();
    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->data() === ['defaultValue' => 'true']);
});
