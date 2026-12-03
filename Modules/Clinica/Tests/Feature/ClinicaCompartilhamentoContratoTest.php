<?php

declare(strict_types=1);
// @covers-us US-CLIN-002
// @covers-us US-CLIN-003
// @covers-us US-NP-011
// @covers-us US-ASSOC-029

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\PedidoDeCarteirinha;
use Modules\Clinica\Tests\Support\ClinicaFixtures as F;
use Modules\NucleoPaciente\Support\Compartilhamentos;
use Modules\NucleoPaciente\Support\LeituraCompartilhada;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * PR C4 · lista fechada C4-03, C4-04, C4-05, C4-06, C4-11 (ADR 0474 D3..D5). Contratos:
 * Modules/Clinica/Resources/js/Pages/Clinica/Paciente.casos.md (UC-CLINPAC-01..06) e
 * Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MeusProfissionais.casos.md.
 *
 * O paciente mora na 98 (associação fictícia); cada clínica nasce no teste pelo cadastro público.
 * A leitura é sempre a da produção: o painel da ficha (`LeituraCompartilhada`) e as rotas do portal.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + triggers. A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('np_compartilhamentos') || ! Schema::hasTable('clinica_atendimentos')) {
        $this->markTestSkipped('Exige MySQL com as migrations do C4 (ADR 0358).');
    }
    $this->withoutVite();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->b98 = (int) $this->seededTenant()->id;
    F::ambiente();
    F::conselhoFalso();
    $this->dono98 = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    $this->portal = F::associadoNoPortal($this->b98, $this->dono98);
    // Dado da associação que o paciente pode liberar: pedido da carteirinha na etapa 3.
    app(PedidoDeCarteirinha::class)->registrar($this->b98, (int) $this->portal['associada']->id, 3, 'Recado Fixture');
    $this->leitura = app(LeituraCompartilhada::class);
});

function c4cPainel($t, array $c): array
{
    F::como($t, $c['user'], $c['biz']);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->get("/clinica/pacientes/{$c['contato']}", ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $r->assertOk();

    return (array) $r->json('props');
}

function c4cPermissao($t, string $portal, int $comp, string $perm, bool $valor): void
{
    $t->patchJson("/associacoes/m/{$portal}/profissionais/{$comp}", ['permissoes' => [$perm => $valor]])->assertOk();
}

it('C4-03 · UC-CLINPAC-01 · sem autorização do paciente a clínica não vê nada dele; com autorização vê só o que ele liberou', function () {
    $c = F::clinicaIndicada($this, $this->portal['token'], ['ver_etapas' => true, 'ver_documentos' => false, 'ver_evolucao' => false]);

    $p = c4cPainel($this, $c);
    expect($p['compartilhado']['compartilhamento'])->not->toBeNull()
        ->and($p['compartilhado']['secoes']['etapas'])->toHaveCount(6)
        ->and($p['compartilhado']['secoes']['etapas'][2]['status'])->toBe('in-progress')
        ->and($p['compartilhado']['secoes']['documentos'])->toBeNull()
        ->and($p['compartilhado']['secoes']['evolucao'])->toBeNull()
        ->and(json_encode($p))->not->toContain('Recado Fixture');

    // Outro profissional da MESMA clínica, sem autorização do paciente: não vê nada dele.
    $colega = F::membro($c['biz'], 'profissional');
    expect($this->leitura->painel($c['biz'], (int) $colega->id, $c['contato'])['compartilhamento'])->toBeNull()
        ->and($this->leitura->ler($c['biz'], (int) $colega->id, $c['contato'], 'etapas'))->toBeNull();
    $pc = c4cPainel($this, ['user' => $colega, 'biz' => $c['biz'], 'contato' => $c['contato']]);
    expect($pc['compartilhado']['compartilhamento'])->toBeNull();

    // Cada leitura fica registrada nas duas pontas.
    expect(DB::table('np_auditoria')->where('business_id', $this->b98)->where('evento', 'leitura_compartilhada')->count())->toBeGreaterThan(0)
        ->and(DB::table('np_auditoria')->where('business_id', $c['biz'])->where('evento', 'leitura_compartilhada')->count())->toBeGreaterThan(0);
});

it('C4-04 · UC-CLINPAC-02 · UC-AMPROF-04 · revogar tira o acesso na hora; o que a clínica já escreveu continua no prontuário dela, sem novas leituras', function () {
    $c = F::clinicaIndicada($this, $this->portal['token']);
    F::como($this, $c['user'], $c['biz']);
    $this->postJson("/clinica/pacientes/{$c['contato']}/atendimentos", ['evolucao' => 'Evolução fixture antes da revogação.'])->assertCreated();
    expect($this->leitura->ler($c['biz'], (int) $c['user']->id, $c['contato'], 'etapas'))->not->toBeNull();

    F::sair($this);
    $this->deleteJson("/associacoes/m/{$this->portal['token']}/profissionais/{$c['compartilhamento']}")->assertOk();
    $leiturasAntes = DB::table('np_auditoria')->where('evento', 'leitura_compartilhada')->count();

    foreach (['etapas', 'documentos', 'evolucao'] as $s) {
        expect($this->leitura->ler($c['biz'], (int) $c['user']->id, $c['contato'], $s))->toBeNull();
    }
    $p = c4cPainel($this, $c);
    expect($p['compartilhado']['compartilhamento'])->toBeNull()
        ->and($p['atendimentos'])->toHaveCount(1)
        ->and($p['atendimentos'][0]['evolucao'])->toBe('Evolução fixture antes da revogação.')
        ->and(DB::table('np_auditoria')->where('evento', 'leitura_compartilhada')->count())->toBe($leiturasAntes);

    // Depois de revogar, nada novo chega ao plano do paciente.
    $contribAntes = DB::table('np_contribuicoes')->where('business_id', $this->b98)->count();
    $this->postJson("/clinica/pacientes/{$c['contato']}/atendimentos", ['evolucao' => 'Depois.'])->assertCreated();
    expect(DB::table('np_contribuicoes')->where('business_id', $this->b98)->count())->toBe($contribAntes)
        ->and(DB::table('np_compartilhamentos')->where('id', $c['compartilhamento'])->value('revogado_em'))->not->toBeNull();
    // Revogado não volta: o banco recusa desfazer.
    expect(fn () => DB::table('np_compartilhamentos')->where('id', $c['compartilhamento'])->update(['revogado_em' => null]))->toThrow(\Illuminate\Database\QueryException::class);
});

it('C4-05 · UC-CLINPAC-03 · a associação vê da clínica só o que o paciente liberou (etapas do plano), nunca a evolução clínica', function () {
    $c = F::clinicaIndicada($this, $this->portal['token'], ['escrever_plano' => true]);
    F::como($this, $c['user'], $c['biz']);
    $this->postJson("/clinica/pacientes/{$c['contato']}/atendimentos", ['evolucao' => 'TEXTO CLINICO SIGILOSO FIXTURE'])->assertCreated();

    $assoc = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededTenant());
    F::como($this, $assoc, $this->b98);
    $r = $this->getJson("/associacoes/associadas/{$this->portal['associada']->id}/profissionais")->assertOk();
    expect($r->json('plano'))->toHaveCount(1)
        ->and($r->json('plano.0.titulo'))->toBe('Primeiro atendimento de medicina')
        ->and($r->getContent())->not->toContain('SIGILOSO')
        ->and(DB::table('np_contribuicoes')->where('business_id', $this->b98)->get()->toJson())->not->toContain('SIGILOSO');

    // Sem `escrever_plano`, o atendimento fica só na clínica: a associação não vê nada novo.
    F::sair($this);
    $c2 = F::clinicaIndicada($this, $this->portal['token'], ['escrever_plano' => false]);
    F::como($this, $c2['user'], $c2['biz']);
    $this->postJson("/clinica/pacientes/{$c2['contato']}/atendimentos", ['evolucao' => 'Outro texto fixture'])->assertCreated();
    F::como($this, $assoc, $this->b98);
    expect($this->getJson("/associacoes/associadas/{$this->portal['associada']->id}/profissionais")->json('plano'))->toHaveCount(1);
});

it('C4-06 · UC-CLINHOJE-01 · a clínica A não vê pacientes da clínica B nem da associação sem autorização', function () {
    $a = F::clinicaIndicada($this, $this->portal['token']);
    F::sair($this);
    $outro = F::associadoNoPortal($this->b98, $this->dono98, 'Joana Fixture');
    $b = F::clinicaIndicada($this, $outro['token']);

    // Âncora positiva: cada clínica abre o SEU paciente.
    c4cPainel($this, $a);
    c4cPainel($this, $b);
    // A não abre o paciente de B (outra empresa) nem pela URL, nem pela leitura compartilhada.
    F::como($this, $a['user'], $a['biz']);
    $this->get("/clinica/pacientes/{$b['contato']}")->assertNotFound();
    expect($this->leitura->painel($a['biz'], (int) $a['user']->id, $b['contato'])['compartilhamento'])->toBeNull()
        ->and($this->leitura->ler($a['biz'], (int) $a['user']->id, $this->portal['contato'], 'etapas'))->toBeNull()
        ->and(collect(app(Compartilhamentos::class)->daClinica($a['biz']))->pluck('destino_contact_id')->all())->toBe([$a['contato']]);
    // O "Hoje" de A só lista o paciente de A.
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $hoje = $this->get('/clinica', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao])->json('props.pacientes');
    expect(collect($hoje)->pluck('id')->all())->toBe([$a['contato']]);
});

it('C4-11 · UC-AMPROF-03 · a autorização por profissional respeita cada uma das 4 permissões, e mudar uma vale na hora', function () {
    $c = F::clinicaIndicada($this, $this->portal['token'], ['ver_etapas' => false, 'ver_documentos' => false, 'ver_evolucao' => false, 'escrever_plano' => false]);
    $u = (int) $c['user']->id;
    foreach (['etapas' => 'ver_etapas', 'documentos' => 'ver_documentos', 'evolucao' => 'ver_evolucao'] as $secao => $perm) {
        expect($this->leitura->ler($c['biz'], $u, $c['contato'], $secao))->toBeNull();
        c4cPermissao($this, $this->portal['token'], $c['compartilhamento'], $perm, true);
        expect($this->leitura->ler($c['biz'], $u, $c['contato'], $secao))->toBeArray();
        c4cPermissao($this, $this->portal['token'], $c['compartilhamento'], $perm, false);
        expect($this->leitura->ler($c['biz'], $u, $c['contato'], $secao))->toBeNull();
    }

    // escrever_plano: desligado, o atendimento não sai da clínica; ligado, vai para o plano na hora.
    F::como($this, $c['user'], $c['biz']);
    $this->postJson("/clinica/pacientes/{$c['contato']}/atendimentos", ['evolucao' => 'Fixture um'])->assertCreated();
    expect(DB::table('np_contribuicoes')->where('compartilhamento_id', $c['compartilhamento'])->count())->toBe(0);
    F::sair($this);
    c4cPermissao($this, $this->portal['token'], $c['compartilhamento'], 'escrever_plano', true);
    F::como($this, $c['user'], $c['biz']);
    $this->postJson("/clinica/pacientes/{$c['contato']}/atendimentos", ['evolucao' => 'Fixture dois'])->assertCreated();
    expect(DB::table('np_contribuicoes')->where('compartilhamento_id', $c['compartilhamento'])->count())->toBe(1);

    // Cada mudança fica registrada para o paciente ver.
    expect(DB::table('np_auditoria')->where('business_id', $this->b98)->where('evento', 'compartilhamento_alterado')->count())->toBe(7);
    // Compartilhamento de outro paciente não muda pelo meu link.
    F::sair($this);
    $outro = F::associadoNoPortal($this->b98, $this->dono98, 'Outra Fixture');
    $this->patchJson("/associacoes/m/{$outro['token']}/profissionais/{$c['compartilhamento']}", ['permissoes' => ['ver_etapas' => true]])->assertNotFound();
});