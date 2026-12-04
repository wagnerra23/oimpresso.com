<?php

declare(strict_types=1);
// @covers-us US-DIREITOS-003
// @covers-us US-LC-001
// Cobre UC-DOS-06..08 (resources/js/Pages/LinhaCuidado/Dossie.casos.md) · ADR 0485 D2.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Direitos\Entities\Pedido;
use Modules\Direitos\Services\DireitosAcesso as DR;
use Modules\Direitos\Services\SecaoDireitosDoDossie;
use Modules\Direitos\Tests\Support\DireitosFixtures as D;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Acesso;
use Modules\LinhaCuidado\Services\Dossie\SecoesDoDossie;
use Modules\LinhaCuidado\Services\DossieDoPaciente;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Um dossiê do paciente (ADR 0485 D2): o do LinhaCuidado, com a seção de Direitos pelo contrato
 * `SecaoDoDossie` e a camada da associação (sem o aceite `dossie_saude`, nada clínico sai do
 * servidor — ADR 0463 D6). Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('dr_pedidos') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Direitos, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    D::pacotes($this, [DR::PACOTE, LC::PACOTE]);

    $this->u = $this->usuarioComPermissoes([DR::PERMISSAO, LC::PERMISSAO, LC::PERMISSAO_CARTEIRA], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([DR::PERMISSAO, LC::PERMISSAO, LC::PERMISSAO_CARTEIRA], $this->seededSupportClientTenant());

    $this->pac = F::paciente($this->b98, (int) $this->u->id);
    $this->plano = D::plano($this->b98, (int) $this->pac->id);
    // SUPERADMIN: fixture grava o pedido na empresa do paciente; o alcance é provado nos asserts.
    $this->pedido = Pedido::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'paciente_id' => $this->pac->id,
        'tipo' => 'bpc', 'orgao' => 'INSS', 'created_by' => $this->u->id,
    ]);
});

it('UC-DOS-06 · a seção de Direitos entra no dossiê pelo contrato registrado, com os pedidos do paciente', function () {
    expect(app(SecoesDoDossie::class)->secao('direitos'))->toBeInstanceOf(SecaoDireitosDoDossie::class);

    D::como($this, $this->u);
    $props = null;
    $this->get("/linha-cuidado/pacientes/{$this->pac->id}")->assertOk()->assertInertia(function (AssertableInertia $p) use (&$props) {
        $p->component('LinhaCuidado/Dossie');
        $props = $p->toArray()['props'];
    });

    expect($props['direitos'])->toBeArray()
        ->and(array_column($props['direitos']['pedidos'], 'id'))->toBe([(int) $this->pedido->id])
        ->and($props['direitos']['pedidos'][0]['url'])->toBe("/meus-direitos/planos/{$this->plano->id}")
        ->and(array_keys($props['direitos']['pedidos'][0]))->toBe(['id', 'tipo', 'orgao', 'situacao', 'situacao_rotulo', 'pericia_em', 'plano_id', 'url']);
});

it('UC-DOS-07 · camada da associação: sem o aceite dossie_saude nada clínico sai; com o aceite, saúde e documentos abrem', function () {
    D::como($this, $this->u);
    $dossie = app(DossieDoPaciente::class);

    $sem = $dossie->camadaDaAssociacao((int) $this->pac->id, $this->u, $this->b98, false);
    expect($sem['saude'])->toBe(['liberado' => false, 'motivo' => DossieDoPaciente::SEM_AUTORIZACAO, 'plano' => null, 'agora' => [], 'href' => null])
        ->and($sem['documentos'])->toBe(['liberado' => false, 'motivo' => DossieDoPaciente::SEM_AUTORIZACAO, 'itens' => [], 'href' => null])
        // Pedido de direito não é dado clínico: a seção segue a regra do Direitos.
        ->and($sem['direitos']['liberado'])->toBeTrue()
        ->and(array_column($sem['direitos']['pedidos'], 'id'))->toBe([(int) $this->pedido->id])
        ->and(DossieDoPaciente::saudeDaAssociacao(false, '2026-12-03'))->toBeNull();
    // Sem aceite, nem o registro de acesso ao dossiê é gravado.
    expect(Acesso::query()->where('plano_id', $this->plano->id)->where('acao', 'dossie_visto')->count())->toBe(0);

    $com = $dossie->camadaDaAssociacao((int) $this->pac->id, $this->u, $this->b98, true);
    expect($com['saude']['liberado'])->toBeTrue()
        ->and($com['saude']['plano']['id'])->toBe((int) $this->plano->id)
        ->and($com['saude']['href'])->toBe("/linha-cuidado/pacientes/{$this->pac->id}")
        ->and($com['documentos']['liberado'])->toBeTrue()
        ->and(DossieDoPaciente::saudeDaAssociacao(true, '2026-12-03'))->toHaveKeys(['cid', 'dor', 'laudo']);
    expect(Acesso::query()->where('plano_id', $this->plano->id)->where('acao', 'dossie_visto')->count())->toBe(1);
});

it('UC-DOS-08 · a empresa 99 não vê o paciente nem os pedidos da 98, em nenhuma camada', function () {
    D::como($this, $this->u99);
    $secao = app(SecaoDireitosDoDossie::class);
    expect($secao->doPaciente((int) $this->pac->id, $this->u99, $this->b99))->toBe(['planos' => [], 'itens' => []]);

    $camada = app(DossieDoPaciente::class)->camadaDaAssociacao((int) $this->pac->id, $this->u99, $this->b99, true);
    expect($camada['saude']['liberado'])->toBeFalse()
        ->and($camada['saude']['plano'])->toBeNull()
        ->and($camada['documentos']['itens'])->toBe([])
        ->and($camada['direitos']['pedidos'])->toBe([]);

    $this->get("/linha-cuidado/pacientes/{$this->pac->id}")->assertNotFound();
});
