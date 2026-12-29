<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Entities\Meta;

uses(DatabaseTransactions::class);

/**
 * Isolamento entre empresas das metas da Jana (ADR 0093 · ADR 0358).
 *
 * Roda no MySQL de verdade (lane jana-pest), contra o schema migrado: nenhuma DDL,
 * tudo dentro de uma transação revertida. Empresa 98 (fictícia, tenant canônico) contra
 * a 99 (adversária). Nunca biz=4 nem biz=1.
 *
 * Antes (até 2026-12-22): o arquivo montava `jana_metas` à mão e pulava fora do sqlite,
 * não estava em lane nenhuma e usava as empresas 4/7/8. Nunca rodava, e o caso do
 * superadmin tinha `->skip()` incondicional. Medido na nightly de 2026-10-06:
 * 5 tests, 5 skipped, 0 assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa do schema MySQL migrado (FK de jana_metas para business): roda na lane jana-pest.');
    }
    if (! Schema::hasTable('jana_metas')) {
        $this->markTestSkipped('Tabela jana_metas ausente: rode as migrations da Jana.');
    }

    $this->bizA = $this->seededTenant();
    $this->bizB = $this->seededSupportClientTenant();
    expect($this->bizA->id)->not->toBe($this->bizB->id);
});

function tenancyMeta(?int $businessId, string $prefixo): Meta
{
    return Meta::withoutGlobalScopes()->create([
        'business_id' => $businessId,
        'slug' => $prefixo.'-'.uniqid(),
        'nome' => 'Meta de teste '.$prefixo,
        'unidade' => 'BRL',
        'tipo_agregacao' => 'soma',
        'ativo' => true,
        'origem' => 'manual',
    ]);
}

function tenancyEntrar(User $user, Business $business): void
{
    test()->actingAs($user);
    session(['user.business_id' => $business->id]);
}

it('isolamento: a empresa 98 vê a própria meta e não vê a da 99', function () {
    $minha = tenancyMeta($this->bizA->id, 'iso-a');
    $alheia = tenancyMeta($this->bizB->id, 'iso-b');

    tenancyEntrar($this->usuarioComPermissoes([], $this->bizA), $this->bizA);
    $ids = Meta::query()->pluck('id');

    expect($ids)->toContain($minha->id)
        ->and($ids)->not->toContain($alheia->id)
        ->and(Meta::find($alheia->id))->toBeNull();
});

it('isolamento: a empresa 99 vê a própria meta e não vê a da 98', function () {
    $alheia = tenancyMeta($this->bizA->id, 'iso-a2');
    $minha = tenancyMeta($this->bizB->id, 'iso-b2');

    tenancyEntrar($this->usuarioComPermissoes([], $this->bizB), $this->bizB);
    $ids = Meta::query()->pluck('id');

    expect($ids)->toContain($minha->id)
        ->and($ids)->not->toContain($alheia->id);
});

it('isolamento: toda meta que o escopo devolve é da empresa da sessão', function () {
    tenancyMeta($this->bizA->id, 'iso-todas-a');
    tenancyMeta($this->bizB->id, 'iso-todas-b');

    tenancyEntrar($this->usuarioComPermissoes([], $this->bizA), $this->bizA);
    $empresas = Meta::query()->pluck('business_id')->map(fn ($v) => (int) $v)->unique()->values()->all();

    expect($empresas)->toBe([(int) $this->bizA->id]);
});

it('isolamento: usuário comum não vê meta da plataforma (business_id nulo)', function () {
    $plataforma = tenancyMeta(null, 'iso-plataforma');

    tenancyEntrar($this->usuarioComPermissoes([], $this->bizA), $this->bizA);

    expect(Meta::query()->pluck('id'))->not->toContain($plataforma->id);
});

it('isolamento: superadmin vê a meta da plataforma, e nem assim a de outra empresa', function () {
    $plataforma = tenancyMeta(null, 'iso-plat-sup');
    $alheia = tenancyMeta($this->bizB->id, 'iso-b-sup');

    tenancyEntrar($this->usuarioComPermissoes(['jana.superadmin'], $this->bizA), $this->bizA);
    $ids = Meta::query()->pluck('id');

    expect($ids)->toContain($plataforma->id)
        ->and($ids)->not->toContain($alheia->id);
});
