<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-001
// @covers-us US-JURIDICO-003
// @covers-us US-JURIDICO-004
// @covers-us US-JURIDICO-005
// @covers-us US-JURIDICO-006
// Cobre UC-JURC-01..09 (resources/js/Pages/Juridico/CasoDoAssociado.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Assinatura;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Cnis;
use Modules\Juridico\Entities\Documento;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Services\Autorizacoes;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\CnisFixture;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Tests\Support\IcpFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * O caso do advogado (US-JURIDICO-001/003/004/005): só as partes do dossiê que o associado liberou; CNIS lido
 * do extrato FICTÍCIO e exportado para a ferramenta de cálculo sem valor de benefício; procuração e contrato
 * com assinatura ICP-Brasil conferida (certificado de teste, nada real); prazos com vencimento do servidor.
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('jr_casos') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    $this->travelTo(now()->setDate(2026, 11, 30)->setTime(10, 0));
    $this->b98 = (int) $this->seededTenant()->id;
    J::pacotes([$this->b98], [JUR::PACOTE, LC::PACOTE]);
    $this->adv = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->equipe = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededTenant());
    $this->perfil = J::advogado($this->adv, '40001');
    $this->pac = F::paciente($this->b98, (int) $this->equipe->id);
    $this->plano = J::plano($this->b98, (int) $this->pac->id);
    J::membro($this->plano, $this->equipe);
});

/** Autoriza o advogado no plano com o escopo dado e devolve o caso. */
function jrCasoAbrir($t, array $escopo, ?Plano $outro = null): Caso
{
    J::como($t, $t->equipe);
    $plano = Plano::query()->findOrFail(($outro ?? $t->plano)->id);
    $a = app(Autorizacoes::class)->conceder($plano, $t->perfil, $escopo, 'termo_assinado', 'aposentadoria_pcd', $t->equipe);
    J::como($t, $t->adv);

    return Caso::query()->where('autorizacao_id', $a->id)->firstOrFail();
}

it('UC-JURC-01 · o caso traz só as partes do dossiê que o associado liberou', function () {
    $caso = jrCasoAbrir($this, ['cnis']);
    $this->get("/juridico/casos/{$caso->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Juridico/CasoDoAssociado')
        ->where('pode_importar_cnis', true)
        ->has('dossie', 1)
        ->has('dossie.cnis'));
});

it('UC-JURC-02 · o laudo conjunto concluído do ServicoSocial aparece quando liberado; o em andamento, não', function () {
    if (! Schema::hasTable('ss_laudos')) {
        $this->markTestSkipped('Migrations do ServicoSocial não rodaram.');
    }
    // SUPERADMIN: fixture de laudos do plano (um concluído, um em andamento) gravada pelo Model do dono.
    Laudo::withoutGlobalScopes()->create(['business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'plano_id' => $this->plano->id,
        'paciente_id' => $this->pac->id, 'conclusao_texto' => 'Conclusão fixture', 'concluido_em' => now()->subDay()]);
    // SUPERADMIN: idem.
    Laudo::withoutGlobalScopes()->create(['business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'plano_id' => $this->plano->id,
        'paciente_id' => $this->pac->id]);

    $caso = jrCasoAbrir($this, ['laudo_conjunto', 'dossie']);
    $this->get("/juridico/casos/{$caso->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('dossie', 2)
        ->has('dossie.laudo_conjunto.itens', 1)
        ->where('dossie.laudo_conjunto.itens.0.conclusao', 'Conclusão fixture')
        ->has('dossie.dossie')
        ->missing('dossie.cnis')
        ->where('pode_importar_cnis', false));
});

it('UC-JURC-03 · ler o CNIS fictício grava os vínculos, o tempo e o PDF; sem o CNIS liberado, 403', function () {
    Storage::fake((string) config('juridico.disco'));
    $caso = jrCasoAbrir($this, ['cnis']);
    $this->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/cnis", [
        'texto' => CnisFixture::texto(),
        'pdf' => UploadedFile::fake()->create('cnis.pdf', 20, 'application/pdf'),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $leitura = Cnis::query()->where('caso_id', $caso->id)->firstOrFail();
    expect($leitura->resumo['dias'])->toBe(11748)
        ->and($leitura->resumo['concomitancia_dias'])->toBe(214)
        ->and($leitura->vinculos)->toHaveCount(5)
        ->and($leitura->texto_hash)->toBe(hash('sha256', trim(CnisFixture::texto()))) // o TrimStrings do Laravel apara o texto recebido
        ->and($leitura->arquivo)->not->toBeNull()
        ->and(Acesso::query()->where('caso_id', $caso->id)->where('acao', 'cnis_importado')->count())->toBe(1);
    Storage::disk((string) config('juridico.disco'))->assertExists((string) $leitura->arquivo);

    $this->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/cnis", ['texto' => 'texto sem vínculo'])->assertSessionHasErrors('texto');

    $outro = J::plano($this->b98, (int) F::paciente($this->b98, (int) $this->equipe->id)->id);
    J::membro($outro, $this->equipe);
    $semCnis = jrCasoAbrir($this, ['dossie'], $outro);
    $this->post("/juridico/casos/{$semCnis->id}/cnis", ['texto' => CnisFixture::texto()])->assertForbidden();
    $this->get("/juridico/casos/{$semCnis->id}/exportar/previdenciarista")->assertForbidden();
});

it('UC-JURC-04 · exportar para a ferramenta de cálculo gera o pacote com PDF, planilha e resumo, sem valor de benefício', function () {
    Storage::fake((string) config('juridico.disco'));
    $caso = jrCasoAbrir($this, ['cnis']);
    $this->get("/juridico/casos/{$caso->id}/exportar/calculo_juridico")->assertNotFound(); // sem leitura ainda
    $this->post("/juridico/casos/{$caso->id}/cnis", ['texto' => CnisFixture::texto(), 'pdf' => UploadedFile::fake()->create('cnis.pdf', 20, 'application/pdf')]);

    foreach (['calculo_juridico' => 'Cálculo Jurídico', 'previdenciarista' => 'Previdenciarista'] as $destino => $nome) {
        $resp = $this->get("/juridico/casos/{$caso->id}/exportar/{$destino}");
        $resp->assertOk();
        $arquivo = $resp->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive();
        expect($zip->open($arquivo))->toBeTrue();
        $nomes = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nomes[] = $zip->getNameIndex($i);
        }
        sort($nomes);
        expect($nomes)->toBe(['LEIA-ME.txt', 'cnis.pdf', 'resumo.json', 'vinculos.csv']);
        $resumo = json_decode((string) $zip->getFromName('resumo.json'), true);
        expect($resumo['destino'])->toBe($nome)
            ->and($resumo['tempo']['dias'])->toBe(11748)
            ->and(json_encode($resumo))->not->toContain('rmi')->not->toContain('R$')
            ->and((string) $zip->getFromName('LEIA-ME.txt'))->toContain("No {$nome}, importe o arquivo cnis.pdf");
        $zip->close();
        @unlink($arquivo);
    }
    expect(Acesso::query()->where('caso_id', $caso->id)->where('acao', 'exportado')->count())->toBe(2);
    $this->get("/juridico/casos/{$caso->id}/exportar/ieprev")->assertNotFound();
});

it('UC-JURC-05 · procuração gerada com o perfil OAB; o texto baixado é exatamente o que se assina', function () {
    $caso = jrCasoAbrir($this, ['dossie']);
    $this->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/documentos", [
        'modelo' => 'procuracao',
        'campos' => ['outorgante_nome' => 'Associada Fictícia', 'outorgante_qualificacao' => 'brasileira', 'poderes' => '', 'cidade' => 'Cidade Fictícia'],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $doc = Documento::query()->where('caso_id', $caso->id)->firstOrFail();
    expect($doc->texto)->toContain('OAB/SC 40001')->and($doc->texto_hash)->toBe(hash('sha256', $doc->texto));

    $resp = $this->get("/juridico/casos/{$caso->id}/documentos/{$doc->id}/texto")->assertOk();
    expect($resp->getContent())->toBe($doc->texto);

    $this->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/documentos", ['modelo' => 'contrato_honorarios', 'campos' => ['outorgante_nome' => 'X']])
        ->assertSessionHasErrors('campos.outorgante_qualificacao');
});

it('UC-JURC-06 · assinatura ICP-Brasil do outorgante conferida contra o texto; texto diferente, emissor fora da ICP ou papel errado, recusados', function () {
    $caso = jrCasoAbrir($this, ['dossie']);
    $this->post("/juridico/casos/{$caso->id}/documentos", [
        'modelo' => 'procuracao',
        'campos' => ['outorgante_nome' => 'Associada Fictícia', 'outorgante_qualificacao' => 'brasileira', 'poderes' => '', 'cidade' => 'Cidade Fictícia'],
    ]);
    $doc = Documento::query()->where('caso_id', $caso->id)->firstOrFail();
    $url = "/juridico/casos/{$caso->id}/documentos/{$doc->id}/assinaturas";

    $this->from("/juridico/casos/{$caso->id}")->post($url, ['papel' => 'outorgante', 'assinatura' => IcpFixture::assinar('outro texto')])->assertSessionHasErrors('assinatura');
    $this->from("/juridico/casos/{$caso->id}")->post($url, ['papel' => 'outorgante', 'assinatura' => IcpFixture::assinar($doc->texto, 'Emissor Qualquer')])->assertSessionHasErrors('assinatura');
    $this->from("/juridico/casos/{$caso->id}")->post($url, ['papel' => 'advogado', 'assinatura' => IcpFixture::assinar($doc->texto)])->assertSessionHasErrors('papel');

    $this->from("/juridico/casos/{$caso->id}")->post($url, ['papel' => 'outorgante', 'assinatura' => IcpFixture::assinar($doc->texto)])
        ->assertRedirect()->assertSessionHasNoErrors();
    $a = Assinatura::query()->where('documento_id', $doc->id)->firstOrFail();
    expect($a->papel)->toBe('outorgante')->and($a->documento_hash)->toBe($doc->texto_hash);

    $this->from("/juridico/casos/{$caso->id}")->post($url, ['papel' => 'outorgante', 'assinatura' => IcpFixture::assinar($doc->texto)])->assertSessionHasErrors('papel');
    $this->get("/juridico/casos/{$caso->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('documentos.0.assinantes.0.assinado', true));
});

it('UC-JURC-07 · prazo processual em dias úteis com o recesso e administrativo em dias corridos; marcar cumprido', function () {
    $caso = jrCasoAbrir($this, ['dossie']);
    $this->post("/juridico/casos/{$caso->id}/prazos", ['tipo' => 'processual', 'descricao' => 'Réplica', 'inicio' => '2026-12-04', 'dias' => 15])->assertSessionHasNoErrors();
    $this->post("/juridico/casos/{$caso->id}/prazos", ['tipo' => 'administrativo', 'descricao' => 'Recurso ao CRPS', 'inicio' => '2026-12-02', 'dias' => 30])->assertSessionHasNoErrors();
    $prazos = Prazo::query()->where('caso_id', $caso->id)->orderBy('id')->get();
    expect($prazos->map(fn (Prazo $p) => [$p->contagem, $p->vence_em->toDateString()])->all())->toBe([['uteis', '2027-01-27'], ['corridos', '2027-01-04']]);

    $this->post("/juridico/casos/{$caso->id}/prazos/{$prazos[1]->id}/cumprir")->assertRedirect();
    expect($prazos[1]->fresh()->cumprido_em)->not->toBeNull();

    // A caixa destaca o próximo prazo aberto.
    $this->get('/juridico')->assertInertia(fn (AssertableInertia $p) => $p->where('casos.0.proximo_prazo', '2027-01-27'));
    $this->post("/juridico/casos/{$caso->id}/prazos", ['tipo' => 'eleitoral', 'descricao' => 'x', 'inicio' => '2026-12-02', 'dias' => 5])->assertSessionHasErrors('tipo');
});

it('UC-JURC-08 · situação e tipo do caso mudam e ficam no registro de acesso', function () {
    $caso = jrCasoAbrir($this, ['dossie']);
    $this->post("/juridico/casos/{$caso->id}/situacao", ['tipo' => 'bpc', 'situacao' => 'em_andamento'])->assertRedirect()->assertSessionHasNoErrors();
    expect($caso->fresh()->situacao)->toBe('em_andamento')->and($caso->fresh()->tipo)->toBe('bpc')
        ->and(Acesso::query()->where('caso_id', $caso->id)->where('acao', 'caso_alterado')->value('detalhes'))->toBe(['campos' => ['tipo', 'situacao']]);
    $this->post("/juridico/casos/{$caso->id}/situacao", ['tipo' => 'bpc', 'situacao' => 'ganho'])->assertSessionHasErrors('situacao');
});

it('UC-JURC-09 · o simulador LC 142 do Direitos roda sobre o CNIS do caso, só com o CNIS liberado e lido', function () {
    $caso = jrCasoAbrir($this, ['cnis']);
    $this->get("/juridico/casos/{$caso->id}?sexo=F&deficiencia[]=4")->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('simulacao.erro', 'Leia o CNIS antes de simular.'));

    $this->post("/juridico/casos/{$caso->id}/cnis", ['texto' => CnisFixture::texto()])->assertSessionHasNoErrors();
    $this->get("/juridico/casos/{$caso->id}?sexo=F&idade=50&deficiencia[]=4")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('simulacao.meses_com_deficiencia', 264)
        ->where('simulacao.meses_sem_deficiencia', 126)
        ->where('simulacao.graus.0.grau', 'grave')
        ->where('simulacao.graus.0.apurado_meses', 348)
        ->where('simulacao.deficiencia', [4]));
    $this->get("/juridico/casos/{$caso->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('simulacao', null));
    $this->get("/juridico/casos/{$caso->id}?sexo=Z")->assertInertia(fn (AssertableInertia $p) => $p->has('simulacao.erro'));
});