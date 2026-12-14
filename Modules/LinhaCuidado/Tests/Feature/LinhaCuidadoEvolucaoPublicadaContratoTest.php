<?php

declare(strict_types=1);
// @covers-us US-LC-006
// Cobre UC-LCP-10..11 (resources/js/Pages/LinhaCuidado/Plano.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Acesso;
use Modules\LinhaCuidado\Entities\Consentimento;
use Modules\LinhaCuidado\Entities\Evolucao;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\Evolucao\PublicacaoNaLinha;
use Modules\LinhaCuidado\Services\Evolucao\PublicacaoRecusada;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as A;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Evolução publicada e consentimento LGPD (US-LC-006 · ADR 0461 D4/D5). Isolamento 98 × 99
 * (ADR 0358). ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('lc_evolucoes') || ! Schema::hasTable('fisio_patients')) {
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

function lcEvolComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

it('UC-LCP-10 · sem consentimento nada se publica; quem gere a equipe registra e revoga; revogar bloqueia novas publicações; tudo no log', function () {
    lcEvolComo($this, $this->medico);
    $this->from($this->url)->post("{$this->url}/evolucoes", ['titulo' => 'Consulta', 'resumo' => 'Resumo para a equipe'])->assertSessionHasErrors('resumo');
    $this->post("{$this->url}/consentimento", ['confirmo' => true])->assertForbidden();
    expect(Evolucao::query()->where('plano_id', $this->plano->id)->count())->toBe(0);

    lcEvolComo($this, $this->gestor);
    $this->from($this->url)->post("{$this->url}/consentimento", [])->assertSessionHasErrors('confirmo');
    $this->from($this->url)->post("{$this->url}/consentimento", ['confirmo' => true])->assertSessionHasNoErrors();
    $c = Consentimento::query()->where('plano_id', $this->plano->id)->sole();
    expect($c->canal)->toBe('presencial')->and($c->versao)->toBe(Consentimento::VERSAO)->and((int) $c->business_id)->toBe($this->b98);

    lcEvolComo($this, $this->medico);
    $this->from($this->url)->post("{$this->url}/evolucoes", ['titulo' => 'Consulta', 'resumo' => 'Resumo para a equipe'])->assertSessionHasNoErrors();
    $e = Evolucao::query()->where('plano_id', $this->plano->id)->sole();
    expect($e->origem)->toBe('linhacuidado')->and($e->resumo)->toBe('Resumo para a equipe');

    lcEvolComo($this, $this->gestor);
    $this->post("{$this->url}/consentimento/revogacao")->assertRedirect();
    expect($c->fresh()->revogado_em)->not->toBeNull();
    expect(fn () => $c->fresh()->delete())->toThrow(LogicException::class);
    lcEvolComo($this, $this->medico);
    $this->from($this->url)->post("{$this->url}/evolucoes", ['titulo' => 'Outra', 'resumo' => 'Depois da revogação'])->assertSessionHasErrors('resumo');
    expect(Evolucao::query()->where('plano_id', $this->plano->id)->count())->toBe(1);

    $acoes = Acesso::query()->where('plano_id', $this->plano->id)->pluck('acao')->all();
    expect($acoes)->toContain('consentimento_registrado')->toContain('evolucao_publicada')->toContain('consentimento_revogado');
});

it('UC-LCP-11 · a porta dos módulos só aceita profissional da equipe; fora da equipe (mesmo com carteira) não publica; a 99 não vê nem publica', function () {
    // SUPERADMIN: fixture grava o consentimento na empresa 98.
    Consentimento::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'versao' => Consentimento::VERSAO, 'canal' => 'presencial', 'concedido_em' => now(),
    ]);
    $porta = app(PublicacaoNaLinha::class);

    lcEvolComo($this, $this->medico);
    $e = $porta->publicar($this->plano, $this->medico, 'medicina', 'Consulta médica', 'Resumo liberado pelo médico', ['EVA' => 6]);
    expect($e->escores)->toBe(['EVA' => 6])->and($e->origem)->toBe('medicina');
    expect(fn () => $porta->publicar($this->plano, $this->medico, 'modulo_inventado', 'X', 'Y'))->toThrow(PublicacaoRecusada::class);

    lcEvolComo($this, $this->fora);
    expect(fn () => $porta->publicar($this->plano, $this->fora, 'medicina', 'X', 'Y'))->toThrow(PublicacaoRecusada::class);

    // A equipe vê a linha do tempo com autor e papel.
    lcEvolComo($this, $this->medico);
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('compartilhar.evolucoes', 1)
        ->where('compartilhar.evolucoes.0.titulo', 'Consulta médica')
        ->where('compartilhar.evolucoes.0.papel', 'Médico(a)')
        ->where('compartilhar.pode_publicar', true));

    lcEvolComo($this, $this->u99);
    $this->get($this->url)->assertNotFound();
    $this->post("{$this->url}/evolucoes", ['titulo' => 'X', 'resumo' => 'Y'])->assertNotFound();
    $this->post("{$this->url}/consentimento/revogacao")->assertNotFound();
    // SUPERADMIN: a sessão agora é da 99; conta na 98 sem o escopo para provar que nada foi gravado.
    expect(Evolucao::withoutGlobalScopes()->where('business_id', $this->b98)->where('plano_id', $this->plano->id)->count())->toBe(1);
});
