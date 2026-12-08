<?php

declare(strict_types=1);
// @covers-us US-LC-009
// Cobre UC-LCP-14 (resources/js/Pages/LinhaCuidado/Plano.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Acesso;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\LicaoConcluida;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as A;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Trilha educativa de dor (US-LC-009 · ADR 0461 D2). Isolamento 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('lc_trilha') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/LinhaCuidado e do Modules/Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === A::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->gestor = $this->usuarioComPermissoes([A::PERMISSAO, A::PERMISSAO_EDITAR, A::PERMISSAO_CARTEIRA], $this->seededTenant());
    $this->medico = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->fora = $this->usuarioComPermissoes([A::PERMISSAO, A::PERMISSAO_CARTEIRA], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([A::PERMISSAO, A::PERMISSAO_EDITAR, A::PERMISSAO_CARTEIRA], $this->seededSupportClientTenant());

    $pac = F::paciente($this->b98, (int) $this->gestor->id);
    // SUPERADMIN: fixture grava na empresa 98; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b98, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $this->plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pac->id,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
    ]);
    // SUPERADMIN: idem.
    Membro::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'tipo' => 'profissional', 'papel' => 'medico', 'user_id' => $this->medico->id,
        'conselho' => 'CRM', 'registro' => '12345', 'uf' => 'SC', 'coordenador' => false, 'entrou_em' => now()->toDateString(),
    ]);
    $this->url = "/linha-cuidado/planos/{$this->plano->id}";
});

function lcTrilhaComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

it('UC-LCP-14 · a trilha tem as lições do config; o profissional marca a vista com o paciente; a equipe vê o progresso; lição desconhecida, carteira e 99 recusados', function () {
    lcTrilhaComo($this, $this->medico);
    $this->from($this->url)->post("{$this->url}/trilha", ['licao' => 'o-que-e-dor'])->assertSessionHasNoErrors();
    $this->from($this->url)->post("{$this->url}/trilha", ['licao' => 'o-que-e-dor'])->assertSessionHasNoErrors();
    $this->from($this->url)->post("{$this->url}/trilha", ['licao' => 'cura-garantida'])->assertSessionHasErrors('licao');
    $l = LicaoConcluida::query()->where('plano_id', $this->plano->id)->sole();
    expect($l->origem)->toBe('equipe')->and((int) $l->business_id)->toBe($this->b98)
        ->and(Acesso::query()->where('plano_id', $this->plano->id)->where('acao', 'trilha_licao_concluida')->count())->toBe(1);

    lcTrilhaComo($this, $this->fora);
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('trilha.licoes', count((array) config('linhacuidado.trilha_dor')))
        ->where('trilha.licoes.0.codigo', 'o-que-e-dor')
        ->where('trilha.licoes.0.concluida_em', fn ($v) => $v !== null)
        ->where('trilha.licoes.1.concluida_em', null)
        ->where('trilha.pode_marcar', false));
    $this->post("{$this->url}/trilha", ['licao' => 'movimento'])->assertForbidden();

    lcTrilhaComo($this, $this->u99);
    $this->post("{$this->url}/trilha", ['licao' => 'movimento'])->assertNotFound();
    // SUPERADMIN: a sessão agora é da 99; conta na 98 sem o escopo para provar que nada foi gravado.
    expect(LicaoConcluida::withoutGlobalScopes()->where('business_id', $this->b98)->where('plano_id', $this->plano->id)->count())->toBe(1);
});

it('UC-LCP-14 · o texto da trilha é educativo: não promete melhora nem indica tratamento', function () {
    $textos = collect((array) config('linhacuidado.trilha_dor'))->map(fn ($l) => mb_strtolower($l['titulo'].' '.$l['texto']))->implode(' ');
    foreach (['cura', 'garant', 'tome ', 'remédio', 'medicamento', 'dose'] as $proibido) {
        expect($textos)->not->toContain($proibido);
    }
});
