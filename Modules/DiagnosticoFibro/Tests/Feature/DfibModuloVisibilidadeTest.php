<?php

declare(strict_types=1);
// @covers-us US-DFIB-003

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\DiagnosticoFibro\Entities\ModoTroca;
use Modules\DiagnosticoFibro\Http\Controllers\DataController;
use Modules\DiagnosticoFibro\Services\DfibModos;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-DFIB-003 (ADR 0458 D1/D4): sem pacote, ou com pacote e modo desligado, a rota de uso não existe
 * (404); permissão sem concessão padrão; escopo 98×99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('dfib_modo_trocas')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/DiagnosticoFibro (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->comPacote = [];
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === DfibModos::PACOTE && in_array((int) $biz, $this->comPacote, true));
    app()->instance(ModuleUtil::class, $fake);
    $this->u98 = $this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededTenant());
    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);
});

it('US-DFIB-003 · sem o pacote a rota dfib.inicio responde 404, mesmo com permissão', function () {
    $this->get('/diagnostico-fibro')->assertNotFound();
});

it('US-DFIB-003 · com o pacote e modo desligado (padrão) a rota também responde 404', function () {
    $this->comPacote = [$this->b98];
    $this->get('/diagnostico-fibro')->assertNotFound();
});

it('US-DFIB-003 · pacote e permissão nascem sem concessão padrão', function () {
    $dc = new DataController;
    expect($dc->superadmin_package()[0])->toMatchArray(['name' => 'diagnosticofibro_module', 'default' => false])
        ->and($dc->user_permissions()[0])->toMatchArray(['value' => 'dfib.access', 'default' => false]);
});

it('US-DFIB-003 · DfibMultiTenant: troca de modo da 98 não aparece na sessão da 99', function () {
    // SUPERADMIN: fixture grava nas duas empresas; o escopo é provado nos asserts.
    $t98 = ModoTroca::withoutGlobalScopes()->create(['business_id' => $this->b98, 'modo' => 'desligado', 'versao_algoritmo' => '0.0.0']);
    // SUPERADMIN: idem.
    $t99 = ModoTroca::withoutGlobalScopes()->create(['business_id' => $this->b99, 'modo' => 'desligado', 'versao_algoritmo' => '0.0.0']);

    expect(ModoTroca::query()->pluck('id')->all())->toContain($t98->id)->not->toContain($t99->id);
    $this->actingAs($this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededSupportClientTenant()));
    session(['user.business_id' => $this->b99]);
    expect(ModoTroca::query()->pluck('id')->all())->toContain($t99->id)->not->toContain($t98->id);
});
