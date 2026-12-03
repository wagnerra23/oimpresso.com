<?php

declare(strict_types=1);
// @covers-us US-ASSOC-030

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\EmpresaDaAssociacao;
use Modules\Associacoes\Services\ImportarGerente;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Plataforma · Entidades (ADR 0477 · US-ASSOC-030) — contrato em
 * Modules/Associacoes/Resources/js/Pages/Associacoes/Mapa.casos.md (UC-MAPA-04..06) e
 * Entidade.casos.md (UC-ENT-00..09).
 *
 * A 98 faz o papel da PLATAFORMA (guarda as entidades mapeadas); a 99 o de outra empresa, cujo
 * mapeamento nunca pode aparecer. Nunca a empresa 1 (ADR 0101/0358).
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('assoc_mapa', 'decisao')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    // Data fixa: o alcance pelo MROSC e a prioridade dependem de "hoje".
    \Illuminate\Support\Carbon::setTestNow('2026-12-03 10:00:00');
    $this->plataforma = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE);
    app()->instance(ModuleUtil::class, $fake);

    // Superadmin = quem está em administrator_usernames (Gate::before), cadastrado na plataforma.
    $this->superadmin = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    config(['constants.administrator_usernames' => $this->superadmin->username]);
    // Quem edita associações na plataforma mas NÃO é superadmin.
    $this->editor = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededTenant());

    $u = uniqid();
    $this->afibrovaco = entPlatMapa($this->plataforma, "AFIBROVACO {$u}", [
        'sigla' => 'AFV'.substr($u, -4), 'uf' => 'MG', 'cidade' => 'Coronel Fabriciano', 'cnpj' => '11.222.333/0002-62', // pii-allowlist (CNPJ sintético)
        'abertura' => '2024-01-04', 'tipo' => 'Associação formal', 'status' => 'ativa', 'verificacao' => 'Receita Federal · confirmada',
    ], ['homens' => true], ['lider' => 'Maria Aparecida de Lana (presidente)', 'contato' => 'respondeu']);
    $this->serrana = entPlatMapa($this->plataforma, "ASF Serrana {$u}", ['uf' => 'SC', 'tipo' => 'Associação formal', 'status' => 'ativa']);
    $this->nucleo = entPlatMapa($this->plataforma, "Núcleo Fibro {$u}", ['uf' => 'SC', 'tipo' => 'Núcleo', 'status' => 'ativa']);
    // Já na plataforma: a ficha da rede tem o mesmo CNPJ.
    $this->naRede = entPlatMapa($this->plataforma, "Associação da Rede {$u}", ['uf' => 'SC', 'cnpj' => '11.222.333/0003-43', 'tipo' => 'Associação formal']); // pii-allowlist (CNPJ sintético)
    // SUPERADMIN: fixture grava a ficha na empresa da plataforma do teste.
    Associacao::withoutGlobalScopes()->create(['business_id' => $this->plataforma, 'nome' => "Ficha Rede {$u}", 'cidade' => 'Tubarão', 'cnpj' => '11222333000343']); // pii-allowlist (CNPJ sintético)
    // Outra empresa: nunca aparece.
    $this->deOutra = entPlatMapa($this->outra, "Entidade de Outra Empresa {$u}", ['uf' => 'SC', 'tipo' => 'Associação formal']);
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** @param array<string, mixed> $col @param array<string, mixed> $pub @param array<string, mixed> $int */
function entPlatMapa(int $biz, string $nome, array $col = [], array $pub = [], array $int = []): int
{
    return (int) DB::table('assoc_mapa')->insertGetId($col + [
        'business_id' => $biz, 'chave' => 'teste-'.uniqid(), 'nome' => $nome,
        'publico' => json_encode($pub, JSON_UNESCAPED_UNICODE), 'interno' => json_encode($int, JSON_UNESCAPED_UNICODE),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function entPlatComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id, 'user' => ['business_id' => (int) $user->business_id, 'id' => $user->id]]);
}

/** Props da página Inertia (como o browser pede numa visita). */
function entPlatProps($t, string $url): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest'])->get($url);
    $r->assertOk();

    return (array) $r->json('props');
}

function entPlatInterno(int $id): array
{
    return (array) json_decode((string) DB::table('assoc_mapa')->where('id', $id)->value('interno'), true);
}

it('UC-ENT-00 · só o superadmin abre e grava; quem só edita associações recebe 403', function () {
    entPlatComo($this, $this->editor);
    $this->get('/associacoes/mapa')->assertForbidden();
    $this->get("/associacoes/mapa/{$this->afibrovaco}")->assertForbidden();
    $this->get("/associacoes/mapa/{$this->afibrovaco}/pesquisa")->assertForbidden();
    $this->post("/associacoes/mapa/{$this->afibrovaco}/contatos", ['data' => now()->toDateString(), 'canal' => 'whatsapp', 'resultado' => 'enviada'])->assertForbidden();
    $this->post("/associacoes/mapa/{$this->afibrovaco}/ativar", ['nome' => 'X', 'email' => 'x@x.test', 'plano' => 'associacao', 'confirmado' => true])->assertForbidden();
    expect(entPlatInterno($this->afibrovaco))->not->toHaveKey('contatos');

    entPlatComo($this, $this->superadmin);
    foreach (['', '/pesquisa', '/documentos', '/contatos', '/ativar'] as $aba) {
        $this->get("/associacoes/mapa/{$this->afibrovaco}{$aba}")->assertOk();
    }
});

it('UC-MAPA-04 · lista por prioridade; fora da fila no fim, sem posição; nada de outra empresa', function () {
    entPlatComo($this, $this->superadmin);
    $props = entPlatProps($this, '/associacoes/mapa');
    $porId = collect($props['entidades'])->keyBy('id');

    expect($porId)->not->toHaveKey($this->deOutra)
        ->and($porId[$this->afibrovaco]['prioridade']['pontos'])->toBe(10)
        ->and($porId[$this->afibrovaco]['prioridade']['na_fila'])->toBeTrue()
        ->and($porId[$this->serrana]['prioridade']['pontos'])->toBe(4)
        ->and($porId[$this->nucleo]['prioridade']['motivo'])->toBe('nucleo')
        ->and($porId[$this->nucleo]['posicao'])->toBeNull()
        ->and($porId[$this->naRede]['prioridade']['motivo'])->toBe('na_rede')
        ->and($porId[$this->afibrovaco]['alcance'])->toBe('Município')
        ->and($porId[$this->afibrovaco]['sem_abertura'])->toBeFalse()
        // CNPJ sem data de abertura (como a ACPFA): sem alcance e marcada, para a lista não dizer "ainda não".
        ->and($porId[$this->naRede]['alcance'])->toBeNull()
        ->and($porId[$this->naRede]['sem_abertura'])->toBeTrue();
    // A ordem: posições crescentes e todos os de fora depois dos da fila.
    $posicoes = collect($props['entidades'])->pluck('posicao');
    $primeiroFora = $posicoes->search(null);
    expect($posicoes->slice($primeiroFora === false ? $posicoes->count() : $primeiroFora)->filter()->all())->toBe([])
        ->and($porId[$this->afibrovaco]['posicao'])->toBeLessThan($porId[$this->serrana]['posicao']);
});

it('UC-ENT-01 · ficha de entidade de outra empresa responde 404 (ADR 0093)', function () {
    entPlatComo($this, $this->superadmin);
    $this->get("/associacoes/mapa/{$this->deOutra}")->assertNotFound();
    $this->post("/associacoes/mapa/{$this->deOutra}/proximo-passo", ['proximo_passo' => 'x'])->assertNotFound();
    expect(entPlatInterno($this->deOutra))->not->toHaveKey('proxPasso');
});

it('UC-ENT-02 · registrar contato grava em interno.contatos e a resposta sobe a prioridade', function () {
    entPlatComo($this, $this->superadmin);
    $this->post("/associacoes/mapa/{$this->serrana}/contatos", [
        'data' => now()->toDateString(), 'canal' => 'whatsapp', 'resultado' => 'respondeu', 'texto' => 'Respondeu por áudio', 'proximo_passo' => 'Marcar reunião',
    ])->assertSessionHasNoErrors();
    $int = entPlatInterno($this->serrana);
    expect($int['contatos'][0])->toMatchArray(['data' => now()->toDateString(), 'canal' => 'whatsapp', 'texto' => 'Respondeu por áudio', 'resultado' => 'respondeu'])
        ->and($int['proxPasso'])->toBe('Marcar reunião');

    $ficha = entPlatProps($this, "/associacoes/mapa/{$this->serrana}")['entidade'];
    expect($ficha['prioridade']['pontos'])->toBe(8)->and($ficha['contato'])->toBe('respondeu');

    // Data no futuro é recusada.
    $this->post("/associacoes/mapa/{$this->serrana}/contatos", ['data' => now()->addDay()->toDateString(), 'canal' => 'whatsapp', 'resultado' => 'enviada'])
        ->assertSessionHasErrors('data');
});

it('UC-ENT-03 · próximo passo, oportunidades e documentos no formato do interno', function () {
    entPlatComo($this, $this->superadmin);
    $this->post("/associacoes/mapa/{$this->serrana}/proximo-passo", ['proximo_passo' => 'Ligar para a presidente'])->assertSessionHasNoErrors();
    $this->post("/associacoes/mapa/{$this->serrana}/oportunidades", ['titulo' => 'Emenda do vereador', 'detalhe' => 'valor a confirmar com o gabinete', 'situacao' => 'em_andamento'])->assertSessionHasNoErrors();
    $this->post("/associacoes/mapa/{$this->serrana}/documentos", ['nome' => 'Estatuto', 'url' => 'https://exemplo.test/estatuto.pdf', 'tipo' => 'estatuto'])->assertSessionHasNoErrors();
    $this->post("/associacoes/mapa/{$this->serrana}/documentos", ['nome' => 'Sem link', 'url' => 'nao-e-link'])->assertSessionHasErrors('url');

    $int = entPlatInterno($this->serrana);
    expect($int['proxPasso'])->toBe('Ligar para a presidente')
        ->and($int['oportunidades'][0])->toMatchArray(['titulo' => 'Emenda do vereador', 'detalhe' => 'valor a confirmar com o gabinete', 'situacao' => 'em_andamento'])
        ->and($int['documentos'])->toHaveCount(1)
        ->and($int['documentos'][0])->toHaveKeys(['tipo', 'nome', 'em', 'validade', 'url']);

    $this->delete("/associacoes/mapa/{$this->serrana}/documentos/{$int['documentos'][0]['id']}")->assertRedirect();
    $this->delete("/associacoes/mapa/{$this->serrana}/oportunidades/{$int['oportunidades'][0]['id']}")->assertRedirect();
    $int = entPlatInterno($this->serrana);
    expect($int['documentos'])->toBe([])->and($int['oportunidades'])->toBe([]);
});

it('UC-ENT-04 · pesquisa de nível grava {data, nivel, itens} e a ficha mostra nível e alcance MROSC', function () {
    entPlatComo($this, $this->superadmin);
    $cinco = ['estatuto' => true, 'ata' => true, 'cnpj_ativo' => true, 'experiencia' => true, 'conta_bancaria' => true];
    $this->post("/associacoes/mapa/{$this->afibrovaco}/pesquisa", [
        'itens' => $cinco, 'utilidade_publica' => 'nao', 'cadastro_estadual' => 'nao', 'quem_respondeu' => 'Maria', 'data' => '2026-12-02',
    ])->assertSessionHasNoErrors();
    $p = entPlatInterno($this->afibrovaco)['pesquisa'];
    expect($p['data'])->toBe('2026-12-02')->and($p['nivel'])->toBe(0)->and($p['itens']['estatuto'])->toBeTrue()->and($p['itens']['balanco'])->toBeFalse();

    $e = entPlatProps($this, "/associacoes/mapa/{$this->afibrovaco}/pesquisa")['entidade'];
    expect($e['pesquisa']['resultado']['feitos_nivel1'])->toBe(5)
        ->and($e['pesquisa']['resultado']['faltam_para_proximo'])->toBe(4)
        ->and($e['mrosc']['resumo'])->toContain('Estado e União a partir de 04/01/2027');

    $this->post("/associacoes/mapa/{$this->afibrovaco}/pesquisa", ['itens' => [], 'utilidade_publica' => 'xx', 'cadastro_estadual' => 'nao', 'data' => '2026-12-02'])
        ->assertSessionHasErrors('utilidade_publica');
});

it('UC-ENT-05 · descartar ou "não contatar" tira da fila; voltar devolve', function () {
    entPlatComo($this, $this->superadmin);
    $this->post("/associacoes/mapa/{$this->serrana}/decisao", ['decisao' => 'nao_contatar'])->assertSessionHasNoErrors();
    $l = collect(entPlatProps($this, '/associacoes/mapa')['entidades'])->keyBy('id');
    expect($l[$this->serrana]['prioridade']['motivo'])->toBe('nao_contatar')->and($l[$this->serrana]['posicao'])->toBeNull();

    $this->post("/associacoes/mapa/{$this->serrana}/decisao", ['decisao' => null])->assertSessionHasNoErrors();
    $l = collect(entPlatProps($this, '/associacoes/mapa')['entidades'])->keyBy('id');
    expect($l[$this->serrana]['prioridade']['na_fila'])->toBeTrue();
});

it('UC-ENT-06 · ativar como cliente: confirma, cria pela EmpresaDaAssociacao uma vez só e marca cliente', function () {
    $empresas = Mockery::mock(EmpresaDaAssociacao::class);
    $empresas->shouldReceive('criar')->once()->andReturn($this->outra);
    app()->instance(EmpresaDaAssociacao::class, $empresas);
    $email = 'presidente.'.uniqid().'@exemplo.test';

    entPlatComo($this, $this->superadmin);
    // Sem confirmação, nada acontece.
    $this->post("/associacoes/mapa/{$this->afibrovaco}/ativar", ['nome' => 'Maria', 'email' => $email, 'plano' => 'associacao'])
        ->assertSessionHasErrors('confirmado');
    expect(DB::table('assoc_mapa')->where('id', $this->afibrovaco)->value('ativada_em'))->toBeNull();

    $this->post("/associacoes/mapa/{$this->afibrovaco}/ativar", ['nome' => 'Maria', 'email' => $email, 'plano' => 'premium', 'confirmado' => true, 'compartilhar_diagnostico' => true])
        ->assertSessionHasNoErrors()->assertRedirect("/associacoes/mapa/{$this->afibrovaco}");

    $m = DB::table('assoc_mapa')->where('id', $this->afibrovaco)->first();
    expect($m->ativada_em)->not->toBeNull()->and($m->associacao_id)->not->toBeNull();
    $ficha = DB::table('assoc_associacoes')->where('id', $m->associacao_id)->first();
    expect((int) $ficha->business_id)->toBe($this->plataforma)
        ->and($ficha->cnpj)->toBe('11.222.333/0002-62') // pii-allowlist (CNPJ sintético)
        ->and($ficha->plano)->toBe('premium')
        ->and((string) $ficha->notas_internas)->toContain('Vinda das Entidades da plataforma');
    expect(entPlatInterno($this->afibrovaco)['cliente']['empresa'])->toBe($this->outra);

    // Idempotente: de novo não chama criar (o mock aceita uma vez só) nem cria outra ficha.
    $fichas = DB::table('assoc_associacoes')->where('business_id', $this->plataforma)->count();
    $this->post("/associacoes/mapa/{$this->afibrovaco}/ativar", ['nome' => 'Maria', 'email' => $email, 'plano' => 'premium', 'confirmado' => true])
        ->assertSessionHasNoErrors();
    expect(DB::table('assoc_associacoes')->where('business_id', $this->plataforma)->count())->toBe($fichas);

    $l = collect(entPlatProps($this, '/associacoes/mapa')['entidades'])->keyBy('id');
    expect($l[$this->afibrovaco]['prioridade']['motivo'])->toBe('cliente');
});

it('UC-ENT-07 · o caminho de criar empresa segue único (EmpresaDaAssociacao) e sem gravar empresa_id fora do vínculo', function () {
    $fonte = (string) file_get_contents(base_path('Modules/Associacoes/Services/AtivarEntidade.php'));
    expect($fonte)->toContain('$this->empresas->criar(')
        ->and($fonte)->not->toContain('createNewBusiness')
        ->and($fonte)->not->toMatch("/'empresa_id'\\s*=>/");
});

it('UC-MAPA-05 · novo import do Gerente não apaga o que a plataforma escreveu no interno', function () {
    entPlatComo($this, $this->superadmin);
    $this->post("/associacoes/mapa/{$this->serrana}/proximo-passo", ['proximo_passo' => 'Não perder isto'])->assertSessionHasNoErrors();
    $chave = (string) DB::table('assoc_mapa')->where('id', $this->serrana)->value('chave');

    app(ImportarGerente::class)->importar($this->plataforma, [
        'assoc' => [['id' => $chave, 'data' => ['nome' => 'ASF Serrana reimportada', 'uf' => 'SC']]],
        'priv' => [['id' => $chave, 'data' => ['lider' => 'Fulana']]],
    ]);
    $int = entPlatInterno($this->serrana);
    expect($int['proxPasso'])->toBe('Não perder isto')->and($int['lider'])->toBe('Fulana');
});

it('UC-MAPA-06 · associacoes:importar-pesquisa-sc: dry-run por padrão; --aplicar casa por CNPJ e por nome', function () {
    expect(array_keys(\Illuminate\Support\Facades\Artisan::all()))->toContain('associacoes:importar-pesquisa-sc');
    $nomeSerrana = (string) DB::table('assoc_mapa')->where('id', $this->serrana)->value('nome');
    $csv = tempnam(sys_get_temp_dir(), 'pesq').'.csv';
    file_put_contents($csv, implode("\n", [
        'Nome;CNPJ;UF;Cidade;Presidente;Estatuto;Ata;CNPJ_ativo;Data pesquisa',
        'qualquer;11222333000262;MG;;Maria Aparecida;sim;sim;sim;02/12/2026', // pii-allowlist (CNPJ sintético)
        $nomeSerrana.';;;Lages;Joana;não;;;',
        'Associação Nova Pesquisa '.uniqid().';;;Chapecó;;;;;',
    ]));
    $antes = DB::table('assoc_mapa')->where('business_id', $this->plataforma)->count();

    $this->artisan('associacoes:importar-pesquisa-sc', ['arquivo' => $csv, '--business' => $this->plataforma])->assertSuccessful();
    expect(DB::table('assoc_mapa')->where('business_id', $this->plataforma)->count())->toBe($antes)
        ->and(entPlatInterno($this->afibrovaco))->not->toHaveKey('pesquisa');

    $this->artisan('associacoes:importar-pesquisa-sc', ['arquivo' => $csv, '--business' => $this->plataforma, '--aplicar' => true])->assertSuccessful();
    expect(DB::table('assoc_mapa')->where('business_id', $this->plataforma)->count())->toBe($antes + 1)
        ->and(entPlatInterno($this->afibrovaco)['pesquisa']['itens']['estatuto'])->toBeTrue()
        ->and(entPlatInterno($this->afibrovaco)['pesquisa']['data'])->toBe('2026-12-02')
        ->and(entPlatInterno($this->afibrovaco)['lider'])->toBe('Maria Aparecida')
        ->and(DB::table('assoc_mapa')->where('id', $this->serrana)->value('cidade'))->toBe('Lages')
        ->and(DB::table('assoc_mapa')->where('id', $this->afibrovaco)->value('nome'))->toStartWith('AFIBROVACO')
        ->and(DB::table('assoc_mapa')->where('business_id', $this->outra)->where('cidade', 'Chapecó')->exists())->toBeFalse();
    @unlink($csv);
});
