<?php

declare(strict_types=1);
// @covers-us US-CAPT-012

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Prompts\AgentPrompt;
use Modules\Captacao\Ai\Agents\ExtrairEditaisAgent;
use Modules\Captacao\Entities\EditalDoCatalogo;
use Modules\Captacao\Entities\PaginaDeEditais;
use Modules\Captacao\Services\LeitorDeEditais;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato do ROBÔ DE EDITAIS (ADR 0504 D4): página oficial lida, Jana extraindo os editais (dublê,
 * Agent::fake), edital novo PENDENTE, página sem mudança não chama a IA, decisão humana não é
 * sobrescrita, erro da página registrado, e o catálogo sem business_id (contrato global).
 * Páginas e editais fictícios em domínio .test; nenhuma chamada de rede real.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
const ROBO_URL = 'https://editais.exemplo.test/abertos';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS (ADR 0358).');
    }
    foreach (['captacao_editais_paginas', 'captacao_editais_catalogo'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — migrations do Modules/Captacao não rodaram.");
        }
    }
    config(['captacao.robo_editais.ligado' => true]);
    $this->pagina = PaginaDeEditais::cadastrar('Página fictícia de editais', ROBO_URL.'?t='.uniqid());
});

function roboPagina(string $corpo = 'Edital 01/2027 aberto'): string
{
    $html = '<html><script>var x=1;</script><body><h1>Editais</h1><p>'.$corpo.'</p><a href="/edital-01.pdf">Edital 01/2027</a></body></html>';
    Http::fake(['editais.exemplo.test/*' => Http::response($html)]);

    return $html;
}

function roboEdital(array $extra = []): array
{
    return ['editais' => [array_merge([
        'titulo' => 'Edital 01/2027 — Fomento a projetos sociais',
        'orgao' => 'Secretaria Fictícia',
        'numero_edital' => '01/2027',
        'inscricao_de' => '2027-01-05',
        'inscricao_ate' => '2027-02-10',
        'link' => '/edital-01.pdf',
        'areas' => ['assistência social'],
        'abrangencia' => 'SC',
        'valor_maximo' => 50000,
        'resumo' => 'null',
    ], $extra)]];
}

it('ADR 0504 · o comando do robô está registrado no Artisan', function () {
    $this->assertArrayHasKey('captacao:editais-ler', Artisan::all());
});

it('ADR 0504 · lê a página, a Jana extrai e o edital entra pendente com link absoluto', function () {
    roboPagina();
    ExtrairEditaisAgent::fake([roboEdital()]);

    $r = app(LeitorDeEditais::class)->ler($this->pagina);

    expect($r)->toBe(['situacao' => 'lida', 'novos' => 1]);
    $e = EditalDoCatalogo::query()->where('pagina_id', $this->pagina->id)->sole();
    expect($e->situacao)->toBe(EditalDoCatalogo::PENDENTE)
        ->and($e->origem)->toBe(EditalDoCatalogo::ROBO)
        ->and($e->link)->toBe('https://editais.exemplo.test/edital-01.pdf')
        ->and($e->inscricao_ate?->format('Y-m-d'))->toBe('2027-02-10')
        ->and($e->resumo)->toBeNull()
        ->and(EditalDoCatalogo::query()->publicados()->whereKey($e->id)->exists())->toBeFalse();

    // O texto enviado à IA tem o link entre parênteses e não tem o script.
    ExtrairEditaisAgent::assertPrompted(fn (AgentPrompt $p) => str_contains($p->prompt, '(https://editais.exemplo.test/edital-01.pdf)')
        && ! str_contains($p->prompt, 'var x=1'));
});

it('ADR 0504 · página com o mesmo texto não chama a IA de novo', function () {
    // Página já lida com este mesmo texto (o hash é o que o leitor grava depois de chamar a IA).
    $html = roboPagina();
    $this->pagina->update(['ultimo_hash' => hash('sha256', LeitorDeEditais::textoDaPagina($html, $this->pagina->url))]);
    ExtrairEditaisAgent::fake([])->preventStrayPrompts();

    $r = app(LeitorDeEditais::class)->ler($this->pagina->fresh());

    expect($r)->toBe(['situacao' => 'sem_mudanca', 'novos' => 0]);
    ExtrairEditaisAgent::assertNeverPrompted();
});

it('ADR 0504 · releitura não desfaz a decisão humana nem duplica o edital', function () {
    roboPagina('versão 1');
    ExtrairEditaisAgent::fake([roboEdital()]);
    app(LeitorDeEditais::class)->ler($this->pagina);
    $e = EditalDoCatalogo::query()->where('pagina_id', $this->pagina->id)->sole();
    $e->update(['situacao' => EditalDoCatalogo::PUBLICADO, 'titulo' => 'Título conferido pela equipe']);

    roboPagina('versão 2');
    ExtrairEditaisAgent::fake([roboEdital(['titulo' => 'Título que a IA mudou'])]);
    $r = app(LeitorDeEditais::class)->ler($this->pagina->fresh());

    expect($r['novos'])->toBe(0)
        ->and(EditalDoCatalogo::query()->where('pagina_id', $this->pagina->id)->count())->toBe(1)
        ->and($e->fresh()->titulo)->toBe('Título conferido pela equipe')
        ->and($e->fresh()->situacao)->toBe(EditalDoCatalogo::PUBLICADO);
});

it('ADR 0504 · erro da página fica registrado e não chama a IA', function () {
    Http::fake(['editais.exemplo.test/*' => Http::response('não encontrado', 404)]);
    ExtrairEditaisAgent::fake([])->preventStrayPrompts();

    $r = app(LeitorDeEditais::class)->ler($this->pagina);

    expect($r)->toBe(['situacao' => 'erro', 'novos' => 0])
        ->and($this->pagina->fresh()->ultimo_erro)->toBe('HTTP 404')
        ->and($this->pagina->fresh()->ultimo_hash)->toBeNull();
    ExtrairEditaisAgent::assertNeverPrompted();
});

it('ADR 0504 · item sem título é descartado', function () {
    roboPagina();
    ExtrairEditaisAgent::fake([['editais' => [['titulo' => '  ', 'link' => '/x.pdf']]]]);

    expect(app(LeitorDeEditais::class)->ler($this->pagina)['novos'])->toBe(0);
});

it('ADR 0504 · o catálogo e as páginas não têm business_id (contrato global da 0093)', function () {
    expect(Schema::hasColumn('captacao_editais_catalogo', 'business_id'))->toBeFalse()
        ->and(Schema::hasColumn('captacao_editais_paginas', 'business_id'))->toBeFalse();

    $contrato = json_decode((string) file_get_contents(base_path('governance/multi-tenant-global-model-contract.json')), true);
    expect($contrato['models'])->toHaveKeys([
        'Modules/Captacao/Entities/EditalDoCatalogo.php',
        'Modules/Captacao/Entities/PaginaDeEditais.php',
    ]);
});

it('ADR 0504 · robô desligado não lê página', function () {
    config(['captacao.robo_editais.ligado' => false]);
    Http::fake();
    ExtrairEditaisAgent::fake([])->preventStrayPrompts();

    $this->artisan('captacao:editais-ler')->assertSuccessful();

    Http::assertNothingSent();
});
