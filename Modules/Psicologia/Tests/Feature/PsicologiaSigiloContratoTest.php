<?php

declare(strict_types=1);
// @covers-us US-PSI-001
// @covers-us US-PSI-002
// Cobre UC-PSIP-01..04 (resources/js/Pages/Psicologia/Paciente.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\Psicologia\Entities\Acesso;
use Modules\Psicologia\Entities\Evolucao;
use Modules\Psicologia\Entities\Registro;
use Modules\Psicologia\Services\CofreDaEmpresa;
use Modules\Psicologia\Services\PsicologiaAcesso as A;
use Modules\Psicologia\Tests\Support\PsicologiaFixtures as P;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Sigilo em dois níveis (US-PSI-001/002 · Res. CFP 001/2009 · ADR 0461 D4): o registro privado
 * só abre para o autor e para quem ele autorizar — NENHUM papel pula a regra, nem o administrador
 * da empresa nem o superadmin. A equipe recebe só a evolução que o psicólogo publicou.
 * Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions.
 */
const PSI_SEGREDO = 'Relato sigiloso da sessão: conteúdo que só a psicóloga autora pode ler.';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('psi_registros') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Psicologia, LinhaCuidado e Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, [A::PACOTE, LC::PACOTE], true) && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->autora = $this->usuarioComPermissoes([A::PERMISSAO, LC::PERMISSAO], $this->seededTenant());
    $this->colega = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->outraPsi = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->fisio = $this->usuarioComPermissoes([A::PERMISSAO, LC::PERMISSAO], $this->seededTenant());
    $this->gestor = $this->usuarioComPermissoes([A::PERMISSAO, LC::PERMISSAO, LC::PERMISSAO_EDITAR, LC::PERMISSAO_CARTEIRA], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([A::PERMISSAO, LC::PERMISSAO, LC::PERMISSAO_CARTEIRA], $this->seededSupportClientTenant());

    // Dono da empresa: papel Admin#98 — o Gate::before libera toda permissão.
    $this->admin = \App\User::factory()->create(['business_id' => $this->b98]);
    $this->admin->assignRole(Role::query()->firstOrCreate(['name' => 'Admin#'.$this->b98, 'guard_name' => 'web'], ['business_id' => $this->b98]));
    // Superadmin da plataforma.
    $this->superadmin = $this->usuarioComPermissoes([], $this->seededTenant());
    config(['constants.administrator_usernames' => $this->superadmin->username]);

    $this->perfilAutora = P::perfil($this->autora, '12/11111');
    $this->perfilColega = P::perfil($this->colega, '12/22222');
    P::perfil($this->outraPsi, '12/33333');
    P::perfil($this->u99, '12/99999');

    $pac = F::paciente($this->b98, (int) $this->gestor->id);
    $this->plano = P::plano($this->b98, (int) $pac->id);
    P::membro($this->plano, $this->autora, 'psicologo', 'CRP');
    P::membro($this->plano, $this->fisio, 'fisioterapeuta', 'CREFITO');

    P::como($this, $this->autora);
    $this->post("/psicologia/planos/{$this->plano->id}/registros", [
        'tipo' => 'evolucao', 'atendido_em' => now()->toDateString(), 'conteudo' => PSI_SEGREDO,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->registro = Registro::query()->where('autor_id', $this->perfilAutora->id)->firstOrFail();
});

function psiUrl($plano, string $resto = ''): string
{
    return "/psicologia/planos/{$plano->id}{$resto}";
}

it('UC-PSIP-01 · só a autora lê o registro privado; administrador, superadmin, carteira, outra psicóloga, equipe e 99 não leem', function () {
    $this->get(psiUrl($this->plano))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Psicologia/Paciente')
        ->has('registros', 1)
        ->where('registros.0.conteudo', PSI_SEGREDO)
        ->where('permissoes.escrever', true));
    expect(Acesso::query()->where('acao', 'prontuario_visto')->where('user_id', $this->autora->id)->exists())->toBeTrue();

    $intrusos = [
        'dono da empresa (Admin)' => $this->admin,
        'superadmin' => $this->superadmin,
        'gestor com a carteira do LinhaCuidado' => $this->gestor,
        'outra psicóloga sem autorização' => $this->outraPsi,
        'fisioterapeuta da equipe' => $this->fisio,
        'psicóloga da empresa 99' => $this->u99,
    ];
    foreach ($intrusos as $quem => $u) {
        P::como($this, $u);
        $r = $this->get(psiUrl($this->plano));
        expect($r->status())->toBe(404, "{$quem} abriu o prontuário");
        expect($this->get(psiUrl($this->plano, '/exportar'))->status())->toBe(404, "{$quem} exportou");
        $painel = $this->get('/psicologia');
        expect($painel->getContent())->not->toContain(PSI_SEGREDO);
        // SUPERADMIN: a tentativa da 99 fica no log da 99; o teste confere as duas empresas.
        expect(Acesso::query()->withoutGlobalScopes()->where('acao', 'acesso_negado')->where('user_id', $u->id)->exists())->toBeTrue("sem log da tentativa de {$quem}");
    }

    // O plano do LinhaCuidado, aberto pela carteira, não traz nada do registro privado.
    P::como($this, $this->gestor);
    expect($this->get("/linha-cuidado/planos/{$this->plano->id}")->assertOk()->getContent())->not->toContain(PSI_SEGREDO);

    // Nem virando psicólogo: o administrador cria perfil CRP e entra na equipe — vê só o que ELE escreveu.
    P::como($this, $this->admin);
    $this->post('/psicologia/perfil', ['crp' => '12/77777', 'uf' => 'SC'])->assertSessionHasNoErrors();
    P::membro($this->plano, $this->admin, 'psicologo', 'CRP');
    $this->get(psiUrl($this->plano))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('registros', 0));
    expect($this->get(psiUrl($this->plano, '/exportar'))->assertOk()->getContent())->not->toContain(PSI_SEGREDO);
});

it('UC-PSIP-02 · o registro é gravado cifrado com a chave da empresa; o banco não tem o texto e a chave da 99 não abre', function () {
    $cru = (string) DB::table('psi_registros')->where('id', $this->registro->id)->value('conteudo');
    expect($cru)->not->toContain('sigiloso')->and($cru)->not->toBe(PSI_SEGREDO);
    expect(app(CofreDaEmpresa::class)->decifrar($this->b98, $cru))->toBe(PSI_SEGREDO);
    expect(fn () => app(CofreDaEmpresa::class)->decifrar($this->b99, $cru))->toThrow(\Illuminate\Contracts\Encryption\DecryptException::class);
    expect($this->registro->getRawOriginal('conteudo'))->not->toContain('sigiloso');
    expect($this->registro->toArray())->not->toHaveKey('conteudo');
});

it('UC-PSIP-03 · a autora autoriza uma colega, que passa a ler; ao revogar deixa de ler; só a autora revoga', function () {
    P::como($this, $this->colega);
    $this->get(psiUrl($this->plano))->assertNotFound();

    P::como($this, $this->autora);
    $this->post(psiUrl($this->plano, '/autorizacoes'), ['psicologo_id' => $this->perfilAutora->id])->assertSessionHasErrors('psicologo_id');
    $this->post(psiUrl($this->plano, '/autorizacoes'), ['psicologo_id' => $this->perfilColega->id])->assertSessionHasNoErrors();

    P::como($this, $this->colega);
    $this->get(psiUrl($this->plano))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('registros', 1)
        ->where('registros.0.conteudo', PSI_SEGREDO)
        ->where('registros.0.meu', false)
        ->where('permissoes.escrever', false));
    // Autorizada lê, mas não escreve nem publica no caso (não está na equipe) e não exporta registro alheio.
    $this->post(psiUrl($this->plano, '/registros'), ['tipo' => 'evolucao', 'atendido_em' => now()->toDateString(), 'conteudo' => 'x x x'])->assertForbidden();
    $this->post(psiUrl($this->plano, '/evolucoes'), ['texto' => 'Texto para a equipe', 'publicar' => true])->assertForbidden();
    expect($this->get(psiUrl($this->plano, '/exportar'))->assertOk()->getContent())->not->toContain(PSI_SEGREDO);

    $aut = \Modules\Psicologia\Entities\Autorizacao::query()->where('psicologo_id', $this->perfilColega->id)->firstOrFail();
    $this->post("/psicologia/autorizacoes/{$aut->id}/revogar")->assertNotFound();
    P::como($this, $this->admin);
    $this->post("/psicologia/autorizacoes/{$aut->id}/revogar")->assertNotFound();

    P::como($this, $this->autora);
    $this->post("/psicologia/autorizacoes/{$aut->id}/revogar")->assertRedirect();
    P::como($this, $this->colega);
    $this->get(psiUrl($this->plano))->assertNotFound();
    expect(Acesso::query()->whereIn('acao', ['autorizacao_concedida', 'autorizacao_revogada'])->count())->toBe(2);
});

it('UC-PSIP-04 · a evolução para a equipe sai só com confirmação e só com o texto digitado; o LinhaCuidado lê só ela', function () {
    $this->post(psiUrl($this->plano, '/evolucoes'), ['texto' => 'Engajada no plano; manter atividade gradual.'])->assertSessionHasErrors('publicar');
    expect(Evolucao::query()->count())->toBe(0);

    $this->post(psiUrl($this->plano, '/evolucoes'), ['texto' => 'Engajada no plano; manter atividade gradual.', 'publicar' => '1'])->assertSessionHasNoErrors();
    $publicadas = Evolucao::publicadasDoPlano((int) $this->plano->id);
    expect($publicadas)->toHaveCount(1)
        ->and($publicadas->first()['texto'])->toBe('Engajada no plano; manter atividade gradual.')
        ->and($publicadas->first()['inscricao'])->toBe('CRP 12/11111 · SC')
        ->and(json_encode($publicadas->all()))->not->toContain('sigiloso');
    // Nada liga a evolução ao registro privado.
    expect(Schema::getColumnListing('psi_evolucoes'))->not->toContain('registro_id');
    expect(Acesso::query()->where('acao', 'evolucao_publicada')->count())->toBe(1);

    // Quem não está na equipe como psicólogo não publica.
    P::como($this, $this->outraPsi);
    $this->post(psiUrl($this->plano, '/evolucoes'), ['texto' => 'Tentativa de fora da equipe', 'publicar' => '1'])->assertNotFound();
    // Outra empresa não lê a evolução da 98.
    P::como($this, $this->u99);
    expect(Evolucao::publicadasDoPlano((int) $this->plano->id))->toHaveCount(0);
});