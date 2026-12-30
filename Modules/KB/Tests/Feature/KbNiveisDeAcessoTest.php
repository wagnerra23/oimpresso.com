<?php

declare(strict_types=1);

use App\Services\Funcoes\FuncoesDaEmpresa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\KB\Entities\KbNode;
use Modules\KB\Services\AcessoDaKb;
use Modules\KB\Services\ArtigosParaOAtendimento;
use Modules\KB\Services\KbRagService;

/**
 * Níveis de acesso da /kb: coluna, regra única e simulação.
 *
 * @covers-us US-KB-016
 *
 * Desligada, ninguém vê nada diferente. Empresa fictícia 98, adversária 99 (ADR 0358).
 */
function kbNivelLimpa(): void
{
    DB::table('empresa_funcoes')->whereIn('business_id', [98, 99])->where('area', AcessoDaKb::AREA)->delete();
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa de MySQL (CI ou CT 100).');
    }
    kbBootstrapSchema();
    kbCreateBusinessRow(98);
    kbCreateBusinessRow(99);
    kbNivelLimpa();
});

afterEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        kbNivelLimpa();
        kbTeardownSchema();
    }
});

function kbNivelNo(int $biz, string $slug, ?string $nivel, string $tipo = 'article', array $mais = []): int
{
    return DB::table('kb_nodes')->insertGetId($mais + ['business_id' => $biz, 'type' => $tipo, 'slug' => $slug, 'title' => "Manual {$slug}", 'excerpt' => 'como trocar a bobina',
        'is_editable' => $tipo === 'article', 'status' => 'ok', 'nivel_acesso' => $nivel, 'tags' => json_encode(['publico']), 'created_at' => '2020-01-02 03:04:05', 'updated_at' => '2020-01-02 03:04:05']);
}

/** Um de cada: da equipe, interno por escrito, artigo sem nível, documento do git sem nível e um valor desconhecido. */
function kbNivelAcervo(int $biz): void
{
    kbNivelNo($biz, "equipe-{$biz}", 'equipe');
    kbNivelNo($biz, "interno-{$biz}", 'interno');
    kbNivelNo($biz, "sem-nivel-{$biz}", null);
    kbNivelNo($biz, "decisao-{$biz}", null, 'adr');
    kbNivelNo($biz, "estranho-{$biz}", 'qualquer');
}

/** @return list<string> */
function kbNivelVe(int $biz, ?App\User $pessoa): array
{
    // SUPERADMIN: teste compara duas empresas, com a empresa na consulta.
    return KbNode::query()->withoutGlobalScopes()->where('business_id', $biz)->acessivelPara($pessoa)->orderBy('slug')->pluck('slug')->all();
}

function kbNivelLiga(int $biz): void
{
    app(FuncoesDaEmpresa::class)->definir($biz, AcessoDaKb::AREA, AcessoDaKb::FUNCAO, true);
}

it('a carga marca como equipe só o artigo da empresa, sem mexer na data, e não repete', function () {
    $migration = require base_path('Modules/KB/Database/Migrations/2026_12_30_100000_add_nivel_acesso_to_kb_nodes.php');
    $artigo = kbNivelNo(98, 'artigo', null);
    $decisao = kbNivelNo(98, 'decisao', null, 'adr');
    $daOutra = kbNivelNo(99, 'artigo', null);

    $migration->down();
    expect(Schema::hasColumn('kb_nodes', 'nivel_acesso'))->toBeFalse();
    $migration->up();

    $nivel = fn (int $id) => DB::table('kb_nodes')->where('id', $id)->value('nivel_acesso');
    expect($nivel($artigo))->toBe('equipe')->and($nivel($daOutra))->toBe('equipe')->and($nivel($decisao))->toBeNull()
        ->and((string) DB::table('kb_nodes')->where('id', $artigo)->value('updated_at'))->toBe('2020-01-02 03:04:05');

    DB::table('kb_nodes')->where('id', $artigo)->update(['nivel_acesso' => 'interno']);
    $migration->up();
    expect($nivel($artigo))->toBe('interno');
});

it('desligada, o nível não esconde nada de ninguém', function () {
    kbNivelAcervo(98);
    $todos = ['decisao-98', 'equipe-98', 'estranho-98', 'interno-98', 'sem-nivel-98'];

    expect(kbNivelVe(98, null))->toBe($todos)
        ->and(kbNivelVe(98, kbActAsUser(98, 981601)))->toBe($todos)
        ->and(kbNivelVe(98, kbActAsUser(98, 981602, ['kb.view'])))->toBe($todos)
        ->and(kbNivelVe(98, kbActAsUser(98, 981603, ['jana.mcp.memory.manage'])))->toBe($todos);

    // E a porta continua a de sempre: só quem gerencia.
    $acesso = app(AcessoDaKb::class);
    expect($acesso->podeLer(kbActAsUser(98, 981602, ['kb.view']), 98))->toBeFalse()
        ->and($acesso->podeLer(kbActAsUser(98, 981604, ['documentacao.interno.ver']), 98))->toBeFalse()
        ->and($acesso->podeLer(kbActAsUser(98, 981603, ['jana.mcp.memory.manage']), 98))->toBeTrue();
});

it('ligada, a equipe lê só o nível equipe e o interno lê tudo; a outra empresa não muda', function () {
    kbNivelAcervo(98);
    kbNivelAcervo(99);
    kbNivelLiga(98);
    $equipe = kbActAsUser(98, 981602, ['kb.view']);
    $interno = kbActAsUser(98, 981604, ['documentacao.interno.ver']);
    $gerente = kbActAsUser(98, 981603, ['jana.mcp.memory.manage']);
    $semNada = kbActAsUser(98, 981601);

    expect(kbNivelVe(98, $equipe))->toBe(['equipe-98'])
        ->and(kbNivelVe(98, $semNada))->toBe(['equipe-98'])
        ->and(kbNivelVe(98, null))->toBe(['equipe-98'])
        ->and(kbNivelVe(98, $interno))->toHaveCount(5)
        ->and(kbNivelVe(98, $gerente))->toHaveCount(5)
        ->and(kbNivelVe(99, null))->toHaveCount(5);

    $acesso = app(AcessoDaKb::class);
    expect($acesso->podeLer($equipe, 98))->toBeTrue()
        ->and($acesso->podeLer($interno, 98))->toBeTrue()
        ->and($acesso->podeLer($semNada, 98))->toBeFalse()
        ->and($acesso->podeLer($equipe, 99))->toBeFalse()
        ->and($acesso->podeLer(null, 98))->toBeFalse();
});

it('a resposta da IA guardada para quem vê tudo não serve para a equipe', function () {
    $chave = new ReflectionMethod(KbRagService::class, 'perfilNaEmpresa');
    $rag = new KbRagService;
    $equipe = kbActAsUser(98, 981602, ['kb.view']);
    $antes = $chave->invoke($rag, $equipe, 98);
    kbNivelLiga(98);

    expect($chave->invoke($rag, $equipe, 98))->not->toBe($antes)
        ->and($chave->invoke($rag, $equipe, 99))->toBe($antes);
});

it('o atendimento, sem pessoa, só usa artigo da equipe quando ligada', function () {
    $equipe = kbNivelNo(98, 'da-equipe', 'equipe');
    $interno = kbNivelNo(98, 'interno', null);
    $artigos = app(ArtigosParaOAtendimento::class);
    $ids = fn (array $lista) => collect($lista)->pluck('id')->sort()->values()->all();

    expect($ids($artigos->paraOCliente(98, 'trocar bobina')))->toBe([$equipe, $interno])
        ->and($ids($artigos->paraRever(98, 1)))->toBe([$equipe, $interno])
        ->and($artigos->publico(98, $interno))->not->toBeNull()
        ->and($artigos->conferir(98, $interno))->toBeTrue();

    DB::table('kb_nodes')->update(['last_verified_at' => null]);
    kbNivelLiga(98);
    expect($ids($artigos->paraOCliente(98, 'trocar bobina')))->toBe([$equipe])
        ->and($ids($artigos->paraRever(98, 1)))->toBe([$equipe])
        ->and($artigos->publico(98, $interno))->toBeNull()
        ->and($artigos->publico(98, $equipe))->not->toBeNull()
        ->and($artigos->conferir(98, $interno))->toBeFalse();
});

it('a simulação aplica o nível com a função desligada', function () {
    kbNivelAcervo(98);
    // SUPERADMIN: empresa na consulta.
    $simula = fn (?App\User $p) => KbNode::query()->withoutGlobalScopes()->where('business_id', 98)->acessivelPara($p, comNiveis: true)->count();

    expect($simula(kbActAsUser(98, 981602, ['kb.view'])))->toBe(1)
        ->and($simula(kbActAsUser(98, 981603, ['jana.mcp.memory.manage'])))->toBe(5)
        ->and(app(AcessoDaKb::class)->ligado(98))->toBeFalse();
});
