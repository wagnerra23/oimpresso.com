<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-016
// Cobre UC-ESPROV-01..05 (resources/js/Pages/Juridico/EscritorioProva.casos.md).

use App\Contact;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Jobs\LerProvaPorOcr;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Services\Provas\LeitorDeProvaAgent;
use Modules\Juridico\Services\Provas\LeituraDaProva;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Leitura das provas por OCR como rascunho, tela "Prova aberta" e conferência do advogado (US-JURIDICO-016 ·
 * ADR 0468 D5). Tenant 98 × 99 (ADR 0358). A IA é falsa (Agent::fake): mede-se o portão (flag desligada por padrão,
 * provedor sem treino, limite de páginas), que o resultado nasce rascunho e cifrado, e que só a conferência libera o
 * texto ao dossiê. Só dados inventados.
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('jr_provas', 'sugestao') || ! Schema::hasColumn('jr_casos', 'origem')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico, incluindo a da leitura por OCR (ADR 0358).');
    }
    Storage::fake((string) config('juridico.disco'));
    config([
        'juridico.ocr.ligado' => false,
        'juridico.ocr.provider' => 'anthropic',
        'juridico.ocr.model' => 'modelo-teste',
        'juridico.ocr.provedores_sem_treino' => ['anthropic'],
        'juridico.ocr.max_paginas' => 10,
    ]);
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE_ESCRITORIO]);

    $this->adv = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->adv99 = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededSupportClientTenant());
    $perfil = J::advogado($this->adv, '31001');
    $perfil99 = J::advogado($this->adv99, '31002');
    $this->caso = jrOcrCaso($this->b98, $perfil->id, (int) $this->adv->id);
    $this->caso99 = jrOcrCaso($this->b99, $perfil99->id, (int) $this->adv99->id);
});

/** Caso do escritório com um cliente inventado na empresa dada. */
function jrOcrCaso(int $biz, int $advogadoId, int $userId): Caso
{
    $cliente = new Contact();
    $cliente->business_id = $biz;
    $cliente->type = 'customer';
    $cliente->name = 'Cliente OCR Fixture '.$biz;
    $cliente->contact_status = 'active';
    $cliente->created_by = $userId;
    $cliente->save();

    // SUPERADMIN: fixture grava em duas empresas; o escopo é provado nos asserts.
    return Caso::withoutGlobalScopes()->create([
        'business_id' => $biz, 'origem' => Caso::ORIGEM_ESCRITORIO, 'advogado_id' => $advogadoId, 'contact_id' => (int) $cliente->id,
        'tipo' => 'aposentadoria_pcd', 'beneficio_alvo' => 'aposentadoria_pcd', 'situacao' => 'novo',
    ]);
}

/** Prova pendente com um "PDF" de N páginas no disco privado da empresa. */
function jrOcrProva(Caso $caso, int $paginas = 1): Prova
{
    $caminho = config('juridico.pasta_provas').'/'.$caso->business_id.'/'.$caso->id.'/fixture-'.uniqid().'.pdf';
    Storage::disk((string) config('juridico.disco'))->put($caminho, '%PDF-1.4 '.str_repeat('<< /Type /Page >> ', $paginas).'<< /Type /Pages >>');

    // SUPERADMIN: fixture grava na empresa do caso.
    return Prova::withoutGlobalScopes()->create([
        'business_id' => $caso->business_id, 'caso_id' => $caso->id, 'tipo' => 'outro', 'titulo' => 'Laudo fixture',
        'origem' => 'escritorio', 'arquivo' => $caminho, 'sha256' => str_repeat('b', 64),
    ]);
}

$resposta = [[
    'texto' => "Paciente fixture, acompanhada desde março de 2025.\nDiagnóstico: fibromialgia (CID-10 M79.7).",
    'tipo' => 'laudo',
    'data' => '2025-03-12',
    'especialidade' => 'Reumatologia',
    'cid' => 'M79.7',
    'trechos' => [
        ['rotulo' => 'Início do acompanhamento', 'citacao' => 'março de 2025'],
        ['rotulo' => 'Diagnóstico', 'citacao' => 'fibromialgia (CID-10 M79.7)'],
        ['rotulo' => 'Inventado', 'citacao' => 'incapaz para todo trabalho'], // não está no texto: descartado
    ],
    'opiniao' => 'prova forte', // fora do schema: não passa
]];

it('UC-ESPROV-01 · OCR desligado não enfileira; ligado, o job vai à fila com a empresa e a prova', function () {
    Queue::fake();
    J::como($this, $this->adv);
    $url = '/juridico/escritorio/casos/'.$this->caso->id.'/provas';

    $this->post($url, ['arquivo' => UploadedFile::fake()->create('a.pdf', 20, 'application/pdf'), 'tipo' => 'laudo', 'titulo' => 'Sem OCR'])->assertSessionHasNoErrors();
    Queue::assertNothingPushed();
    expect(Prova::query()->where('titulo', 'Sem OCR')->value('leitura'))->toBe('pendente');

    config(['juridico.ocr.ligado' => true]);
    $this->post($url, ['arquivo' => UploadedFile::fake()->create('b.pdf', 20, 'application/pdf'), 'tipo' => 'laudo', 'titulo' => 'Com OCR'])->assertSessionHasNoErrors();
    $id = (int) Prova::query()->where('titulo', 'Com OCR')->value('id');
    Queue::assertPushed(LerProvaPorOcr::class, fn (LerProvaPorOcr $j) => $j->businessId === $this->b98 && $j->provaId === $id);
    Queue::assertPushed(LerProvaPorOcr::class, 1);
});

it('UC-ESPROV-02 · a leitura vira rascunho cifrado, sem citação inventada', function () use ($resposta) {
    config(['juridico.ocr.ligado' => true]);
    LeitorDeProvaAgent::fake($resposta);
    $prova = jrOcrProva($this->caso, 2);

    (new LerProvaPorOcr($this->b98, (int) $prova->id))->handle(app(LeituraDaProva::class));
    $prova = Prova::withoutGlobalScopes()->findOrFail($prova->id); // SUPERADMIN: leitura do resultado do job.
    $sug = app(LeituraDaProva::class)->sugestao($prova);

    expect($prova->leitura)->toBe('lida')
        ->and($prova->conferida_em)->toBeNull()
        ->and($prova->texto_lido)->toContain('fibromialgia')
        ->and($sug['tipo'])->toBe('laudo')
        ->and($sug['data'])->toBe('2025-03-12')
        ->and($sug['paginas'])->toBe(2)
        ->and(array_column($sug['trechos'], 'rotulo'))->toBe(['Início do acompanhamento', 'Diagnóstico'])
        ->and(json_encode($sug))->not->toContain('prova forte')
        ->and(LeituraDaProva::textoParaDossie($prova))->toBeNull();

    $cru = DB::table('jr_provas')->where('id', $prova->id)->first(['texto_lido', 'sugestao']);
    expect(str_contains((string) $cru->texto_lido, 'fibromialgia'))->toBeFalse()
        ->and(str_contains((string) $cru->sugestao, 'Reumatologia'))->toBeFalse();
    // SUPERADMIN: sem sessão neste trecho; a empresa é filtrada à mão.
    expect(Acesso::withoutGlobalScopes()->where('business_id', $this->b98)->where('caso_id', $this->caso->id)->where('acao', 'prova_lida_ocr')->count())->toBe(1);

    // A empresa vem do job: prova da 98 lida "pela 99" não é tocada.
    $outra = jrOcrProva($this->caso);
    app(LeituraDaProva::class)->ler($this->b99, (int) $outra->id);
    expect(Prova::withoutGlobalScopes()->findOrFail($outra->id)->leitura)->toBe('pendente'); // SUPERADMIN: idem.
});

it('UC-ESPROV-02 · fora da lista de provedores ou acima do limite de páginas, a leitura falha sem chamar a IA', function () {
    config(['juridico.ocr.ligado' => true]);
    // Fake novo e limpo: este caso prova que NENHUM prompt sai (o teste acima já gravou um).
    // Provedor fora da lista: falha antes de mandar o documento.
    LeitorDeProvaAgent::fake([])->preventStrayPrompts();
    config(['juridico.ocr.provedores_sem_treino' => ['outro']]);
    $fora = jrOcrProva($this->caso);
    app(LeituraDaProva::class)->ler($this->b98, (int) $fora->id);
    // Acima do limite de páginas: idem.
    config(['juridico.ocr.provedores_sem_treino' => ['anthropic'], 'juridico.ocr.max_paginas' => 10]);
    $grande = jrOcrProva($this->caso, 11);
    app(LeituraDaProva::class)->ler($this->b98, (int) $grande->id);
    LeitorDeProvaAgent::assertNeverPrompted();

    // SUPERADMIN: leitura dos resultados.
    expect(Prova::withoutGlobalScopes()->findOrFail($fora->id)->leitura)->toBe('falhou')
        ->and(Prova::withoutGlobalScopes()->findOrFail($grande->id)->leitura)->toBe('falhou');
});

it('UC-ESPROV-03 · a prova aberta mostra o rascunho e grava o acesso; outra empresa → 404', function () use ($resposta) {
    config(['juridico.ocr.ligado' => true]);
    LeitorDeProvaAgent::fake($resposta);
    $prova = jrOcrProva($this->caso);
    app(LeituraDaProva::class)->ler($this->b98, (int) $prova->id);

    J::como($this, $this->adv);
    $url = '/juridico/escritorio/casos/'.$this->caso->id.'/provas/'.$prova->id;
    $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Juridico/EscritorioProva')
        ->where('prova.leitura', 'lida')
        ->where('prova.sugestao.cid', 'M79.7')
        ->where('prova.sugestao.trechos.0.n', 1)
        ->where('ocr_ligado', true));
    expect(Acesso::query()->where('caso_id', $this->caso->id)->where('acao', 'prova_aberta')->count())->toBe(1);

    // Prova da 98 pelo caso da 99, e o advogado da 99 abrindo a da 98.
    $this->get('/juridico/escritorio/casos/'.$this->caso99->id.'/provas/'.$prova->id)->assertNotFound();
    J::como($this, $this->adv99);
    $this->get($url)->assertNotFound();
});

it('UC-ESPROV-04 · conferir libera o texto ao dossiê, guarda quem e quando e a sugestão; não confere duas vezes', function () use ($resposta) {
    config(['juridico.ocr.ligado' => true]);
    LeitorDeProvaAgent::fake($resposta);
    $prova = jrOcrProva($this->caso);
    app(LeituraDaProva::class)->ler($this->b98, (int) $prova->id);
    $url = '/juridico/escritorio/casos/'.$this->caso->id.'/provas/'.$prova->id.'/conferir';

    J::como($this, $this->adv99);
    $this->post($url, ['tipo' => 'laudo'])->assertNotFound();

    J::como($this, $this->adv);
    $this->post($url, ['tipo' => 'inventado'])->assertSessionHasErrors('tipo');
    $this->post($url, ['tipo' => 'laudo', 'data_documento' => '2025-03-12', 'texto' => 'Texto corrigido pelo advogado.'])->assertSessionHasNoErrors();

    $conferida = $prova->fresh();
    expect($conferida->leitura)->toBe('conferida')
        ->and($conferida->conferida_por)->toBe((int) $this->adv->id)
        ->and($conferida->conferida_em)->not->toBeNull()
        ->and($conferida->tipo)->toBe('laudo')
        ->and($conferida->data_documento?->toDateString())->toBe('2025-03-12')
        ->and(LeituraDaProva::textoParaDossie($conferida))->toBe('Texto corrigido pelo advogado.')
        ->and(app(LeituraDaProva::class)->sugestao($conferida)['cid'])->toBe('M79.7');
    $acesso = Acesso::query()->where('caso_id', $this->caso->id)->where('acao', 'prova_conferida')->firstOrFail();
    expect($acesso->detalhes['corrigidos'])->toEqualCanonicalizing(['tipo', 'data_documento', 'texto'])
        ->and(json_encode($acesso->detalhes))->not->toContain('corrigido pelo advogado');

    $this->post($url, ['tipo' => 'laudo'])->assertSessionHasErrors('tipo');
});

it('UC-ESPROV-05 · ler de novo: falhou volta à fila com o OCR ligado; desligado ou conferida, recusa', function () {
    Queue::fake();
    $prova = jrOcrProva($this->caso);
    $prova->forceFill(['leitura' => 'falhou'])->save();
    J::como($this, $this->adv);
    $url = '/juridico/escritorio/casos/'.$this->caso->id.'/provas/'.$prova->id.'/ler';

    $this->post($url)->assertSessionHasErrors('leitura');
    Queue::assertNothingPushed();

    config(['juridico.ocr.ligado' => true]);
    $this->post($url)->assertSessionHasNoErrors();
    expect($prova->fresh()->leitura)->toBe('pendente');
    Queue::assertPushed(LerProvaPorOcr::class, fn (LerProvaPorOcr $j) => $j->businessId === $this->b98 && $j->provaId === (int) $prova->id);

    $prova->forceFill(['leitura' => 'conferida'])->save();
    $this->post($url)->assertSessionHasErrors('leitura');
});
