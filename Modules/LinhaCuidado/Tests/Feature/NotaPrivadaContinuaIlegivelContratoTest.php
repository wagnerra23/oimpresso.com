<?php

declare(strict_types=1);
// @covers-us US-LC-016
// @covers-us US-LC-018
// Cobre C3-06 (aba Comercialização do plano VivaFibro · ADR 0472). Os sigilos são os da
// US-PSI-001/002 (Res. CFP 001/2009) e da US-MED-005; aqui se prova que o lote C3 (seletor de
// empresa, convite de profissional e assinatura) não abriu porta nova para eles.

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\VinculoProfissional;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\LinhaCuidado\Services\Profissional\VinculosDoProfissional;
use Modules\LinhaCuidado\Tests\Support\ProfissionaisFixtures as P;
use Modules\Medicina\Entities\Medico;
use Modules\Medicina\Entities\Registro as RegistroMedico;
use Modules\Medicina\Services\MedicinaAcesso as M;
use Modules\Psicologia\Services\PsicologiaAcesso as PSI;
use Modules\Psicologia\Tests\Support\PsicologiaFixtures as PF;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, DatabaseTransactions::class);

// ASCII de propósito: o HTML do Inertia escapa acento, e um segredo com acento nunca casaria (teste mudo).
const C3_SEGREDO_PSI = 'Relato sigiloso ficticio C3 PSI 7f3a so a autora le';
const C3_SEGREDO_PSIQ = 'Nota de psiquiatria ficticia C3 PSIQ 9b2c so medico le';

beforeEach(function () {
    if (! P::tabelasProntas() || ! Schema::hasTable('psi_registros') || ! Schema::hasTable('med_registros')) {
        $this->markTestSkipped('Exige MySQL com as migrations do LinhaCuidado, Psicologia, Medicina e Fisio (ADR 0358).');
    }
    // Com a conferência exigida: os autores têm o registro conferido; Admin e superadmin, nenhum.
    config(['linhacuidado.conselho.exigir_conferencia' => true, 'linhacuidado.assinatura.driver' => 'teste']);
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    P::pacotes([PSI::PACOTE, M::PACOTE, LC::PACOTE], [$this->b98, $this->b99]);

    $this->psi = $this->usuarioComPermissoes([PSI::PERMISSAO, LC::PERMISSAO], $this->seededTenant());
    $this->medico = $this->usuarioComPermissoes([M::PERMISSAO, LC::PERMISSAO], $this->seededTenant());
    PF::perfil($this->psi, '12/11111');
    // SUPERADMIN: fixture grava na empresa 98.
    Medico::withoutGlobalScopes()->create(['business_id' => $this->b98, 'user_id' => $this->medico->id, 'crm_numero' => '54321', 'crm_uf' => 'SC', 'especialidade' => 'psiquiatria']);
    P::registro($this->psi, 'CRP');
    P::registro($this->medico, 'CRM', 'ativo', 0, '54321', 'SC');

    $this->plano = P::plano($this->b98, (int) F::paciente($this->b98, (int) $this->medico->id)->id);
    P::membro($this->plano, $this->psi, 'psicologo', 'CRP');
    P::membro($this->plano, $this->medico, 'medico', 'CRM');

    P::como($this, $this->psi);
    $this->post("/psicologia/planos/{$this->plano->id}/registros", ['tipo' => 'evolucao', 'atendido_em' => now()->toDateString(), 'conteudo' => C3_SEGREDO_PSI])
        ->assertRedirect()->assertSessionHasNoErrors();
    P::como($this, $this->medico);
    $this->post("/medicina/planos/{$this->plano->id}/registros", ['subjetivo' => C3_SEGREDO_PSIQ, 'avaliacao' => 'Avaliação fictícia', 'conduta' => 'Conduta fictícia', 'psiquiatria' => true])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->psiq = RegistroMedico::query()->where('plano_id', $this->plano->id)->where('psiquiatria', true)->firstOrFail();

    // Dono da empresa (Admin#98, o Gate::before libera toda permissão) e superadmin da plataforma.
    $this->admin = User::factory()->create(['business_id' => $this->b98]);
    $this->admin->assignRole(Role::query()->firstOrCreate(['name' => 'Admin#'.$this->b98, 'guard_name' => 'web'], ['business_id' => $this->b98]));
    $this->superadmin = $this->usuarioComPermissoes([], $this->seededTenant());
    config(['constants.administrator_usernames' => $this->superadmin->username]);
});

/** Tudo o que um intruso consegue tirar das rotas do caso — nenhuma pode conter os segredos. */
function c3TudoQueLe($t, $plano, $psiq): string
{
    $saida = '';
    foreach ([
        "/psicologia/planos/{$plano->id}",
        "/medicina/planos/{$plano->id}",
        "/linha-cuidado/planos/{$plano->id}",
        "/assinaturas/medicina-registro/{$psiq->id}/documento",
        "/assinaturas/medicina-registro/{$psiq->id}",
    ] as $url) {
        $r = $t->get($url);
        expect($r->status())->not->toBe(500, $url);
        $saida .= (string) $r->getContent();
    }

    return $saida;
}

it('C3-06 · nota privada de psicologia e de psiquiatria continua ilegível para o Admin e para o superadmin', function () {
    // Controle positivo: as autoras leem.
    P::como($this, $this->psi);
    expect((string) $this->get("/psicologia/planos/{$this->plano->id}")->assertOk()->getContent())->toContain(C3_SEGREDO_PSI);
    P::como($this, $this->medico);
    expect((string) $this->get("/assinaturas/medicina-registro/{$this->psiq->id}/documento")->assertOk()->getContent())->toContain(C3_SEGREDO_PSIQ);

    foreach (['Admin' => $this->admin, 'superadmin' => $this->superadmin] as $quem => $intruso) {
        P::como($this, $intruso);
        $lido = c3TudoQueLe($this, $this->plano, $this->psiq);
        expect($lido)->not->toContain(C3_SEGREDO_PSI, "{$quem} leu a nota de psicologia")
            ->and($lido)->not->toContain(C3_SEGREDO_PSIQ, "{$quem} leu a nota de psiquiatria");
    }
});

it('C3-06 · o convite de profissional nunca entrega a conta da autora: nem o Admin nem outra associação leem por ele', function () {
    // O Admin da 98 não consegue "vincular" a conta da psicóloga ao login dele: convite de login da
    // própria empresa é recusado, e o convite cria sempre um usuário novo.
    P::como($this, $this->admin);
    $this->from('/linha-cuidado/profissionais')->post('/linha-cuidado/profissionais/vinculos', ['login' => $this->psi->username])->assertSessionHasErrors('login');

    $gestor99 = $this->usuarioComPermissoes([LC::PERMISSAO, LC::PERMISSAO_PROFISSIONAIS], $this->seededSupportClientTenant());
    $v = app(VinculosDoProfissional::class)->convidar($this->b98, $gestor99->username, $this->admin);
    expect((int) $v->user_id)->not->toBe((int) $this->psi->id)->and((int) $v->user_id)->not->toBe((int) $this->medico->id);

    // O login de fora entra na 98 pelo seletor (com o usuário novo) e não lê nada sigiloso.
    P::como($this, $gestor99);
    $this->post("/profissional/empresas/{$this->b98}/entrar")->assertRedirect('/home');
    expect((int) auth()->id())->toBe((int) $v->user_id);
    $lido = c3TudoQueLe($this, $this->plano, $this->psiq);
    expect($lido)->not->toContain(C3_SEGREDO_PSI)->and($lido)->not->toContain(C3_SEGREDO_PSIQ);

    // E a psicóloga, convidada para a 99, não leva a nota da 98 para lá.
    // SUPERADMIN: leitura de conferência do teste.
    expect(VinculoProfissional::withoutGlobalScopes()->where('origem_user_id', $this->psi->id)->exists())->toBeFalse();
    $v99 = app(VinculosDoProfissional::class)->convidar($this->b99, $this->psi->username, $gestor99);
    P::como($this, $this->psi);
    $this->post("/profissional/empresas/{$this->b99}/entrar")->assertRedirect('/home');
    expect((int) auth()->id())->toBe((int) $v99->user_id);
    $r = $this->get("/psicologia/planos/{$this->plano->id}");
    expect(in_array($r->status(), [403, 404], true))->toBeTrue()
        ->and((string) $r->getContent())->not->toContain(C3_SEGREDO_PSI);
});