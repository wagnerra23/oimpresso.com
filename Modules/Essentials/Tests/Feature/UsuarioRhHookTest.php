<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Essentials\Http\Controllers\DataController;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Lote 3 da auditoria Essentials (2026-12-22), D5 + D17 — o hook `afterModelSaved` que grava o RH
 * do cadastro de usuário.
 *
 *  - D5: `if ($data['event'] = 'user_saved')` era atribuição (sempre verdadeira) e o hook rodava
 *    em toda empresa, sem checar o pacote `essentials_module`.
 *  - D17: o salário ia cru de `request()->input()` para a coluna decimal. O drawer aceita
 *    "1.500,00", e o MySQL não-estrito (`strict => false`) guardava 1.5.
 *
 * Tenant 98 (fictício, ADR 0358). NUNCA biz=4. `DatabaseTransactions`: tudo volta no fim.
 * Números neutros, sem moeda.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL (ADR 0358).');
    }
    if (! Schema::hasColumn('users', 'essentials_salary')) {
        $this->markTestSkipped('Coluna users.essentials_salary ausente — rode migrate Modules/Essentials.');
    }

    $this->tenant = $this->seededTenant();
    $this->usuario = User::factory()->create(['business_id' => $this->tenant->id]);
});

/** Roda o hook como o ManageUserController roda: corpo no request, o user salvo no evento. */
function rhHook(User $user, array $corpo, string $evento = 'user_saved'): ?float
{
    request()->merge($corpo);
    (new DataController())->afterModelSaved(['event' => $evento, 'model_instance' => $user]);

    $gravado = DB::table('users')->where('id', $user->id)->value('essentials_salary');

    return $gravado === null ? null : (float) $gravado;
}

it('D17: o salário do drawer vira o número certo, em qualquer das formas que o formulário manda', function (string $entrada, ?float $esperado) {
    expect(rhHook($this->usuario, ['essentials_salary' => $entrada]))->toBe($esperado);
})->with([
    'pt-BR com milhar e centavos' => ['1.500,00', 1500.0],
    'pt-BR sem milhar' => ['1500,50', 1500.5],
    'ponto decimal (input number da Blade)' => ['1500.00', 1500.0],
    'inteiro' => ['1500', 1500.0],
    'valor atual que o update preserva (4 casas)' => ['1500.0000', 1500.0],
    'vazio' => ['', null],
]);

it('D17: o valor atual carregado pelo drawer volta igual — o ponto com 3 casas não vira milhar', function () {
    DB::table('users')->where('id', $this->usuario->id)->update(['essentials_salary' => 1234.567]);
    $user = User::findOrFail($this->usuario->id);

    // O drawer carrega `(string) (float)` do banco: "1234.567". Sem a guarda, o num_uf gravaria 1234567.
    expect(rhHook($user, ['essentials_salary' => (string) (float) $user->essentials_salary]))->toBe(1234.567);
});

it('D5: outro evento não grava o RH', function () {
    DB::table('users')->where('id', $this->usuario->id)->update(['essentials_salary' => 900]);
    $user = User::findOrFail($this->usuario->id);

    expect(rhHook($user, ['essentials_salary' => '1.500,00'], 'user_deleted'))->toBe(900.0);
});

it('D5: empresa sem o pacote essentials_module não grava o RH', function () {
    DB::table('users')->where('id', $this->usuario->id)->update(['essentials_salary' => 900]);
    $user = User::findOrFail($this->usuario->id);

    // Cenário do caso: Superadmin instalado e nenhuma assinatura aprovada da empresa.
    if (! DB::table('system')->where('key', 'superadmin_version')->exists()) {
        DB::table('system')->insert(['key' => 'superadmin_version', 'value' => '1.0']);
    }
    if (Schema::hasTable('subscriptions')) {
        DB::table('subscriptions')->where('business_id', $this->tenant->id)->update(['status' => 'declined']);
    }
    expect((new \App\Utils\ModuleUtil())->hasThePermissionInSubscription($this->tenant->id, 'essentials_module'))->toBeFalse();

    expect(rhHook($user, ['essentials_salary' => '1.500,00']))->toBe(900.0);
});
