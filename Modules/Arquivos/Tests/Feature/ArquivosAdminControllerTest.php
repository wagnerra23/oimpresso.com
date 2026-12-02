<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Arquivos\Http\Controllers\ArquivosAdminController;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * O CODIGO do controller, sem comentario nenhum.
 *
 * Os asserts abaixo procuram simbolo proibido. Sem isto eles acusam a PROSA que explica
 * a proibicao: em 2026-08-25 o assert de `withoutGlobalScopes` reprovou porque o docblock
 * da classe diz que NAO usa aquilo — o gate se autodenunciou (lapide 2026-07-26,
 * auto-silenciamento).
 *
 * O oraculo e o `token_get_all`, o tokenizer do proprio PHP. Regex sobre os delimitadores
 * de comentario nao serve: os mesmos caracteres aparecem dentro de string literal.
 *
 * `function_exists` porque funcao de arquivo de teste vive no escopo global e colide com
 * homonima de outra suite.
 */
if (! function_exists('arquivosCodigoSemComentarios')) {
    function arquivosCodigoSemComentarios(string $caminho): string
    {
        $codigo = '';

        foreach (token_get_all(file_get_contents($caminho)) as $t) {
            if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $codigo .= is_array($t) ? $t[1] : $t;
        }

        return $codigo;
    }
}

/**
 * O corpo de UM método, sem comentários.
 *
 * Existe porque a partir do PR-2 o controller tem DOIS caminhos de leitura com regras
 * OPOSTAS de multi-tenant — acervo (model com global scope: `where` manual proibido) e
 * trilha (`DB::table` sem scope: `where` manual OBRIGATÓRIO). Um assert sobre o arquivo
 * inteiro não consegue dizer as duas coisas; escopado por método, consegue.
 *
 * `RuntimeException` quando o método some, em vez de string vazia: assert sobre vazio
 * PASSA, e um gate que se desliga sozinho quando o alvo é renomeado é o defeito que este
 * arquivo inteiro existe pra não cometer.
 */
if (! function_exists('arquivosCorpoDoMetodo')) {
    function arquivosCorpoDoMetodo(string $caminho, string $metodo): string
    {
        $codigo = arquivosCodigoSemComentarios($caminho);
        $ini = strpos($codigo, 'function ' . $metodo . '(');

        if ($ini === false) {
            throw new RuntimeException(
                "Método {$metodo}() não existe mais em {$caminho} — o assert que dependia dele "
                . 'ficaria verde sem medir nada. Aponte-o pro novo nome ou remova o teste.'
            );
        }

        // Fim = próxima declaração de método no mesmo nível de indentação, ou fim do arquivo.
        $resto = substr($codigo, $ini + 1);
        $fim = false;

        foreach (["\n    private function ", "\n    public function ", "\n    protected function "] as $marca) {
            $p = strpos($resto, $marca);
            if ($p !== false && ($fim === false || $p < $fim)) {
                $fim = $p;
            }
        }

        return $fim === false ? substr($codigo, $ini) : substr($codigo, $ini, $fim + 1);
    }
}

/**
 * Contrato da tela do acervo — US-ARQ-013 (onda 1 · PR-1).
 *
 * Defende o que o `Index.casos.md` declara em UC-ARQIDX-01 e na seção anti-regressão,
 * e o que o `Index.charter.md` põe em Non-Goals.
 *
 * O alvo aqui é o CONTROLLER — que ele não quebre o scope e não vaze o que o charter
 * proíbe.
 *
 * ⚠️ **Onde estes testes rodam — são DUAS lanes, e elas não são equivalentes:**
 *
 * | lane | banco | o que roda |
 * |---|---|---|
 * | `Pest Arquivos` (`modules-pest.yml`) | sqlite `:memory:`, **sem migrate** | tudo — mas 107 de 192 PULAM ("arquivos table missing") |
 * | `PHP / Pest (Arquivos · MySQL)` (`arquivos-pest.yml`) | MySQL semeado (biz=1 + biz=2) | **allowlist** de arquivos comprovadamente verdes |
 *
 * Medido em 2026-08-25 (run 32799606614). Os testes daqui dispensam banco de propósito:
 * lêem o código do controller e invocam `politica()`, que só toca config. Por isso valem
 * nas duas lanes.
 *
 * O que **não** valia até hoje: o `MultiTenantTest`, dono do isolamento cross-tenant,
 * pulava na lane sqlite e **não estava na allowlist MySQL** — logo o Tier 0 do módulo não
 * tinha prova em lugar nenhum do CI. Este PR o adiciona à allowlist, que é o mecanismo que
 * o próprio workflow instrui ("cada novo teste MySQL-only é adicionado AQUI — ratchet up").
 *
 * @see resources/js/Pages/Arquivos/Index.casos.md
 * @see memory/requisitos/Arquivos/RUNBOOK-index.md
 */

it('UC-ARQIDX-01 · o ACERVO nao quebra o global scope multi-tenant', function () {
    // Tier 0 (ADR 0093): o business_id vem da SESSÃO. Se alguém puser um
    // `withoutGlobalScopes` aqui, este teste é quem avisa.
    $arquivo = base_path('Modules/Arquivos/Http/Controllers/ArquivosAdminController.php');

    expect(arquivosCodigoSemComentarios($arquivo))->not->toContain('withoutGlobalScopes');

    // O `where` manual segue proibido — mas SÓ no caminho do acervo, que lê pelo model
    // `Arquivo` (global scope). Ali repeti-lo esconderia uma quebra do scope.
    //
    // ⚠️ Este assert valia pro ARQUIVO INTEIRO até o PR-2 e teve de ser escopado, porque
    // a trilha lê `arquivos_audit_log` — tabela SEM model, logo SEM global scope. Aplicado
    // ao arquivo todo, ele passaria a proibir a única defesa Tier 0 que aquela vista tem,
    // e obedecê-lo seria vazamento cross-tenant. É o caso da precedência de 2026-07-06:
    // gate que, cumprido ao pé da letra, produz o dano que ele existe pra impedir.
    // A contrapartida está no teste seguinte, que EXIGE o filtro na trilha.
    $acervo = arquivosCorpoDoMetodo($arquivo, 'buildAcervoPayload');

    expect($acervo)->not->toContain("where('business_id'");
    expect($acervo)->not->toContain("where('arquivos.business_id'");
})->group('arquivos', 'multi-tenant');

it('UC-ARQIDX-02 · a TRILHA filtra por business_id — a tabela nao tem global scope', function () {
    // O espelho do assert acima. `arquivos_audit_log` não tem model: nenhum scope roda
    // sozinho. Se o filtro sumir daqui, a trilha passa a listar evento de outro tenant —
    // e a prova comportamental está mais abaixo, com dois businesses de verdade.
    $arquivo = base_path('Modules/Arquivos/Http/Controllers/ArquivosAdminController.php');
    $trilha = arquivosCorpoDoMetodo($arquivo, 'buildTrilhaPayload');

    expect($trilha)->toContain('business_id');
    expect($trilha)->toContain('businessIdDaSessao');
})->group('arquivos', 'multi-tenant');

it('UC-ARQIDX-01 · o controller NAO carrega storage_path nem md5 (LGPD Art. 37)', function () {
    // Non-Goal do charter: caminho de disco e hash não saem pra tela. Antes do PR-2 este
    // assert cobria do método `linha()` até o fim do arquivo; agora cobre o arquivo
    // INTEIRO — a superfície cresceu (trilha) e o corte por posição deixaria de fora
    // qualquer método escrito acima. Apertar, não afrouxar.
    $codigo = arquivosCodigoSemComentarios(base_path('Modules/Arquivos/Http/Controllers/ArquivosAdminController.php'));

    expect($codigo)->not->toContain('storage_path');
    expect($codigo)->not->toContain('md5');
})->group('arquivos', 'lgpd');

it('UC-ARQIDX-01 · nenhum caminho apaga, enfileira ou grava o model direto', function () {
    // Anti-regressão do casos.md: "Nenhum caminho de upload nesta tela" +
    // "Excluir nunca chama hard-delete direto". Na onda 1 nem existia mutação; desde a
    // thread 02 a única escrita é `classificar()`, e ela passa pelo `ArquivosService` —
    // por isso a lista abaixo segue valendo pro arquivo INTEIRO (UC-ARQIDX-07).
    $codigo = arquivosCodigoSemComentarios(base_path('Modules/Arquivos/Http/Controllers/ArquivosAdminController.php'));

    foreach (['->delete(', '->save(', '->update(', 'dispatch(', 'forceDelete('] as $proibido) {
        expect($codigo)->not->toContain($proibido);
    }
})->group('arquivos');

it('a rota do acervo exige a permission arquivos.access', function () {
    // A permission existia declarada desde a Sprint 1 e NÃO tinha consumidor no repo.
    // Esta rota é o primeiro — se alguém tirar o can(), o gate de acesso some calado.
    $rotas = file_get_contents(base_path('Modules/Arquivos/Routes/web.php'));

    expect($rotas)->toContain('can:arquivos.access');
    expect($rotas)->toContain("->name('arquivos.index')");
})->group('arquivos');

it('a rota assinada de download e as 3 do Install seguem intactas', function () {
    // Regra 4 do pedido zero-toque: não tocar nelas. Teste de não-regressão.
    $rotas = file_get_contents(base_path('Modules/Arquivos/Routes/web.php'));

    expect($rotas)->toContain("->name('arquivos.download')");
    expect($rotas)->toContain("'signed'");
    expect($rotas)->toContain('throttle:60,1');
    // Thread 06: eram 3 rotas GET; agora 4 (GET install + POST install + match uninstall/update).
    expect(substr_count($rotas, 'InstallController::class'))->toBe(4);
})->group('arquivos');

it('thread 06 · instalar/desinstalar/atualizar aceitam POST — a acao so roda no POST', function () {
    foreach (['arquivos/install', 'arquivos/install/uninstall', 'arquivos/install/update'] as $uri) {
        $post = collect(\Illuminate\Support\Facades\Route::getRoutes())->first(
            fn ($r) => $r->uri() === $uri && in_array('POST', $r->methods(), true)
        );
        expect($post)->not->toBeNull();
    }

    $rotas = file_get_contents(base_path('Modules/Arquivos/Routes/web.php'));
    expect($rotas)->not->toContain("Route::get('install/uninstall'");
    expect($rotas)->not->toContain("Route::get('install/update'");
})->group('arquivos');

it('thread 06 · o GET de install/uninstall/update nao executa — guarda do trait InstalacaoSoPorPost', function () {
    // 2026-12-02: a guarda inline (com tela Blade propria) virou o trait compartilhado — o GET
    // redireciona pro /modulos e so o POST chega no parent (UC-MOD-21). O comportamento da
    // guarda e provado em tests/Feature/Install/InstalacaoSoPorPostTest.php.
    $classe = \Modules\Arquivos\Http\Controllers\InstallController::class;

    expect(class_uses_recursive($classe))->toContain(\App\Http\Controllers\Concerns\InstalacaoSoPorPost::class);

    foreach (['index', 'uninstall', 'update'] as $metodo) {
        // Nenhum override no proprio controller: o metodo que responde e o do trait.
        $ref = new ReflectionMethod($classe, $metodo);
        expect($ref->getFileName())->toEndWith('InstalacaoSoPorPost.php');
    }
})->group('arquivos');

it('UC-ARQIDX-01 · o ACERVO nao quebra o global scope multi-tenant', function () {
    // Tier 0 (ADR 0093): o business_id vem da SESSÃO. Se alguém puser um
    // `withoutGlobalScopes` aqui, este teste é quem avisa.
    $arquivo = base_path('Modules/Arquivos/Http/Controllers/ArquivosAdminController.php');

    expect(arquivosCodigoSemComentarios($arquivo))->not->toContain('withoutGlobalScopes');

    // O `where` manual segue proibido — mas SÓ no caminho do acervo, que lê pelo model
    // `Arquivo` (global scope). Ali repeti-lo esconderia uma quebra do scope.
    //
    // ⚠️ Este assert valia pro ARQUIVO INTEIRO até o PR-2 e teve de ser escopado, porque
    // a trilha lê `arquivos_audit_log` — tabela SEM model, logo SEM global scope. Aplicado
    // ao arquivo todo, ele passaria a proibir a única defesa Tier 0 que aquela vista tem,
    // e obedecê-lo seria vazamento cross-tenant. É o caso da precedência de 2026-07-06:
    // gate que, cumprido ao pé da letra, produz o dano que ele existe pra impedir.
    // A contrapartida está no teste seguinte, que EXIGE o filtro na trilha.
    $acervo = arquivosCorpoDoMetodo($arquivo, 'buildAcervoPayload');

    expect($acervo)->not->toContain("where('business_id'");
    expect($acervo)->not->toContain("where('arquivos.business_id'");
})->group('arquivos', 'multi-tenant');

it('UC-ARQIDX-02 · a TRILHA filtra por business_id — a tabela nao tem global scope', function () {
    // O espelho do assert acima. `arquivos_audit_log` não tem model: nenhum scope roda
    // sozinho. Se o filtro sumir daqui, a trilha passa a listar evento de outro tenant —
    // e a prova comportamental está mais abaixo, com dois businesses de verdade.
    $arquivo = base_path('Modules/Arquivos/Http/Controllers/ArquivosAdminController.php');
    $trilha = arquivosCorpoDoMetodo($arquivo, 'buildTrilhaPayload');

    expect($trilha)->toContain('business_id');
    expect($trilha)->toContain('businessIdDaSessao');
})->group('arquivos', 'multi-tenant');

it('UC-ARQIDX-01 · o controller NAO carrega storage_path nem md5 (LGPD Art. 37)', function () {
    // Non-Goal do charter: caminho de disco e hash não saem pra tela. Antes do PR-2 este
    // assert cobria do método `linha()` até o fim do arquivo; agora cobre o arquivo
    // INTEIRO — a superfície cresceu (trilha) e o corte por posição deixaria de fora
    // qualquer método escrito acima. Apertar, não afrouxar.
    $codigo = arquivosCodigoSemComentarios(base_path('Modules/Arquivos/Http/Controllers/ArquivosAdminController.php'));

    expect($codigo)->not->toContain('storage_path');
    expect($codigo)->not->toContain('md5');
})->group('arquivos', 'lgpd');

it('UC-ARQIDX-01 · nenhum caminho apaga, enfileira ou grava o model direto', function () {
    // Anti-regressão do casos.md: "Nenhum caminho de upload nesta tela" +
    // "Excluir nunca chama hard-delete direto". Na onda 1 nem existia mutação; desde a
    // thread 02 a única escrita é `classificar()`, e ela passa pelo `ArquivosService` —
    // por isso a lista abaixo segue valendo pro arquivo INTEIRO (UC-ARQIDX-07).
    $codigo = arquivosCodigoSemComentarios(base_path('Modules/Arquivos/Http/Controllers/ArquivosAdminController.php'));

    foreach (['->delete(', '->save(', '->update(', 'dispatch(', 'forceDelete('] as $proibido) {
        expect($codigo)->not->toContain($proibido);
    }
})->group('arquivos');

it('a rota do acervo exige a permission arquivos.access', function () {
    // A permission existia declarada desde a Sprint 1 e NÃO tinha consumidor no repo.
    // Esta rota é o primeiro — se alguém tirar o can(), o gate de acesso some calado.
    $rotas = file_get_contents(base_path('Modules/Arquivos/Routes/web.php'));

    expect($rotas)->toContain('can:arquivos.access');
    expect($rotas)->toContain("->name('arquivos.index')");
})->group('arquivos');

it('a rota assinada de download e as 3 do Install seguem intactas', function () {
    // Regra 4 do pedido zero-toque: não tocar nelas. Teste de não-regressão.
    $rotas = file_get_contents(base_path('Modules/Arquivos/Routes/web.php'));

    expect($rotas)->toContain("->name('arquivos.download')");
    expect($rotas)->toContain("'signed'");
    expect($rotas)->toContain('throttle:60,1');
    // Thread 06: eram 3 rotas GET; agora 4 (GET install + POST install + match uninstall/update).
    expect(substr_count($rotas, 'InstallController::class'))->toBe(4);
})->group('arquivos');

it('thread 06 · instalar/desinstalar/atualizar aceitam POST — a acao so roda no POST', function () {
    foreach (['arquivos/install', 'arquivos/install/uninstall', 'arquivos/install/update'] as $uri) {
        $post = collect(\Illuminate\Support\Facades\Route::getRoutes())->first(
            fn ($r) => $r->uri() === $uri && in_array('POST', $r->methods(), true)
        );
        expect($post)->not->toBeNull();
    }

    $rotas = file_get_contents(base_path('Modules/Arquivos/Routes/web.php'));
    expect($rotas)->not->toContain("Route::get('install/uninstall'");
    expect($rotas)->not->toContain("Route::get('install/update'");
})->group('arquivos');


it('UC-ARQIDX-01 · politica() devolve PRAZO e BASE LEGAL — nunca lista vazia', function () {
    // Este e o unico teste COMPORTAMENTAL do arquivo: ele invoca o metodo. Os outros
    // leem o fonte (presence-gate) e, por construcao, nao pegam defeito de runtime.
    //
    // Ele existe porque um pegou: o controller lia `config('retention.entities')`, um
    // namespace que NAO existe em lugar nenhum do repo. `politica()` devolvia `[]` e a
    // tela renderizava prazo SEM a lei ao lado — violando o Goal do charter ("prazo
    // sempre acompanhado da lei") em silencio, com todos os gates verdes.
    //
    // Morde duas coisas de uma vez: o namespace errado E o config nao registrado.
    $c = new ArquivosAdminController();
    $m = new ReflectionMethod($c, 'politica');
    $m->setAccessible(true);

    $politica = $m->invoke($c);

    expect($politica)->not->toBeEmpty();

    foreach ($politica as $item) {
        expect($item['dias'])->toBeGreaterThan(0);
        // Toda chave da policy tem lei mapeada — '—' significa contexto novo no
        // config sem a base legal correspondente, que e achado, nao detalhe.
        expect($item['lei'])->not->toBe('—');
    }
})->group('arquivos', 'lgpd');

it('a policy de retencao e ALCANCAVEL — o config do modulo esta registrado', function () {
    // O provider nao tinha `mergeConfigFrom` nenhum (medido 2026-08-24). Todo o resto do
    // modulo sobrevivia por default inline; so a policy, que nao tem default, ficava nula.
    expect(config('arquivos.retention_days_policy'))->toBeArray()->not->toBeEmpty();
    expect(config('arquivos.retention_days_policy.nfe-xml'))->toBe(1825);
})->group('arquivos');

it('UC-ARQIDX-01 · todo bucket que a Request aceita EXISTE no enum do banco', function () {
    // Comportamental, e nasceu de bug real. Ate 2026-08-25 havia QUATRO listas de bucket que
    // nao batiam: o enum do banco (7 valores, default `active`), o que o CuradorEngine grava
    // (4), o que a Request aceitava (`public`/`internal`/`sensitive`/`vault`) e os chips da
    // tela (`sensitive`/`common`/`public`). So `sensitive` existia nas quatro.
    //
    // Efeito medido no smoke de producao: arquivo real com `bucket=active` era REJEITADO pela
    // Request com 422, e os chips filtravam por valores que o banco nao tem — lista sempre
    // vazia. So o chip "Todos" funcionava. Nenhum gate pegaria: e divergencia entre camadas,
    // nao erro de sintaxe.
    $migration = file_get_contents(base_path(
        'Modules/Arquivos/Database/Migrations/2026_05_10_000001_create_arquivos_table.php'
    ));

    // O bloco `$table->enum('bucket', [...])` da migration e a fonte FISICA: o MySQL recusa
    // qualquer valor fora dele.
    preg_match("/enum\('bucket',\s*\[(.*?)\]/s", $migration, $m);
    expect($m)->not->toBeEmpty();

    preg_match_all("/'([a-z_]+)'/", $m[1], $mm);
    $doBanco = $mm[1];
    expect($doBanco)->toContain('active');

    $request = file_get_contents(base_path('Modules/Arquivos/Http/Requests/ListArquivosRequest.php'));
    preg_match("/Rule::in\(\[(.*?)\]\)/s", $request, $r);
    expect($r)->not->toBeEmpty();

    preg_match_all("/'([a-z_]+)'/", $r[1], $rr);

    foreach ($rr[1] as $aceito) {
        expect($doBanco)->toContain($aceito);
    }
})->group('arquivos');
it('UC-ARQIDX-01 · a tela tem entrada no sidebar, com as 3 camadas de habilitação', function () {
    // Nasceu de defeito real: `modifyAdminMenu()` era `no-op` até 2026-08-25, com um
    // comentário dizendo que o módulo "não tem tela própria". A rota respondia 200 em
    // produção e NINGUÉM a alcançava pelo menu — só por URL direta. Nenhum gate pegaria:
    // um método vazio é sintaticamente perfeito.
    //
    // ⚠️ LIMITE DESTE ASSERT: ele lê o CÓDIGO, não o menu renderizado. Prova que as 3
    // camadas continuam no caminho; NÃO prova que o item aparece pro usuário. Essa prova é
    // o smoke com olho humano — foi assim que o defeito foi achado, e não há substituto.
    $codigo = arquivosCodigoSemComentarios(
        base_path('Modules/Arquivos/Http/Controllers/DataController.php')
    );

    // Deixou de ser no-op.
    expect($codigo)->toContain('Menu::modify');
    expect($codigo)->toContain("url('/arquivos')");

    // Camada 1 — módulo no pacote do business.
    expect($codigo)->toContain('arquivos_module');
    expect($codigo)->toContain('hasThePermissionInSubscription');

    // Camada 3 — permission por função.
    expect($codigo)->toContain("can('arquivos.access')");

    // Proibição Tier 0: habilitar módulo por business NUNCA é hardcode de id.
    expect($codigo)->not->toMatch('/business_id\s*===?\s*\d+/');
})->group('arquivos', 'multi-tenant');
// =============================================================================
// Trilha (onda 1 · PR-2) — `arquivos_audit_log`, read-only.
//
// Os três primeiros testes daqui DISPENSAM banco (invocam método puro), então valem
// nas duas lanes. Os dois últimos precisam de MySQL semeado e pulam na lane sqlite —
// o lar deles é o `arquivos-pest.yml`, onde este arquivo já está na allowlist.
// =============================================================================

/**
 * id de arquivo fictício pras fixtures da trilha.
 *
 * Alto de propósito: `arquivos_audit_log.arquivo_id` NÃO tem FK (comentada na migration
 * 2026_05_10_000002) e a trilha não faz join com `arquivos` — então a linha existe sem
 * arquivo por trás, e o cleanup acha as fixtures por este id sem tocar dado de ninguém.
 */
if (! function_exists('arquivosTrilhaFixtureId')) {
    function arquivosTrilhaFixtureId(int $businessId): int
    {
        return 987654000 + $businessId;
    }
}

if (! function_exists('arquivosTrilhaPayloadDe')) {
    function arquivosTrilhaPayloadDe(array $filtros = []): array
    {
        $c = new ArquivosAdminController();
        $m = new ReflectionMethod($c, 'buildTrilhaPayload');
        $m->setAccessible(true);

        return $m->invoke($c, array_merge([
            'tab' => 'trilha', 'from' => null, 'to' => null, 'acao' => null, 'per_page' => 25,
        ], $filtros));
    }
}

it('UC-ARQIDX-02 · sem business_id na sessao a trilha devolve VAZIO — nunca tudo', function () {
    // Fail-closed, e é onde a trilha diverge do model de propósito: o global scope do
    // `Arquivo` faz `if ($businessId !== null)` e, sem sessão, deixa a query passar SEM
    // filtro. Repetir essa aposta numa tabela sem scope seria servir o log inteiro do
    // sistema. Este teste não toca o banco: o método retorna antes disso.
    session()->forget('user');
    session()->forget('business');

    $payload = arquivosTrilhaPayloadDe();

    expect($payload['eventos']['data'])->toBe([]);
    expect($payload['eventos']['total'])->toBe(0);
    expect($payload['acoes'])->toBe([]);
})->group('arquivos', 'multi-tenant');

it('UC-ARQIDX-02 · a linha da trilha expoe id do arquivo, NUNCA o nome', function () {
    // Comportamental e sem banco: alimenta o formatador com uma linha crua e olha o que
    // sai. O charter proíbe filename em vista de governança, e o protótipo desenha a
    // coluna como `#id` — o contrato é o conjunto de chaves, não a intenção do docblock.
    $c = new ArquivosAdminController();
    $m = new ReflectionMethod($c, 'linhaTrilha');
    $m->setAccessible(true);

    $linha = $m->invoke($c, (object) [
        'id'         => 42,
        'created_at' => '2026-08-25 14:07:33',
        'action'     => 'signed_url_consumed',
        'arquivo_id' => 7,
        'quem'       => 'Wagner Rodrigues',
        'payload'    => '{"ip":"10.0.0.7","agent":"Mozilla"}',
    ]);

    expect(array_keys($linha))->toBe(['id', 'quando', 'acao', 'arquivo', 'quem', 'detalhe']);
    expect($linha['arquivo'])->toBe(7);
    expect($linha['quando'])->toBe('2026-08-25 14:07');
    expect($linha['detalhe'])->toBe('ip=10.0.0.7 · agent=Mozilla');
})->group('arquivos', 'lgpd');

it('UC-ARQIDX-02 · o detalhe resume o payload — bool vira palavra e lixo nao quebra a tela', function () {
    // `payload` é campo livre: cada gravador escreve o seu. O formatador precisa aguentar
    // o que os 4 call-sites de hoje escrevem E o que o quinto vier a escrever.
    $c = new ArquivosAdminController();
    $m = new ReflectionMethod($c, 'resumoPayload');
    $m->setAccessible(true);

    expect($m->invoke($c, null))->toBeNull();
    expect($m->invoke($c, ''))->toBeNull();
    // `false` é informação (o arquivo NÃO saiu do disco) — sumir com ela seria mentir.
    expect($m->invoke($c, '{"file_removed_from_disk":false,"retention_days":90}'))
        ->toBe('file_removed_from_disk=não · retention_days=90');
    // JSON quebrado não derruba a linha: vira texto truncado.
    expect($m->invoke($c, 'isto nao e json'))->toBe('isto nao e json');
})->group('arquivos');

it('UC-ARQIDX-02 · a trilha do tenant 98 NUNCA mostra evento do 99 (Tier 0, cross-tenant)', function () {
    if (! Schema::hasTable('arquivos_audit_log')) {
        $this->markTestSkipped('arquivos_audit_log ausente — a prova cross-tenant roda na lane MySQL.');
    }

    // Pela CLASSE, nunca pelo trait. `WithSeededTenant::SEEDED_TENANT_ID` é fatal em PHP 8.2+
    // ("Cannot access trait constant ... directly") — medido em 8.4. A primeira versão deste
    // arquivo fez isso no `afterEach` e derrubou os 13 testes da suíte, inclusive os antigos:
    // o teardown roda depois de CADA teste, então um Error ali reprova o arquivo inteiro.
    $proprio    = Tests\TestCase::SEEDED_TENANT_ID;         // 98 — fictício
    $adversario = Tests\TestCase::SUPPORT_CLIENT_TENANT_ID; // 99 — o outro

    foreach ([$proprio, $adversario] as $biz) {
        DB::table('arquivos_audit_log')->insert([
            'arquivo_id'  => arquivosTrilhaFixtureId($biz),
            'business_id' => $biz,
            'user_id'     => null,
            'action'      => 'upload',
            'payload'     => json_encode(['fixture' => 'trilha-tier0']),
            'created_at'  => now(),
        ]);
    }

    session(['user' => ['business_id' => $proprio]]);

    $payload  = arquivosTrilhaPayloadDe();
    $arquivos = array_column($payload['eventos']['data'], 'arquivo');

    // O evento do adversário não pode aparecer — e o do próprio TEM de aparecer, senão um
    // filtro quebrado (que zera tudo) passaria por isolamento.
    expect($arquivos)->toContain(arquivosTrilhaFixtureId($proprio));
    expect($arquivos)->not->toContain(arquivosTrilhaFixtureId($adversario));

    // As FACETAS também são query: se o `where` faltar só nelas, o vazamento vira um
    // número no chip. Sem filtro de ação, a soma delas tem de bater com o total da lista.
    $somaFacetas = array_sum(array_column($payload['acoes'], 'total'));
    expect($somaFacetas)->toBe($payload['eventos']['total']);
})->group('arquivos', 'multi-tenant');

it('UC-ARQIDX-02 · o filtro de acao restringe a lista sem apagar os outros chips', function () {
    if (! Schema::hasTable('arquivos_audit_log')) {
        $this->markTestSkipped('arquivos_audit_log ausente — roda na lane MySQL.');
    }

    $biz = Tests\TestCase::SEEDED_TENANT_ID;

    foreach (['upload', 'restore'] as $acao) {
        DB::table('arquivos_audit_log')->insert([
            'arquivo_id'  => arquivosTrilhaFixtureId($biz),
            'business_id' => $biz,
            'user_id'     => null,
            'action'      => $acao,
            'payload'     => null,
            'created_at'  => now(),
        ]);
    }

    session(['user' => ['business_id' => $biz]]);

    $payload = arquivosTrilhaPayloadDe(['acao' => 'restore']);

    // Toda linha listada é da ação pedida.
    expect(array_unique(array_column($payload['eventos']['data'], 'acao')))->toBe(['restore']);

    // E os chips seguem mostrando as OUTRAS ações: faceta que só conta a si mesma deixa
    // de ser filtro — vira beco sem saída.
    expect(array_column($payload['acoes'], 'acao'))->toContain('upload');
})->group('arquivos');

// =============================================================================
// Cofre (onda 1 · PR-4) — saúde do armazenamento, read-only.
//
// A agregação NÃO mora no controller, e a razão é este arquivo: o achado de
// duplicado agrupa por hash, e o assert de LGPD acima reprova a menção a hash em
// QUALQUER método do controller. Afrouxá-lo pra caber seria trocar a defesa pela
// conveniência — então a query foi pro `CofreStatsReader` e o que o gate protege de
// verdade (hash e caminho não chegarem à tela) passou a ser defendido por assert
// COMPORTAMENTAL sobre o payload, mais abaixo. Presence-gate no controller,
// comportamento no payload: aperta, não afrouxa.
// =============================================================================

/**
 * Disco sentinela das fixtures do cofre.
 *
 * O cofre agrega o acervo INTEIRO do business, e a lane roda contra um banco que
 * persiste entre testes. Asserir sobre o total do tenant amarraria o teste ao que
 * outra suíte deixou pra trás; asserir sobre o card de um disco que só existe aqui
 * dá número exato — e mantém a prova cross-tenant afiada, porque o adversário grava
 * no MESMO disco: se vazar, o número deste card muda.
 */
if (! function_exists('arquivosCofreDisco')) {
    function arquivosCofreDisco(): string
    {
        return 'fixture-cofre';
    }
}

if (! function_exists('arquivosCofreInsere')) {
    function arquivosCofreInsere(int $businessId, array $over = []): void
    {
        DB::table('arquivos')->insert(array_merge([
            'business_id'     => $businessId,
            'disk'            => arquivosCofreDisco(),
            'storage_path'    => "biz-{$businessId}/fixture/padrao.xml",
            'original_name'   => 'fixture-padrao.xml',
            'mime_type'       => 'application/xml',
            'size_bytes'      => 1024,
            'md5'             => str_repeat('c', 32),
            'bucket'          => 'active',
            'sub_destination' => '__fixture-cofre',
            'created_at'      => now(),
            'updated_at'      => now(),
        ], $over));
    }
}

if (! function_exists('arquivosCofrePayload')) {
    function arquivosCofrePayload(): array
    {
        return (new Modules\Arquivos\Services\CofreStatsReader())->fetch();
    }
}

it('UC-ARQIDX-03 · sem business_id na sessao o cofre nao diz "0 achados" — diz que NAO MEDIU', function () {
    // Portão fail-closed. O global scope do `Arquivo` faz `if ($businessId !== null)`,
    // logo sem sessão a query passaria SEM filtro e o cofre somaria o acervo de todos
    // os tenants. Devolver zeros também seria errado por outro motivo: zero é a
    // resposta de um acervo limpo, e afirmar saúde sem ter medido é o defeito que a
    // flag `disponivel` existe pra impedir. Não toca o banco: retorna antes.
    session()->forget('user');
    session()->forget('business');

    $payload = arquivosCofrePayload();

    expect($payload['disponivel'])->toBeFalse();
    expect($payload['discos'])->toBe([]);
    expect($payload['orfaos']['total'])->toBe(0);
    expect($payload['duplicados']['grupos'])->toBe(0);
})->group('arquivos', 'multi-tenant');

it('UC-ARQIDX-03 · o COFRE le pelo model e NAO repete o where de business_id', function () {
    // Espelho do assert do acervo, um arquivo adiante: `arquivos` TEM model, logo TEM
    // global scope, logo repetir o filtro esconderia uma quebra dele. É o oposto da
    // trilha — e é por isso que os três asserts existem separados.
    $reader = base_path('Modules/Arquivos/Services/CofreStatsReader.php');
    $codigo = arquivosCodigoSemComentarios($reader);

    expect($codigo)->toContain('Arquivo::query()');
    expect($codigo)->not->toContain("where('business_id'");
    expect($codigo)->not->toContain("where('arquivos.business_id'");
    expect($codigo)->not->toContain('withoutGlobalScopes');
})->group('arquivos', 'multi-tenant');

it('UC-ARQIDX-03 · `toBase()` NAO derruba o global scope — o recorte por business sobrevive', function () {
    // O leitor agrega com `->toBase()->get()` porque agregação hidratada em model devolve
    // `Arquivo` com aliases que a classe não declara (o PHPStan reprova, e com razão: alias
    // de agregação não é atributo). Mas o nome `toBase` sugere "desce pro query builder cru",
    // e se fosse isso o recorte Tier 0 iria junto — vazamento cross-tenant.
    //
    // Não é: `Eloquent\Builder::toBase()` é `applyScopes()->getQuery()`. Este teste prova a
    // propriedade em vez de confiar na leitura do vendor, e prova SEM banco (o `toSql()` não
    // executa nada), então vale nas duas lanes — inclusive na sqlite, onde a prova
    // comportamental cross-tenant pula.
    session(['user' => ['business_id' => Tests\TestCase::SEEDED_TENANT_ID]]);

    $sql = Modules\Arquivos\Entities\Arquivo::query()
        ->select('disk')
        ->groupBy('disk')
        ->toBase()
        ->toSql();

    expect($sql)->toContain('business_id');

    // Controle negativo: sem sessão o scope não filtra (é `if ($businessId !== null)`), e é
    // por isso que o leitor tem portão fail-closed ANTES de perguntar. Se este assert um dia
    // falhar, o scope passou a ser fail-closed sozinho e o portão virou redundante — o que é
    // notícia boa, mas precisa ser lida, não herdada.
    session()->forget('user');
    session()->forget('business');

    $semSessao = Modules\Arquivos\Entities\Arquivo::query()->select('disk')->toBase()->toSql();

    expect($semSessao)->not->toContain('business_id');
})->group('arquivos', 'multi-tenant');

it('UC-ARQIDX-03 · o cap do cofre vem da CONFIG que o vault cobra, nunca de um 50 escrito na tela', function () {
    // Se o cap virar literal aqui, a tela passa a mentir no dia em que alguém ajustar
    // ARQUIVOS_VAULT_MAX_FILE_SIZE_MB no .env — e o `VaultEncryptionService` seguiria
    // recusando por outro número. Comportamental: muda a config e olha o que sai.
    $m = new ReflectionMethod(Modules\Arquivos\Services\CofreStatsReader::class, 'capMb');
    $m->setAccessible(true);
    $reader = new Modules\Arquivos\Services\CofreStatsReader();

    config(['arquivos.vault_max_file_size_mb' => 7]);
    expect($m->invoke($reader))->toBe(7);

    // `<= 0` é RuntimeException no serviço (o cap não pode ser desligado). Numa vista
    // de leitura isso vira default: derrubar a página não é o jeito de noticiar .env torto.
    config(['arquivos.vault_max_file_size_mb' => 0]);
    expect($m->invoke($reader))->toBe(50);
})->group('arquivos');

it('UC-ARQIDX-03 · o controller registra a prop de UMA vista so — a que esta aberta', function () {
    // O RUNBOOK declara isto e nada defendia: `Inertia::defer` adia a execução, mas o
    // cliente busca TODAS as props deferidas no segundo request — registrar duas faria
    // quem está no cofre pagar o `paginate` do acervo. Comportamental sem banco: o
    // defer não executa, então só as CHAVES são observadas.
    $props = function (?string $tab): array {
        $request = Modules\Arquivos\Http\Requests\ListArquivosRequest::create(
            '/arquivos', 'GET', $tab === null ? [] : ['tab' => $tab]
        );
        $response = (new ArquivosAdminController())->index($request);

        $p = new ReflectionProperty($response, 'props');
        $p->setAccessible(true);

        return array_keys($p->getValue($response));
    };

    // `filtros`, `politica` e `resumo` são EAGER e vão em toda vista: os três são baratos
    // e o cabeçalho depende deles pra pintar no primeiro render. A prop CARA é que muda.
    expect($props('cofre'))->toBe(['filtros', 'politica', 'resumo', 'pode_restaurar', 'cofre']);
    expect($props('retencao'))->toBe(['filtros', 'politica', 'resumo', 'pode_restaurar', 'retencao']);
    expect($props('trilha'))->toBe(['filtros', 'politica', 'resumo', 'pode_restaurar', 'trilha']);
    expect($props('acervo'))->toBe(['filtros', 'politica', 'resumo', 'pode_restaurar', 'acervo']);
    // `tab` ausente ou desconhecido cai no acervo por DECISÃO (o `match` tem default),
    // não por acidente de `if/else`.
    expect($props(null))->toBe(['filtros', 'politica', 'resumo', 'pode_restaurar', 'acervo']);
})->group('arquivos');

it('UC-ARQIDX-03 · o cofre do tenant 98 NUNCA conta arquivo do 99 (Tier 0, cross-tenant)', function () {
    if (! Schema::hasTable('arquivos')) {
        $this->markTestSkipped('tabela arquivos ausente — a prova cross-tenant roda na lane MySQL.');
    }

    $proprio    = Tests\TestCase::SEEDED_TENANT_ID;         // 98 — fictício
    $adversario = Tests\TestCase::SUPPORT_CLIENT_TENANT_ID; // 99 — o outro

    arquivosCofreInsere($proprio, ['size_bytes' => 1000, 'md5' => str_repeat('1', 32)]);
    arquivosCofreInsere($adversario, ['size_bytes' => 9000, 'md5' => str_repeat('9', 32)]);
    arquivosCofreInsere($adversario, ['size_bytes' => 9000, 'md5' => str_repeat('8', 32)]);

    session(['user' => ['business_id' => $proprio]]);

    $card = collect(arquivosCofrePayload()['discos'])
        ->firstWhere('disco', arquivosCofreDisco());

    // 1 arquivo e 1000 bytes: os 2 do adversário, no MESMO disco, não podem somar.
    expect($card)->not->toBeNull();
    expect($card['arquivos'])->toBe(1);
    expect($card['bytes'])->toBe(1000);
})->group('arquivos', 'multi-tenant');

it('UC-ARQIDX-03 · o duplicado separa registro repetido de disco ocupado duas vezes', function () {
    if (! Schema::hasTable('arquivos')) {
        $this->markTestSkipped('tabela arquivos ausente — roda na lane MySQL.');
    }

    $biz = Tests\TestCase::SEEDED_TENANT_ID;
    session(['user' => ['business_id' => $biz]]);

    // PRÉ-CONDIÇÃO EXPLÍCITA, e não é zelo: os exemplos são os 5 grupos com mais
    // cópias, e a lane roda contra um banco que PERSISTE entre execuções. Se outra
    // suíte deixar duplicados no tenant fictício, os meus grupos (2 cópias cada) podem
    // simplesmente não estar no topo — e o teste falharia longe da causa. Aferido aqui,
    // a falha diz o que é: o ambiente, não o código.
    expect(arquivosCofrePayload()['duplicados']['grupos'])
        ->toBe(0, 'tenant ficticio ja tem duplicado de outra suite — o top-5 deixaria de ser deterministico');

    // Mesmo conteúdo, MESMO caminho — o caminho é derivado do hash, então isto é o
    // caso comum: registro repetido, um arquivo só no disco.
    $hashJunto = str_repeat('a', 32);
    arquivosCofreInsere($biz, ['md5' => $hashJunto, 'original_name' => 'junto-1.xml', 'storage_path' => 'biz/2026/08/junto.xml']);
    arquivosCofreInsere($biz, ['md5' => $hashJunto, 'original_name' => 'junto-2.xml', 'storage_path' => 'biz/2026/08/junto.xml']);

    // Mesmo conteúdo, caminhos DIFERENTES (meses diferentes) — aí sim ocupa 2×.
    $hashSeparado = str_repeat('b', 32);
    arquivosCofreInsere($biz, ['md5' => $hashSeparado, 'original_name' => 'sep-1.xml', 'storage_path' => 'biz/2026/07/sep.xml']);
    arquivosCofreInsere($biz, ['md5' => $hashSeparado, 'original_name' => 'sep-2.xml', 'storage_path' => 'biz/2026/08/sep.xml']);

    $exemplos = collect(arquivosCofrePayload()['duplicados']['exemplos']);

    $junto = $exemplos->first(fn ($g) => in_array('junto-1.xml', $g['nomes'], true));
    $sep   = $exemplos->first(fn ($g) => in_array('sep-1.xml', $g['nomes'], true));

    expect($junto)->not->toBeNull();
    expect($junto['copias'])->toBe(2);
    expect($junto['caminhos'])->toBe(1);   // registro repetido, NÃO desperdício de disco

    expect($sep)->not->toBeNull();
    expect($sep['copias'])->toBe(2);
    expect($sep['caminhos'])->toBe(2);     // aí sim: dois arquivos físicos
})->group('arquivos');

it('UC-ARQIDX-03 · o payload do cofre NAO carrega hash nem caminho de disco (LGPD Art. 37)', function () {
    if (! Schema::hasTable('arquivos')) {
        $this->markTestSkipped('tabela arquivos ausente — roda na lane MySQL.');
    }

    // A contrapartida comportamental do presence-gate do controller: lá se lê o fonte,
    // aqui se olha o que de fato SAI. O leitor precisa do hash pra agrupar — o que o
    // charter proíbe é ele chegar à tela.
    $biz  = Tests\TestCase::SEEDED_TENANT_ID;
    $hash = str_repeat('d', 32);
    $caminho = 'biz-98/2026/08/segredo-no-caminho.xml';

    session(['user' => ['business_id' => $biz]]);

    // Mesma pré-condição do teste acima, e pelo mesmo motivo: o controle positivo lá
    // embaixo (`visivel.xml` PRECISA aparecer) só é confiável se o grupo estiver entre
    // os 5 exibidos.
    expect(arquivosCofrePayload()['duplicados']['grupos'])
        ->toBe(0, 'tenant ficticio ja tem duplicado de outra suite — o controle positivo deixaria de valer');

    arquivosCofreInsere($biz, ['md5' => $hash, 'storage_path' => $caminho, 'original_name' => 'visivel.xml']);
    arquivosCofreInsere($biz, ['md5' => $hash, 'storage_path' => $caminho, 'original_name' => 'visivel-2.xml']);

    $json = json_encode(arquivosCofrePayload(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    expect($json)->not->toContain($hash);
    expect($json)->not->toContain($caminho);
    expect($json)->not->toContain('segredo-no-caminho');
    // Controle positivo: se a asserção acima passasse com payload vazio, ela não
    // provaria nada — o nome do arquivo TEM de estar lá (o acervo já o mostra).
    expect($json)->toContain('visivel.xml');
})->group('arquivos', 'lgpd');

// =============================================================================
// Paridade com o protótipo (2026-08-25) — resumo eager que alimenta subtítulo,
// contadores das abas e a contagem dos chips.
// =============================================================================

it('UC-ARQIDX-01 · o resumo conta o ACERVO do business, nunca a pagina', function () {
    if (! Schema::hasTable('arquivos')) {
        $this->markTestSkipped('tabela arquivos ausente — roda na lane MySQL.');
    }

    // O subtítulo dizia "N nesta página", que é outro número: com `per_page` menor que o
    // acervo, os dois divergem — e era o da página que aparecia no cabeçalho. Este teste
    // fixa que o resumo fala do acervo inteiro.
    $biz = Tests\TestCase::SEEDED_TENANT_ID;
    session(['user' => ['business_id' => $biz]]);

    $antes = arquivosResumoDe();

    arquivosCofreInsere($biz, ['bucket' => 'sensitive', 'size_bytes' => 100, 'md5' => str_repeat('e', 32), 'storage_path' => 'r/1']);
    arquivosCofreInsere($biz, ['bucket' => 'discard', 'size_bytes' => 300, 'md5' => str_repeat('f', 32), 'storage_path' => 'r/2']);

    $depois = arquivosResumoDe();

    expect($depois['arquivos'])->toBe($antes['arquivos'] + 2);
    expect($depois['bytes'])->toBe($antes['bytes'] + 400);
    // O `por_bucket` alimenta a contagem de cada chip — sem ele o chip mostraria número
    // do bucket errado, que é pior que não mostrar número nenhum.
    expect($depois['por_bucket']['sensitive'] ?? 0)->toBe(($antes['por_bucket']['sensitive'] ?? 0) + 1);
    expect($depois['por_bucket']['discard'] ?? 0)->toBe(($antes['por_bucket']['discard'] ?? 0) + 1);
})->group('arquivos');

it('UC-ARQIDX-01 · o index() NAO estoura quando a tabela nao existe — prop eager degrada', function () {
    // Nasceu de vermelho real (lane `Pest Arquivos`, sqlite sem migrate): o `resumo` é EAGER,
    // então executa DENTRO do `index()` — ao contrário das deferidas, que só são registradas.
    // Sem o guard de `Schema::hasTable`, a query estourava `QueryException` e derrubava a TELA
    // INTEIRA num ambiente sem o módulo migrado, não só o número.
    //
    // Este teste vale nas duas lanes e prova o caminho DEGRADADO: sem sessão, o portão
    // devolve o retrato vazio antes de qualquer query — logo nem a tabela é consultada.
    session()->forget('user');
    session()->forget('business');

    $request = Modules\Arquivos\Http\Requests\ListArquivosRequest::create('/arquivos', 'GET');
    $response = (new ArquivosAdminController())->index($request);

    $p = new ReflectionProperty($response, 'props');
    $p->setAccessible(true);
    $props = $p->getValue($response);

    expect(array_keys($props))->toBe(['filtros', 'politica', 'resumo', 'pode_restaurar', 'acervo']);
    expect($props['resumo'])->toBe([
        'arquivos' => 0, 'bytes' => 0, 'cifrados' => 0, 'eventos' => 0, 'por_bucket' => [],
    ]);
})->group('arquivos');

it('UC-ARQIDX-02 · sem business na sessao o contador de eventos e 0, nunca o total do sistema', function () {
    // Mesmo fail-closed da trilha, agora no contador da aba: `arquivos_audit_log` não tem
    // model, então sem `business_id` na sessão o `count()` traria o log de TODOS os
    // tenants — e o número apareceria no pill da aba, que é onde ninguém desconfia.
    session()->forget('user');
    session()->forget('business');

    expect(arquivosResumoDe()['eventos'])->toBe(0);
})->group('arquivos', 'multi-tenant');

if (! function_exists('arquivosResumoDe')) {
    function arquivosResumoDe(): array
    {
        $c = new ArquivosAdminController();
        $m = new ReflectionMethod($c, 'resumo');
        $m->setAccessible(true);

        return $m->invoke($c);
    }
}

// =============================================================================
// Retenção (onda 1 · PR-3) — a 4ª vista. Leitura pura.
// =============================================================================

if (! function_exists('arquivosRetencaoDe')) {
    function arquivosRetencaoDe(): array
    {
        return (new Modules\Arquivos\Services\RetencaoStatsReader())->fetch();
    }
}

it('UC-ARQIDX-04 · sem business na sessao a retencao nao diz "tudo em dia" — diz que NAO MEDIU', function () {
    // Mesmo portão do cofre, e pelo mesmo motivo: o global scope é fail-open, então sem
    // sessão a vista contaria o acervo de todos os tenants. E zero aqui seria pior que no
    // cofre — "0 passaram do prazo" numa tela de LGPD é a afirmação mais perigosa da tela.
    session()->forget('user');
    session()->forget('business');

    $r = arquivosRetencaoDe();

    expect($r['disponivel'])->toBeFalse();
    expect($r['kpis']['passou_do_prazo'])->toBe(0);
    expect($r['por_contexto'])->toBe([]);
})->group('arquivos', 'multi-tenant', 'lgpd');

it('UC-ARQIDX-04 · o grace e o aviso vem da CONFIG que o job cobra, nao de numero na tela', function () {
    // `Config/retention.php` NUNCA foi registrado no provider (achado desta leva): sem o
    // `mergeConfigFrom`, `config('arquivos_retention.*')` era null e a tela mostraria os
    // defaults inline como se fossem a política. Este teste morde os dois: o registro E o
    // valor.
    expect(config('arquivos_retention.grace_period_days'))->toBe(30);
    expect(config('arquivos_retention.notice_period_days'))->toBe(30);
    expect(config('arquivos_retention.strategy'))->toBe('hard_delete');
})->group('arquivos');

it('UC-ARQIDX-04 · o prazo por linha vence o da policy — a MESMA regra do acervo', function () {
    if (! Schema::hasTable('arquivos')) {
        $this->markTestSkipped('tabela arquivos ausente — roda na lane MySQL.');
    }

    $biz = Tests\TestCase::SEEDED_TENANT_ID;
    session(['user' => ['business_id' => $biz]]);

    $antes = arquivosRetencaoDe()['kpis'];

    // `nfe-xml` tem 1825 dias na policy. Criado há 800 dias, ele está LONGE de vencer pela
    // policy — mas com `retention_days = 700` na própria linha, já passou. É exatamente a
    // precedência que o `linha()` do acervo aplica, e reproduzi-la aqui é o ponto: um
    // resumo que ignorasse a coluna diria "no prazo" pra um arquivo vencido.
    arquivosCofreInsere($biz, [
        'sub_destination' => 'nfe-xml',
        'retention_days'  => 700,
        'created_at'      => now()->subDays(800),
        'md5'             => str_repeat('7', 32),
        'storage_path'    => 'ret/1',
    ]);

    $depois = arquivosRetencaoDe()['kpis'];

    expect($depois['passou_do_prazo'])->toBe($antes['passou_do_prazo'] + 1);
})->group('arquivos');

it('UC-ARQIDX-04 · o que esta no grace NAO conta como vencido — sao estados diferentes', function () {
    if (! Schema::hasTable('arquivos')) {
        $this->markTestSkipped('tabela arquivos ausente — roda na lane MySQL.');
    }

    $biz = Tests\TestCase::SEEDED_TENANT_ID;
    session(['user' => ['business_id' => $biz]]);

    $antes = arquivosRetencaoDe()['kpis'];

    // Soft-deleted ontem, prazo já vencido: está no GRACE (dá pra restaurar), não na fila
    // de "passou do prazo e continua no disco". Contar nos dois faria o operador correr
    // atrás de um arquivo que o job já tratou.
    arquivosCofreInsere($biz, [
        'sub_destination' => 'ticket-anexo',
        'created_at'      => now()->subDays(900),
        'deleted_at'      => now()->subDay(),
        'md5'             => str_repeat('8', 32),
        'storage_path'    => 'ret/2',
    ]);

    $depois = arquivosRetencaoDe()['kpis'];

    expect($depois['no_grace'])->toBe($antes['no_grace'] + 1);
    expect($depois['passou_do_prazo'])->toBe($antes['passou_do_prazo']);
})->group('arquivos');

// =============================================================================
// Baixar + "Vinculado a" (onda 1 · refino) — o que a linha do acervo OFERECE.
//
// As fixtures aqui são models NÃO PERSISTIDOS de propósito: `linha()` só lê atributos
// (não toca relação nem query), então o contrato vale nas DUAS lanes — inclusive na
// sqlite sem migrate, onde 107 dos testes deste módulo pulam. O único caso que precisa
// de banco é o de leitura pura, e ele pula explicitamente.
// =============================================================================

if (! function_exists('arquivosLinhaDe')) {
    /** Invoca o `linha()` privado do controller — o método que monta a linha do acervo. */
    function arquivosLinhaDe(Modules\Arquivos\Entities\Arquivo $a): array
    {
        $c = new ArquivosAdminController();
        $m = new ReflectionMethod($c, 'linha');
        $m->setAccessible(true);

        return $m->invoke($c, $a);
    }
}

if (! function_exists('arquivosFixtureLinha')) {
    /** Um `Arquivo` em memória, com o mínimo que `linha()` consome. */
    function arquivosFixtureLinha(array $over = []): Modules\Arquivos\Entities\Arquivo
    {
        $a = new Modules\Arquivos\Entities\Arquivo();

        foreach (array_merge([
            'id'              => 424242,
            'arquivable_type' => 'Modules\\OficinaAuto\\Entities\\ServiceOrder',
            'arquivable_id'   => 4,
            'disk'            => 'arquivos',
            'storage_path'    => 'biz-98/fixture/linha.xml',
            'original_name'   => 'fixture-linha.xml',
            'mime_type'       => 'application/xml',
            'size_bytes'      => 2048,
            'bucket'          => 'active',
            'sub_destination' => 'os-anexo',
            'created_at'      => now(),
        ], $over) as $campo => $valor) {
            $a->{$campo} = $valor;
        }

        return $a;
    }
}

it('UC-ARQIDX-05 · a linha oferece link ASSINADO pro DownloadController, valido por 60 min', function () {
    // O charter proíbe `Storage::url` (Non-Goal) e a ADR 0123 §6 manda passar pelo
    // `DownloadController` com link temporário. O endpoint JÁ existia — o que faltava era a
    // tela oferecer. O assert mede as TRÊS coisas que fazem o link ser o que ele diz ser:
    // o destino, a assinatura e o prazo.
    $url = arquivosLinhaDe(arquivosFixtureLinha())['download_url'];

    expect($url)->not->toBeNull();
    expect($url)->toContain('arquivos/download/424242');
    expect($url)->toContain('signature=');

    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    // 60 min — o mesmo prazo do `ArquivosService::signedUrl()`. Tolerância de 120s porque
    // entre montar a URL e ler o assert passa tempo de relógio; ela é larga o bastante pra
    // não piscar e curta o bastante pra reprovar quem trocar 60 por 1440.
    expect((int) $query['expires'])->toBeGreaterThan(now()->addMinutes(58)->timestamp);
    expect((int) $query['expires'])->toBeLessThan(now()->addMinutes(62)->timestamp);
})->group('arquivos');

it('UC-ARQIDX-05 · arquivo apagado ou sem conteudo NAO oferece download', function () {
    // Os dois casos terminam em 404 no `DownloadController`, por caminhos diferentes:
    // o apagado morre no `Arquivo::find()` (sem `withTrashed`), o sem-conteúdo morre no
    // `$disk->exists()`. Oferecer o botão seria oferecer um 404 — e é o `a.anon` que o
    // protótipo desabilita.
    $apagado = arquivosFixtureLinha(['deleted_at' => now()->subDay()]);
    $vazio   = arquivosFixtureLinha(['storage_path' => '']);

    expect(arquivosLinhaDe($apagado)['download_url'])->toBeNull();
    expect(arquivosLinhaDe($vazio)['download_url'])->toBeNull();

    // Controle negativo: sem as duas condições o link EXISTE — senão este teste ficaria
    // verde por um `download_url` que nunca é preenchido.
    expect(arquivosLinhaDe(arquivosFixtureLinha())['download_url'])->not->toBeNull();
})->group('arquivos');

it('UC-ARQIDX-05 · montar o link NAO escreve na trilha — a tela segue leitura pura', function () {
    if (! Schema::hasTable('arquivos_audit_log')) {
        $this->markTestSkipped('tabela arquivos_audit_log ausente — a prova comportamental roda na lane MySQL.');
    }

    // Por que este teste existe: `ArquivosService::signedUrl()` grava `signed_url_issued`
    // a CADA chamada. Usá-lo aqui faria cada abertura do acervo escrever 25 linhas de
    // auditoria — quebrando a leitura pura e afogando a própria vista Trilha em ruído de
    // renderização. O controller usa `URL::temporarySignedRoute` direto por isso.
    $antes = DB::table('arquivos_audit_log')->count();

    arquivosLinhaDe(arquivosFixtureLinha());

    expect(DB::table('arquivos_audit_log')->count())->toBe($antes);

    // CONTROLE POSITIVO — sem ele, "o contador não subiu" também seria verdade num
    // contador que não mede nada. O caminho que DEVE escrever escreve.
    if (! Schema::hasTable('arquivos')) {
        $this->markTestSkipped('tabela arquivos ausente — o controle positivo precisa de linha real.');
    }

    session(['user' => ['business_id' => Tests\TestCase::SEEDED_TENANT_ID]]);
    arquivosCofreInsere(Tests\TestCase::SEEDED_TENANT_ID, ['original_name' => 'controle-positivo.xml']);
    $persistido = Modules\Arquivos\Entities\Arquivo::query()->where('disk', arquivosCofreDisco())->firstOrFail();

    app(Modules\Arquivos\Services\ArquivosService::class)->signedUrl($persistido, 60);

    expect(DB::table('arquivos_audit_log')->count())->toBe($antes + 1);

})->group('arquivos');

it('UC-ARQIDX-06 · "Vinculado a" mostra o nome de NEGOCIO e leva a tela do dono quando ela existe', function () {
    // A tela imprimia `ServiceOrder #4` — nome da classe Eloquent, não nome da coisa. Os
    // dois tipos abaixo são os ÚNICOS com rota provada em `php artisan route:list` (o
    // runtime é o oráculo, não o `Routes/web.php`, que num app modular tem várias fontes).
    $os = arquivosLinhaDe(arquivosFixtureLinha());

    expect($os['dono_rotulo'])->toBe('Ordem de serviço');
    expect($os['dono_url'])->toContain('/oficina-auto/ordens-servico/4');
    // O valor técnico NÃO some — ele vai na sub-linha em mono, como o protótipo desenha.
    expect($os['dono_tipo'])->toBe('ServiceOrder');

    $repair = arquivosLinhaDe(arquivosFixtureLinha([
        'arquivable_type' => 'Modules\\Repair\\Entities\\JobSheet',
        'arquivable_id'   => 7,
    ]));

    expect($repair['dono_rotulo'])->toBe('Ordem de serviço (reparo)');
    expect($repair['dono_url'])->toContain('/repair/job-sheet/7');
})->group('arquivos');

it('UC-ARQIDX-06 · tipo SEM rota provada vira texto, nunca link morto', function () {
    // `NfeEmissao` tem rótulo de negócio mas nenhuma tela por id (o que existe é o
    // `danfe-pdf`, que devolve PDF). Ganha a tradução e NÃO ganha link.
    $nfe = arquivosLinhaDe(arquivosFixtureLinha([
        'arquivable_type' => 'Modules\\NfeBrasil\\Models\\NfeEmissao',
        'arquivable_id'   => 11,
    ]));

    expect($nfe['dono_rotulo'])->toBe('Emissão de NF-e');
    expect($nfe['dono_url'])->toBeNull();

    // Tipo fora do mapa não é erro: cai no `class_basename` cru — exatamente o que a tela
    // já fazia antes. Módulo novo que adotar `HasArquivos` aparece assim até alguém
    // acrescentar a linha dele.
    $desconhecido = arquivosLinhaDe(arquivosFixtureLinha([
        'arquivable_type' => 'Modules\\Inexistente\\Entities\\CoisaNova',
        'arquivable_id'   => 3,
    ]));

    expect($desconhecido['dono_rotulo'])->toBe('CoisaNova');
    expect($desconhecido['dono_url'])->toBeNull();

    // Órfão continua sendo ACHADO, não item: sem tipo não há rótulo nem destino.
    $orfao = arquivosLinhaDe(arquivosFixtureLinha([
        'arquivable_type' => null,
        'arquivable_id'   => null,
    ]));

    expect($orfao['orfao'])->toBeTrue();
    expect($orfao['dono_rotulo'])->toBeNull();
    expect($orfao['dono_url'])->toBeNull();
})->group('arquivos');

afterEach(function () {
    // Cleanup por id sentinela — sem RefreshDatabase, que dropa o schema e limparia o
    // seed compartilhado da lane (o próprio workflow veta arquivos que fazem isso).
    // A trilha (`arquivos_audit_log`) não é limpa por DELETE: ela ganha trigger append-only
    // (lote L2) e o arquivo roda em DatabaseTransactions, que desfaz o que o teste gravou.

    // Fixtures do cofre — a âncora é o `disk`, NÃO o `sub_destination`.
    //
    // Ela já foi `sub_destination = '__fixture-cofre'` e isso vazou: os dois testes de
    // UC-ARQIDX-04 precisam de um contexto REAL (`nfe-xml`, `ticket-anexo`) pra exercer a
    // precedência do prazo, então sobrescrevem justamente o campo que a limpeza usava
    // como marcador. As linhas sobreviviam ao `afterEach` carregando o `disk` do helper —
    // e como o cross-tenant de UC-ARQIDX-03 mede o card DESSE disco, ele passava a contar
    // 2 onde esperava 1. Pior sintoma possível: ordem aleatória do Pest decidindo se o
    // assert Tier 0 mais importante do arquivo é verde ou vermelho.
    //
    // O `disk` é o marcador certo porque é do HELPER, não do caso: `arquivosCofreInsere`
    // sempre o escreve e nenhum caller o sobrescreve (medido). E `fixture-cofre` não
    // existe em caminho de produção nenhum — as 3 ocorrências no repo estão neste arquivo.
    // Sem `business_id` no filtro de propósito: o adversário 99 grava no mesmo disco e
    // também tem que sair.
    //
    // `delete()` direto na tabela porque o model tem SoftDeletes: um soft-delete deixaria
    // a linha lá, e o próximo teste contaria o lixo do anterior.
    if (Schema::hasTable('arquivos')) {
        DB::table('arquivos')->where('disk', arquivosCofreDisco())->delete();
    }
});

/*
| UC-ARQIDX-07 · Classificar (onda 2 · PR-6 · thread 02 do playbook).
| O Request é montado à mão e o método chamado direto, como o resto do arquivo faz com a
| trilha: o que se prova é o controller, não o kernel HTTP.
*/
if (! function_exists('arquivosClassificarRequest')) {
    function arquivosClassificarRequest(int $id, array $dados): Modules\Arquivos\Http\Requests\ReclassifyArquivoRequest
    {
        $req = Modules\Arquivos\Http\Requests\ReclassifyArquivoRequest::create(
            "/arquivos/{$id}/classificar", 'POST', array_merge(['arquivo_id' => $id], $dados)
        );
        $req->setLaravelSession(app('session.store'));
        $req->setUserResolver(fn () => new stdClass());

        return $req;
    }
}

if (! function_exists('arquivosFixtureId')) {
    function arquivosFixtureId(int $businessId): int
    {
        arquivosCofreInsere($businessId, ['storage_path' => "biz-{$businessId}/fixture/classificar.pdf", 'original_name' => 'fixture-classificar.pdf']);

        return (int) DB::table('arquivos')->where('disk', arquivosCofreDisco())->where('business_id', $businessId)->max('id');
    }
}

it('UC-ARQIDX-07 · a rota de classificar e POST, numerica e atras de arquivos.access', function () {
    $rotas = file_get_contents(base_path('Modules/Arquivos/Routes/web.php'));

    expect($rotas)->toContain("Route::post('{arquivo}/classificar'");
    expect($rotas)->toContain("->whereNumber('arquivo')");
    expect($rotas)->toContain("->name('arquivos.classificar')");
    // 3 + restaurar, que desde a decisão [W] 2026-10-01 pede TAMBÉM superadmin (array).
    expect(substr_count($rotas, "->middleware('can:arquivos.access')"))->toBe(3);
    expect($rotas)->toContain("->middleware(['can:arquivos.access', 'can:superadmin'])");
})->group('arquivos');

it('UC-ARQIDX-07 · classificar passa pela Request de motivo e pelo Service — nunca grava o model direto', function () {
    $corpo = arquivosCorpoDoMetodo(
        base_path('Modules/Arquivos/Http/Controllers/ArquivosAdminController.php'), 'classificar'
    );

    expect($corpo)->toContain('ReclassifyArquivoRequest $request');
    expect($corpo)->toContain('ArquivosService::class)->classify(');
    expect($corpo)->toContain('findOrFail(');
    expect($corpo)->not->toContain('->save(');
    expect($corpo)->not->toContain('withoutGlobalScope');
})->group('arquivos', 'multi-tenant');

it('UC-ARQIDX-07 · a Request recusa arquivo de OUTRO business (Tier 0, cross-tenant)', function () {
    if (! Schema::hasTable('arquivos')) {
        $this->markTestSkipped('tabela arquivos ausente — a prova cross-tenant roda na lane MySQL.');
    }

    $proprio    = Tests\TestCase::SEEDED_TENANT_ID;
    $adversario = Tests\TestCase::SUPPORT_CLIENT_TENANT_ID;
    $doAdversario = arquivosFixtureId($adversario);
    $doProprio    = arquivosFixtureId($proprio);

    session(['user' => ['business_id' => $proprio]]);

    expect(arquivosClassificarRequest($doAdversario, ['motivo' => 'teste cross'])->authorize())->toBeFalse();
    // Controle positivo: sem ele, uma Request que recusa TUDO passaria por isolamento.
    expect(arquivosClassificarRequest($doProprio, ['motivo' => 'teste cross'])->authorize())->toBeTrue();
})->group('arquivos', 'multi-tenant');

// @covers-us US-ARQ-027
it('UC-ARQIDX-07 · classificar grava classified_at e a trilha guarda o MOTIVO no business do arquivo', function () {
    if (! Schema::hasTable('arquivos') || ! Schema::hasTable('arquivos_audit_log')) {
        $this->markTestSkipped('tabelas do Arquivos ausentes — roda na lane MySQL.');
    }

    $biz = Tests\TestCase::SEEDED_TENANT_ID;
    $id  = arquivosFixtureId($biz);
    session(['user' => ['business_id' => $biz]]);

    $resp = (new ArquivosAdminController())->classificar(
        arquivosClassificarRequest($id, ['motivo' => 'acervo antigo sem regra']), $id
    );

    expect($resp->getStatusCode())->toBe(302);
    expect(DB::table('arquivos')->where('id', $id)->value('classified_at'))->not->toBeNull();

    $linha = DB::table('arquivos_audit_log')->where('arquivo_id', $id)->where('action', 'classify')->first();
    expect($linha)->not->toBeNull();
    expect((int) $linha->business_id)->toBe($biz);
    expect(json_decode($linha->payload, true)['motivo'])->toBe('acervo antigo sem regra');
    // O Service segue auditando o resultado das regras — as duas linhas convivem.
    expect(DB::table('arquivos_audit_log')->where('arquivo_id', $id)->where('action', 'reclassify')->count())->toBe(1);
})->group('arquivos');

it('UC-ARQIDX-07 · force_bucket e RECUSADO — nada muda e nada vai pra trilha', function () {
    if (! Schema::hasTable('arquivos') || ! Schema::hasTable('arquivos_audit_log')) {
        $this->markTestSkipped('tabelas do Arquivos ausentes — roda na lane MySQL.');
    }

    $biz = Tests\TestCase::SEEDED_TENANT_ID;
    $id  = arquivosFixtureId($biz);
    session(['user' => ['business_id' => $biz]]);
    $antes = DB::table('arquivos_audit_log')->where('arquivo_id', $id)->count();

    (new ArquivosAdminController())->classificar(
        arquivosClassificarRequest($id, ['motivo' => 'forcar cofre', 'force_bucket' => 'vault']), $id
    );

    expect(session('errors')?->has('force_bucket'))->toBeTrue();
    expect(DB::table('arquivos')->where('id', $id)->value('classified_at'))->toBeNull();
    expect(DB::table('arquivos_audit_log')->where('arquivo_id', $id)->count())->toBe($antes);
})->group('arquivos');

/*
| UC-ARQIDX-08 · Excluir (soft-delete) e restaurar dentro do grace (onda 2 · PR-7 · thread 03).
| Mesmo desenho do UC-ARQIDX-07: Request montada à mão, controller chamado direto.
*/
if (! function_exists('arquivosExcluirRequest')) {
    /** @param class-string<Illuminate\Foundation\Http\FormRequest> $classe */
    function arquivosExcluirRequest(string $classe, string $acao, int $id, array $dados): Illuminate\Foundation\Http\FormRequest
    {
        $req = $classe::create("/arquivos/{$id}/{$acao}", 'POST', array_merge(['arquivo_id' => $id], $dados));
        $req->setLaravelSession(app('session.store'));
        // A RestoreArquivoRequest pergunta `can('superadmin')` — o usuário-fixture responde sim.
        $req->setUserResolver(fn () => new class {
            public function can(string $p): bool
            {
                return $p === 'superadmin';
            }
        });

        return $req;
    }
}

it('UC-ARQIDX-08 · excluir e restaurar sao POST, numericos e atras de arquivos.access', function () {
    $rotas = file_get_contents(base_path('Modules/Arquivos/Routes/web.php'));

    expect($rotas)->toContain("Route::post('{arquivo}/excluir'");
    expect($rotas)->toContain("Route::post('{arquivo}/restaurar'");
    expect($rotas)->toContain("->name('arquivos.excluir')");
    expect($rotas)->toContain("->name('arquivos.restaurar')");
    expect(substr_count($rotas, "->whereNumber('arquivo')"))->toBe(3);
})->group('arquivos');

it('UC-ARQIDX-08 · excluir e restaurar passam pelo Service — nunca hard-delete nem purge', function () {
    $arquivo = base_path('Modules/Arquivos/Http/Controllers/ArquivosAdminController.php');
    $excluir   = arquivosCorpoDoMetodo($arquivo, 'excluir');
    $restaurar = arquivosCorpoDoMetodo($arquivo, 'restaurar');

    expect($excluir)->toContain('DeleteArquivoRequest $request');
    expect($excluir)->toContain('ArquivosService::class)->softDelete(');
    expect($restaurar)->toContain('RestoreArquivoRequest $request');
    expect($restaurar)->toContain('ArquivosService::class)->restore(');
    expect($restaurar)->toContain('dentroDoGrace(');
    foreach ([$excluir, $restaurar] as $corpo) {
        foreach (['forceDelete', 'purge', '->delete(', 'withoutGlobalScope'] as $proibido) {
            expect($corpo)->not->toContain($proibido);
        }
    }
})->group('arquivos', 'multi-tenant');

it('UC-ARQIDX-08 · a linha so e restauravel DENTRO do grace — fora dele nao ha botao', function () {
    $dentro = arquivosLinhaDe(arquivosFixtureLinha(['deleted_at' => now()->subDays(5)]));
    $fora   = arquivosLinhaDe(arquivosFixtureLinha(['deleted_at' => now()->subDays(45)]));
    $vivo   = arquivosLinhaDe(arquivosFixtureLinha());

    expect($dentro['restauravel'])->toBeTrue();
    expect($dentro['restaurar_ate'])->toBe(now()->subDays(5)->addDays(30)->toDateString());
    expect($fora['restauravel'])->toBeFalse();
    expect($vivo['restauravel'])->toBeFalse();
    expect($vivo['restaurar_ate'])->toBeNull();
})->group('arquivos');

it('UC-ARQIDX-08 · as Requests recusam arquivo de OUTRO business (Tier 0, cross-tenant 98 x 99)', function () {
    if (! Schema::hasTable('arquivos')) {
        $this->markTestSkipped('tabela arquivos ausente — a prova cross-tenant roda na lane MySQL.');
    }

    $proprio    = Tests\TestCase::SEEDED_TENANT_ID;
    $adversario = Tests\TestCase::SUPPORT_CLIENT_TENANT_ID;
    $doAdversario = arquivosFixtureId($adversario);
    $doProprio    = arquivosFixtureId($proprio);
    $del = Modules\Arquivos\Http\Requests\DeleteArquivoRequest::class;
    $res = Modules\Arquivos\Http\Requests\RestoreArquivoRequest::class;

    session(['user' => ['business_id' => $proprio]]);
    expect(arquivosExcluirRequest($del, 'excluir', $doAdversario, ['reason' => 'teste cross'])->authorize())->toBeFalse();
    expect(arquivosExcluirRequest($del, 'excluir', $doProprio, ['reason' => 'teste cross'])->authorize())->toBeTrue();

    DB::table('arquivos')->whereIn('id', [$doAdversario, $doProprio])->update(['deleted_at' => now()->subDay()]);
    expect(arquivosExcluirRequest($res, 'restaurar', $doAdversario, ['reason' => 'teste cross'])->authorize())->toBeFalse();
    // Controle positivo: sem ele, uma Request que recusa TUDO passaria por isolamento.
    expect(arquivosExcluirRequest($res, 'restaurar', $doProprio, ['reason' => 'teste cross'])->authorize())->toBeTrue();

    // Segunda perna: o controller também não alcança o arquivo do 99.
    expect(fn () => (new ArquivosAdminController())->restaurar(
        arquivosExcluirRequest($res, 'restaurar', $doAdversario, ['reason' => 'teste cross']), $doAdversario
    ))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect(DB::table('arquivos')->where('id', $doAdversario)->value('deleted_at'))->not->toBeNull();
})->group('arquivos', 'multi-tenant');

// @covers-us US-ARQ-028
it('UC-ARQIDX-08 · excluir e soft-delete com motivo na trilha; restaurar no grace PRESERVA a trilha', function () {
    if (! Schema::hasTable('arquivos') || ! Schema::hasTable('arquivos_audit_log')) {
        $this->markTestSkipped('tabelas do Arquivos ausentes — roda na lane MySQL.');
    }

    $biz = Tests\TestCase::SEEDED_TENANT_ID;
    $id  = arquivosFixtureId($biz);
    session(['user' => ['business_id' => $biz]]);
    $del = Modules\Arquivos\Http\Requests\DeleteArquivoRequest::class;
    $res = Modules\Arquivos\Http\Requests\RestoreArquivoRequest::class;

    (new ArquivosAdminController())->excluir(arquivosExcluirRequest($del, 'excluir', $id, ['reason' => 'anexo duplicado']), $id);

    // SOFT: a linha continua lá, com deleted_at — nada foi apagado de verdade.
    expect(DB::table('arquivos')->where('id', $id)->value('deleted_at'))->not->toBeNull();
    $exclusao = DB::table('arquivos_audit_log')->where('arquivo_id', $id)->where('action', 'soft_delete')->get();
    expect($exclusao)->toHaveCount(1);
    expect((int) $exclusao[0]->business_id)->toBe($biz);
    expect(json_decode($exclusao[0]->payload, true)['motivo'])->toBe('anexo duplicado');

    (new ArquivosAdminController())->restaurar(arquivosExcluirRequest($res, 'restaurar', $id, ['reason' => 'excluido por engano']), $id);

    expect(DB::table('arquivos')->where('id', $id)->value('deleted_at'))->toBeNull();
    // Trilha preservada: a exclusão continua registrada, a restauração soma — append-only.
    expect(DB::table('arquivos_audit_log')->where('arquivo_id', $id)->where('action', 'soft_delete')->count())->toBe(1);
    $restauro = DB::table('arquivos_audit_log')->where('arquivo_id', $id)->where('action', 'restore')->first();
    expect(json_decode($restauro->payload, true)['motivo'])->toBe('excluido por engano');
})->group('arquivos');

it('UC-ARQIDX-08 · fora do grace restaurar e RECUSADO — o arquivo segue excluido e a trilha nao muda', function () {
    if (! Schema::hasTable('arquivos') || ! Schema::hasTable('arquivos_audit_log')) {
        $this->markTestSkipped('tabelas do Arquivos ausentes — roda na lane MySQL.');
    }

    $biz = Tests\TestCase::SEEDED_TENANT_ID;
    $id  = arquivosFixtureId($biz);
    DB::table('arquivos')->where('id', $id)->update(['deleted_at' => now()->subDays(45)]);
    session(['user' => ['business_id' => $biz]]);
    $antes = DB::table('arquivos_audit_log')->where('arquivo_id', $id)->count();

    (new ArquivosAdminController())->restaurar(
        arquivosExcluirRequest(Modules\Arquivos\Http\Requests\RestoreArquivoRequest::class, 'restaurar', $id, ['reason' => 'tarde demais']), $id
    );

    expect(session('errors')?->has('arquivo'))->toBeTrue();
    expect(DB::table('arquivos')->where('id', $id)->value('deleted_at'))->not->toBeNull();
    expect(DB::table('arquivos_audit_log')->where('arquivo_id', $id)->count())->toBe($antes);
})->group('arquivos');

/*
| UC-ARQIDX-09 · Simular a retenção em dry-run (onda 3 · PR-8 · thread 04). D4: a tela nunca apaga.
| O controller é outro (`RetencaoSimulacaoController`) porque o UC-ARQIDX-01 proíbe `dispatch(`
| no `ArquivosAdminController` inteiro.
*/
if (! function_exists('arquivosSimularRequest')) {
    function arquivosSimularRequest(array $dados): Modules\Arquivos\Http\Requests\RetentionRunRequest
    {
        $req = Modules\Arquivos\Http\Requests\RetentionRunRequest::create('/arquivos/retencao/simular', 'POST', $dados);
        $req->setLaravelSession(app('session.store'));
        $req->setUserResolver(fn () => new class {
            public int $id = 7;
        });

        return $req;
    }
}

it('UC-ARQIDX-09 · simular e POST atras de can:superadmin, fora do controller do acervo', function () {
    $rotas = file_get_contents(base_path('Modules/Arquivos/Routes/web.php'));

    expect($rotas)->toContain("Route::post('retencao/simular', [RetencaoSimulacaoController::class, 'simular'])");
    // Decisão [W] 2026-10-01 ("Superadmin"): era `can:arquivos.governanca`, delegável por papel.
    expect($rotas)->toContain("->middleware('can:superadmin')");
    expect($rotas)->not->toContain('can:arquivos.governanca');
    expect($rotas)->toContain("->name('arquivos.retencao.simular')");
    // O controller do acervo segue sem enfileirar nada (UC-ARQIDX-01).
    expect(arquivosCodigoSemComentarios(base_path('Modules/Arquivos/Http/Controllers/ArquivosAdminController.php')))
        ->not->toContain('SimularRetencaoJob');
})->group('arquivos');

it('UC-ARQIDX-09 · arquivos.restore e arquivos.governanca NAO sao delegaveis — saem do catalogo (so superadmin)', function () {
    $perms = collect((new Modules\Arquivos\Http\Controllers\DataController())->user_permissions())->keyBy('value');

    // Controle positivo: o catálogo é lido — senão o `false` abaixo viria de lista vazia.
    expect($perms->has('arquivos.access'))->toBeTrue();
    expect($perms->has('arquivos.restore'))->toBeFalse();
    expect($perms->has('arquivos.governanca'))->toBeFalse();
})->group('arquivos');

it('UC-ARQIDX-08 · a RestoreArquivoRequest NAO aceita arquivos.restore — so superadmin', function () {
    $req = Modules\Arquivos\Http\Requests\RestoreArquivoRequest::class;
    $codigo = arquivosCorpoDoMetodo(base_path('Modules/Arquivos/Http/Requests/RestoreArquivoRequest.php'), 'authorize');

    expect($codigo)->toContain("can('superadmin')");
    expect($codigo)->not->toContain('arquivos.restore');
    expect(class_exists($req))->toBeTrue();
})->group('arquivos');

it('UC-ARQIDX-09 · o controller FORCA dry_run=true e usa o business da SESSAO (canario 98 x 99)', function () {
    Illuminate\Support\Facades\Bus::fake();
    session(['user' => ['business_id' => Tests\TestCase::SEEDED_TENANT_ID]]);

    // Pede dry_run=false e tenta outro business pelo corpo: nenhum dos dois pode valer.
    (new Modules\Arquivos\Http\Controllers\RetencaoSimulacaoController())->simular(arquivosSimularRequest([
        'retention_days' => 365,
        'dry_run'        => false,
        'business_id'    => Tests\TestCase::SUPPORT_CLIENT_TENANT_ID,
    ]));

    Illuminate\Support\Facades\Bus::assertDispatchedAfterResponse(
        Modules\Arquivos\Jobs\SimularRetencaoJob::class,
        fn ($job) => $job->dryRun === true
            && $job->purge === false
            && $job->businessId === Tests\TestCase::SEEDED_TENANT_ID
            && $job->retentionDays === 365
    );
})->group('arquivos', 'multi-tenant');

it('UC-ARQIDX-09 · purge e RECUSADO no controller — nada e despachado', function () {
    Illuminate\Support\Facades\Bus::fake();
    session(['user' => ['business_id' => Tests\TestCase::SEEDED_TENANT_ID]]);

    (new Modules\Arquivos\Http\Controllers\RetencaoSimulacaoController())->simular(arquivosSimularRequest([
        'retention_days' => 365,
        'dry_run'        => false,
        'purge'          => true,
        'motivo'         => 'apagar tudo pela tela',
    ]));

    expect(session('errors')?->has('purge'))->toBeTrue();
    Illuminate\Support\Facades\Bus::assertNothingDispatched();
})->group('arquivos');

it('UC-ARQIDX-09 · o job recusa sozinho dry_run=false e purge (defesa em profundidade)', function () {
    $servico = app(Modules\Arquivos\Services\ArquivosRetentionService::class);

    expect(fn () => (new Modules\Arquivos\Jobs\SimularRetencaoJob(98, 365, false, false))->handle($servico))
        ->toThrow(LogicException::class);
    expect(fn () => (new Modules\Arquivos\Jobs\SimularRetencaoJob(98, 365, true, true))->handle($servico))
        ->toThrow(LogicException::class);
})->group('arquivos');

// @covers-us US-ARQ-029
it('UC-ARQIDX-09 · a simulacao lista so o proprio business, diz o porque e NAO escreve em arquivos nem na trilha', function () {
    if (! Schema::hasTable('arquivos') || ! Schema::hasTable('arquivos_audit_log')) {
        $this->markTestSkipped('tabelas do Arquivos ausentes — roda na lane MySQL.');
    }

    $proprio    = Tests\TestCase::SEEDED_TENANT_ID;
    $adversario = Tests\TestCase::SUPPORT_CLIENT_TENANT_ID;
    $velho = ['created_at' => now()->subDays(400), 'updated_at' => now()->subDays(400)];
    $vencido = arquivosFixtureId($proprio);
    DB::table('arquivos')->where('id', $vencido)->update($velho);
    $vencido99 = arquivosFixtureId($adversario);
    DB::table('arquivos')->where('id', $vencido99)->update($velho);
    $novo = arquivosFixtureId($proprio);
    $trilhaAntes = DB::table('arquivos_audit_log')->count();
    $chave = Modules\Arquivos\Jobs\SimularRetencaoJob::chaveCache($proprio);
    Illuminate\Support\Facades\Cache::forget($chave);

    $rel = (new Modules\Arquivos\Jobs\SimularRetencaoJob($proprio, 365, true, false, 7))
        ->handle(app(Modules\Arquivos\Services\ArquivosRetentionService::class));
    $ids = array_column($rel['itens'], 'id');

    expect($ids)->toContain($vencido);
    expect($ids)->not->toContain($vencido99);
    expect($ids)->not->toContain($novo);
    expect($rel['result']['dry_run'])->toBeTrue();
    expect($rel['result']['expired'])->toBe(0);
    expect($rel['result']['purged'])->toBe(0);
    $item = collect($rel['itens'])->firstWhere('id', $vencido);
    expect($item['motivo'])->toContain('365 dias');
    // LGPD Art. 37: só id, data e motivo — nem nome, nem caminho, nem hash.
    expect(array_keys($item))->toBe(['id', 'criado_em', 'motivo']);

    // Nada escrito: nenhuma linha excluída, a trilha do mesmo tamanho.
    expect(DB::table('arquivos')->whereIn('id', [$vencido, $vencido99, $novo])->whereNotNull('deleted_at')->count())->toBe(0);
    expect(DB::table('arquivos_audit_log')->count())->toBe($trilhaAntes);
    expect(Illuminate\Support\Facades\Cache::get($chave)['itens'])->toBe($rel['itens']);
    Illuminate\Support\Facades\Cache::forget($chave);
})->group('arquivos', 'multi-tenant');
