<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-017
// Cobre UC-ESQUE-00..04 e UC-ESQUE-07 (resources/js/Pages/Juridico/EscritorioQuesitos.casos.md).

use App\Contact;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Entities\ProvaQuesito;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Services\PainelDoCaso;
use Modules\Juridico\Services\Quesitos\CompletudePorBeneficio;
use Modules\Juridico\Services\Quesitos\SugestaoDaMatriz;
use Modules\Juridico\Services\Quesitos\SugestaoMatrizAgent;
use Modules\Juridico\Services\Quesitos\SugestoesDaMatriz;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Quesitos e sugestão da IA na matriz (AdvPerícia · US-JURIDICO-017 · ADR 0468 D4/D5): catálogo global com uso da
 * própria empresa, IA desligada por padrão, rascunho até o aceite, saída da IA tratada como não confiável, completude
 * por benefício só com prova forte aceita. Isolamento 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('jr_sugestoes_matriz') || ! Schema::hasTable('jr_quesitos')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico do lote J2, incluindo j2_matriz_lacunas (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE_ESCRITORIO]);

    $this->adv = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->adv99 = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededSupportClientTenant());
    $this->perfil = J::advogado($this->adv, '31001');
    $this->perfil99 = J::advogado($this->adv99, '31002');

    $this->caso = jrQsCaso($this->b98, $this->perfil->id, (int) $this->adv->id, 'Cliente Quesitos 98');
    $this->caso99 = jrQsCaso($this->b99, $this->perfil99->id, (int) $this->adv99->id, 'Cliente Quesitos 99');
    $this->pcd = app(PainelDoCaso::class)->quesitosDoBeneficio('aposentadoria_pcd')->keyBy('codigo');
});

/** Caso do escritório (benefício PcD) com um cliente inventado na empresa dada. */
function jrQsCaso(int $biz, int $advogadoId, int $userId, string $nome): Caso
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

/** Prova na empresa e caso dados (fixture cross-tenant). */
function jrQsProva(int $biz, int $casoId, string $tipo, string $titulo, array $extra = []): Prova
{
    // SUPERADMIN: fixture grava prova em duas empresas para provar o isolamento.
    return Prova::withoutGlobalScopes()->create(['business_id' => $biz, 'caso_id' => $casoId, 'tipo' => $tipo, 'titulo' => $titulo, 'origem' => 'escritorio'] + $extra);
}

it('UC-ESQUE-00 · catálogo por modelo com uso e tipos de prova só da própria empresa', function () {
    $laudo = jrQsProva($this->b98, $this->caso->id, 'laudo', 'Laudo mobilidade');
    ProvaQuesito::query()->create(['business_id' => $this->b98, 'prova_id' => $laudo->id, 'quesito_id' => $this->pcd['D06']->id, 'forca' => 'forte', 'registrado_por' => (int) $this->adv->id]);
    J::como($this, $this->adv);
    // Com a sessão da 98, o escopo global conta só os casos dela (o 99 também é PcD e não pode entrar).
    $casosPcd98 = Caso::query()->where('origem', Caso::ORIGEM_ESCRITORIO)->whereIn('beneficio_alvo', ['aposentadoria_pcd', 'bpc'])->count();
    expect(Caso::query()->whereKey($this->caso99->id)->exists())->toBeFalse();
    $this->get('/juridico/escritorio/quesitos')->assertOk()->assertInertia(function (AssertableInertia $p) use ($casosPcd98) {
        $p->component('Juridico/EscritorioQuesitos');
        $modelos = collect($p->toArray()['props']['modelos'])->keyBy('modelo');
        expect($modelos->keys()->sort()->values()->all())->toBe(['bpc', 'incapacidade', 'pcd'])
            ->and(count($modelos['pcd']['quesitos']))->toBe(10)
            ->and($modelos['pcd']['casos'])->toBe($casosPcd98)
            ->and($modelos['pcd']['origens'])->toBe(['guia']);
        $d06 = collect($modelos['pcd']['quesitos'])->firstWhere('codigo', 'D06');
        expect($d06['tipos_que_respondem'])->toContain(config('juridico.tipos_prova')['laudo']);
    });

    // A 99 vê o mesmo catálogo, mas nenhum tipo vindo das ligações da 98.
    J::como($this, $this->adv99);
    $this->get('/juridico/escritorio/quesitos')->assertOk()->assertInertia(function (AssertableInertia $p) {
        $pcd = collect($p->toArray()['props']['modelos'])->firstWhere('modelo', 'pcd');
        expect(collect($pcd['quesitos'])->firstWhere('codigo', 'D06')['tipos_que_respondem'])->toBe([]);
    });
});

it('UC-ESQUE-01 · sugestão da IA desligada: 404 e nada gravado', function () {
    config(['juridico.ia_sugestao_matriz' => false]);
    jrQsProva($this->b98, $this->caso->id, 'laudo', 'Laudo');
    J::como($this, $this->adv);

    $this->post('/juridico/escritorio/casos/'.$this->caso->id.'/matriz/sugestoes')->assertNotFound();
    expect(SugestaoDaMatriz::query()->where('caso_id', $this->caso->id)->count())->toBe(0);
});

it('UC-ESQUE-02 · sugestão é rascunho e só aceita prova do caso, quesito do benefício e força conhecida', function () {
    config(['juridico.ia_sugestao_matriz' => true]);
    $laudo = jrQsProva($this->b98, $this->caso->id, 'laudo', 'Laudo mobilidade', ['texto_lido' => 'texto de saúde', 'leitura' => 'conferida']);
    $alheia = jrQsProva($this->b99, $this->caso99->id, 'laudo', 'Laudo 99');
    $incap = app(PainelDoCaso::class)->quesitosDoBeneficio('auxilio_incapacidade')->first();

    // Texto lido (dado de saúde) não vai à IA com a flag de texto desligada; com ela, só de prova conferida.
    config(['juridico.ia_sugestao_envia_texto' => false]);
    $servico = app(SugestoesDaMatriz::class);
    expect($servico->entradaDasProvas(collect([$laudo]))[0])->not->toHaveKey('texto');
    config(['juridico.ia_sugestao_envia_texto' => true]);
    expect($servico->entradaDasProvas(collect([$laudo]))[0]['texto'])->toBe('texto de saúde');
    config(['juridico.ia_sugestao_envia_texto' => false]);

    SugestaoMatrizAgent::fake([[
        'sugestoes' => [
            ['prova_id' => $laudo->id, 'quesito_id' => $this->pcd['D06']->id, 'forca' => 'forte', 'motivo' => 'Laudo trata da mobilidade.'],
            ['prova_id' => $alheia->id, 'quesito_id' => $this->pcd['D06']->id, 'forca' => 'forte', 'motivo' => 'prova de outra empresa'],
            ['prova_id' => $laudo->id, 'quesito_id' => $incap->id, 'forca' => 'forte', 'motivo' => 'quesito de outro benefício'],
            ['prova_id' => $laudo->id, 'quesito_id' => $this->pcd['D07']->id, 'forca' => 'certeza', 'motivo' => 'força inventada'],
        ],
    ]]);

    J::como($this, $this->adv);
    $antes = app(PainelDoCaso::class)->montar($this->caso);
    $this->post('/juridico/escritorio/casos/'.$this->caso->id.'/matriz/sugestoes')->assertRedirect();

    $rascunhos = SugestaoDaMatriz::query()->where('caso_id', $this->caso->id)->get();
    expect($rascunhos)->toHaveCount(1)
        ->and($rascunhos->first()->status)->toBe('pendente')
        ->and($rascunhos->first()->quesito_id)->toBe((int) $this->pcd['D06']->id)
        ->and(ProvaQuesito::query()->where('prova_id', $laudo->id)->count())->toBe(0)
        ->and(app(PainelDoCaso::class)->montar($this->caso)['completude'])->toBe($antes['completude']);
});

it('UC-ESQUE-07 · provedor de IA fora da lista dos que não treinam: nenhum dado sai e nada é gravado', function () {
    config(['juridico.ia_sugestao_matriz' => true, 'juridico.ia_sugestao_envia_texto' => true]);
    jrQsProva($this->b98, $this->caso->id, 'laudo', 'Laudo mobilidade', ['texto_lido' => 'texto de saúde', 'leitura' => 'conferida']);
    SugestaoMatrizAgent::fake([])->preventStrayPrompts();
    J::como($this, $this->adv);

    // O caminho com provedor permitido (a IA é chamada e o rascunho é gravado) é o UC-ESQUE-02.
    config(['ai.default' => 'anthropic', 'juridico.ocr.provedores_sem_treino' => ['outro']]);
    $this->post('/juridico/escritorio/casos/'.$this->caso->id.'/matriz/sugestoes')
        ->assertRedirect()
        ->assertSessionHas('status', fn ($st) => $st['success'] === false && str_contains($st['msg'], 'indisponível'));
    SugestaoMatrizAgent::assertNeverPrompted();
    expect(app(SugestoesDaMatriz::class)->provedorPermitido())->toBeFalse()
        ->and(SugestaoDaMatriz::query()->where('caso_id', $this->caso->id)->count())->toBe(0);

    config(['juridico.ocr.provedores_sem_treino' => ['anthropic']]);
    expect(app(SugestoesDaMatriz::class)->provedorPermitido())->toBeTrue();
});

it('UC-ESQUE-03 · aceitar grava a ligação com quem e quando; descartar fica no histórico; a 99 não decide', function () {
    $laudo = jrQsProva($this->b98, $this->caso->id, 'laudo', 'Laudo');
    $s1 = SugestaoDaMatriz::query()->create(['business_id' => $this->b98, 'caso_id' => $this->caso->id, 'prova_id' => $laudo->id, 'quesito_id' => $this->pcd['D06']->id, 'forca' => 'forte', 'motivo' => 'x', 'gerada_por' => (int) $this->adv->id]);
    $s2 = SugestaoDaMatriz::query()->create(['business_id' => $this->b98, 'caso_id' => $this->caso->id, 'prova_id' => $laudo->id, 'quesito_id' => $this->pcd['D07']->id, 'forca' => 'parcial', 'motivo' => 'y', 'gerada_por' => (int) $this->adv->id]);
    $base = '/juridico/escritorio/casos/'.$this->caso->id.'/matriz/sugestoes/';

    J::como($this, $this->adv99);
    $this->post($base.$s1->id.'/aceitar')->assertNotFound();
    expect(ProvaQuesito::query()->withoutGlobalScopes()->where('prova_id', $laudo->id)->count())->toBe(0); // SUPERADMIN: conferência cross-tenant

    J::como($this, $this->adv);
    $this->post($base.$s1->id.'/aceitar')->assertSessionHasNoErrors();
    $s1->refresh();
    $ligacao = ProvaQuesito::query()->where('prova_id', $laudo->id)->sole();
    expect($s1->status)->toBe('aceita')
        ->and($s1->ligacao_id)->toBe((int) $ligacao->id)
        ->and($s1->decidido_por)->toBe((int) $this->adv->id)
        ->and($s1->decidido_em)->not->toBeNull()
        ->and($ligacao->registrado_por)->toBe((int) $this->adv->id)
        ->and($ligacao->forca)->toBe('forte');

    $this->post($base.$s1->id.'/aceitar')->assertSessionHasErrors('sugestao');
    expect(ProvaQuesito::query()->where('prova_id', $laudo->id)->count())->toBe(1);

    $this->post($base.$s2->id.'/descartar')->assertSessionHasNoErrors();
    expect($s2->refresh()->status)->toBe('descartada')
        ->and(ProvaQuesito::query()->where('prova_id', $laudo->id)->count())->toBe(1);
});

it('UC-ESQUE-04 · completude por benefício conta só prova forte aceita', function () {
    $laudo = jrQsProva($this->b98, $this->caso->id, 'laudo', 'Laudo');
    ProvaQuesito::query()->create(['business_id' => $this->b98, 'prova_id' => $laudo->id, 'quesito_id' => $this->pcd['D06']->id, 'forca' => 'forte', 'registrado_por' => (int) $this->adv->id]);
    SugestaoDaMatriz::query()->create(['business_id' => $this->b98, 'caso_id' => $this->caso->id, 'prova_id' => $laudo->id, 'quesito_id' => $this->pcd['D07']->id, 'forca' => 'forte', 'motivo' => 'rascunho', 'gerada_por' => (int) $this->adv->id]);

    $porBeneficio = collect(app(CompletudePorBeneficio::class)->doCaso($this->caso))->keyBy('beneficio');
    expect($porBeneficio['aposentadoria_pcd']['completude'])->toBe(10)
        ->and($porBeneficio['aposentadoria_pcd']['alvo'])->toBeTrue()
        ->and($porBeneficio['bpc']['completude'])->toBe(8)
        ->and($porBeneficio['bpc']['quesitos'])->toBe(12)
        ->and($porBeneficio['auxilio_incapacidade']['completude'])->toBe(0)
        ->and($porBeneficio['auxilio_incapacidade']['quesitos'])->toBe(12);
});
