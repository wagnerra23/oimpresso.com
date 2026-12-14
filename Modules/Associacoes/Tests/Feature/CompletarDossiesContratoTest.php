<?php

declare(strict_types=1);
// @covers-us US-ASSOC-030
// @covers-us US-ASSOC-032
// @covers-us US-ASSOC-015
// Cobre UC-ENT-08..12 (Entidade.casos.md) e UC-ASSOCX-01, UC-ASSOCX-03..04 (Dossie.casos.md). ADR 0477 D8.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\CompletarDossies;
use Modules\Associacoes\Services\EntidadesDaPlataforma;
use Modules\Associacoes\Services\GerenteNoDossie;
use Modules\Associacoes\Services\ImportarPesquisaSc;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Migração do Gerente de Associações para os dossiês (ADR 0477 D8 · lote 2, parte D).
 *
 * A 98 faz o papel da PLATAFORMA (guarda o mapeamento e as fichas da rede); a 99 o da EMPRESA DA
 * ASSOCIAÇÃO (ficha própria, plano Premium). Nunca a empresa 1 (ADR 0101/0358). Nomes e CNPJs sintéticos.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('assoc_mapa', 'associacao_id')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    \Illuminate\Support\Carbon::setTestNow('2026-12-03 10:00:00');
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $this->t98->id;
    $this->b99 = (int) $this->t99->id;
    // A biblioteca de leis do teste é a da 98 (a "plataforma").
    config(['uniafibro.business_leis' => $this->b98]);

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->u = substr(uniqid(), -6);
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** @param array<string, mixed> $col @param array<string, mixed> $pub @param array<string, mixed> $int */
function cddMapa(int $biz, string $nome, array $col = [], array $pub = [], array $int = []): int
{
    return (int) DB::table('assoc_mapa')->insertGetId($col + [
        'business_id' => $biz, 'chave' => 'teste-cdd-'.uniqid(), 'nome' => $nome,
        'publico' => json_encode($pub, JSON_UNESCAPED_UNICODE), 'interno' => json_encode($int, JSON_UNESCAPED_UNICODE),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** @return array<string, mixed> */
function cddInterno(int $id): array
{
    return (array) json_decode((string) DB::table('assoc_mapa')->where('id', $id)->value('interno'), true);
}

/** @param array<string, mixed> $extra */
function cddFicha(int $biz, string $nome, array $extra = [], array $forcar = []): Associacao
{
    // SUPERADMIN: fixture grava a ficha direto na empresa do teste.
    $a = Associacao::withoutGlobalScopes()->create($extra + ['business_id' => $biz, 'nome' => $nome, 'cidade' => 'Cidade Fixture']);
    if ($forcar !== []) {
        $a->forceFill($forcar)->save();
    }

    return $a;
}

function cddLei(int $biz, string $nivel, ?string $uf, ?string $cidade, string $numero): void
{
    DB::table('assoc_leis')->insert([
        'business_id' => $biz, 'chave' => 'teste-cdd-'.uniqid(), 'nivel' => $nivel, 'uf' => $uf, 'cidade' => $cidade,
        'numero' => $numero, 'titulo' => $numero, 'situacao' => 'vigor', 'publicar_site' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Linha do mapa com dados internos sensíveis (para provar que não vazam). */
function cddLinhaSensivel(int $biz, string $u, ?int $associacaoId): int
{
    return cddMapa($biz, "Entidade Ligada {$u}", ['uf' => 'SC', 'cidade' => 'Cidade Fixture', 'associacao_id' => $associacaoId, 'decisao' => 'nao_contatar'], ['homens' => true], [
        'lider' => 'Presidente Fixture (presidente)',
        'obs' => "OBS-SECRETA-{$u}",
        'obsContato' => "OBSCONTATO-SECRETO-{$u}",
        'proxPasso' => "PROX-SECRETO-{$u}",
        'prioridade' => 42,
        'contatos' => [['data' => '2026-11-30', 'canal' => 'whatsapp', 'texto' => "CONTATO-SECRETO-{$u}", 'resultado' => 'respondeu', 'por' => 'Admin']],
        'oportunidades' => [['id' => 'op1', 'titulo' => "Emenda estadual {$u}", 'detalhe' => 'Deputado da região', 'situacao' => 'em_andamento']],
        'pesquisa' => ['data' => '2026-12-01', 'nivel' => 0, 'itens' => ['estatuto' => true, 'ata' => true], 'utilidade_publica' => 'mun'],
    ]);
}

function cddComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

// ── a. interno do Gerente ───────────────────────────────────────────────────

it('UC-ENT-08 · o interno legado ganha contatos, oportunidade e pesquisa sem perder as chaves antigas; 2ª rodada não duplica', function () {
    $legado = [
        'dataContato' => '15/11/2026', 'canal' => 'WhatsApp', 'obsContato' => 'Falou com a diretoria', 'contato' => 'respondeu',
        'recursos' => 'Emenda municipal em análise', 'utilPublica' => 'municipal', 'sigef' => 'pré-cadastro', 'temHomens' => 'sim',
        'obs' => 'nota interna', 'lider' => 'Presidente Fixture', 'abertura' => '2020-05-04',
    ];
    $id = cddMapa($this->b98, "Entidade Legada {$this->u}", ['uf' => 'SC', 'cidade' => 'Tubarão'], [], $legado);
    $aContatar = cddMapa($this->b98, "Entidade A Contatar {$this->u}", ['uf' => 'SC'], [], ['contato' => 'a contatar', 'canal' => 'WhatsApp']);
    $daOutra = cddMapa($this->b99, "Entidade da 99 {$this->u}", ['uf' => 'SC'], [], $legado);
    $antesOutra = DB::table('assoc_mapa')->where('id', $daOutra)->value('interno');

    app(CompletarDossies::class)->aplicar($this->b98);

    $i = cddInterno($id);
    expect($i['contatos'])->toHaveCount(1)
        ->and($i['contatos'][0])->toMatchArray(['data' => '2026-11-15', 'canal' => 'whatsapp', 'resultado' => 'respondeu', 'por' => CompletarDossies::POR])
        ->and($i['contatos'][0]['texto'])->toContain('Falou com a diretoria')
        ->and($i['oportunidades'])->toHaveCount(1)
        ->and($i['oportunidades'][0])->toMatchArray(['id' => CompletarDossies::OPORTUNIDADE_RECURSOS, 'titulo' => 'Recursos em andamento', 'detalhe' => 'Emenda municipal em análise', 'situacao' => 'em_andamento'])
        // toEqual: a coluna JSON do MySQL reordena as chaves; o contrato é chave => valor.
        ->and($i['pesquisa'])->toEqual(['utilidade_publica' => 'mun', 'cadastro_estadual' => 'pre']);
    // Nenhuma chave legada some.
    foreach (array_keys($legado) as $k) {
        expect($i)->toHaveKey($k)->and($i[$k])->toBe($legado[$k]);
    }
    expect((array) json_decode((string) DB::table('assoc_mapa')->where('id', $id)->value('publico'), true))->toMatchArray(['homens' => true]);
    // "A contatar" não vira histórico; pesquisa sem itens não vira nível.
    expect(cddInterno($aContatar))->not->toHaveKey('contatos');
    $linha = collect(app(EntidadesDaPlataforma::class)->listar($this->b98, new DateTimeImmutable('2026-12-03')))->firstWhere('id', $id);
    expect($linha['nivel'])->toBeNull()->and($linha['contato'])->toBe('respondeu');
    // A 99 não foi tocada.
    expect(DB::table('assoc_mapa')->where('id', $daOutra)->value('interno'))->toBe($antesOutra);

    // Idempotente.
    $depois = DB::table('assoc_mapa')->where('id', $id)->value('interno');
    app(CompletarDossies::class)->aplicar($this->b98);
    expect(DB::table('assoc_mapa')->where('id', $id)->value('interno'))->toBe($depois)
        ->and(collect(app(CompletarDossies::class)->planejar($this->b98)['entidades'])->firstWhere('id', $id)['mudancas'])->toBe([]);

    // Puro: utilidade sem esfera vira aviso, não dado.
    $n = CompletarDossies::normalizar(['utilPublica' => 'sim', 'sigef' => 'cadastrada'], []);
    expect($n['interno']['pesquisa'])->toBe(['cadastro_estadual' => 'ok'])
        ->and($n['avisos'])->toHaveCount(1)
        ->and(CompletarDossies::canal('ligação'))->toBe('telefone')
        ->and(CompletarDossies::dataIso('31/02/2026'))->toBeNull();
});

// ── b. ficha ↔ mapa ─────────────────────────────────────────────────────────

it('UC-ENT-09 · liga as fichas por CNPJ e, sem CNPJ, por sigla+UF; relata sem par e não mexe em conflito', function () {
    $u = $this->u;
    $porCnpj = cddFicha($this->b98, "Associação CNPJ {$u}", ['cnpj' => '11222333000505', 'sigla' => "ACN{$u}"]); // pii-allowlist (CNPJ sintético)
    $porSigla = cddFicha($this->b98, "Associação Sigla {$u}", ['sigla' => "ASG{$u}"], ['uf' => 'SC']);
    $semPar = cddFicha($this->b98, "Associação Sem Par {$u}", ['sigla' => "ASP{$u}"], ['uf' => 'SC']);
    $conflito = cddFicha($this->b98, "Associação Conflito {$u}", ['cnpj' => '11222333000686']); // pii-allowlist (CNPJ sintético)

    $mCnpj = cddMapa($this->b98, "Mapa CNPJ {$u}", ['uf' => 'SC', 'cnpj' => '11.222.333/0005-05']); // pii-allowlist (CNPJ sintético)
    $mSigla = cddMapa($this->b98, "Mapa Sigla {$u}", ['uf' => 'SC', 'sigla' => "asg{$u}"]);
    $mOutraUf = cddMapa($this->b98, "Mapa Sigla PR {$u}", ['uf' => 'PR', 'sigla' => "ASP{$u}"]);
    $mConflito = cddMapa($this->b98, "Mapa Conflito {$u}", ['uf' => 'SC', 'cnpj' => '11.222.333/0006-86', 'associacao_id' => 999999]); // pii-allowlist (CNPJ sintético)
    // Mesma sigla na 99: nunca é lida.
    $m99 = cddMapa($this->b99, "Mapa da 99 {$u}", ['uf' => 'SC', 'sigla' => "ASP{$u}"]);

    $plano = app(CompletarDossies::class)->planejar($this->b98);
    $por = collect($plano['ligacoes'])->keyBy('associacao_id');
    expect($por[$porCnpj->id])->toMatchArray(['situacao' => 'ligar', 'como' => 'cnpj', 'mapa_id' => $mCnpj])
        ->and($por[$porSigla->id])->toMatchArray(['situacao' => 'ligar', 'como' => 'sigla_uf', 'mapa_id' => $mSigla])
        ->and($por[$semPar->id]['situacao'])->toBe('sem_par')
        ->and($por[$semPar->id]['detalhe'])->toContain('sigla+UF')
        ->and($por[$conflito->id])->toMatchArray(['situacao' => 'conflito', 'mapa_id' => $mConflito]);

    app(CompletarDossies::class)->aplicar($this->b98);
    expect((int) DB::table('assoc_mapa')->where('id', $mCnpj)->value('associacao_id'))->toBe((int) $porCnpj->id)
        ->and((int) DB::table('assoc_mapa')->where('id', $mSigla)->value('associacao_id'))->toBe((int) $porSigla->id)
        ->and(DB::table('assoc_mapa')->where('id', $mOutraUf)->value('associacao_id'))->toBeNull()
        ->and((int) DB::table('assoc_mapa')->where('id', $mConflito)->value('associacao_id'))->toBe(999999)
        ->and(DB::table('assoc_mapa')->where('id', $m99)->value('associacao_id'))->toBeNull();

    $deNovo = collect(app(CompletarDossies::class)->planejar($this->b98)['ligacoes'])->keyBy('associacao_id');
    expect($deNovo[$porCnpj->id]['situacao'])->toBe('ja_ligada')
        ->and($deNovo[$porSigla->id]['situacao'])->toBe('ja_ligada');
});

// ── c. leis ─────────────────────────────────────────────────────────────────────────

it('UC-ENT-10 · conta as leis por entidade (federal + UF + cidade) e lista UFs e cidades sem lei', function () {
    $leis = [
        ['nivel' => 'federal', 'uf' => null, 'cidade' => null],
        ['nivel' => 'estadual', 'uf' => 'SC', 'cidade' => null],
        ['nivel' => 'estadual', 'uf' => 'PR', 'cidade' => null],
        ['nivel' => 'municipal', 'uf' => 'SC', 'cidade' => 'Tubarão'],
    ];
    expect(CompletarDossies::leisDe($leis, 'Tubarão', 'SC'))->toBe(['federal' => 1, 'estadual' => 1, 'municipal' => 1])
        ->and(CompletarDossies::leisDe($leis, 'tubarao', null))->toBe(['federal' => 1, 'estadual' => 0, 'municipal' => 1])
        ->and(CompletarDossies::leisDe($leis, null, 'AP'))->toBe(['federal' => 1, 'estadual' => 0, 'municipal' => 0]);

    $u = $this->u;
    cddLei($this->b98, 'federal', null, null, "Lei Federal {$u}");
    cddLei($this->b98, 'estadual', 'SC', null, "Lei SC {$u}");
    cddLei($this->b98, 'municipal', 'SC', "Cidade Com Lei {$u}", "Lei Municipal {$u}");
    $com = cddMapa($this->b98, "Com Lei {$u}", ['uf' => 'SC', 'cidade' => "Cidade Com Lei {$u}"]);
    $sem = cddMapa($this->b98, "Sem Lei {$u}", ['uf' => 'AP', 'cidade' => "Cidade Sem Lei {$u}"]);

    $plano = app(CompletarDossies::class)->planejar($this->b98);
    $porId = collect($plano['entidades'])->keyBy('id');
    expect($porId[$com]['leis']['estadual'])->toBeGreaterThanOrEqual(1)
        ->and($porId[$com]['leis']['municipal'])->toBe(1)
        ->and($porId[$sem]['leis']['municipal'])->toBe(0)
        ->and($plano['sem_lei']['municipal'])->toHaveKey("Cidade Sem Lei {$u}/AP")
        ->and($plano['sem_lei']['municipal'])->not->toHaveKey("Cidade Com Lei {$u}/SC");
    if (DB::table('assoc_leis')->where('business_id', $this->b98)->where('nivel', 'estadual')->where('uf', 'AP')->doesntExist()) {
        expect($plano['sem_lei']['estadual'])->toHaveKey('AP');
    }
});

// ── comando ─────────────────────────────────────────────────────────────────────────

it('UC-ENT-11 · o comando simula por padrão, grava com --aplicar e a 2ª rodada não tem nada a gravar', function () {
    $id = cddMapa($this->b98, "Entidade Comando {$this->u}", ['uf' => 'SC'], [], ['dataContato' => '2026-11-20', 'contato' => 'mensagem enviada', 'canal' => 'e-mail']);

    $this->artisan('associacoes:completar-dossies', ['--business' => $this->b98])
        ->expectsOutputToContain('Simulação')
        ->assertSuccessful();
    expect(cddInterno($id))->not->toHaveKey('contatos');

    $this->artisan('associacoes:completar-dossies', ['--business' => $this->b98, '--aplicar' => true])->assertSuccessful();
    expect(cddInterno($id)['contatos'][0])->toMatchArray(['data' => '2026-11-20', 'canal' => 'email', 'resultado' => 'enviada', 'por' => CompletarDossies::POR]);

    $this->artisan('associacoes:completar-dossies', ['--business' => $this->b98, '--aplicar' => true])
        ->expectsOutputToContain('Nada a gravar')
        ->assertSuccessful();
    expect(cddInterno($id)['contatos'])->toHaveCount(1);
});

// ── import da pesquisa ───────────────────────────────────────────────────────────────

it('UC-ENT-12 · a planilha aceita Próximo passo e Presidente / contato e ignora as colunas calculadas do MROSC', function () {
    $nome = "Entidade Planilha {$this->u}";
    $id = cddMapa($this->b98, $nome, ['uf' => 'SC']);
    $csv = tempnam(sys_get_temp_dir(), 'cdd');
    file_put_contents($csv, "Nome;Próximo passo;Presidente / contato;Sobe no MROSC em;Alcance pelo MROSC\n{$nome};Ligar na segunda;Presidente Planilha;01/01/2027;Municípios\n");
    $linhas = ImportarPesquisaSc::lerCsv($csv);
    @unlink($csv);

    expect($linhas[0])->toBe(['nome' => $nome, 'proxPasso' => 'Ligar na segunda', 'lider' => 'Presidente Planilha']);
    $plano = app(ImportarPesquisaSc::class)->planejar($this->b98, $linhas);
    expect($plano[0])->toMatchArray(['acao' => 'atualizar', 'id' => $id])
        ->and($plano[0]['novo']['interno'])->toMatchArray(['proxPasso' => 'Ligar na segunda', 'lider' => 'Presidente Planilha']);
});

// ── Dossiê da associação ────────────────────────────────────────────────────────────

it('UC-ASSOCX-03 · o superadmin vê no dossiê os blocos do Gerente, todos com a origem; ficha sem ligação não tem', function () {
    $u = $this->u;
    $ficha = cddFicha($this->b98, "Ficha Plataforma {$u}");
    $semLigacao = cddFicha($this->b98, "Ficha Sem Mapa {$u}");
    $mapa = cddLinhaSensivel($this->b98, $u, (int) $ficha->id);

    $linha = app(GerenteNoDossie::class)->linhaDaAssociacao($ficha);
    expect((int) $linha->id)->toBe($mapa)
        ->and(app(GerenteNoDossie::class)->linhaDaAssociacao($semLigacao))->toBeNull();

    $g = GerenteNoDossie::blocos((array) $linha, true);
    expect(array_column($g['blocos'], 'chave'))->toBe(['lideranca', 'oportunidades', 'pesquisa', 'contatos', 'anotacoes'])
        ->and(array_unique(array_column($g['blocos'], 'origem')))->toBe(['origem: Gerente de Associações (plataforma)'])
        ->and($g['entidade_id'])->toBe($mapa)
        ->and($g['completo'])->toBeTrue()
        ->and(json_encode($g, JSON_UNESCAPED_UNICODE))->toContain("OBS-SECRETA-{$u}")->toContain("CONTATO-SECRETO-{$u}");
    // O controller entrega o bloco filtrado pelo papel de quem abre.
    expect((string) file_get_contents(base_path('Modules/Associacoes/Http/Controllers/DossieController.php')))
        ->toContain("'gerente' => \$this->gerenteDaFicha(\$a, \$rede)");
});

it('UC-ASSOCX-04 · a associação (empresa 99) vê só liderança, oportunidades e pesquisa; nada interno da plataforma sai', function () {
    $u = $this->u;
    DB::table('assoc_associacoes')->where('empresa_id', $this->b99)->update(['empresa_id' => null]);
    $plataforma = cddFicha($this->b98, "Ficha Rede {$u}", ['empresa_id' => $this->b99]);
    $propria = cddFicha($this->b99, "Ficha Própria {$u}", [], ['plano' => 'premium']);
    $mapa = cddLinhaSensivel($this->b98, $u, (int) $plataforma->id);
    $diretoria = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t99);
    cddComo($this, $diretoria);

    $props = function () use ($propria) {
        $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $r = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest'])
            ->get("/associacoes/{$propria->id}/dossie");
        $r->assertOk();

        return (array) $r->json('props');
    };

    $p = $props();
    expect($p['gerente'])->not->toBeNull()
        ->and(array_column($p['gerente']['blocos'], 'chave'))->toBe(GerenteNoDossie::BLOCOS_DA_ASSOCIACAO)
        ->and($p['gerente']['entidade_id'])->toBeNull()
        ->and($p['gerente']['completo'])->toBeFalse()
        ->and($p['interno'])->toBeNull();
    $json = json_encode($p, JSON_UNESCAPED_UNICODE);
    foreach (["OBS-SECRETA-{$u}", "OBSCONTATO-SECRETO-{$u}", "CONTATO-SECRETO-{$u}", "PROX-SECRETO-{$u}", 'nao_contatar', 'Não contatar', '42 pontos'] as $segredo) {
        expect($json)->not->toContain($segredo);
    }
    expect($json)->toContain("Emenda estadual {$u}")->toContain('Presidente Fixture');

    // Oportunidade marcada "não divulgar" no Gerente (ex.: `recursos` da AGFESC): a associação vê só o
    // aviso; o superadmin vê o texto. O bloco do Gerente não sai na impressão (o PDF vai a financiadores).
    $i = cddInterno($mapa);
    $i['oportunidades'][] = ['id' => 'op2', 'titulo' => 'Recursos em andamento', 'detalhe' => "Nao-Divulgar: verba SEGREDO-{$u}", 'situacao' => 'em_andamento'];
    $i['oportunidades'][] = ['id' => 'op3', 'titulo' => "NÃO DIVULGAR · parceria RESERVADA-{$u}", 'detalhe' => null, 'situacao' => 'a_avaliar'];
    DB::table('assoc_mapa')->where('id', $mapa)->update(['interno' => json_encode($i, JSON_UNESCAPED_UNICODE)]);
    $oport = collect($props()['gerente']['blocos'])->firstWhere('chave', 'oportunidades');
    $jsonOport = json_encode($oport, JSON_UNESCAPED_UNICODE);
    expect($jsonOport)->not->toContain("SEGREDO-{$u}")->not->toContain("RESERVADA-{$u}")
        ->toContain("Emenda estadual {$u}")->toContain('2 oportunidades reservadas, veja com a plataforma')
        ->and(GerenteNoDossie::reservado('NÃO DIVULGAR'))->toBeTrue()
        ->and(GerenteNoDossie::reservado('pode divulgar'))->toBeFalse();
    $completo = json_encode(GerenteNoDossie::blocos((array) DB::table('assoc_mapa')->where('id', $mapa)->first(), true), JSON_UNESCAPED_UNICODE);
    expect($completo)->toContain("SEGREDO-{$u}")->toContain("RESERVADA-{$u}");
    expect((string) file_get_contents(base_path('Modules/Associacoes/Resources/js/Pages/Associacoes/Dossie.tsx')))
        ->toContain('data-contract="dossie-gerente" className="print:hidden"');

    // Ativada sem compartilhar o diagnóstico: a pesquisa some para a associação.
    $i = cddInterno($mapa);
    $i['cliente'] = ['empresa' => $this->b99, 'compartilhar_diagnostico' => false];
    DB::table('assoc_mapa')->where('id', $mapa)->update(['interno' => json_encode($i, JSON_UNESCAPED_UNICODE)]);
    expect(array_column($props()['gerente']['blocos'], 'chave'))->toBe(['lideranca', 'oportunidades']);

    // Sem vínculo com a empresa da sessão, nada do mapa chega.
    DB::table('assoc_associacoes')->where('id', $plataforma->id)->update(['empresa_id' => null]);
    expect($props()['gerente'])->toBeNull();
});

it('UC-ASSOCX-01 · o MROSC do dossiê conta da abertura do CNPJ do mapeamento ligado, não da fundação da ficha', function () {
    $u = $this->u;
    DB::table('assoc_associacoes')->where('empresa_id', $this->b99)->update(['empresa_id' => null]);
    $plataforma = cddFicha($this->b98, "Ficha Rede {$u}", ['empresa_id' => $this->b99]);
    // Fundação 05/09/2023 na ficha; CNPJ aberto em 12/03/2024 (Receita, no mapeamento). Hoje: 03/12/2026.
    $propria = cddFicha($this->b99, "Ficha Própria {$u}", ['fundada_em' => '2023-09-05'], ['plano' => 'premium']);
    $mapa = cddMapa($this->b98, "Entidade Ligada {$u}", ['uf' => 'SC', 'associacao_id' => (int) $plataforma->id, 'abertura' => '2024-03-12']);
    cddComo($this, $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t99));

    $abrir = function () use ($propria) {
        $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

        return (array) $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest'])
            ->get("/associacoes/{$propria->id}/dossie")->assertOk()->json('props');
    };

    $p = $abrir();
    $estado = collect($p['mrosc'])->firstWhere('ente', 'Estado');
    expect($p['associacao']['cnpj_desde'])->toBe('2024-03-12')
        ->and($p['associacao']['cnpj_desde_origem'])->toBe('mapa')
        ->and($p['associacao']['fundada_em'])->toBe('2023-09-05')
        ->and(collect($p['mrosc'])->firstWhere('ente', 'Município')['pode'])->toBeTrue()
        ->and($estado['pode'])->toBeFalse()->and($estado['a_partir_de'])->toBe('2027-03-12')
        // A Prontidão usa a mesma data: as oportunidades de 3 anos esperam 12/03/2027.
        ->and(collect($p['oportunidades'])->pluck('a_partir_de')->filter()->unique()->values()->all())->toBe(['2027-03-12']);

    // Sem abertura no mapa, vale a data da ficha.
    DB::table('assoc_mapa')->where('id', $mapa)->update(['abertura' => null]);
    $p = $abrir();
    expect($p['associacao']['cnpj_desde'])->toBe('2023-09-05')
        ->and($p['associacao']['cnpj_desde_origem'])->toBe('ficha')
        ->and(collect($p['mrosc'])->firstWhere('ente', 'Estado')['pode'])->toBeTrue()
        ->and(collect($p['mrosc'])->firstWhere('ente', 'Estado')['a_partir_de'])->toBe('2026-09-05');
});
