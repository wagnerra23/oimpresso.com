<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-010
// @covers-us US-JURIDICO-012
// Cobre UC-JURC-12 e UC-JURC-13 (resources/js/Pages/Juridico/CasoDoAssociado.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Documento;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Http\Controllers\DataController;
use Modules\Juridico\Services\AgendaDaAssociacao;
use Modules\Juridico\Services\Autorizacoes;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\CnisFixture;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Peças pré-preenchidas com o dossiê (US-JURIDICO-010) e prazos na agenda da associação (US-JURIDICO-012).
 * O rascunho só usa o que o associado liberou; a peça só sai gerada e assinada pelo advogado. Na agenda, só a
 * data e um título genérico, sem nada do associado nem do caso. Isolamento 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['jr_casos', 'jr_documentos', 'lc_planos'])) {
        $this->markTestSkipped($motivo);
    }
    $this->travelTo(now()->setDate(2026, 11, 30)->setTime(10, 0));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE, LC::PACOTE]);
    $this->adv = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->equipe = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededTenant());
    $this->adv99 = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededSupportClientTenant());
    $this->equipe99 = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededSupportClientTenant());
    $this->perfil = J::advogado($this->adv, '40001');
    $this->perfil99 = J::advogado($this->adv99, '90001');
});

function jrPecaCaso($t, int $biz, array $escopo): Caso
{
    [$equipe, $perfil] = $biz === $t->b98 ? [$t->equipe, $t->perfil] : [$t->equipe99, $t->perfil99];
    $pac = F::paciente($biz, (int) $equipe->id);
    $plano = J::plano($biz, (int) $pac->id);
    $a = app(Autorizacoes::class)->conceder($plano, $perfil, $escopo, 'termo_assinado', 'aposentadoria_pcd', $equipe);

    // SUPERADMIN: leitura do teste, na empresa do caso.
    return Caso::withoutGlobalScopes()->where('autorizacao_id', $a->id)->firstOrFail();
}

/** @return array<string, array<string, mixed>> modelo => props do modelo no caso */
function jrPecaModelos($t, Caso $caso): array
{
    $modelos = null;
    $t->get("/juridico/casos/{$caso->id}")->assertOk()->assertInertia(function (AssertableInertia $p) use (&$modelos) {
        $modelos = collect($p->toArray()['props']['modelos'])->keyBy('valor')->all();
    });

    return $modelos;
}

it('UC-JURC-12 · peças chegam com rascunho só do que foi liberado; geradas pelo advogado, só ele assina', function () {
    Storage::fake((string) config('juridico.disco'));
    $caso = jrPecaCaso($this, $this->b98, ['cnis']);
    J::como($this, $this->adv);
    $this->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/cnis", [
        'texto' => CnisFixture::texto(), 'pdf' => UploadedFile::fake()->create('cnis.pdf', 20, 'application/pdf'),
    ])->assertSessionHasNoErrors();

    $modelos = jrPecaModelos($this, $caso);
    expect(array_keys($modelos))->toContain('requerimento_inss')->toContain('recurso_crps')->toContain('peticao_inicial');
    $req = (array) $modelos['requerimento_inss']['sugestao'];
    expect($modelos['requerimento_inss']['peca'])->toBeTrue()
        ->and($modelos['procuracao']['peca'])->toBeFalse()
        ->and($req['beneficio'])->toBe((string) config('juridico.tipos_caso.aposentadoria_pcd'))
        ->and($req['fatos'])->toContain('32 ano(s), 2 mês(es) e 8 dia(s)')
        ->and($req['fatos'])->not->toContain('Laudo')          // laudo não foi liberado
        ->and($req['documentos'])->toBe('extrato do CNIS')
        ->and($req)->not->toHaveKey('requerente_qualificacao') // CPF e endereço ficam para o advogado
        ->and($req['pedido'])->not->toContain('garant');       // nada promete resultado

    // Sem a qualificação o advogado não gera: ele revisa antes.
    $this->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/documentos", ['modelo' => 'requerimento_inss', 'campos' => $req])
        ->assertSessionHasErrors('campos.requerente_qualificacao');
    $this->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/documentos", [
        'modelo' => 'requerimento_inss', 'campos' => $req + ['requerente_qualificacao' => 'CPF fictício, NIT fictício', 'cidade' => 'Cidade Fictícia'],
    ])->assertSessionHasNoErrors();
    $doc = Documento::query()->where('caso_id', $caso->id)->where('modelo', 'requerimento_inss')->firstOrFail();
    expect($doc->texto)->toContain('AO INSTITUTO NACIONAL DO SEGURO SOCIAL')->toContain('OAB/SC 40001')->toContain('32 ano(s)')
        ->and($doc->assinantes())->toBe(['advogado']);
    $this->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/documentos/{$doc->id}/assinaturas", ['papel' => 'outorgante', 'assinatura' => 'x'])
        ->assertSessionHasErrors();
});

it('UC-JURC-13 · na agenda da associação, só data e título genérico do prazo aberto de caso com autorização ativa', function () {
    $caso = jrPecaCaso($this, $this->b98, ['dossie']);
    $revogado = jrPecaCaso($this, $this->b98, ['dossie']);
    $de99 = jrPecaCaso($this, $this->b99, ['dossie']);
    $prazo = fn (Caso $c, string $vence, ?string $aviso, $cumprido = null) => Prazo::withoutGlobalScopes()->create([ // SUPERADMIN: fixture na empresa do caso.
        'business_id' => $c->business_id, 'caso_id' => $c->id, 'tipo' => 'administrativo', 'descricao' => 'DESCRICAO-SIGILOSA',
        'inicio' => '2026-12-01', 'dias' => 10, 'contagem' => 'corridos', 'vence_em' => $vence, 'aviso_associado' => $aviso,
        'cumprido_em' => $cumprido, 'created_by' => $c->business_id === $this->b98 ? $this->adv->id : $this->adv99->id,
    ]);
    $prazo($caso, '2026-12-10', 'pericia');
    $prazo($caso, '2026-12-11', null);
    $prazo($caso, '2026-12-12', 'audiencia', now());
    $prazo($caso, '2027-02-01', 'recurso');
    $prazo($revogado, '2026-12-10', 'pericia');
    $prazo($de99, '2026-12-10', 'pericia');
    J::como($this, $this->equipe);
    app(Autorizacoes::class)->revogar($revogado->autorizacao()->withoutGlobalScopes()->firstOrFail(), $this->equipe, null);

    expect((new DataController())->eventTypes())->toHaveKey(AgendaDaAssociacao::TIPO);
    $dados = ['business_id' => $this->b98, 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'events' => [AgendaDaAssociacao::TIPO]];
    $eventos = (new DataController())->calendarEvents($dados);
    expect(array_column($eventos, 'start'))->toBe(['2026-12-10', '2026-12-11'])
        ->and(array_column($eventos, 'title'))->toBe(['Jurídico: perícia', 'Jurídico: prazo'])
        ->and(json_encode($eventos))->not->toContain('DESCRICAO-SIGILOSA')
        ->and($eventos[0])->not->toHaveKey('url'); // a equipe não é advogado: sem link para a caixa

    J::como($this, $this->adv);
    expect((new DataController())->calendarEvents($dados)[0]['url'])->toBe('/juridico');
    expect((new DataController())->calendarEvents(['events' => []] + $dados))->toBe([]);
    J::pacotes([$this->b98, $this->b99], [LC::PACOTE]);
    expect((new DataController())->calendarEvents($dados))->toBe([]);
});
