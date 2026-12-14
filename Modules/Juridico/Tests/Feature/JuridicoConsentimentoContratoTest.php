<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-001
// @covers-us US-JURIDICO-002
// @covers-us US-JURIDICO-008
// Cobre UC-JUR-00..03 (resources/js/Pages/Juridico/Index.casos.md) e UC-JURA-01..05 (Autorizacoes.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Http\Controllers\DataController;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Consentimento do associado (US-JURIDICO-002 · LGPD art. 7º I, 8º §5º, 18 IX e 37) e a caixa de casos do
 * advogado (US-JURIDICO-001). Regras da OAB no desenho: o sistema não sugere nem ordena advogados por mérito
 * (lista alfabética só com nome e OAB) e quem escolhe é o associado. Revogar corta o acesso na próxima
 * requisição. Isolamento 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('jr_autorizacoes') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE, LC::PACOTE]);

    $this->advA = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->advB = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->equipe = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededTenant());
    $this->equipe99 = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededSupportClientTenant());

    $this->pac = F::paciente($this->b98, (int) $this->equipe->id);
    $this->pac99 = F::paciente($this->b99, (int) $this->equipe99->id);
    $this->plano = J::plano($this->b98, (int) $this->pac->id);
    $this->plano99 = J::plano($this->b99, (int) $this->pac99->id);
    J::membro($this->plano, $this->equipe);
    J::membro($this->plano99, $this->equipe99);

    $this->perfilA = J::advogado($this->advA, '20001');
    $this->perfilB = J::advogado($this->advB, '10001');
});

function jrConAutorizar($t, array $extra = [])
{
    return $t->from('/juridico/autorizacoes')->post('/juridico/autorizacoes', array_merge([
        'plano_id' => $t->plano->id, 'advogado_id' => $t->perfilA->id, 'escopo' => ['dossie', 'cnis'],
        'meio' => 'termo_assinado', 'tipo' => 'aposentadoria_pcd', 'confirmo' => '1',
    ], $extra));
}

/** @return list<int> casos da caixa /juridico. */
function jrConCaixa($t): array
{
    $ids = null;
    $t->get('/juridico')->assertOk()->assertInertia(function (AssertableInertia $p) use (&$ids) {
        $p->component('Juridico/Index');
        $ids = array_map(fn ($c) => (int) $c['id'], $p->toArray()['props']['casos']);
    });

    return $ids;
}

function jrConMenu(): ?array
{
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();

    return collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Jurídico');
}

it('UC-JUR-00 · menu Jurídico no grupo REDE: advogado cai na caixa, equipe nas autorizações; sem permissão ou pacote, 403', function () {
    J::como($this, $this->advA);
    expect(parse_url((string) jrConMenu()['href'], PHP_URL_PATH))->toBe('/juridico');
    // [W] 2026-12-03: as abas seguem o portão de cada rota — o advogado não vê Autorizações (403).
    expect(collect(jrConMenu()['ghosts'] ?? [])->pluck('href')->all())->toBe(['/juridico']);
    $this->get('/juridico')->assertOk();
    $this->get('/juridico/autorizacoes')->assertForbidden();

    J::como($this, $this->equipe);
    expect(parse_url((string) jrConMenu()['href'], PHP_URL_PATH))->toBe('/juridico/autorizacoes');
    // US-JURIDICO-008: a equipe também tem a aba do relatório (mesmo portão das autorizações).
    expect(collect(jrConMenu()['ghosts'] ?? [])->pluck('href')->all())->toBe(['/juridico/autorizacoes', '/juridico/relatorio']);
    $this->get('/juridico/autorizacoes')->assertOk();
    $this->get('/juridico')->assertForbidden();

    $sem = $this->usuarioComPermissoes([], $this->seededTenant());
    J::como($this, $sem);
    expect(jrConMenu())->toBeNull();
    $this->get('/juridico')->assertForbidden();

    J::como($this, $this->advA);
    J::pacotes([$this->b98, $this->b99], [LC::PACOTE]);
    $this->get('/juridico')->assertForbidden();
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE]);
    $this->get('/juridico')->assertForbidden();
});

it('UC-JUR-01 · sem perfil OAB a caixa pede o número e a UF; o perfil é só cadastro', function () {
    $novo = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    J::como($this, $novo);
    $this->get('/juridico')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('perfil', null)->where('casos', []));

    $this->from('/juridico')->post('/juridico/perfil', ['oab_numero' => '', 'oab_uf' => 'SC'])->assertSessionHasErrors('oab_numero');
    $this->from('/juridico')->post('/juridico/perfil', ['oab_numero' => '30001', 'oab_uf' => 'sc'])->assertRedirect()->assertSessionHasNoErrors();
    $perfil = Advogado::query()->where('user_id', $novo->id)->firstOrFail();
    expect($perfil->oab())->toBe('OAB/SC 30001')
        ->and(array_keys($perfil->getAttributes()))->not->toContain('nota')->not->toContain('preco');
});

it('UC-JURA-01 · a equipe vê os planos do seu alcance e os advogados em ordem alfabética, só nome e OAB', function () {
    J::como($this, $this->equipe);
    $this->get('/juridico/autorizacoes')->assertOk()->assertInertia(function (AssertableInertia $p) {
        $p->component('Juridico/Autorizacoes');
        $props = $p->toArray()['props'];
        expect(array_column($props['planos'], 'plano_id'))->toBe([(int) $this->plano->id]);
        $nomes = array_column($props['advogados'], 'nome');
        $ordenados = $nomes;
        natcasesort($ordenados);
        expect($nomes)->toBe(array_values($ordenados));
        foreach ($props['advogados'] as $a) {
            expect(array_keys($a))->toBe(['id', 'nome', 'oab']);
        }
    });
});

it('UC-JURA-02 · registrar exige a confirmação de que a escolha é do associado; nasce o caso e o registro de acesso', function () {
    J::como($this, $this->equipe);
    jrConAutorizar($this, ['confirmo' => ''])->assertSessionHasErrors('confirmo');
    jrConAutorizar($this, ['escopo' => ['prontuario_medico']])->assertSessionHasErrors('escopo.0');
    expect(Autorizacao::query()->count())->toBe(0);

    jrConAutorizar($this)->assertRedirect()->assertSessionHasNoErrors();
    $a = Autorizacao::query()->where('plano_id', $this->plano->id)->firstOrFail();
    expect($a->escopo)->toBe(['dossie', 'cnis'])
        ->and($a->paciente_id)->toBe((int) $this->pac->id)
        ->and($a->registrada_por)->toBe((int) $this->equipe->id)
        ->and($a->finalidade)->toBe((string) config('juridico.finalidade'))
        ->and(Caso::query()->where('autorizacao_id', $a->id)->value('tipo'))->toBe('aposentadoria_pcd')
        ->and(Acesso::query()->where('autorizacao_id', $a->id)->where('acao', 'autorizacao_concedida')->count())->toBe(1);

    // O mesmo advogado de novo, sem revogar → recusado.
    jrConAutorizar($this)->assertSessionHasErrors('advogado_id');
    // Plano de outra empresa → 404, nada gravado.
    jrConAutorizar($this, ['plano_id' => $this->plano99->id])->assertNotFound();
    expect(Autorizacao::withoutGlobalScopes()->where('plano_id', $this->plano99->id)->count())->toBe(0); // SUPERADMIN: prova de que nada gravou.
});

it('UC-JUR-02 · só o advogado escolhido vê o caso; o outro advogado e a equipe não abrem; a 99 nunca', function () {
    J::como($this, $this->equipe);
    jrConAutorizar($this)->assertSessionHasNoErrors();
    $caso = Caso::query()->firstOrFail();

    J::como($this, $this->advA);
    expect(jrConCaixa($this))->toBe([(int) $caso->id]);
    $this->get("/juridico/casos/{$caso->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Juridico/CasoDoAssociado')
        ->where('caso.id', (int) $caso->id)
        ->where('caso.escopo', ['dossie', 'cnis']));

    J::como($this, $this->advB);
    expect(jrConCaixa($this))->toBe([]);
    $this->get("/juridico/casos/{$caso->id}")->assertNotFound();

    J::como($this, $this->equipe);
    $this->get("/juridico/casos/{$caso->id}")->assertForbidden();

    $adv99 = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededSupportClientTenant());
    J::advogado($adv99, '99001');
    J::como($this, $adv99);
    expect(jrConCaixa($this))->toBe([]);
    $this->get("/juridico/casos/{$caso->id}")->assertNotFound();
});

it('UC-JUR-03 · abrir o caso grava quem viu o caso e quais partes do dossiê, sem conteúdo', function () {
    J::como($this, $this->equipe);
    jrConAutorizar($this)->assertSessionHasNoErrors();
    $caso = Caso::query()->firstOrFail();

    J::como($this, $this->advA);
    $this->get("/juridico/casos/{$caso->id}")->assertOk();
    $log = Acesso::query()->where('caso_id', $caso->id)->whereIn('acao', ['caso_visto', 'dossie_visto'])->orderBy('id')->get();
    expect($log->pluck('acao')->all())->toBe(['caso_visto', 'dossie_visto'])
        ->and($log->pluck('user_id')->unique()->values()->all())->toBe([(int) $this->advA->id])
        ->and($log[1]->detalhes)->toBe(['partes' => ['dossie', 'cnis']]);
});

it('UC-JURA-03 · revogar corta o acesso do advogado na próxima requisição e fica registrado; revogar de novo é recusado', function () {
    J::como($this, $this->equipe);
    jrConAutorizar($this)->assertSessionHasNoErrors();
    $a = Autorizacao::query()->firstOrFail();
    $caso = Caso::query()->firstOrFail();

    J::como($this, $this->advA);
    $this->get("/juridico/casos/{$caso->id}")->assertOk();

    J::como($this, $this->equipe);
    $this->from('/juridico/autorizacoes')->post("/juridico/autorizacoes/{$a->id}/revogar", ['motivo' => 'Pedido do associado'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($a->fresh()->revogada_em)->not->toBeNull()
        ->and($a->fresh()->motivo_revogacao)->toBe('Pedido do associado')
        ->and(Acesso::query()->where('autorizacao_id', $a->id)->where('acao', 'autorizacao_revogada')->count())->toBe(1);

    J::como($this, $this->advA);
    expect(jrConCaixa($this))->toBe([]);
    $this->get("/juridico/casos/{$caso->id}")->assertNotFound();
    $this->post("/juridico/casos/{$caso->id}/prazos", ['tipo' => 'administrativo', 'descricao' => 'x', 'inicio' => '2026-12-02', 'dias' => 30])->assertNotFound();

    J::como($this, $this->equipe);
    $this->from('/juridico/autorizacoes')->post("/juridico/autorizacoes/{$a->id}/revogar")->assertSessionHasErrors('autorizacao');

    // Depois de revogar, o associado pode escolher de novo — nova autorização, novo caso.
    jrConAutorizar($this, ['advogado_id' => $this->perfilB->id])->assertSessionHasNoErrors();
    expect(Autorizacao::query()->count())->toBe(2)->and(Caso::query()->count())->toBe(2);
});

it('UC-JURA-04 · a equipe da 99 não revoga autorização da 98 (404) e quem não é da equipe do plano não registra', function () {
    J::como($this, $this->equipe);
    jrConAutorizar($this)->assertSessionHasNoErrors();
    $a = Autorizacao::query()->firstOrFail();

    J::como($this, $this->equipe99);
    $this->post("/juridico/autorizacoes/{$a->id}/revogar")->assertNotFound();
    expect($a->fresh()->revogada_em)->toBeNull();

    $fora = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededTenant());
    J::como($this, $fora);
    $this->get('/juridico/autorizacoes')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('planos', []));
    jrConAutorizar($this, ['advogado_id' => $this->perfilB->id])->assertNotFound();
});
