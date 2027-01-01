<?php

declare(strict_types=1);
// Cobre UC-CEDI-08 (Edit.casos.md): quem pode abrir a edição e gravar o cadastro.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * edit() e update() aceitavam `customer.view_own` / `supplier.view_own` como permissão de gravar e
 * buscavam o contato só pela empresa: trocando o número no endereço, quem só via os próprios
 * clientes abria (com documento sem máscara) e alterava o de outro vendedor.
 *
 * Empresa fictícia 98, adversária 99 (ADR 0358). Transação revertida por caso.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('user_contact_access')) {
        $this->markTestSkipped('Schema UltimatePOS + Spatie exigem MySQL (ADR 0358).');
    }
    $this->business = $this->seededTenant();
    $mod = Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $mod->shouldReceive('isSubscribed')->andReturn(true);
    $this->instance(\App\Utils\ModuleUtil::class, $mod);

    $this->novo = fn (int $dono, string $tipo = 'customer', ?int $empresa = null): int => (int) DB::table('contacts')->insertGetId([
        'business_id' => $empresa ?? $this->business->id, 'type' => $tipo, 'name' => 'Antes', 'mobile' => '00000000000',
        'is_customer' => $tipo === 'customer' ? 1 : 0, 'is_supplier' => $tipo === 'supplier' ? 1 : 0,
        'contact_status' => 'active', 'created_by' => $dono, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->entrar = function (array $permissoes) {
        $u = $this->usuarioComPermissoes($permissoes, $this->business);
        $this->actingAs($u);
        session(['user.business_id' => $this->business->id, 'business.id' => $this->business->id, 'user.id' => $u->id]);

        return $u;
    };
    /** [status do GET, status do PUT, nome gravado]. */
    $this->tentar = function (int $id): array {
        $cabecalho = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
        $abrir = $this->withHeaders($cabecalho)->get("/contacts/{$id}/edit")->status();
        $gravar = $this->withHeaders($cabecalho)->put("/contacts/{$id}", [
            'type' => DB::table('contacts')->where('id', $id)->value('type'), 'contact_type_radio' => 'person',
            'first_name' => 'Depois', 'mobile' => '00000000000', 'opening_balance' => '0', 'credit_limit' => '',
        ])->status();

        return [$abrir, $gravar, DB::table('contacts')->where('id', $id)->value('name')];
    };
});

test('UC-CEDI-08 · quem só vê os próprios não abre nem grava o cliente de outro; altera o seu e o compartilhado', function () {
    $outro = $this->usuarioComPermissoes(['customer.view'], $this->business);
    $eu = ($this->entrar)(['customer.view_own', 'customer.update']);
    $alheio = ($this->novo)((int) $outro->id);

    expect(($this->tentar)($alheio))->toBe([403, 403, 'Antes'])
        ->and(($this->tentar)(($this->novo)((int) $eu->id)))->toBe([200, 303, 'Depois']);

    DB::table('user_contact_access')->insert(['user_id' => $eu->id, 'contact_id' => $alheio]);
    expect(($this->tentar)($alheio))->toBe([200, 303, 'Depois']);
});

test('UC-CEDI-08 · "ver os próprios" não é permissão de alterar, nem no próprio cadastro', function () {
    $eu = ($this->entrar)(['customer.view_own', 'supplier.view_own']);

    expect(($this->tentar)(($this->novo)((int) $eu->id)))->toBe([403, 403, 'Antes'])
        ->and(($this->tentar)(($this->novo)((int) $eu->id, 'supplier')))->toBe([403, 403, 'Antes']);
});

test('UC-CEDI-08 · a permissão é do papel do contato: alterar fornecedor não altera cliente', function () {
    $outro = $this->usuarioComPermissoes([], $this->business);
    ($this->entrar)(['customer.view', 'supplier.view', 'supplier.update']);

    expect(($this->tentar)(($this->novo)((int) $outro->id)))->toBe([403, 403, 'Antes'])
        ->and(($this->tentar)(($this->novo)((int) $outro->id, 'supplier')))->toBe([200, 303, 'Depois']);
});

test('UC-CEDI-08 · administrador altera o de qualquer um; cadastro de outra empresa é 404', function () {
    $adversaria = $this->seededSupportClientTenant();
    $outro = $this->usuarioComPermissoes([], $this->business);
    $admin = ($this->entrar)([]);
    $papel = \Spatie\Permission\Models\Role::firstOrCreate(
        ['name' => 'Admin#'.$this->business->id, 'guard_name' => 'web'], ['business_id' => $this->business->id]);
    $admin->assignRole($papel);

    expect(($this->tentar)(($this->novo)((int) $outro->id)))->toBe([200, 303, 'Depois'])
        ->and(($this->tentar)(($this->novo)((int) $adversaria->owner_id, 'customer', (int) $adversaria->id)))->toBe([404, 404, 'Antes']);
});
