<?php

declare(strict_types=1);
// @covers-us US-ASSOC-006
// @covers-us US-ASSOC-010
// @covers-us US-ASSOC-011
// @covers-us US-ASSOC-012
// @covers-us US-ASSOC-044
// @covers-us US-ASSOC-045
// @covers-us US-ASSOC-046
// Cobre, em Modules/Associacoes/Resources/js/Pages/Associacoes/: UC-ASSOCA-08/09 (Atividades.casos.md),
// UC-ASSOCR-20/21 (Relatorios.casos.md), UC-ASSOCI-22/23 (Associadas.casos.md), UC-ASSOC-09 (Index.casos.md),
// UC-INICIO-30 (Inicio.casos.md), UC-CONTOP-01..03 (ContratoOperador.casos.md) e UC-PARAASSOC-01..03
// (ParaOAssociado.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Modules\Associacoes\Entities\AceiteContratoOperador;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\Atividade;
use Modules\Associacoes\Entities\AulaAvaliacao;
use Modules\Associacoes\Entities\ParceiroExame;
use Modules\Associacoes\Entities\Pesquisa;
use Modules\Associacoes\Entities\Representante;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\ContratoDeOperador;
use Modules\Associacoes\Services\PesquisasDaAssociacao;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Gestão, parcerias e extras da associação (onda D). Cada associação é uma empresa (ADR 0470 D0):
 * a 98 e a 99 são duas associações (ADR 0358). Nomes fictícios; nunca biz=4.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_pesquisas')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $this->t98->id;
    $this->b99 = (int) $this->t99->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    // SUPERADMIN: a ficha de cada empresa-associação, gravada direto na empresa do teste.
    $this->a98 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Associação Onda D 98 '.uniqid(), 'cidade' => 'Cidade Fixture']);
    // SUPERADMIN: idem, na 99.
    $this->a99 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b99, 'nome' => 'Associação Onda D 99 '.uniqid(), 'cidade' => 'Cidade Fixture']);
    $perms = [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR];
    $this->editor98 = $this->usuarioComPermissoes($perms, $this->t98);
    $this->leitor98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    $this->editor99 = $this->usuarioComPermissoes($perms, $this->t99);
});

function ondaDComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id, 'user' => ['business_id' => (int) $user->business_id, 'id' => $user->id]]);
}

function ondaDProps($t, string $url, string $componente, string $prop): mixed
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => $componente, 'X-Inertia-Partial-Data' => $prop,
    ])->get($url);
    $r->assertOk();

    return $r->json('props.'.$prop);
}

function ondaDAtividade(int $biz, int $assoc, string $data, int $presentes, array $extra = []): Atividade
{
    // SUPERADMIN: fixture direto no banco.
    return Atividade::withoutGlobalScopes()->create($extra + [
        'business_id' => $biz, 'associacao_id' => $assoc, 'data' => $data, 'titulo' => 'Encontro Fixture '.uniqid(),
        'tipo' => 'encontro', 'presentes' => $presentes,
    ]);
}

function ondaDAssociada(int $biz, int $assoc, int $userId, ?string $nome = null): Associada
{
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => $nome ?? 'Pessoa Ficticia '.uniqid(),
        'mobile' => '4899'.random_int(1000000, 9999999), 'contact_status' => 'active', 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // SUPERADMIN: fixture grava na empresa do teste.
    return Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $assoc, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString(),
    ])->refresh();
}

function ondaDProjeto(int $biz, string $titulo): int
{
    return (int) DB::table('captacao_projetos')->insertGetId([
        'business_id' => $biz, 'titulo' => $titulo.' '.uniqid(), 'proponente_nome' => 'Proponente Fixture',
        'tipo' => 'outro', 'situacao' => 'execucao', 'situacao_desde' => '2026-11-01', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('UC-ASSOCA-08 · presença pelo celular: só o número muda, sem nome, nunca abaixo de zero; 99 não marca na 98', function () {
    $a = ondaDAtividade($this->b98, (int) $this->a98->id, now()->toDateString(), 0);
    ondaDComo($this, $this->editor98);
    $this->postJson("/associacoes/atividades/{$a->id}/presenca", ['delta' => 1])->assertOk()->assertJson(['presentes' => 1]);
    $this->postJson("/associacoes/atividades/{$a->id}/presenca", ['delta' => 1])->assertOk()->assertJson(['presentes' => 2]);
    $this->postJson("/associacoes/atividades/{$a->id}/presenca", ['delta' => -1])->assertOk()->assertJson(['presentes' => 1]);
    $this->postJson("/associacoes/atividades/{$a->id}/presenca", ['delta' => -1])->assertOk()->assertJson(['presentes' => 0]);
    $this->postJson("/associacoes/atividades/{$a->id}/presenca", ['delta' => -1])->assertOk()->assertJson(['presentes' => 0]);
    $this->postJson("/associacoes/atividades/{$a->id}/presenca", ['delta' => 5])->assertStatus(422);

    // Só leitura: 403. Outra empresa: 404, nada muda.
    ondaDComo($this, $this->leitor98);
    $this->postJson("/associacoes/atividades/{$a->id}/presenca", ['delta' => 1])->assertForbidden();
    ondaDComo($this, $this->editor99);
    $this->postJson("/associacoes/atividades/{$a->id}/presenca", ['delta' => 1])->assertNotFound();
    // SUPERADMIN: leitura de conferência.
    expect((int) Atividade::withoutGlobalScopes()->whereKey($a->id)->value('presentes'))->toBe(0);
    // Presença é número: a tabela não tem coluna de nome nem lista de presentes.
    expect(Schema::hasColumn('assoc_atividades', 'nomes'))->toBeFalse();
});

it('UC-ASSOCA-09 · relatório do mês sai sem digitação, e a presença fica ligada à meta do plano de trabalho', function () {
    if (! Schema::hasTable('captacao_projetos')) {
        $this->markTestSkipped('Exige as migrations do Modules/Captacao.');
    }
    $projeto = ondaDProjeto($this->b98, 'Projeto Meta 98');
    ondaDComo($this, $this->editor98);
    $base = ['data' => '2026-11-10', 'tipo' => 'encontro', 'presentes' => 12];
    // Item do plano sem projeto: recusado com recado.
    $this->post('/associacoes/atividades', $base + ['titulo' => 'Sem projeto', 'plano_item' => 2])->assertSessionHasErrors('plano_item');
    $this->post('/associacoes/atividades', $base + ['titulo' => 'Encontro Meta', 'captacao_projeto_id' => $projeto, 'plano_item' => 2])->assertSessionHasNoErrors();
    $a = Atividade::query()->where('titulo', 'Encontro Meta')->firstOrFail();
    expect((int) $a->plano_item)->toBe(2);

    $porMeta = \Modules\Associacoes\Services\AtividadesDaAssociacao::porMeta(collect([$a->refresh()]), [$projeto => 'Projeto Meta']);
    expect($porMeta)->toBe([['projeto' => 'Projeto Meta', 'item' => 2, 'atividades' => 1, 'presentes' => 12]]);

    $r = $this->get('/associacoes/atividades/relatorio-do-mes?mes=2026-11');
    $r->assertOk();
    expect($r->headers->get('Content-Type'))->toContain('application/pdf')
        ->and(substr((string) $r->getContent(), 0, 4))->toBe('%PDF');
    $this->get('/associacoes/atividades/relatorio-do-mes?mes=2026-13')->assertStatus(422);
});

it('UC-ASSOCR-20 · o gabinete vê só números agregados da parceria, por link assinado; 99 não gera link do projeto da 98', function () {
    if (! Schema::hasTable('captacao_projetos')) {
        $this->markTestSkipped('Exige as migrations do Modules/Captacao.');
    }
    $projeto = ondaDProjeto($this->b98, 'Projeto Gabinete 98');
    ondaDAtividade($this->b98, (int) $this->a98->id, '2026-10-02', 20, ['captacao_projeto_id' => $projeto, 'plano_item' => 1]);
    ondaDAtividade($this->b98, (int) $this->a98->id, '2026-10-20', 15, ['captacao_projeto_id' => $projeto, 'plano_item' => 3]);
    $associada = ondaDAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id, 'Nome Que Nao Pode Aparecer');

    ondaDComo($this, $this->editor98);
    $parcerias = ondaDProps($this, '/associacoes/relatorios', 'Associacoes/Relatorios', 'parcerias');
    expect($parcerias)->toHaveCount(1)
        ->and($parcerias[0]['atividades'])->toBe(2)
        ->and($parcerias[0]['presentes'])->toBe(35)
        ->and(array_column($parcerias[0]['metas'], 'item'))->toBe([1, 3]);

    $url = (string) $this->postJson("/associacoes/relatorios/parcerias/{$projeto}/link")->assertOk()->json('url');
    auth()->logout();
    $painel = $this->get($url);
    $painel->assertOk()->assertSee('35')->assertSee('Item 3')->assertDontSee('Nome Que Nao Pode Aparecer');

    // Assinatura adulterada (outra empresa na URL): 403 do `signed`.
    $this->get(str_replace("/parceria/{$this->b98}/", "/parceria/{$this->b99}/", $url))->assertForbidden();
    // Link de um projeto que não existe na empresa: 404, mesmo assinado.
    $this->get(URL::temporarySignedRoute('associacoes.parceria.painel', now()->addDay(), ['empresa' => $this->b99, 'projeto' => $projeto]))->assertNotFound();

    ondaDComo($this, $this->editor99);
    $this->postJson("/associacoes/relatorios/parcerias/{$projeto}/link")->assertNotFound();
    ondaDComo($this, $this->leitor98);
    $this->postJson("/associacoes/relatorios/parcerias/{$projeto}/link")->assertForbidden();
    expect($associada->id)->toBeGreaterThan(0);
});

it('UC-ASSOCR-21 · a associação vê só totais da pesquisa, sem nome, e só com 5 ou mais respostas', function () {
    ondaDComo($this, $this->editor98);
    $this->post('/associacoes/relatorios/pesquisas', ['pergunta' => 'Qual o melhor dia do encontro?', 'opcoes' => ['Sábado', 'Domingo']])->assertSessionHasNoErrors();
    $this->post('/associacoes/relatorios/pesquisas', ['pergunta' => 'Só uma', 'opcoes' => ['Sim']])->assertSessionHasErrors('opcoes');
    $p = Pesquisa::query()->where('pergunta', 'Qual o melhor dia do encontro?')->firstOrFail();
    expect((int) $p->associacao_id)->toBe((int) $this->a98->id);

    $servico = app(PesquisasDaAssociacao::class);
    $pessoas = collect(range(1, 4))->map(fn ($i) => ondaDAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id, 'Respondente Ficticia '.$i));
    $pessoas->each(fn (Associada $a, $i) => $servico->responder($a, (int) $p->id, $i % 2));

    $lista = ondaDProps($this, '/associacoes/relatorios', 'Associacoes/Relatorios', 'pesquisas');
    expect($lista[0]['liberada'])->toBeFalse()->and($lista[0]['respostas'])->toBeNull()->and($lista[0]['totais'])->toBeNull();

    $quinta = ondaDAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id, 'Respondente Ficticia 5');
    $servico->responder($quinta, (int) $p->id, 0);
    $lista = ondaDProps($this, '/associacoes/relatorios', 'Associacoes/Relatorios', 'pesquisas');
    expect($lista[0]['liberada'])->toBeTrue()
        ->and($lista[0]['respostas'])->toBe(5)
        ->and($lista[0]['totais'])->toBe([['opcao' => 'Sábado', 'total' => 3], ['opcao' => 'Domingo', 'total' => 2]])
        ->and(json_encode($lista))->not->toContain('Respondente Ficticia');

    // A 99 não vê nem encerra a pesquisa da 98.
    ondaDComo($this, $this->editor99);
    expect(ondaDProps($this, '/associacoes/relatorios', 'Associacoes/Relatorios', 'pesquisas'))->toBe([]);
    $this->post("/associacoes/relatorios/pesquisas/{$p->id}/encerrar")->assertNotFound();
});

it('UC-ASSOCI-22 · a busca de contato mostra só os contatos da própria associação', function () {
    // Empresa com duas fichas: o representante da A só vê contatos cadastrados por quem representa a A.
    // (Na empresa de UMA associação a empresa inteira é dela: a busca segue a da empresa, sem filtro novo.)
    // SUPERADMIN: segunda ficha na mesma empresa (empresa legada com várias associações).
    $outra = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Associação Vizinha '.uniqid(), 'cidade' => 'Cidade Fixture']);
    $repA = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t98);
    $repB = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t98);
    Representante::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => (int) $this->a98->id, 'user_id' => (int) $repA->id]); // SUPERADMIN: fixture.
    Representante::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => (int) $outra->id, 'user_id' => (int) $repB->id]); // SUPERADMIN: fixture.
    $marca = 'Zetaficticio'.random_int(1000, 9999);
    foreach ([[$repA, 'Da Associacao A'], [$repB, 'Da Associacao B']] as [$u, $sufixo]) {
        DB::table('contacts')->insert([
            'business_id' => $this->b98, 'type' => 'customer', 'name' => "{$marca} {$sufixo}", 'mobile' => '4898'.random_int(1000000, 9999999),
            'contact_status' => 'active', 'created_by' => (int) $u->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    ondaDComo($this, $repA);
    $nomes = array_column((array) $this->getJson('/associacoes/associadas/contatos?q='.$marca)->assertOk()->json('contatos'), 'nome');
    expect($nomes)->toBe(["{$marca} Da Associacao A"]);

    ondaDComo($this, $repB);
    $nomesB = array_column((array) $this->getJson('/associacoes/associadas/contatos?q='.$marca)->assertOk()->json('contatos'), 'nome');
    expect($nomesB)->toBe(["{$marca} Da Associacao B"]);
    // Quem tem acesso ao módulo mas não representa nenhuma das duas não acha nenhum.
    ondaDComo($this, $this->editor98);
    expect($this->getJson('/associacoes/associadas/contatos?q='.$marca)->assertOk()->json('contatos'))->toBe([]);
    // A 99 não acha os contatos da 98.
    ondaDComo($this, $this->editor99);
    expect($this->getJson('/associacoes/associadas/contatos?q='.$marca)->assertOk()->json('contatos'))->toBe([]);
});

it('UC-ASSOCI-23 · "lançado no Argus" só na etapa da emissão, marcado pela pessoa da associação, sem integração', function () {
    if (! Schema::hasColumn('assoc_carteirinhas', 'argus_lancado_em')) {
        $this->markTestSkipped('Exige a migration da onda D.');
    }
    $a = ondaDAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    ondaDComo($this, $this->editor98);
    $this->post("/associacoes/associadas/{$a->id}/carteirinha", ['etapa' => 5])->assertSessionHasNoErrors();
    $this->post("/associacoes/associadas/{$a->id}/carteirinha/argus")->assertSessionHasErrors('argus');

    $this->post("/associacoes/associadas/{$a->id}/carteirinha", ['etapa' => 6])->assertSessionHasNoErrors();
    $this->post("/associacoes/associadas/{$a->id}/carteirinha/argus")->assertSessionHasNoErrors();
    $linha = DB::table('assoc_carteirinhas')->where('business_id', $this->b98)->where('associada_id', $a->id)->first();
    expect($linha->argus_lancado_em)->not->toBeNull()->and((int) $linha->argus_lancado_por)->toBe((int) $this->editor98->id);

    ondaDComo($this, $this->leitor98);
    $this->post("/associacoes/associadas/{$a->id}/carteirinha/argus")->assertForbidden();
    ondaDComo($this, $this->editor99);
    $this->post("/associacoes/associadas/{$a->id}/carteirinha/argus")->assertNotFound();
});

it('UC-ASSOC-09 · a ficha busca o contato do núcleo e grava como representante; contato de outra empresa é recusado', function () {
    $marca = 'Repficticio'.random_int(1000, 9999);
    $c98 = (int) DB::table('contacts')->insertGetId(['business_id' => $this->b98, 'type' => 'customer', 'name' => "{$marca} 98", 'mobile' => '48997776655',
        'contact_status' => 'active', 'created_by' => (int) $this->editor98->id, 'created_at' => now(), 'updated_at' => now()]);
    $c99 = (int) DB::table('contacts')->insertGetId(['business_id' => $this->b99, 'type' => 'customer', 'name' => "{$marca} 99", 'mobile' => '48997776644',
        'contact_status' => 'active', 'created_by' => (int) $this->editor99->id, 'created_at' => now(), 'updated_at' => now()]);

    ondaDComo($this, $this->editor98);
    $achados = (array) $this->getJson("/associacoes/{$this->a98->id}/contatos-representante?q={$marca}")->assertOk()->json('contatos');
    expect(array_column($achados, 'id'))->toBe([$c98])
        ->and($achados[0]['telefone'])->not->toContain('97776655');

    $dados = ['nome' => $this->a98->nome, 'cidade' => 'Cidade Fixture', 'situacao' => 'ativa'];
    $this->put("/associacoes/{$this->a98->id}", $dados + ['representante_contact_id' => $c99])->assertSessionHasErrors('representante_contact_id');
    $this->put("/associacoes/{$this->a98->id}", $dados + ['representante_contact_id' => $c98])->assertSessionHasNoErrors();
    // SUPERADMIN: leitura de conferência.
    expect((int) Associacao::withoutGlobalScopes()->whereKey($this->a98->id)->value('representante_contact_id'))->toBe($c98);

    ondaDComo($this, $this->leitor98);
    $this->getJson("/associacoes/{$this->a98->id}/contatos-representante?q={$marca}")->assertForbidden();
    ondaDComo($this, $this->editor99);
    $this->getJson("/associacoes/{$this->a98->id}/contatos-representante?q={$marca}")->assertNotFound();
});

it('UC-INICIO-30 · o Plano da associação mostra o plano e o que o Premium inclui, sem preço nem compra', function () {
    ondaDAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    ondaDComo($this, $this->editor98);
    $plano = ondaDProps($this, '/associacoes/inicio', 'Associacoes/Inicio', 'plano');
    expect($plano['plano'])->toBe('associacao')
        ->and($plano['associados_ativos'])->toBe(1)
        ->and(array_column($plano['premium_inclui'], 'titulo'))->toContain('Aulas ao vivo em grupo')
        ->and(json_encode($plano))->not->toContain('R$')
        ->and(json_encode($plano))->not->toContain('Entender a dor');

    // SUPERADMIN: troca o plano da ficha para conferir o rótulo.
    Associacao::withoutGlobalScopes()->whereKey($this->a98->id)->update(['plano' => 'premium']);
    $plano = ondaDProps($this, '/associacoes/inicio', 'Associacoes/Inicio', 'plano');
    expect($plano['premium'])->toBeTrue()->and($plano['rotulo'])->toBe('Associação Premium');
});

it('UC-CONTOP-01 · a associação aceita o termo: fica quem, quando, a versão e o hash do texto', function () {
    ondaDComo($this, $this->editor98);
    $r = ondaDProps($this, '/associacoes/contrato-operador', 'Associacoes/ContratoOperador', 'texto');
    expect($r[0])->toBe(ContratoDeOperador::AVISO_MINUTA);

    $this->post('/associacoes/contrato-operador/aceite', ['versao' => ContratoDeOperador::VERSAO])->assertSessionHasNoErrors();
    $this->post('/associacoes/contrato-operador/aceite', ['versao' => ContratoDeOperador::VERSAO])->assertSessionHasNoErrors();
    // SUPERADMIN: leitura de conferência.
    $aceites = AceiteContratoOperador::withoutGlobalScopes()->where('business_id', $this->b98)->get();
    expect($aceites)->toHaveCount(1)
        ->and((int) $aceites[0]->associacao_id)->toBe((int) $this->a98->id)
        ->and((int) $aceites[0]->aceito_por)->toBe((int) $this->editor98->id)
        ->and($aceites[0]->versao)->toBe(ContratoDeOperador::VERSAO)
        ->and($aceites[0]->texto_sha256)->toBe(ContratoDeOperador::hash())
        ->and($aceites[0]->aceito_em)->not->toBeNull();
    $situacao = ondaDProps($this, '/associacoes/contrato-operador', 'Associacoes/ContratoOperador', 'situacao');
    expect($situacao['aceito'])->toBeTrue();
});

it('UC-CONTOP-02 · sem permissão de editar não aceita; versão diferente da atual é recusada', function () {
    ondaDComo($this, $this->leitor98);
    $this->get('/associacoes/contrato-operador')->assertOk();
    $this->post('/associacoes/contrato-operador/aceite', ['versao' => ContratoDeOperador::VERSAO])->assertForbidden();
    ondaDComo($this, $this->editor98);
    $this->post('/associacoes/contrato-operador/aceite', ['versao' => '1999-01-01'])->assertSessionHasErrors('versao');
    // SUPERADMIN: leitura de conferência.
    expect(AceiteContratoOperador::withoutGlobalScopes()->where('business_id', $this->b98)->exists())->toBeFalse();
});

it('UC-CONTOP-03 · o aceite da 98 não aparece para a 99', function () {
    ondaDComo($this, $this->editor98);
    $this->post('/associacoes/contrato-operador/aceite', ['versao' => ContratoDeOperador::VERSAO])->assertSessionHasNoErrors();
    ondaDComo($this, $this->editor99);
    $situacao = ondaDProps($this, '/associacoes/contrato-operador', 'Associacoes/ContratoOperador', 'situacao');
    expect($situacao['aceito'])->toBeFalse()->and($situacao['aceito_por'])->toBeNull();
});

it('UC-PARAASSOC-01 · parceiro de exame com desconto nasce na associação da sessão; a 99 não vê nem edita', function () {
    ondaDComo($this, $this->editor98);
    $this->post('/associacoes/para-o-associado/parceiros', [
        'parceiro' => 'Laboratório Fixture', 'exame' => 'Hemograma', 'preco_desconto' => 19.9, 'sus_cobre' => true,
        'business_id' => $this->b99,
    ])->assertSessionHasNoErrors();
    $p = ParceiroExame::query()->where('parceiro', 'Laboratório Fixture')->firstOrFail();
    expect((int) $p->business_id)->toBe($this->b98)->and((int) $p->associacao_id)->toBe((int) $this->a98->id);
    $this->post('/associacoes/para-o-associado/parceiros', ['parceiro' => 'Sem exame'])->assertSessionHasErrors('exame');

    ondaDComo($this, $this->editor99);
    expect(ondaDProps($this, '/associacoes/para-o-associado', 'Associacoes/ParaOAssociado', 'parceiros'))->toBe([]);
    $this->put("/associacoes/para-o-associado/parceiros/{$p->id}", ['parceiro' => 'Invasor', 'exame' => 'X'])->assertNotFound();
    // SUPERADMIN: leitura de conferência.
    expect(ParceiroExame::withoutGlobalScopes()->whereKey($p->id)->value('parceiro'))->toBe('Laboratório Fixture');
});

it('UC-PARAASSOC-02 · aulas só no Premium e só em número; a avaliação registra só a data e libera a 1ª aula', function () {
    $a = ondaDAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id, 'Aluna Ficticia');
    ondaDComo($this, $this->editor98);
    // Sem Premium: marcar aula é recusado.
    $this->post('/associacoes/para-o-associado/aulas', ['titulo' => 'Alongamento', 'inicio' => now()->addDays(3)->format('Y-m-d H:i')])->assertSessionHasErrors('inicio');

    // SUPERADMIN: liga o Premium na ficha do teste.
    Associacao::withoutGlobalScopes()->whereKey($this->a98->id)->update(['plano' => 'premium']);
    $this->post('/associacoes/para-o-associado/aulas', ['titulo' => 'Alongamento', 'inicio' => now()->addDays(3)->format('Y-m-d H:i'), 'vagas' => 7])->assertSessionHasErrors('vagas');
    $this->post('/associacoes/para-o-associado/aulas', ['titulo' => 'Alongamento', 'inicio' => now()->addDays(3)->format('Y-m-d H:i')])->assertSessionHasNoErrors();
    $aulas = ondaDProps($this, '/associacoes/para-o-associado', 'Associacoes/ParaOAssociado', 'aulas');
    expect($aulas)->toHaveCount(1)->and($aulas[0]['vagas'])->toBe(6)->and($aulas[0]['inscritos'])->toBe(0)
        ->and(array_keys($aulas[0]))->not->toContain('nomes');

    $this->post("/associacoes/associadas/{$a->id}/aula-avaliacao", ['avaliada_em' => now()->toDateString()])->assertSessionHasNoErrors();
    // SUPERADMIN: leitura de conferência.
    $aval = AulaAvaliacao::withoutGlobalScopes()->where('associada_id', $a->id)->firstOrFail();
    expect((int) $aval->business_id)->toBe($this->b98)
        ->and(array_keys($aval->getAttributes()))->toBe(['id', 'business_id', 'associada_id', 'avaliada_em', 'registrada_por', 'created_at', 'updated_at']);

    ondaDComo($this, $this->editor99);
    $this->post("/associacoes/associadas/{$a->id}/aula-avaliacao", ['avaliada_em' => now()->toDateString()])->assertNotFound();
});

it('UC-PARAASSOC-03 · só leitura vê a tela, mas cadastrar parceiro, aula e avaliação dá 403', function () {
    $a = ondaDAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    ondaDComo($this, $this->leitor98);
    $this->get('/associacoes/para-o-associado')->assertOk();
    $this->post('/associacoes/para-o-associado/parceiros', ['parceiro' => 'X', 'exame' => 'Y'])->assertForbidden();
    $this->post('/associacoes/para-o-associado/aulas', ['titulo' => 'X', 'inicio' => now()->addDay()->format('Y-m-d H:i')])->assertForbidden();
    $this->post("/associacoes/associadas/{$a->id}/aula-avaliacao", ['avaliada_em' => now()->toDateString()])->assertForbidden();
});
