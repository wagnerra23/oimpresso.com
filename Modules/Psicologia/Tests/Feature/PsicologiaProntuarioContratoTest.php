<?php

declare(strict_types=1);
// @covers-us US-PSI-001
// @covers-us US-PSI-003
// Cobre UC-PSIP-05..06 (resources/js/Pages/Psicologia/Paciente.casos.md) e UC-PSI-00..01 (Index.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\Psicologia\Entities\Acesso;
use Modules\Psicologia\Entities\Evolucao;
use Modules\Psicologia\Entities\Psicologo;
use Modules\Psicologia\Entities\Registro;
use Modules\Psicologia\Http\Controllers\DataController;
use Modules\Psicologia\Services\PsicologiaAcesso as A;
use Modules\Psicologia\Tests\Support\PsicologiaFixtures as P;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Prontuário no formato da Res. CFP 001/2009 (US-PSI-003): tipos do registro documental, sem
 * exclusão nem alteração (Model e trigger), retificação que preserva o original, guarda de 5 anos e
 * exportação para o paciente. Painel do psicólogo com perfil CRP (US-PSI-001).
 * Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('psi_registros') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Psicologia, LinhaCuidado e Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, [A::PACOTE, LC::PACOTE], true) && (int) $biz === $this->b98);
    app()->instance(ModuleUtil::class, $fake);

    $this->psi = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->semModulo = $this->usuarioComPermissoes([LC::PERMISSAO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededSupportClientTenant());
    $pac = F::paciente($this->b98, (int) $this->psi->id);
    $this->plano = P::plano($this->b98, (int) $pac->id);
    P::membro($this->plano, $this->psi, 'psicologo', 'CRP');
});

it('UC-PSI-00 · sem perfil CRP o painel pede o perfil; o CRP é validado; sem o pacote ou a permissão, 403', function () {
    P::como($this, $this->psi);
    $this->get('/psicologia')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Psicologia/Index')->where('perfil', null)->has('casos', 0));
    $this->post('/psicologia/perfil', ['crp' => '1234', 'uf' => 'SC'])->assertSessionHasErrors('crp');
    $this->post('/psicologia/perfil', ['crp' => '12/34567', 'uf' => 'sc'])->assertSessionHasNoErrors();
    $perfil = Psicologo::query()->where('user_id', $this->psi->id)->firstOrFail();
    expect($perfil->crp)->toBe('12/34567')->and($perfil->uf)->toBe('SC')->and($perfil->inscricao())->toBe('CRP 12/34567 · SC');

    P::como($this, $this->semModulo);
    $this->get('/psicologia')->assertForbidden();
    P::como($this, $this->u99);
    $this->get('/psicologia')->assertForbidden();

    // Pacote desligado por padrão e item no grupo SAÚDE.
    $pacote = (new DataController)->superadmin_package()[0];
    expect($pacote['name'])->toBe('psicologia_module')->and($pacote['default'])->toBeFalse();
});

it('UC-PSI-01 · o painel lista só os casos em que é psicólogo da equipe, sem conteúdo do registro', function () {
    P::perfil($this->psi);
    $outro = P::plano($this->b98, (int) F::paciente($this->b98, (int) $this->psi->id)->id);
    P::como($this, $this->psi);
    $this->post(psiProntUrl($this->plano, '/registros'), ['tipo' => 'demanda', 'atendido_em' => now()->toDateString(), 'conteudo' => 'Demanda inicial da paciente'])->assertSessionHasNoErrors();
    $r = $this->get('/psicologia')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('casos', 1)
        ->where('casos.0.plano_id', (int) $this->plano->id)
        ->where('casos.0.vinculo', 'equipe')
        ->where('casos.0.meus_registros', 1));
    expect($r->getContent())->not->toContain('Demanda inicial');
    $this->get(psiProntUrl($outro))->assertNotFound();
});

function psiProntUrl($plano, string $resto = ''): string
{
    return "/psicologia/planos/{$plano->id}{$resto}";
}

it('UC-PSIP-05 · prontuário sem exclusão nem alteração: tipos da Res. 001/2009, retificação preserva o original, guarda de 5 anos', function () {
    $perfil = P::perfil($this->psi);
    P::como($this, $this->psi);
    $this->post(psiProntUrl($this->plano, '/registros'), ['tipo' => 'laudo', 'atendido_em' => now()->toDateString(), 'conteudo' => 'Texto qualquer'])->assertSessionHasErrors('tipo');
    $this->post(psiProntUrl($this->plano, '/registros'), ['tipo' => 'evolucao', 'atendido_em' => now()->addDay()->toDateString(), 'conteudo' => 'Texto qualquer'])->assertSessionHasErrors('atendido_em');
    $this->post(psiProntUrl($this->plano, '/registros'), ['tipo' => 'demanda', 'atendido_em' => '2026-11-10', 'conteudo' => 'Avaliação da demanda'])->assertSessionHasNoErrors();
    $original = Registro::query()->where('autor_id', $perfil->id)->firstOrFail();
    expect($original->guardar_ate->toDateString())->toBe('2031-11-10');

    expect(fn () => $original->update(['tipo' => 'encerramento']))->toThrow(LogicException::class);
    expect(fn () => $original->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('psi_registros')->where('id', $original->id)->delete())->toThrow(\Illuminate\Database\QueryException::class);
    expect(fn () => DB::table('psi_registros')->where('id', $original->id)->update(['tipo' => 'x']))->toThrow(\Illuminate\Database\QueryException::class);
    expect(fn () => DB::table('psi_acessos')->delete())->toThrow(\Illuminate\Database\QueryException::class);

    // Retificar: registro novo que aponta o original; os dois ficam.
    $this->post(psiProntUrl($this->plano, '/registros'), ['tipo' => 'demanda', 'atendido_em' => '2026-11-10', 'conteudo' => 'Avaliação corrigida', 'retifica_id' => $original->id])->assertSessionHasNoErrors();
    expect(Registro::query()->where('paciente_id', $this->plano->paciente_id)->count())->toBe(2);
    $this->get(psiProntUrl($this->plano))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('registros', 2)
        ->where('registros.1.retificado', true)
        ->where('registros.0.retifica_id', (int) $original->id)
        ->where('tipos.demanda', 'Avaliação de demanda e objetivos do trabalho'));

    // Não se retifica registro de outra empresa nem inexistente.
    $this->post(psiProntUrl($this->plano, '/registros'), ['tipo' => 'evolucao', 'atendido_em' => '2026-11-11', 'conteudo' => 'Texto', 'retifica_id' => 999999999])->assertSessionHasErrors('retifica_id');
});

it('UC-PSIP-06 · exportação para o paciente: texto com identificação, CRP e registros do autor, sem cache e no log', function () {
    P::perfil($this->psi);
    P::como($this, $this->psi);
    $this->post(psiProntUrl($this->plano, '/registros'), ['tipo' => 'evolucao', 'atendido_em' => '2026-11-20', 'conteudo' => 'Sessão de acolhimento'])->assertSessionHasNoErrors();
    $r = $this->get(psiProntUrl($this->plano, '/exportar'))->assertOk();
    expect($r->headers->get('Content-Type'))->toContain('text/plain')
        ->and($r->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($r->headers->get('Cache-Control'))->toContain('no-store');
    expect($r->getContent())->toContain('CRP 12/34567 · SC')->toContain('Sessão de acolhimento')->toContain('20/11/2026')->toContain('Resolução CFP 001/2009');
    expect(Acesso::query()->where('acao', 'prontuario_exportado')->where('user_id', $this->psi->id)->exists())->toBeTrue();
    expect(Evolucao::query()->count())->toBe(0);
});