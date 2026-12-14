<?php

declare(strict_types=1);
// @covers-us US-LC-007
// Cobre UC-LCP-13 (resources/js/Pages/LinhaCuidado/Plano.casos.md).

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
use Modules\LinhaCuidado\Entities\MensagemDoMural;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as A;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Mural de discussão de caso (US-LC-007 · ADR 0461 D2/D4). Isolamento 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('lc_mural') || ! Schema::hasTable('fisio_patients')) {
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

function lcMuralComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

it('UC-LCP-13 · o profissional da equipe escreve no mural ligado ao plano; a tela avisa sobre sigilo; carteira lê mas não escreve; a 99 recebe 404; mensagem não se altera', function () {
    lcMuralComo($this, $this->medico);
    $this->from($this->url)->post("{$this->url}/mural", ['texto' => ''])->assertSessionHasErrors('texto');
    $this->from($this->url)->post("{$this->url}/mural", ['texto' => 'Vamos rever a carga do exercício na reunião de quinta.'])->assertSessionHasNoErrors();
    $m = MensagemDoMural::query()->where('plano_id', $this->plano->id)->sole();
    expect((int) $m->business_id)->toBe($this->b98)->and((int) $m->membro->user_id)->toBe((int) $this->medico->id);
    expect(fn () => $m->update(['texto' => 'outro']))->toThrow(LogicException::class);
    expect(Acesso::query()->where('plano_id', $this->plano->id)->where('acao', 'mural_mensagem')->firstOrFail()->detalhes)
        ->not->toHaveKey('texto');

    // Quem tem carteira mas não está na equipe lê o mural e não escreve.
    lcMuralComo($this, $this->fora);
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('mural.mensagens', 1)
        ->where('mural.mensagens.0.papel', 'Médico(a)')
        ->where('mural.pode_escrever', false));
    $this->post("{$this->url}/mural", ['texto' => 'X'])->assertForbidden();

    lcMuralComo($this, $this->u99);
    $this->post("{$this->url}/mural", ['texto' => 'X'])->assertNotFound();
    // SUPERADMIN: a sessão agora é da 99; conta na 98 sem o escopo para provar que nada foi gravado.
    expect(MensagemDoMural::withoutGlobalScopes()->where('business_id', $this->b98)->where('plano_id', $this->plano->id)->count())->toBe(1);
});
