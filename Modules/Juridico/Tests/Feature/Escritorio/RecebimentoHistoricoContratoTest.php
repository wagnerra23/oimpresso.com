<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-015
// Cobre UC-ESIMP-00..07 (resources/js/Pages/Juridico/EscritorioImportar.casos.md).

use App\Contact;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\EventoFuncional;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;
use Modules\NucleoPaciente\Entities\Recebimento;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Receber o histórico do cliente pelo NucleoPaciente (AdvPerícia · US-JURIDICO-015 · ADR 0468/0459). O convite nasce
 * do caso; o pacote chega pendente; só o aceite (pela tela ou pela caixa do NucleoPaciente) grava provas e eventos no
 * caso, com `origem = pacote` e o id do recebimento no registro de acesso. Recusa e revogação não gravam nada.
 * Isolamento 98 × 99 (ADR 0358). Pacotes FHIR inventados. ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    $tabelas = ['jr_provas', 'jr_eventos_funcionais', 'np_convites', 'np_recebimentos', 'np_recursos_fhir', 'np_auditoria'];
    if (DB::connection()->getDriverName() === 'sqlite' || collect($tabelas)->contains(fn ($t) => ! Schema::hasTable($t)) || ! Schema::hasColumn('jr_casos', 'origem')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico (lote J2) e do NucleoPaciente (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE_ESCRITORIO, Nucleo::PACOTE]);

    $perms = [JUR::PERMISSAO, Nucleo::PERM_CONVITE, Nucleo::PERM_RECEBIMENTO];
    $this->adv = $this->usuarioComPermissoes($perms, $this->seededTenant());
    $this->adv99 = $this->usuarioComPermissoes($perms, $this->seededSupportClientTenant());
    $perfil = J::advogado($this->adv, '31001');
    $perfil99 = J::advogado($this->adv99, '31002');

    $this->caso = jrRecCaso($this->b98, $perfil->id, (int) $this->adv->id, 'Cliente Recebimento 98');
    $this->caso99 = jrRecCaso($this->b99, $perfil99->id, (int) $this->adv99->id, 'Cliente Recebimento 99');
});

function jrRecCaso(int $biz, int $advogadoId, int $userId, string $nome): Caso
{
    $c = new Contact();
    $c->business_id = $biz;
    $c->type = 'customer';
    $c->name = $nome;
    $c->contact_status = 'active';
    $c->created_by = $userId;
    $c->save();

    // SUPERADMIN: fixture grava em duas empresas; o escopo é provado nos asserts.
    return Caso::withoutGlobalScopes()->create([
        'business_id' => $biz, 'origem' => Caso::ORIGEM_ESCRITORIO, 'advogado_id' => $advogadoId, 'contact_id' => (int) $c->id,
        'tipo' => 'aposentadoria_pcd', 'beneficio_alvo' => 'aposentadoria_pcd', 'situacao' => 'novo',
    ]);
}

/** Gera o convite pela rota do caso e devolve o id gravado no registro de acesso. */
function jrRecConvite($t, $user, Caso $caso): int
{
    J::como($t, $user);
    $t->post("/juridico/escritorio/casos/{$caso->id}/importar/convite")->assertRedirect();

    // SUPERADMIN: leitura de verificação na empresa do caso.
    // value('detalhes->x') não lê caminho JSON pelo Model (o atributo vira a expressão): lê o array do cast.
    $registro = Acesso::withoutGlobalScopes()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)
        ->where('detalhes->evento', 'convite_gerado')->latest('id')->first();

    return (int) ($registro?->detalhes['convite_id'] ?? 0);
}

/** Pacote FHIR inventado: 2 registros de dor, 1 escala, 1 laudo, 1 atendimento. */
function jrRecPacote(): string
{
    return (string) json_encode(['resourceType' => 'Bundle', 'type' => 'collection', 'entry' => [
        ['resource' => ['resourceType' => 'Patient', 'id' => 'p1', 'name' => [['text' => 'Pessoa Fixture']]]],
        ['resource' => ['resourceType' => 'Observation', 'id' => 'dor-1', 'code' => ['text' => 'Dor de 0 a 10'], 'effectiveDateTime' => '2026-06-10', 'valueInteger' => 7]],
        ['resource' => ['resourceType' => 'Observation', 'id' => 'dor-2', 'code' => ['text' => 'Dor de 0 a 10'], 'effectiveDateTime' => '2026-11-20', 'valueInteger' => 5]],
        ['resource' => ['resourceType' => 'QuestionnaireResponse', 'id' => 'q1', 'questionnaire' => 'https://oimpresso.com/fhir/Questionnaire/fiqr', 'authored' => '2026-09-01', 'item' => [['linkId' => 'total', 'answer' => [['valueInteger' => 61]]]]]],
        ['resource' => ['resourceType' => 'DocumentReference', 'id' => 'd1', 'type' => ['text' => 'Laudo reumatológico'], 'content' => [['attachment' => ['creation' => '2026-08-15']]]]],
        ['resource' => ['resourceType' => 'Encounter', 'id' => 'e1', 'type' => [['text' => 'Avaliação']], 'class' => ['code' => 'AMB'], 'period' => ['start' => '2026-07-02']]],
    ]], JSON_UNESCAPED_UNICODE);
}

/** Recebimento pendente na empresa dada, pelo convite dado (como o job TransferenciaPorConsentimento grava). */
function jrRecRecebimento(int $biz, int $conviteId, int $origem): Recebimento
{
    $pacote = jrRecPacote();

    // SUPERADMIN: fixture grava no destino sem sessão, igual ao job do NucleoPaciente.
    return Recebimento::withoutGlobalScopes()->create(['business_id' => $biz, 'envio_uuid' => (string) Str::uuid(),
        'business_origem_id' => $origem, 'convite_id' => $conviteId, 'pacote' => $pacote, 'sha256' => hash('sha256', $pacote),
        'tipos' => ['Patient', 'Observation', 'QuestionnaireResponse', 'DocumentReference', 'Encounter']]);
}

/** Provas e eventos do caso (sem sessão). */
function jrRecNoCaso(Caso $caso): array
{
    // SUPERADMIN: contagem de verificação na empresa do caso.
    return [
        Prova::withoutGlobalScopes()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->count(),
        EventoFuncional::withoutGlobalScopes()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->count(),
    ];
}

it('UC-ESIMP-00 · a tela abre com o caso pré-selecionado e grava o acesso; caso da 99 dá 404', function () {
    J::como($this, $this->adv);
    $this->get("/juridico/escritorio/casos/{$this->caso->id}/importar")->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Juridico/EscritorioImportar')
            ->where('caso.id', (int) $this->caso->id)->where('nucleo_ativo', true)->where('pode_decidir', true));
    // SUPERADMIN: verificação do registro de acesso.
    expect(Acesso::withoutGlobalScopes()->where('caso_id', $this->caso->id)->where('acao', 'caso_visto')->where('detalhes->tela', 'importar')->exists())->toBeTrue();

    $this->get("/juridico/escritorio/casos/{$this->caso99->id}/importar")->assertNotFound();
});

it('UC-ESIMP-01 · o convite nasce do caso pelo NucleoPaciente; sem a permissão do convite, 403; sem o pacote, 404', function () {
    $conviteId = jrRecConvite($this, $this->adv, $this->caso);
    expect($conviteId)->toBeGreaterThan(0);
    // SUPERADMIN: o convite fica na empresa do caso, só o hash do código.
    expect(DB::table('np_convites')->where('id', $conviteId)->value('business_id'))->toBe($this->b98);

    $semConvite = $this->usuarioComPermissoes([JUR::PERMISSAO, Nucleo::PERM_RECEBIMENTO], $this->seededTenant());
    J::como($this, $semConvite);
    $this->post("/juridico/escritorio/casos/{$this->caso->id}/importar/convite")->assertForbidden();

    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE_ESCRITORIO]);
    J::como($this, $this->adv);
    $this->post("/juridico/escritorio/casos/{$this->caso->id}/importar/convite")->assertNotFound();
});

it('UC-ESIMP-02 · lista só os pacotes dos convites deste caso, com período, registros e documentos', function () {
    $conviteId = jrRecConvite($this, $this->adv, $this->caso);
    $r = jrRecRecebimento($this->b98, $conviteId, $this->b99);
    // Pacote da mesma empresa por convite gerado fora do caso: não aparece aqui.
    [$outroConvite] = app(\Modules\NucleoPaciente\Support\Convites::class)->gerar($this->b98, (int) $this->adv->id);
    jrRecRecebimento($this->b98, (int) $outroConvite->id, $this->b99);

    J::como($this, $this->adv);
    $this->get("/juridico/escritorio/casos/{$this->caso->id}/importar")->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Juridico/EscritorioImportar')
            ->loadDeferredProps(fn (AssertableInertia $d) => $d->has('pacotes', 1)
                ->where('pacotes.0.id', (int) $r->id)->where('pacotes.0.situacao', 'pendente')
                ->where('pacotes.0.titular', 'Pessoa Fixture')
                ->where('pacotes.0.resumo.registros', 2)->where('pacotes.0.resumo.documentos', 1)
                ->where('pacotes.0.resumo.periodo.meses', 6)->where('pacotes.0.resumo.periodo.rotulo', 'jun a nov de 2026')));
});

it('UC-ESIMP-03 · importar aceita pelo NucleoPaciente e grava provas e eventos no caso, uma vez só', function () {
    $conviteId = jrRecConvite($this, $this->adv, $this->caso);
    $r = jrRecRecebimento($this->b98, $conviteId, $this->b99);
    expect(jrRecNoCaso($this->caso))->toBe([0, 0]);

    J::como($this, $this->adv);
    $this->post("/juridico/escritorio/casos/{$this->caso->id}/importar", ['recebimento_id' => $r->id])
        ->assertRedirect("/juridico/escritorio/casos/{$this->caso->id}/importar");

    // SUPERADMIN: verificação sem sessão.
    $rec = Recebimento::withoutGlobalScopes()->find($r->id);
    expect($rec->situacao)->toBe('aceito')->and((int) $rec->paciente_id)->toBe((int) $this->caso->contact_id);

    // Diário (1) + escala (1) + laudo (1) = 3 provas; evento do diário + atendimento = 2 eventos.
    expect(jrRecNoCaso($this->caso))->toBe([3, 2]);
    // SUPERADMIN: verificação das provas gravadas.
    $provas = Prova::withoutGlobalScopes()->where('caso_id', $this->caso->id)->get();
    expect($provas->pluck('origem')->unique()->all())->toBe(['pacote'])
        ->and($provas->pluck('tipo')->sort()->values()->all())->toBe(['diario', 'escala', 'laudo'])
        ->and($provas->firstWhere('tipo', 'diario')->texto_lido)->toContain('valor 7')
        ->and(DB::table('jr_provas')->where('caso_id', $this->caso->id)->where('tipo', 'diario')->value('texto_lido'))->not->toContain('valor 7');
    // SUPERADMIN: o id do recebimento fica no registro de acesso.
    expect(Acesso::withoutGlobalScopes()->where('caso_id', $this->caso->id)->where('detalhes->evento', 'historico_recebido')
        ->where('detalhes->recebimento_id', (int) $r->id)->count())->toBe(1);

    // De novo: o pacote não está mais pendente nem entra outra vez.
    $this->post("/juridico/escritorio/casos/{$this->caso->id}/importar", ['recebimento_id' => $r->id])->assertRedirect();
    expect(jrRecNoCaso($this->caso))->toBe([3, 2]);
});

it('UC-ESIMP-04 · recusar recusa pelo NucleoPaciente e não grava nada no caso', function () {
    $conviteId = jrRecConvite($this, $this->adv, $this->caso);
    $r = jrRecRecebimento($this->b98, $conviteId, $this->b99);

    J::como($this, $this->adv);
    $this->post("/juridico/escritorio/casos/{$this->caso->id}/importar/recusar", ['recebimento_id' => $r->id])->assertRedirect();

    // SUPERADMIN: verificação sem sessão.
    expect(Recebimento::withoutGlobalScopes()->find($r->id)->situacao)->toBe('recusado')
        ->and(jrRecNoCaso($this->caso))->toBe([0, 0])
        ->and(DB::table('np_recursos_fhir')->where('recebimento_id', $r->id)->count())->toBe(0);
    $this->post("/juridico/escritorio/casos/{$this->caso->id}/importar", ['recebimento_id' => $r->id])->assertStatus(409);
    expect(jrRecNoCaso($this->caso))->toBe([0, 0]);
});

it('UC-ESIMP-05 · aceite na caixa do NucleoPaciente entra no caso; aceito para outro cliente não entra', function () {
    $conviteId = jrRecConvite($this, $this->adv, $this->caso);
    $r = jrRecRecebimento($this->b98, $conviteId, $this->b99);

    J::como($this, $this->adv);
    $this->post("/nucleo-paciente/recebimentos/{$r->id}/aceitar", ['paciente_id' => $this->caso->contact_id])->assertRedirect();
    expect(jrRecNoCaso($this->caso))->toBe([3, 2]);

    // Outro pacote do mesmo convite aceito para outro contato da empresa: nada entra no caso.
    $outro = new Contact();
    $outro->forceFill(['business_id' => $this->b98, 'type' => 'customer', 'name' => 'Outro Fixture', 'contact_status' => 'active', 'created_by' => $this->adv->id])->save();
    $r2 = jrRecRecebimento($this->b98, $conviteId, $this->b99);
    $this->post("/nucleo-paciente/recebimentos/{$r2->id}/aceitar", ['paciente_id' => $outro->id])->assertRedirect();
    expect(jrRecNoCaso($this->caso))->toBe([3, 2]);
    $this->post("/juridico/escritorio/casos/{$this->caso->id}/importar", ['recebimento_id' => $r2->id])->assertSessionHasErrors('pacote');
    expect(jrRecNoCaso($this->caso))->toBe([3, 2]);
});

it('UC-ESIMP-06 · isolamento 98 × 99: pacote da 99 ou de convite de outro caso dá 404 e nada grava', function () {
    $convite99 = jrRecConvite($this, $this->adv99, $this->caso99);
    $r99 = jrRecRecebimento($this->b99, $convite99, $this->b98);

    J::como($this, $this->adv);
    $this->post("/juridico/escritorio/casos/{$this->caso->id}/importar", ['recebimento_id' => $r99->id])->assertNotFound();
    $this->post("/juridico/escritorio/casos/{$this->caso99->id}/importar", ['recebimento_id' => $r99->id])->assertNotFound();
    $this->post("/juridico/escritorio/casos/{$this->caso->id}/importar/recusar", ['recebimento_id' => $r99->id])->assertNotFound();

    // SUPERADMIN: verificação sem sessão.
    expect(Recebimento::withoutGlobalScopes()->find($r99->id)->situacao)->toBe('pendente')
        ->and(jrRecNoCaso($this->caso))->toBe([0, 0])->and(jrRecNoCaso($this->caso99))->toBe([0, 0]);

    // Âncora positiva: a 99 importa o próprio pacote.
    J::como($this, $this->adv99);
    $this->post("/juridico/escritorio/casos/{$this->caso99->id}/importar", ['recebimento_id' => $r99->id])->assertRedirect();
    expect(jrRecNoCaso($this->caso99))->toBe([3, 2])->and(jrRecNoCaso($this->caso))->toBe([0, 0]);
});

it('UC-ESIMP-07 · pacote cancelado pela revogação não entra; o que já entrou segue no caso', function () {
    $conviteId = jrRecConvite($this, $this->adv, $this->caso);
    $aceito = jrRecRecebimento($this->b98, $conviteId, $this->b99);
    J::como($this, $this->adv);
    $this->post("/juridico/escritorio/casos/{$this->caso->id}/importar", ['recebimento_id' => $aceito->id])->assertRedirect();
    expect(jrRecNoCaso($this->caso))->toBe([3, 2]);

    // A revogação do cliente cancela, no destino, o que ainda estava pendente (RevogacaoConsentimento, US-NP-009).
    $pendente = jrRecRecebimento($this->b98, $conviteId, $this->b99);
    // Igual ao RevogacaoConsentimento: decide o pendente como `cancelado` (recarrega para ter a situação de origem).
    $pendente->refresh()->forceFill(['situacao' => 'cancelado', 'decidido_em' => now()])->save();

    $this->post("/juridico/escritorio/casos/{$this->caso->id}/importar", ['recebimento_id' => $pendente->id])->assertStatus(409);
    $this->post("/juridico/escritorio/casos/{$this->caso->id}/importar/recusar", ['recebimento_id' => $pendente->id])->assertStatus(409);
    expect(jrRecNoCaso($this->caso))->toBe([3, 2]);
});
