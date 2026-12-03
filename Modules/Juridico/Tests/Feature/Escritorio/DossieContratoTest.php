<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-019
// Cobre UC-ESCDOS-00..05 (resources/js/Pages/Juridico/EscritorioDossie.casos.md).

use App\Contact;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Dossie;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Entities\ProvaQuesito;
use Modules\Juridico\Entities\Quesito;
use Modules\Juridico\Services\Dossie\GeradorDoDossie;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Dossiê da perícia em PDF (AdvPerícia · US-JURIDICO-019 · ADR 0468): só prova ACEITA pelo advogado entra na prévia e
 * no PDF; gerar exige a revisão obrigatória, grava jr_dossies (versão nova, hash do PDF) e o registro de acesso;
 * empresa 98 nunca vê nem gera o dossiê da 99 (ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('jr_dossies') || ! Schema::hasColumn('jr_provas', 'sha256')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico do lote J2 (ADR 0358).');
    }
    Storage::fake((string) config('juridico.disco'));
    config(['juridico.quesitos_por_beneficio.aposentadoria_pcd' => ['fixture_dossie']]);

    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE_ESCRITORIO]);

    $this->adv = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->adv99 = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededSupportClientTenant());
    $this->perfil = J::advogado($this->adv, '40001');
    $this->perfil99 = J::advogado($this->adv99, '40002');

    $this->caso = jrDosCaso($this->b98, $this->perfil->id, (int) $this->adv->id, 'Cliente Dossie 98');
    $this->caso99 = jrDosCaso($this->b99, $this->perfil99->id, (int) $this->adv99->id, 'Cliente Dossie 99');
    $this->url = '/juridico/escritorio/casos/'.$this->caso->id.'/dossie';
});

/** Caso do escritório com um cliente inventado (contacts) na empresa dada. */
function jrDosCaso(int $biz, int $advogadoId, int $userId, string $nome): Caso
{
    $cliente = new Contact();
    $cliente->business_id = $biz;
    $cliente->type = 'customer';
    $cliente->name = $nome;
    $cliente->contact_status = 'active';
    $cliente->created_by = $userId;
    $cliente->save();

    // SUPERADMIN: fixture grava em duas empresas; o escopo é provado nos asserts.
    return Caso::withoutGlobalScopes()->create([
        'business_id' => $biz, 'origem' => Caso::ORIGEM_ESCRITORIO, 'advogado_id' => $advogadoId, 'contact_id' => (int) $cliente->id,
        'tipo' => 'aposentadoria_pcd', 'beneficio_alvo' => 'aposentadoria_pcd', 'situacao' => 'novo',
    ]);
}

/** Uma prova aceita (com arquivo de imagem no disco fake), uma pendente, dois quesitos e as ligações. */
function jrDosProvas($t): array
{
    // PNG 1×1 inventado: anexo de imagem do dossiê.
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    $caminho = 'juridico/provas/'.$t->b98.'/'.$t->caso->id.'/laudo-fixture.png';
    Storage::disk((string) config('juridico.disco'))->put($caminho, $png);

    $aceita = Prova::query()->create([
        'business_id' => $t->b98, 'caso_id' => $t->caso->id, 'tipo' => 'laudo', 'titulo' => 'Laudo aceito fixture', 'origem' => 'escritorio',
        'data_documento' => '2025-03-10', 'arquivo' => $caminho, 'sha256' => hash('sha256', $png),
        'leitura' => 'conferida', 'conferida_por' => (int) $t->adv->id, 'conferida_em' => now(),
    ]);
    $pendente = Prova::query()->create([
        'business_id' => $t->b98, 'caso_id' => $t->caso->id, 'tipo' => 'exame', 'titulo' => 'Rascunho pendente fixture', 'origem' => 'escritorio',
        'texto_lido' => 'Texto lido por OCR, ainda rascunho', 'leitura' => 'lida',
    ]);
    $q1 = Quesito::query()->create(['modelo' => 'fixture_dossie', 'codigo' => 'D1', 'texto' => 'Quesito um', 'origem' => 'cnj', 'ordem' => 1]);
    $q2 = Quesito::query()->create(['modelo' => 'fixture_dossie', 'codigo' => 'D2', 'texto' => 'Quesito dois', 'origem' => 'cnj', 'ordem' => 2]);
    $ligar = fn (Prova $p, Quesito $q, string $forca) => ProvaQuesito::query()->create([
        'business_id' => $t->b98, 'prova_id' => $p->id, 'quesito_id' => $q->id, 'forca' => $forca, 'registrado_por' => (int) $t->adv->id,
    ]);
    // A pendente é forte no D1, mas não foi aceita: no dossiê o D1 fica sem prova.
    $ligar($pendente, $q1, 'forte');
    $ligar($aceita, $q2, 'parcial');

    return [$aceita, $pendente];
}

/** As quatro confirmações da revisão obrigatória. */
function jrDosRevisao(): array
{
    return ['conferi_leituras' => '1', 'conferi_dados' => '1', 'tirei_terceiros' => '1', 'assumo_conteudo' => '1'];
}

it('UC-ESCDOS-00 · a prévia mostra só prova aceita, recalcula a matriz sem a pendente e registra o acesso', function () {
    J::como($this, $this->adv);
    [$aceita] = jrDosProvas($this);

    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Juridico/EscritorioDossie')
        ->where('caso.id', (int) $this->caso->id)
        ->where('versoes', [])
        ->has('revisao', 4)
        ->loadDeferredProps(function (AssertableInertia $r) use ($aceita) {
            $previa = $r->toArray()['props']['previa'];
            expect(array_column($previa['provas'], 'titulo'))->toBe(['Laudo aceito fixture'])
                ->and($previa['provas'][0]['numero'])->toBe(1)
                ->and($previa['provas'][0]['id'])->toBe((int) $aceita->id)
                ->and($previa['provas'][0])->not->toHaveKey('arquivo')
                ->and($previa['provas'][0]['tem_arquivo'])->toBeTrue()
                ->and($previa['caso']['cliente'])->toBe('Cliente Dossie 98')
                ->and(array_column($previa['matriz'], 'situacao', 'codigo'))->toBe(['D1' => 'lacuna', 'D2' => 'parcial'])
                ->and($previa['resumo']['provas_fora'])->toBe(1)
                ->and($previa['resumo']['lacunas'])->toBe(['D1'])
                ->and(json_encode($previa))->not->toContain('Rascunho pendente fixture')
                ->and(json_encode($previa))->not->toContain('Texto lido por OCR');
        }));

    expect(Acesso::query()->where('caso_id', $this->caso->id)->where('acao', 'dossie_visto')->count())->toBe(1);
});

it('UC-ESCDOS-01 · sem a revisão obrigatória completa, não gera e não grava nada', function () {
    J::como($this, $this->adv);
    jrDosProvas($this);

    $this->post($this->url, [])->assertSessionHasErrors(['conferi_leituras', 'conferi_dados', 'tirei_terceiros', 'assumo_conteudo']);
    $this->post($this->url, ['conferi_leituras' => '1', 'conferi_dados' => '1', 'tirei_terceiros' => '1'])->assertSessionHasErrors('assumo_conteudo');

    expect(Dossie::query()->where('caso_id', $this->caso->id)->count())->toBe(0)
        ->and(Acesso::query()->where('caso_id', $this->caso->id)->where('acao', 'exportado')->count())->toBe(0);
});

it('UC-ESCDOS-02 · gerar grava a versão com o hash do PDF salvo e o registro; gerar de novo cria a versão 2', function () {
    J::como($this, $this->adv);
    jrDosProvas($this);
    $disco = Storage::disk((string) config('juridico.disco'));

    $this->post($this->url, jrDosRevisao())->assertRedirect()->assertSessionHasNoErrors();
    $v1 = Dossie::query()->where('caso_id', $this->caso->id)->sole();
    $arquivo = GeradorDoDossie::caminho($this->caso, 1);

    expect($v1->versao)->toBe(1)
        ->and((int) $v1->business_id)->toBe($this->b98)
        ->and($v1->gerado_por)->toBe((int) $this->adv->id)
        ->and($v1->paginas)->toBeGreaterThanOrEqual(2)
        ->and($disco->exists($arquivo))->toBeTrue()
        ->and(substr((string) $disco->get($arquivo), 0, 5))->toBe('%PDF-')
        ->and($v1->hash)->toBe(hash('sha256', (string) $disco->get($arquivo)));

    $registro = Acesso::query()->where('caso_id', $this->caso->id)->where('acao', 'exportado')->sole();
    expect($registro->detalhes['formato'])->toBe('dossie_pdf')
        ->and($registro->detalhes['versao'])->toBe(1)
        ->and($registro->detalhes['hash'])->toBe($v1->hash)
        ->and($registro->detalhes['provas'])->toBe(1)
        ->and($registro->user_id)->toBe((int) $this->adv->id);

    $this->post($this->url, jrDosRevisao())->assertSessionHasNoErrors();
    expect(Dossie::query()->where('caso_id', $this->caso->id)->orderBy('versao')->pluck('versao')->all())->toBe([1, 2])
        ->and($disco->exists(GeradorDoDossie::caminho($this->caso, 2)))->toBeTrue();
});

it('UC-ESCDOS-03 · baixar uma versão entrega o PDF e grava o download no registro', function () {
    J::como($this, $this->adv);
    jrDosProvas($this);
    $this->post($this->url, jrDosRevisao())->assertSessionHasNoErrors();
    $v1 = Dossie::query()->where('caso_id', $this->caso->id)->sole();

    $resp = $this->get($this->url.'/'.$v1->id.'/pdf')->assertOk();
    expect((string) $resp->headers->get('content-type'))->toContain('application/pdf')
        ->and(Acesso::query()->where('caso_id', $this->caso->id)->where('acao', 'documento_baixado')->sole()->detalhes['dossie_id'])->toBe((int) $v1->id);
});

it('UC-ESCDOS-04 · a 98 não vê, não gera nem baixa o dossiê da 99, e a 99 não baixa o da 98', function () {
    J::como($this, $this->adv);
    jrDosProvas($this);
    $this->post($this->url, jrDosRevisao())->assertSessionHasNoErrors();
    $v1 = Dossie::query()->where('caso_id', $this->caso->id)->sole();
    $url99 = '/juridico/escritorio/casos/'.$this->caso99->id.'/dossie';

    $this->get($url99)->assertNotFound();
    $this->post($url99, jrDosRevisao())->assertNotFound();
    // SUPERADMIN: confere a tabela das duas empresas para provar que nada foi gravado na 99.
    expect(Dossie::withoutGlobalScopes()->where('caso_id', $this->caso99->id)->count())->toBe(0);

    J::como($this, $this->adv99);
    $this->get($this->url)->assertNotFound();
    $this->get($this->url.'/'.$v1->id.'/pdf')->assertNotFound();
    $this->get($url99.'/'.$v1->id.'/pdf')->assertNotFound();
    // SUPERADMIN: nenhum registro de acesso da 99 no caso da 98.
    expect(Acesso::withoutGlobalScopes()->where('business_id', $this->b99)->where('caso_id', $this->caso->id)->count())->toBe(0);
});

it('UC-ESCDOS-05 · a versão gerada só se inclui: mudar ou apagar é recusado', function () {
    J::como($this, $this->adv);
    jrDosProvas($this);
    $this->post($this->url, jrDosRevisao())->assertSessionHasNoErrors();
    $v1 = Dossie::query()->where('caso_id', $this->caso->id)->sole();

    expect(fn () => $v1->update(['paginas' => 99]))->toThrow(LogicException::class)
        ->and(fn () => $v1->delete())->toThrow(LogicException::class);
});
