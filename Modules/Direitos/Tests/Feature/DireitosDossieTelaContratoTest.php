<?php

declare(strict_types=1);
// @covers-us US-DIREITOS-003
// @covers-us US-DIREITOS-004
// @covers-us US-DIREITOS-005
// Cobre UC-DR-01..02 (Index.casos.md), UC-DRD-01 (Dossie.casos.md), UC-DRDOC-01..05 (Documento.casos.md)
// e UC-DRS-01..02 (Simulador.casos.md) em resources/js/Pages/Direitos/.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Direitos\Entities\Documento;
use Modules\Direitos\Entities\Pedido;
use Modules\Direitos\Services\DireitosAcesso as DR;
use Modules\Direitos\Tests\Support\DireitosFixtures as D;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\ServicoSocial\Entities\Laudo;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Telas premium do Direitos (US-DIREITOS-003/004/005): dossiê, gerador e simulador. Alcance do plano pela
 * regra do LinhaCuidado (profissional da equipe; carteira vê todos), isolamento 98 × 99 (ADR 0358), pacote
 * premium + LinhaCuidado. ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('dr_pedidos') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients') || ! Schema::hasTable('ss_laudos')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Direitos, do LinhaCuidado, do ServicoSocial e do Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    D::pacotes($this, [DR::PACOTE, LC::PACOTE]);

    $this->as = $this->usuarioComPermissoes([DR::PERMISSAO], $this->seededTenant());
    $this->carteira = $this->usuarioComPermissoes([DR::PERMISSAO, LC::PERMISSAO_CARTEIRA], $this->seededTenant());
    $this->as99 = $this->usuarioComPermissoes([DR::PERMISSAO], $this->seededSupportClientTenant());

    $this->pac = F::paciente($this->b98, (int) $this->as->id);
    $this->pac2 = F::paciente($this->b98, (int) $this->as->id);
    $this->pac99 = F::paciente($this->b99, (int) $this->as99->id);
    $this->plano = D::plano($this->b98, (int) $this->pac->id);
    $this->planoB = D::plano($this->b98, (int) $this->pac2->id);
    $this->plano99 = D::plano($this->b99, (int) $this->pac99->id);
    D::membro($this->plano, $this->as, 'assistente_social');
    D::membro($this->plano99, $this->as99, 'assistente_social');
});

/** @return list<int> */
function drTPlanosDaLista($t): array
{
    $ids = null;
    $t->get('/meus-direitos')->assertOk()->assertInertia(function (AssertableInertia $p) use (&$ids) {
        $p->component('Direitos/Index');
        $ids = array_map(fn ($l) => (int) $l['plano_id'], $p->toArray()['props']['pacientes']);
    });
    sort($ids);

    return $ids;
}

it('UC-DR-01 · a lista traz os planos do alcance do LinhaCuidado; a carteira vê todos; a 99 nunca', function () {
    D::como($this, $this->as);
    expect(drTPlanosDaLista($this))->toBe([(int) $this->plano->id]);
    D::como($this, $this->carteira);
    expect(drTPlanosDaLista($this))->toBe([(int) $this->plano->id, (int) $this->planoB->id]);
    D::como($this, $this->as99);
    expect(drTPlanosDaLista($this))->toBe([(int) $this->plano99->id]);
});

it('UC-DR-02 · premium barrado: sem direitos.access, sem o pacote Direitos ou sem o do LinhaCuidado → 403; o guia continua aberto', function () {
    $sem = $this->usuarioComPermissoes([], $this->seededTenant());
    D::como($this, $sem);
    $this->get('/meus-direitos')->assertForbidden();
    $this->get('/meus-direitos/guia')->assertOk();

    D::como($this, $this->as);
    D::pacotes($this, [LC::PACOTE]);
    $this->get('/meus-direitos')->assertForbidden();
    $this->get('/meus-direitos/simulador')->assertForbidden();
    D::pacotes($this, [DR::PACOTE]);
    $this->get("/meus-direitos/planos/{$this->plano->id}")->assertForbidden();
    $this->get('/meus-direitos/guia')->assertOk();
});

it('UC-DRD-01 · o dossiê mostra o laudo conjunto do ServicoSocial (lido do dono); fora do alcance e 99 → 404', function () {
    // SUPERADMIN: fixture de laudo conjunto no plano (dono: ServicoSocial).
    $laudo = Laudo::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'plano_id' => $this->plano->id, 'paciente_id' => $this->pac->id, 'created_by' => $this->as->id,
    ]);
    D::como($this, $this->as);
    $this->get("/meus-direitos/planos/{$this->plano->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Direitos/Dossie')
        ->where('plano.id', (int) $this->plano->id)
        ->where('laudos.0.id', (int) $laudo->id)
        ->where('laudos.0.situacao', 'em_secoes')
        ->where('laudos.0.href', "/servico-social/laudos/{$laudo->id}")
        ->has('modelos', count(\Modules\Direitos\Services\ModelosDeDocumento::chaves())) // todo o catálogo (7º modelo: fd0bc2b906)
        ->where('aviso', config('direitos.aviso_educativo')));

    $this->get("/meus-direitos/planos/{$this->planoB->id}")->assertNotFound();
    $this->get("/meus-direitos/planos/{$this->plano99->id}")->assertNotFound();
    D::como($this, $this->as99);
    $this->get("/meus-direitos/planos/{$this->plano->id}")->assertNotFound();
});

it('UC-DRDOC-01 · o gerador abre com o nome do paciente e a instrução CERTO × ERRADO de cada campo', function () {
    D::como($this, $this->as);
    $this->get("/meus-direitos/planos/{$this->plano->id}/documentos/requerimento_avaliacao_ubs")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Direitos/Documento')
        ->where('modelo.chave', 'requerimento_avaliacao_ubs')
        ->where('valores.nome', app(\Modules\LinhaCuidado\Services\PacientesDaLinha::class)->nome((int) $this->pac->id))
        ->where('modelo.campos.0.certo', 'Maria Aparecida dos Santos Souza')
        ->where('modelo.campos.0.errado', 'Maria A. S. Souza')
        ->where('gerado', null));
    $this->get("/meus-direitos/planos/{$this->plano->id}/documentos/peticao_inicial")->assertNotFound();
});

it('UC-DRDOC-02 · gerar grava campos e texto com o aviso; campo obrigatório vazio volta com erro; pedido de outro dossiê recusado', function () {
    D::como($this, $this->as);
    $url = "/meus-direitos/planos/{$this->plano->id}/documentos/roteiro_pericia";
    $this->from($url)->post($url, ['campos' => ['nome' => 'Paciente Fixture', 'limitacoes' => '']])->assertSessionHasErrors(['campos.limitacoes', 'campos.tratamentos', 'campos.trabalho']);
    expect(Documento::query()->count())->toBe(0);

    // SUPERADMIN: pedido de outro plano (B) para tentar anexar ao documento do plano A.
    $alheio = Pedido::withoutGlobalScopes()->create(['business_id' => $this->b98, 'plano_id' => $this->planoB->id, 'paciente_id' => $this->pac2->id, 'tipo' => 'bpc', 'created_by' => $this->as->id]);
    $campos = ['nome' => 'Paciente Fixture', 'limitacoes' => 'Não fico em pé mais de 15 minutos.', 'tratamentos' => 'Fisioterapia 2x por semana.', 'trabalho' => 'Costureira; aguento 1 hora.'];
    $this->from($url)->post($url, ['campos' => $campos, 'pedido_id' => $alheio->id])->assertSessionHasErrors('pedido_id');

    $r = $this->post($url, ['campos' => $campos]);
    $doc = Documento::query()->latest('id')->firstOrFail();
    $r->assertRedirect("/meus-direitos/documentos/{$doc->id}");
    expect($doc->campos['limitacoes'])->toBe('Não fico em pé mais de 15 minutos.')
        ->and($doc->texto)->toContain('Não fico em pé mais de 15 minutos.')
        ->and($doc->texto)->toEndWith((string) config('direitos.aviso_educativo'))
        ->and((int) $doc->business_id)->toBe($this->b98)
        ->and((int) $doc->paciente_id)->toBe((int) $this->pac->id);

    $this->get("/meus-direitos/documentos/{$doc->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Direitos/Documento')->where('gerado.id', (int) $doc->id)->where('valores.trabalho', 'Costureira; aguento 1 hora.'));
});

it('UC-DRDOC-03 · documento de plano fora do alcance ou da 99 → 404', function () {
    // SUPERADMIN: documento no plano da 99.
    $doc99 = Documento::withoutGlobalScopes()->create([
        'business_id' => $this->b99, 'plano_id' => $this->plano99->id, 'paciente_id' => $this->pac99->id, 'modelo' => 'roteiro_pericia', 'versao_modelo' => '1',
        'campos' => [], 'texto' => 'x', 'autor_id' => $this->as99->id,
    ]);
    // SUPERADMIN: documento no plano B (98), fora da equipe do usuário.
    $docB = Documento::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'plano_id' => $this->planoB->id, 'paciente_id' => $this->pac2->id, 'modelo' => 'roteiro_pericia', 'versao_modelo' => '1',
        'campos' => [], 'texto' => 'x', 'autor_id' => $this->carteira->id,
    ]);
    D::como($this, $this->as);
    $this->get("/meus-direitos/documentos/{$doc99->id}")->assertNotFound();
    $this->get("/meus-direitos/documentos/{$docB->id}")->assertNotFound();
    $this->post("/meus-direitos/planos/{$this->planoB->id}/documentos/roteiro_pericia", ['campos' => []])->assertNotFound();
});

it('UC-DRDOC-04 · o formulário vem preenchido com o cadastro: CPF, nascimento, município, queixa e remédios em uso', function () {
    DB::table('contacts')->where('id', $this->pac->contact_id)->update(['tax_number' => '11122233344', 'dob' => '1981-12-23', 'city' => 'Tubarão']);
    DB::table('fisio_patients')->where('id', $this->pac->id)->update(['main_complaint' => 'Fibromialgia (M79.7) com lúpus (M32).']);
    $base = ['business_id' => $this->b98, 'patient_id' => $this->pac->id, 'source' => 'manual', 'created_by' => $this->as->id];
    // SUPERADMIN: fixture grava o remédio direto na tabela do Fisio (empresa 98).
    \Modules\Fisio\Entities\MedicamentoPaciente::withoutGlobalScopes()->create($base + ['name' => 'Duloxetina', 'dose' => '60 mg', 'frequency' => '1 cp ao dia']);
    // SUPERADMIN: remédio tirado da lista não entra no documento.
    \Modules\Fisio\Entities\MedicamentoPaciente::withoutGlobalScopes()->create($base + ['name' => 'Amitriptilina', 'dose' => '25 mg', 'removed_at' => now(), 'removed_by' => $this->as->id, 'removed_reason' => 'trocado']);

    D::como($this, $this->as);
    $this->get("/meus-direitos/planos/{$this->plano->id}/documentos/requerimento_cipf")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('valores.cpf', '11122233344')
        ->where('valores.nascimento', '23/12/1981')
        ->where('valores.municipio', 'Tubarão')
        ->where('valores.local_data', fn ($v) => str_starts_with((string) $v, 'Tubarão, ')));
    $this->get("/meus-direitos/planos/{$this->plano->id}/documentos/relatorio_segurado_pericia")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('valores.quadro', 'Fibromialgia (M79.7) com lúpus (M32).')
        ->where('valores.tratamentos', fn ($v) => str_contains((string) $v, 'Duloxetina 60 mg — 1 cp ao dia') && ! str_contains((string) $v, 'Amitriptilina')));
});

it('UC-DRDOC-05 · o documento gerado baixa em PDF; de outra empresa → 404', function () {
    D::como($this, $this->as);
    $url = "/meus-direitos/planos/{$this->plano->id}/documentos/roteiro_pericia";
    $this->post($url, ['campos' => ['nome' => 'Paciente Fixture', 'limitacoes' => 'Não fico em pé mais de 15 minutos.', 'tratamentos' => 'Fisioterapia.', 'trabalho' => 'Costureira.']])->assertRedirect();
    $doc = Documento::query()->latest('id')->firstOrFail();
    $r = $this->get("/meus-direitos/documentos/{$doc->id}/pdf")->assertOk();
    expect((string) $r->headers->get('content-type'))->toContain('application/pdf')
        ->and(substr((string) $r->getContent(), 0, 4))->toBe('%PDF');

    // SUPERADMIN: documento no plano da 99.
    $doc99 = Documento::withoutGlobalScopes()->create([
        'business_id' => $this->b99, 'plano_id' => $this->plano99->id, 'paciente_id' => $this->pac99->id, 'modelo' => 'roteiro_pericia', 'versao_modelo' => '1',
        'campos' => [], 'texto' => 'x', 'autor_id' => $this->as99->id,
    ]);
    $this->get("/meus-direitos/documentos/{$doc99->id}/pdf")->assertNotFound();
});

it('UC-DRDOC-06 · o relatório à perícia traz o benefício pedido no plano e as provas do prontuário, com data', function () {
    // SUPERADMIN: fixture grava o pedido e os documentos direto nas tabelas (empresa 98).
    Pedido::withoutGlobalScopes()->create(['business_id' => $this->b98, 'plano_id' => $this->plano->id, 'paciente_id' => $this->pac->id, 'tipo' => 'aposentadoria_incapacidade', 'orgao' => 'INSS', 'created_by' => $this->as->id]);
    $doc = ['business_id' => $this->b98, 'patient_id' => $this->pac->id, 'origin' => 'clinica', 'created_by' => $this->as->id];
    // SUPERADMIN: documento do prontuário (entra) e pendente do app (não entra).
    \Modules\Fisio\Entities\DocumentoPaciente::withoutGlobalScopes()->create($doc + ['kind' => 'exame_imagem', 'document_date' => '2024-01-15', 'note' => 'RM do coração: fibrose miocárdica', 'status' => 'prontuario']);
    \Modules\Fisio\Entities\DocumentoPaciente::withoutGlobalScopes()->create($doc + ['kind' => 'atestado', 'document_date' => '2026-11-01', 'note' => 'Atestado ainda não conferido', 'status' => 'pendente', 'origin' => 'portal', 'created_by' => null]);

    D::como($this, $this->as);
    $this->get("/meus-direitos/planos/{$this->plano->id}/documentos/relatorio_segurado_pericia")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('valores.beneficio', fn ($v) => str_contains((string) $v, (string) config('direitos.tipos_pedido.aposentadoria_incapacidade.rotulo')))
        ->where('valores.provas', fn ($v) => str_contains((string) $v, '15/01/2024 · Exame de imagem · RM do coração: fibrose miocárdica') && ! str_contains((string) $v, 'não conferido')));
});

it('UC-DRS-01 · o simulador devolve só tempo pelos 3 graus e não grava nada', function () {
    D::como($this, $this->as);
    $this->get('/meus-direitos/simulador')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Direitos/Simulador')->where('requisitos.F.grave', 20));
    $antes = DB::table('dr_pedidos')->count() + DB::table('dr_documentos')->count() + DB::table('dr_eventos')->count();

    $r = $this->postJson('/meus-direitos/simulador', ['sexo' => 'F', 'idade' => 50, 'periodos' => [['meses' => 240, 'deficiencia' => true]]])->assertOk();
    expect($r->json('graus.0'))->toMatchArray(['grau' => 'grave', 'atingido' => true, 'falta_meses' => 0])
        ->and($r->json('idade.falta_anos_idade'))->toBe(5)
        // Nenhuma CHAVE de valor (o aviso pode citar "valor" para dizer que ele não é calculado).
        ->and(strtolower(implode(',', [...array_keys($r->json()), ...array_keys($r->json('graus.0')), ...array_keys($r->json('idade'))])))->not->toContain('valor');
    expect(DB::table('dr_pedidos')->count() + DB::table('dr_documentos')->count() + DB::table('dr_eventos')->count())->toBe($antes);
});

it('UC-DRS-02 · entrada inválida volta 422 com a mensagem', function () {
    D::como($this, $this->as);
    $this->postJson('/meus-direitos/simulador', ['sexo' => 'X', 'periodos' => []])->assertStatus(422)->assertJsonValidationErrors('sexo');
    $this->postJson('/meus-direitos/simulador', ['sexo' => 'M', 'periodos' => [['meses' => -3, 'deficiencia' => true]]])->assertStatus(422);
});
