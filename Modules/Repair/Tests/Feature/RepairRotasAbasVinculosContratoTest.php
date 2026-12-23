<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Repair\Http\Controllers\DataController;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Spatie\Permission\Models\Permission;
use Tests\Support\WithSeededTenant;

/**
 * Lote 1.3 da auditoria do Repair (2026-12-22) — rotas sem método, abas por permissão,
 * permissão das Configurações e vínculo da venda com OS de outra empresa.
 *
 * Tenant 98 (fictício, ADR 0358); o vizinho é o 99. biz=4 proibido. Transação revertida.
 */
uses(Tests\TestCase::class, WithSeededTenant::class, DatabaseTransactions::class);

beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null) {
        $this->markTestSkipped($motivo);
    }
});

function rrvUsuario(int $businessId, array $permissoes): \App\User
{
    $user = Fx::usuario($businessId, superadmin: false);
    foreach (array_merge(['access_all_locations'], $permissoes) as $nome) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']));
    }
    Fx::sessao($businessId, (int) $user->id);

    return $user;
}

it('rotas que o controller não implementa não existem mais (antes davam 500)', function () {
    $biz = (int) $this->seededTenant()->id;
    $user = Fx::usuario($biz); // superadmin: passa por qualquer gate, então só a rota decide
    Fx::sessao($biz, (int) $user->id);

    $this->actingAs($user)->post('/repair/repair', [])->assertStatus(405);
    $this->actingAs($user)->put('/repair/repair/1', [])->assertStatus(405);
    $this->actingAs($user)->delete('/repair/repair/1')->assertStatus(405);
    $this->actingAs($user)->delete('/repair/status/1')->assertStatus(405);
    $this->actingAs($user)->get('/repair/dashboard/create')->assertNotFound();
    $this->actingAs($user)->get('/repair/dashboard/1')->assertNotFound();
    $this->actingAs($user)->get('/repair/dashboard/1/edit')->assertNotFound();
});

it('as abas do topo só mostram o que o usuário pode abrir', function () {
    $biz = (int) $this->seededTenant()->id;
    $dc = app(DataController::class);
    $todas = $dc->abasDoRepair($biz);
    // Controle: a lista crua continua com as abas da tela (senão o filtro acima mede nada).
    expect(array_column($todas, 'key'))->toContain('status', 'config', 'folhas');

    $user = rrvUsuario($biz, ['repair.view']);
    $this->actingAs($user);
    $chaves = array_column($dc->abasVisiveis($todas), 'key');

    expect($chaves)->toContain('painel', 'producao', 'reparos', 'modelos');
    expect($chaves)->not->toContain('status');
    expect($chaves)->not->toContain('config');
    expect($chaves)->not->toContain('folhas');

    $admin = Fx::usuario($biz);
    $this->actingAs($admin);
    expect(array_column($dc->abasVisiveis($todas), 'key'))->toBe(array_column($todas, 'key'));
});

it('configurações do Repair: repair.create não abre mais, business_settings.access abre', function () {
    $biz = (int) $this->seededTenant()->id;

    $vendedor = rrvUsuario($biz, ['repair.create']);
    $this->actingAs($vendedor)->get('/repair/repair-settings')->assertForbidden();

    $config = rrvUsuario($biz, ['business_settings.access']);
    expect($this->actingAs($config)->get('/repair/repair-settings')->status())->not->toBe(403);
});

it('venda não grava vínculo com folha de OS, status ou modelo de outra empresa', function () {
    $biz = (int) $this->seededTenant()->id;
    $vizinho = (int) $this->seededSupportClientTenant()->id;
    $dono = Fx::usuario($biz, superadmin: false);
    $donoVizinho = Fx::usuario($vizinho, superadmin: false);

    $statusMeu = Fx::status($biz, 'RRV-MEU');
    $osMinha = Fx::os($biz, Fx::cliente($biz, (int) $dono->id), $statusMeu, (int) $dono->id);
    $statusAlheio = Fx::status($vizinho, 'RRV-ALHEIO');
    $osAlheia = Fx::os($vizinho, Fx::cliente($vizinho, (int) $donoVizinho->id), $statusAlheio, (int) $donoVizinho->id);

    $venda = function () use ($biz) {
        // save() neutralizado: o teste mede o que o hook põe na venda, não a gravação.
        $t = new class extends \App\Transaction
        {
            public function save(array $options = [])
            {
                return true;
            }
        };
        $t->business_id = $biz;

        return $t;
    };

    Fx::sessao($biz, (int) $dono->id);
    $this->actingAs($dono);

    $alheia = app(DataController::class)->after_sale_saved(['transaction' => $venda(), 'input' => [
        'repair_job_sheet_id' => $osAlheia, 'repair_status_id' => $statusAlheio,
    ]]);
    expect($alheia->repair_job_sheet_id)->toBeNull();
    expect($alheia->repair_status_id)->toBeNull();

    $minha = app(DataController::class)->after_sale_saved(['transaction' => $venda(), 'input' => [
        'repair_job_sheet_id' => $osMinha, 'repair_status_id' => $statusMeu,
    ]]);
    expect((int) $minha->repair_job_sheet_id)->toBe($osMinha);
    expect((int) $minha->repair_status_id)->toBe($statusMeu);
});
