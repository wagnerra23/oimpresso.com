<?php

declare(strict_types=1);
// @covers-us US-LC-016
// Cobre C3-01 e C3-02 (aba Comercialização do plano VivaFibro · ADR 0472) e UC-LCPR-02/03
// (resources/js/Pages/LinhaCuidado/Profissionais.casos.md).

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\VinculoProfissional;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\LinhaCuidado\Services\Profissional\EmpresasDoProfissional;
use Modules\LinhaCuidado\Services\Profissional\VinculosDoProfissional;
use Modules\LinhaCuidado\Tests\Support\ProfissionaisFixtures as P;
use Modules\Nutricao\Services\NutricaoAcesso as N;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Um login, várias associações (US-LC-016 · ADR 0472). Cada associação é uma empresa (ADR 0464):
 * a 98 é a associação de origem do profissional e a 99 a que o convidou. A empresa ativa decide
 * tudo; vínculo removido corta o acesso já no request seguinte. ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (! P::tabelasProntas()) {
        $this->markTestSkipped('Exige MySQL com as migrations do LinhaCuidado, do Nutricao e do Fisio (ADR 0358).');
    }
    config(['linhacuidado.conselho.exigir_conferencia' => false]);
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    P::pacotes([N::PACOTE, LC::PACOTE], [$this->b98, $this->b99]);

    // A profissional entra com o login da associação 98.
    $this->prof = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededTenant());
    $this->gestor99 = $this->usuarioComPermissoes([LC::PERMISSAO, LC::PERMISSAO_PROFISSIONAIS], $this->seededSupportClientTenant());

    $this->plano98 = P::plano($this->b98, (int) F::paciente($this->b98, (int) $this->prof->id)->id);
    P::membro($this->plano98, $this->prof, 'nutricionista', 'CRN');

    // A associação 99 convida a profissional pela tela e dá ao usuário novo dela o papel e a equipe.
    P::como($this, $this->gestor99);
    $this->post('/linha-cuidado/profissionais/vinculos', ['login' => $this->prof->username])->assertRedirect()->assertSessionHasNoErrors();
    // SUPERADMIN: leitura de conferência do teste, na empresa 99.
    $this->vinculo = VinculoProfissional::withoutGlobalScopes()->where('origem_user_id', $this->prof->id)->firstOrFail();
    $this->prof99 = P::darPermissoes(User::query()->findOrFail($this->vinculo->user_id), [N::PERMISSAO]);
    $this->plano99 = P::plano($this->b99, (int) F::paciente($this->b99, (int) $this->gestor99->id)->id);
    P::membro($this->plano99, $this->prof99, 'nutricionista', 'CRN');
});

it('UC-LCPR-00 · o item Profissionais aparece no grupo SAÚDE com a permissão; sem ela, some e 403', function () {
    P::como($this, $this->gestor99);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new \Modules\LinhaCuidado\Http\Controllers\DataController())->modifyAdminMenu();
    $item = collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Profissionais');
    $this->assertNotNull($item, 'o item Profissionais deveria estar na sidebar');
    expect(parse_url((string) $item['href'], PHP_URL_PATH))->toBe('/linha-cuidado/profissionais');
    $this->get('/linha-cuidado/profissionais')->assertOk()->assertInertia(fn ($p) => $p->component('LinhaCuidado/Profissionais')->has('vinculos', 1));

    $sem = $this->usuarioComPermissoes([LC::PERMISSAO], $this->seededSupportClientTenant());
    P::como($this, $sem);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new \Modules\LinhaCuidado\Http\Controllers\DataController())->modifyAdminMenu();
    expect(array_column((new \App\Services\LegacyMenuAdapter())->build(), 'label'))->not->toContain('Profissionais');
    $this->get('/linha-cuidado/profissionais')->assertForbidden();
});

it('C3-01 · UC-LCPR-02 · profissional em duas associações troca de empresa e só vê os pacientes da empresa ativa', function () {
    // O convite cria um usuário NOVO na 99, nunca reaproveita conta de alguém.
    expect((int) $this->vinculo->business_id)->toBe($this->b99)
        ->and((int) $this->prof99->business_id)->toBe($this->b99)
        ->and((int) $this->prof99->id)->not->toBe((int) $this->prof->id)
        ->and($this->vinculo->aceito_em)->toBeNull();

    P::como($this, $this->prof);
    expect(P::planosDoNutricao($this))->toBe([(int) $this->plano98->id]);

    // O seletor lista as duas associações; a ativa é a 98.
    $empresas = collect($this->getJson('/profissional/empresas')->assertOk()->json('empresas'));
    expect($empresas->pluck('business_id')->sort()->values()->all())->toBe([$this->b98, $this->b99])
        ->and($empresas->firstWhere('ativa', true)['business_id'])->toBe($this->b98)
        ->and($empresas->firstWhere('business_id', $this->b99)['convite'])->toBeTrue();

    // Escolhe a 99: entra com o usuário que tem lá; a 1ª entrada aceita o convite.
    $this->post("/profissional/empresas/{$this->b99}/entrar")->assertRedirect('/home');
    expect((int) auth()->id())->toBe((int) $this->prof99->id)
        ->and((int) session(EmpresasDoProfissional::SESSAO_ORIGEM))->toBe((int) $this->prof->id)
        ->and($this->vinculo->fresh()->aceito_em)->not->toBeNull();
    expect(P::planosDoNutricao($this))->toBe([(int) $this->plano99->id]);
    expect((int) session('user.business_id'))->toBe($this->b99);
    // Paciente da 98 não abre de dentro da 99.
    $this->get("/nutricao/planos/{$this->plano98->id}")->assertNotFound();

    // Volta para a 98 pelo mesmo seletor: só os pacientes da 98 de novo.
    $this->post("/profissional/empresas/{$this->b98}/entrar")->assertRedirect('/home');
    expect((int) auth()->id())->toBe((int) $this->prof->id)
        ->and(session()->has(EmpresasDoProfissional::SESSAO_ORIGEM))->toBeFalse();
    expect(P::planosDoNutricao($this))->toBe([(int) $this->plano98->id]);
    $this->get("/nutricao/planos/{$this->plano99->id}")->assertNotFound();
});

it('C3-01 · UC-LCPR-01 · quem não tem vínculo não entra na associação; convite de login da própria empresa é recusado', function () {
    $outro = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededTenant());
    P::como($this, $outro);
    $this->post("/profissional/empresas/{$this->b99}/entrar")->assertNotFound();
    expect((int) auth()->id())->toBe((int) $outro->id);

    P::como($this, $this->gestor99);
    $this->from('/linha-cuidado/profissionais')->post('/linha-cuidado/profissionais/vinculos', ['login' => $this->gestor99->username])
        ->assertSessionHasErrors('login');
    $this->from('/linha-cuidado/profissionais')->post('/linha-cuidado/profissionais/vinculos', ['login' => $this->prof->username])
        ->assertSessionHasErrors('login'); // já vinculado

    // Sem a permissão de cuidar dos profissionais, a tela e o convite são 403.
    $semPerm = $this->usuarioComPermissoes([LC::PERMISSAO], $this->seededSupportClientTenant());
    P::como($this, $semPerm);
    $this->get('/linha-cuidado/profissionais')->assertForbidden();
    $this->post('/linha-cuidado/profissionais/vinculos', ['login' => $outro->username])->assertForbidden();
});

it('C3-02 · UC-LCPR-03 · vínculo removido tira o acesso àquela empresa na hora', function () {
    P::como($this, $this->prof);
    $this->post("/profissional/empresas/{$this->b99}/entrar")->assertRedirect('/home');
    expect(P::planosDoNutricao($this))->toBe([(int) $this->plano99->id]);

    // A associação 99 remove o vínculo enquanto a profissional está dentro dela.
    app(VinculosDoProfissional::class)->remover($this->vinculo, $this->gestor99);

    // O próximo request já não abre nada da 99: a sessão volta para o login de origem.
    $this->get("/nutricao/planos/{$this->plano99->id}")->assertRedirect('/home');
    expect((int) auth()->id())->toBe((int) $this->prof->id)
        ->and(session()->has(EmpresasDoProfissional::SESSAO_ORIGEM))->toBeFalse();
    expect(P::planosDoNutricao($this))->toBe([(int) $this->plano98->id]);
    $this->get("/nutricao/planos/{$this->plano99->id}")->assertNotFound();

    // A 99 some do seletor e não dá para entrar de novo.
    $empresas = collect($this->getJson('/profissional/empresas')->assertOk()->json('empresas'));
    expect($empresas->pluck('business_id')->all())->toBe([$this->b98]);
    $this->post("/profissional/empresas/{$this->b99}/entrar")->assertNotFound();
});

it('C3-02 · UC-LCPR-03 · em chamada JSON o vínculo removido responde 403, e usuário desligado também corta', function () {
    P::como($this, $this->prof);
    $this->post("/profissional/empresas/{$this->b99}/entrar")->assertRedirect('/home');

    // A associação desliga o usuário (sem remover o vínculo): também corta.
    User::query()->whereKey($this->prof99->id)->update(['allow_login' => 0]);
    $this->getJson('/profissional/empresas')->assertForbidden();
    expect((int) auth()->id())->toBe((int) $this->prof->id);
});