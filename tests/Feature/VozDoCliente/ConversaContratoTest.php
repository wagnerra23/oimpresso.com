<?php

declare(strict_types=1);
// @covers-us US-VOZDOCLIENTE-004
// @covers-us US-VOZDOCLIENTE-005
// Cobre UC-VOZ-26 a UC-VOZ-38 e UC-VOZ-42 (VozDoCliente/Caixa.casos.md): a conversa entre a equipe e quem relatou.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;

/** Tenant de teste 98 x cliente fictício 99 (ADR 0358). Roda na lane acessos-pest.yml (MySQL). */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('business_locations')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }
    // Sem as colunas a lane NÃO mediu — falha alto em vez de pular (LC-13).
    expect(Schema::hasColumns('voz_sinais', ['resposta', 'tem_novidade', 'vez', 'igual_a', 'fotos', 'documento']))->toBeTrue();

    $this->business = $this->seededTenant();
    $this->relator = $this->usuarioComPermissoes([], $this->business);
    $this->dono = $this->usuarioComPermissoes(['superadmin'], $this->business);
});

function convSer($teste, $quem, $business = null): void
{
    $business ??= $teste->business;
    $teste->actingAs($quem);
    session(['user.business_id' => $business->id, 'user.id' => $quem->id, 'business.id' => $business->id]);
}

/** Relata pelo botão, como a pessoa faz, e devolve o número do chamado. */
function convRelatar($teste, array $corpo = [], $quem = null, $business = null): int
{
    convSer($teste, $quem ?? $teste->relator, $business);

    return (int) $teste->postJson('/voz-do-cliente/sinal', $corpo + [
        'tipo' => 'problema', 'texto' => 'O total do orçamento não bate.', 'severidade' => 2,
        'tela' => 'Orçamentos', 'modulo' => 'Vendas',
    ])->assertSuccessful()->json('id');
}

function convAgir($teste, int $id, string $acao, array $dados = [])
{
    convSer($teste, $teste->dono);

    return $teste->from('/voz-do-cliente')->post("/voz-do-cliente/{$id}/{$acao}", $dados);
}

function convMeus($teste, $quem = null, $business = null): array
{
    convSer($teste, $quem ?? $teste->relator, $business);

    return $teste->getJson('/voz-do-cliente/meus')->assertOk()->json('chamados');
}

function convLinha(int $id): object
{
    return DB::table('voz_sinais')->where('id', $id)->first();
}

function convLista($teste, string $query = ''): array
{
    convSer($teste, $teste->dono);

    return $teste->withHeaders([
        'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'VozDoCliente/Caixa', 'X-Inertia-Partial-Data' => 'sinais,filtro',
    ])->get('/voz-do-cliente' . $query)->assertOk()->json('props');
}

test('UC-VOZ-26 Meus chamados traz só os da pessoa, na empresa dela, sem o andamento interno', function () {
    $colega = $this->usuarioComPermissoes([], $this->business);
    $outra = $this->seededSupportClientTenant();
    $meu = convRelatar($this);
    convRelatar($this, ['texto' => 'relato do colega'], $colega);
    convRelatar($this, ['texto' => 'relato de outra empresa'], $this->relator, $outra);
    convAgir($this, $meu, 'aceitar', ['titulo' => 'Corrigir o total do orçamento']);

    $meus = convMeus($this);
    expect(array_column($meus, 'id'))->toBe([$meu]);
    expect($meus[0]['situacao'])->toBe('resolvendo');
    $cru = json_encode($meus, JSON_UNESCAPED_UNICODE);
    expect($cru)->not->toContain('CHAM-');
    expect($cru)->not->toContain('Corrigir o total');

    // [T0] o chamado do colega não aceita resposta minha.
    $alheio = (int) DB::table('voz_sinais')->where('texto', 'relato do colega')->value('id');
    foreach (['responder', 'voltou'] as $acao) {
        $this->postJson("/voz-do-cliente/{$alheio}/{$acao}", ['texto' => 'mexendo no alheio'])->assertNotFound();
    }
});

test('UC-VOZ-27 a resposta chega a quem relatou, avisa, e some depois de lida', function () {
    $id = convRelatar($this);
    expect((bool) convLinha($id)->tem_novidade)->toBeFalse();

    convAgir($this, $id, 'fechar', ['motivo' => 'resolvido', 'resposta' => 'O total já soma o acabamento.'])->assertSessionHasNoErrors();

    $meu = convMeus($this)[0];
    expect($meu)->toMatchArray(['situacao' => 'fim', 'fim' => 'Resolvido', 'resposta' => 'O total já soma o acabamento.', 'nova' => true, 'pode_voltar' => true]);

    $this->postJson('/voz-do-cliente/meus/lidos')->assertOk();
    expect(convMeus($this)[0]['nova'])->toBeFalse();
});

test('UC-JUNICA-94 na lista da Jana, abrir um chamado marca só ele como lido, e a resposta tem hora', function () {
    $ids = array_map(function (string $texto): int {
        $id = convRelatar($this, ['texto' => $texto]);
        convAgir($this, $id, 'fechar', ['motivo' => 'resolvido', 'resposta' => 'Pronto.']);

        return $id;
    }, ['O total saiu errado', 'O botão sumiu']);

    $meus = collect(convMeus($this))->keyBy('id');
    expect($meus[$ids[0]]['respondido_em'])->not->toBeNull();

    $this->postJson('/voz-do-cliente/meus/lidos', ['id' => $ids[0]])->assertOk();
    $meus = collect(convMeus($this))->keyBy('id');
    expect($meus[$ids[0]]['nova'])->toBeFalse()->and($meus[$ids[1]]['nova'])->toBeTrue();
});

test('UC-VOZ-28 "Ainda não resolveu" devolve o chamado para a Entrada com a explicação', function () {
    $id = convRelatar($this);
    convAgir($this, $id, 'aceitar', ['titulo' => 'Corrigir o total do orçamento']);
    convAgir($this, $id, 'fechar', ['motivo' => 'resolvido', 'resposta' => 'Pronto.']);
    convMeus($this);

    $this->postJson("/voz-do-cliente/{$id}/voltou", ['texto' => 'oi'])->assertUnprocessable();
    $this->postJson("/voz-do-cliente/{$id}/voltou", ['texto' => 'Com ilhós ainda sai errado.'])->assertOk();

    $item = convLista($this)['sinais']['itens'][0];
    expect($item)->toMatchArray(['id' => $id, 'status' => 'pending', 'us' => null, 'resposta' => null]);
    expect($item['historico'][0])->toMatchArray(['acao' => 'voltou', 'motivo' => 'Com ilhós ainda sai errado.']);

    // Aceito de novo, é outro trabalho.
    convAgir($this, $id, 'aceitar', ['titulo' => 'Corrigir o total com ilhós']);
    expect(convLinha($id)->triado_para_us)->toBe("CHAM-{$id}-2");
});

test('UC-VOZ-29 a equipe pergunta, a pessoa responde, e o chamado não sai do lugar', function () {
    $id = convRelatar($this, ['texto' => 'Não funciona, sem mais nada.']);
    convAgir($this, $id, 'perguntar', ['pergunta' => ''])->assertSessionHasErrors('pergunta');
    convAgir($this, $id, 'perguntar', ['pergunta' => 'Em qual pedido?'])->assertSessionHasNoErrors();

    $meu = convMeus($this)[0];
    expect($meu['situacao'])->toBe('pergunta');
    expect($meu['nova'])->toBeTrue();
    expect($meu['conversa'])->toBe([['equipe' => true, 'texto' => 'Em qual pedido?']]);

    // Ler não tira a pergunta da frente: ela espera resposta.
    $this->postJson('/voz-do-cliente/meus/lidos')->assertOk();
    expect(convMeus($this)[0]['nova'])->toBeTrue();

    $this->postJson("/voz-do-cliente/{$id}/responder", ['texto' => 'No pedido 1520.'])->assertOk();
    $this->postJson("/voz-do-cliente/{$id}/responder", ['texto' => 'De novo.'])->assertStatus(409);
    expect(convMeus($this)[0]['situacao'])->toBe('recebido');

    $item = convLista($this)['sinais']['itens'][0];
    expect($item)->toMatchArray(['status' => 'pending', 'vez' => 'equipe']);
    expect(array_column($item['historico'], 'motivo'))->toBe(['No pedido 1520.', 'Em qual pedido?']);
});

test('UC-VOZ-30 repetidos recebem a mesma resposta quando o original termina', function () {
    $outra = $this->seededSupportClientTenant();
    $original = convRelatar($this);
    $repetido = convRelatar($this, ['texto' => 'O link da arte caiu.'], $this->relator, $outra);
    $andando = convRelatar($this, ['texto' => 'Também caiu aqui.']);
    convAgir($this, $andando, 'aceitar', ['titulo' => 'Ver o link da arte']);

    convAgir($this, $repetido, 'fechar', ['motivo' => 'duplicado'])->assertSessionHasErrors('igual_a');
    foreach ([$repetido, $andando] as $id) {
        convAgir($this, $id, 'fechar', ['motivo' => 'duplicado', 'igual_a' => $original])->assertSessionHasNoErrors();
    }
    // O trabalho do repetido sai do quadro e não devolve o chamado para a Entrada.
    expect(McpTask::where('task_id', "CHAM-{$andando}")->value('status'))->toBe('cancelled');
    expect(convLinha($andando)->status)->toBe('closed');

    $espera = convMeus($this, $this->relator, $outra)[0];
    expect($espera)->toMatchArray(['fim' => 'Já estamos cuidando', 'pode_voltar' => false]);
    // [T0] o número do outro chamado não chega a quem é de outra empresa.
    // Compara campo a campo e palavra a palavra: solto no JSON, o número batia com pedaço de data ou de outro número.
    foreach (\Illuminate\Support\Arr::dot($espera) as $campo => $valor) {
        expect(is_scalar($valor) && ((string) $valor === (string) $original || preg_match('/(chamado|n[ºo°]|#)\s*'.$original.'\b/iu', (string) $valor) === 1))->toBeFalse("{$campo} mostra o número do outro chamado");
    }

    convAgir($this, $original, 'fechar', ['motivo' => 'resolvido', 'resposta' => 'O link voltou.']);
    foreach ([$original, $repetido, $andando] as $id) {
        expect(convLinha($id)->resposta)->toBe('O link voltou.');
        expect((bool) convLinha($id)->tem_novidade)->toBeTrue();
    }
    expect(convMeus($this, $this->relator, $outra)[0])->toMatchArray(['fim' => 'Resolvido', 'pode_voltar' => true]);
});

test('UC-VOZ-31 a resposta de quem só cuida da própria empresa não sai dela', function () {
    $outra = $this->seededSupportClientTenant();
    $triador = $this->usuarioComPermissoes(['vozdocliente.triar'], $this->business);
    $original = convRelatar($this);
    $alheio = convRelatar($this, ['texto' => 'Igual, em outra empresa.'], $this->relator, $outra);

    // Não junta com o que não pode ver.
    $meu = convRelatar($this, ['texto' => 'Outro meu.']);
    convSer($this, $triador);
    $this->post("/voz-do-cliente/{$meu}/fechar", ['motivo' => 'duplicado', 'igual_a' => $alheio])->assertNotFound();

    convAgir($this, $alheio, 'fechar', ['motivo' => 'duplicado', 'igual_a' => $original]);
    convSer($this, $triador);
    $this->post("/voz-do-cliente/{$original}/fechar", ['motivo' => 'resolvido', 'resposta' => 'Falei com a Fulana daqui.']);

    expect(convLinha($original)->resposta)->toBe('Falei com a Fulana daqui.');
    expect(convLinha($alheio)->resposta)->not->toContain('Fulana');
    expect((bool) convLinha($alheio)->tem_novidade)->toBeTrue();
});

test('UC-VOZ-32 fotos e o número do pedido vão junto, e a foto só abre para quem pode ler o chamado', function () {
    Storage::fake(config('arquivos.disk_default', 'arquivos'));
    Storage::fake(config('arquivos.disk_vault', 'vault'));
    $png = fn (string $nome) => UploadedFile::fake()->image($nome, 40, 40);
    convSer($this, $this->relator);
    $base = ['texto' => 'A cor saiu diferente da tela.', 'documento' => 'OS 412'];

    $this->post('/voz-do-cliente/sinal', $base + ['fotos' => [UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf')]], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('fotos.0');
    $this->post('/voz-do-cliente/sinal', $base + ['fotos' => array_map($png, ['1.png', '2.png', '3.png', '4.png'])], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('fotos');
    expect(DB::table('voz_sinais')->where('texto', $base['texto'])->exists())->toBeFalse();

    $id = $this->post('/voz-do-cliente/sinal', $base + ['fotos' => [$png('cor.png')]], ['Accept' => 'application/json'])->assertCreated()->json('id');
    expect(convLinha($id)->documento)->toBe('OS 412');
    $fotos = convMeus($this)[0]['fotos'];
    expect($fotos)->toHaveCount(1);
    $this->get($fotos[0])->assertOk()->assertHeader('Content-Type', 'image/png');

    // [T0] colega, outra empresa e foto que não é deste chamado: nada.
    convSer($this, $this->usuarioComPermissoes([], $this->business));
    $this->get($fotos[0])->assertNotFound();
    $outra = $this->seededSupportClientTenant();
    convSer($this, $this->usuarioComPermissoes(['vozdocliente.triar'], $outra), $outra);
    $this->get($fotos[0])->assertNotFound();
    convSer($this, $this->relator);
    $this->get("/voz-do-cliente/{$id}/foto/999999999")->assertNotFound();
});

test('UC-VOZ-33 aceitar com o módulo certo corrige o chamado e a tarefa, e elogio não vira trabalho', function () {
    $id = convRelatar($this);
    convAgir($this, $id, 'aceitar', ['titulo' => 'Corrigir o corte da lona', 'modulo' => 'Produção', 'quem' => 'claude']);

    expect(convLinha($id)->modulo_sugerido)->toBe('Produção');
    $tarefa = McpTask::where('task_id', "CHAM-{$id}")->first();
    expect($tarefa->module)->toBe('Produção');
    expect($tarefa->owner)->toBe('claude');

    $elogio = convRelatar($this, ['tipo' => 'elogio', 'texto' => 'A agenda ficou ótima.', 'severidade' => null]);
    convAgir($this, $elogio, 'aceitar', ['titulo' => 'Agradecer a mensagem']);
    expect(convLinha($elogio)->status)->toBe('pending');
    expect(McpTask::where('task_id', "CHAM-{$elogio}")->exists())->toBeFalse();
    convAgir($this, $elogio, 'fechar', ['motivo' => 'respondido', 'resposta' => 'Obrigado!']);
    expect(convMeus($this)[0])->toMatchArray(['fim' => 'Respondido', 'pode_voltar' => false]);

    // UC-VOZ-21: marcado para o Claude ainda é fila; só "Fazendo" diz que começou.
    $naTela = fn (): array => collect(convLista($this, '?situacao=triaged')['sinais']['itens'])->firstWhere('id', $id);
    expect($naTela())->toMatchArray(['quem_faz' => 'claude', 'comecou' => false]);
    app(TaskCrudService::class)->update("CHAM-{$id}", ['status' => 'doing'], 'claude');
    expect($naTela())->toMatchArray(['quem_faz' => 'claude', 'comecou' => true]);
});

test('UC-VOZ-34 concluir leva a tarefa junto, e desfazer o aceite só antes de alguém começar', function () {
    $tarefas = app(TaskCrudService::class);
    $id = convRelatar($this);
    convAgir($this, $id, 'aceitar', ['titulo' => 'Corrigir o total do orçamento']);
    convAgir($this, $id, 'reabrir');
    expect(convLinha($id))->status->toBe('pending')->triado_para_us->toBeNull();
    expect(McpTask::where('task_id', "CHAM-{$id}")->value('status'))->toBe('cancelled');

    convAgir($this, $id, 'aceitar', ['titulo' => 'Corrigir o total do orçamento']);
    $tarefas->update("CHAM-{$id}-2", ['status' => 'doing'], 'teste');
    convAgir($this, $id, 'reabrir');
    expect(convLinha($id)->status)->toBe('triaged');

    convAgir($this, $id, 'fechar', ['motivo' => 'resolvido', 'resposta' => 'Pronto.']);
    expect(convLinha($id)->status)->toBe('closed');
    expect(McpTask::where('task_id', "CHAM-{$id}-2")->value('status'))->toBe('done');
    expect(convLinha($id)->resposta)->toBe('Pronto.');
});

test('UC-VOZ-35 a Equipe lê o relato pelo número da tarefa, com a mesma permissão da caixa', function () {
    $id = convRelatar($this);
    convAgir($this, $id, 'aceitar', ['titulo' => 'Corrigir o total do orçamento']);

    convSer($this, $this->dono);
    $this->getJson("/voz-do-cliente/tarefa/CHAM-{$id}")->assertOk()
        ->assertJsonPath('id', $id)->assertJsonPath('texto', 'O total do orçamento não bate.')->assertJsonPath('tela', 'Orçamentos');

    convSer($this, $this->usuarioComPermissoes(['jana.mcp.usage.all'], $this->business));
    $this->getJson("/voz-do-cliente/tarefa/CHAM-{$id}")->assertForbidden();
    $outra = $this->seededSupportClientTenant();
    convSer($this, $this->usuarioComPermissoes(['vozdocliente.triar'], $outra), $outra);
    $this->getJson("/voz-do-cliente/tarefa/CHAM-{$id}")->assertNotFound();
});

test('UC-VOZ-36 o canal Chamados da Jana: aprovar conclui, ajuste volta para quem faz, recusar avisa quem relatou', function () {
    $tarefas = app(TaskCrudService::class);
    $entregar = function (string $texto) use ($tarefas): int {
        $id = convRelatar($this, ['texto' => $texto]);
        convAgir($this, $id, 'aceitar', ['titulo' => 'Corrigir ' . $texto]);
        foreach (['doing', 'review'] as $situacao) {
            $tarefas->update("CHAM-{$id}", ['status' => $situacao], 'claude');
        }

        return $id;
    };
    [$sim, $ajuste, $nao] = [$entregar('o extrato'), $entregar('a busca'), $entregar('o botão')];
    $tarefas->update("CHAM-{$sim}", ['custom_fields' => ['entrega' => ['mudanca' => 'O boleto entra na hora.', 'resposta' => 'Já aparece no mesmo dia.']]], 'claude');

    convSer($this, $this->usuarioComPermissoes(['vozdocliente.triar'], $this->business));
    $this->getJson('/voz-do-cliente/decisoes')->assertForbidden();
    $this->postJson("/voz-do-cliente/{$sim}/decidir", ['acao' => 'aprovar'])->assertForbidden();

    convSer($this, $this->dono);
    $cartoes = collect($this->getJson('/voz-do-cliente/decisoes')->assertOk()->json('decisoes'))->keyBy('id');
    expect($cartoes)->toHaveKeys([$sim, $ajuste, $nao]);
    expect($cartoes[$sim]['chegou_em'])->not->toBeNull();
    expect($cartoes[$sim])->toMatchArray(['etapa' => 'entrega', 'entrega' => ['mudanca' => 'O boleto entra na hora.'], 'resposta' => 'Já aparece no mesmo dia.']);

    $this->postJson("/voz-do-cliente/{$sim}/decidir", ['acao' => 'aprovar', 'texto' => 'Já aparece no mesmo dia.'])->assertOk();
    expect(convLinha($sim))->status->toBe('closed')->resposta->toBe('Já aparece no mesmo dia.');
    $this->postJson("/voz-do-cliente/{$sim}/decidir", ['acao' => 'aprovar'])->assertStatus(409);

    $this->postJson("/voz-do-cliente/{$ajuste}/decidir", ['acao' => 'ajuste'])->assertUnprocessable();
    $this->postJson("/voz-do-cliente/{$ajuste}/decidir", ['acao' => 'ajuste', 'texto' => 'Falta aceitar o traço.'])->assertOk();
    expect(McpTask::where('task_id', "CHAM-{$ajuste}")->value('status'))->toBe('doing');
    expect(convLinha($ajuste)->status)->toBe('triaged');

    $this->postJson("/voz-do-cliente/{$nao}/decidir", ['acao' => 'recusar', 'texto' => 'Vai mudar na tela nova.'])->assertOk();
    expect(convLinha($nao))->status->toBe('closed')->resposta->toBe('Vai mudar na tela nova.');
    expect(McpTask::where('task_id', "CHAM-{$nao}")->value('status'))->toBe('cancelled');
});

/** Chamado resolvido em PR, esperando o dono: a entrega leva o link, como o Claude deixa. */
function convEntregarPr($teste, string $texto, int $pr): int
{
    $id = convRelatar($teste, ['texto' => $texto]);
    convAgir($teste, $id, 'aceitar', ['titulo' => 'Corrigir ' . $texto]);
    $tarefas = app(TaskCrudService::class);
    $tarefas->update("CHAM-{$id}", ['status' => 'doing'], 'claude');
    $tarefas->update("CHAM-{$id}", ['status' => 'review', 'custom_fields' => ['entrega' => [
        'mudanca' => 'O total soma o frete.', 'link' => "https://github.com/wagnerra23/oimpresso.com/pull/{$pr}", 'resposta' => 'O total agora soma o frete.',
    ]]], 'claude');

    return $id;
}

/** O que o git do servidor responde: os títulos dos commits no ar, do mais novo ao mais antigo. */
function convNoAr(string ...$titulos): void
{
    Process::swap(new Illuminate\Process\Factory());
    Process::fake(['*' => Process::result(implode("\n", $titulos))]);
}

test('UC-VOZ-42 aprovado com PR: quem relatou só é avisado quando a correção entra no ar, e uma vez só', function () {
    $id = convEntregarPr($this, 'o frete', 90001);
    $outro = convEntregarPr($this, 'a busca', 90002);

    convSer($this, $this->dono);
    $cartao = collect($this->getJson('/voz-do-cliente/decisoes')->assertOk()->json('decisoes'))->firstWhere('id', $id);
    expect($cartao['espera_publicar'])->toBeTrue();
    foreach ([$id, $outro] as $n) {
        $msg = $this->postJson("/voz-do-cliente/{$n}/decidir", ['acao' => 'aprovar', 'texto' => 'O total agora soma o frete.'])->assertOk()->json('msg');
        expect($msg)->toContain('quando a correção entrar no ar');
    }

    // Aprovado não é publicado: a tarefa terminou, o chamado e a pessoa esperam.
    expect(McpTask::where('task_id', "CHAM-{$id}")->value('status'))->toBe('done');
    expect(convLinha($id))->status->toBe('triaged')->resposta->toBeNull()->and((bool) convLinha($id)->tem_novidade)->toBeFalse();
    $naFila = collect(convLista($this, '?situacao=triaged')['sinais']['itens'])->firstWhere('id', $id);
    expect($naFila['espera_publicar'])->toBeTrue()->and($naFila['espera_decisao'])->toBeFalse();
    $this->flushHeaders();
    convSer($this, $this->dono);
    $this->postJson("/voz-do-cliente/{$id}/decidir", ['acao' => 'aprovar'])->assertStatus(409);

    // No ar só um título que cita o número no meio: não é o merge dele.
    convNoAr('docs: conta o que o (#90001) fez (#90003)');
    $this->artisan('chamados:concluir-publicados')->assertSuccessful();
    expect(convLinha($id)->status)->toBe('triaged');

    convNoAr('outra coisa (#90004)', 'fix(vendas): o total soma o frete (#90001)');
    $this->artisan('chamados:concluir-publicados')->assertSuccessful();
    expect(convLinha($id))->status->toBe('closed')->resposta->toBe('O total agora soma o frete.')->and((bool) convLinha($id)->tem_novidade)->toBeTrue();
    expect(convLinha($outro)->status)->toBe('triaged');

    $this->artisan('chamados:concluir-publicados')->assertSuccessful();
    $fins = DB::table('voz_sinal_movimentos')->where('sinal_id', $id)->where('acao', 'concluido')->get();
    expect($fins)->toHaveCount(1)->and((int) $fins[0]->user_id)->toBe((int) $this->dono->id);
});

test('UC-VOZ-42 sem saber o que está no ar, ou com a correção desfeita, ninguém é avisado', function () {
    $id = convEntregarPr($this, 'o frete', 90001);
    // Terminada pelo quadro ou pelo MCP, sem passar pela Jana: também espera.
    app(TaskCrudService::class)->update("CHAM-{$id}", ['status' => 'done', 'acceptance_ref' => 'PR'], 'claude');
    expect(convLinha($id)->status)->toBe('triaged');

    Process::fake(['*' => Process::result('', 'fatal: not a git repository', 128)]);
    $this->artisan('chamados:concluir-publicados')->assertFailed();
    expect(convLinha($id)->status)->toBe('triaged');

    convNoAr('Revert "fix(vendas): o total soma o frete (#90001)" (#90005)', 'fix(vendas): o total soma o frete (#90001)');
    $this->artisan('chamados:concluir-publicados')->assertSuccessful();
    expect(convLinha($id)->status)->toBe('triaged');

    // A equipe responde à mão e não espera; a rotina não mexe mais nele.
    convAgir($this, $id, 'fechar', ['motivo' => 'resolvido', 'resposta' => 'Use o atalho por enquanto.']);
    convNoAr('fix(vendas): o total soma o frete (#90001)');
    $this->artisan('chamados:concluir-publicados')->assertSuccessful();
    expect(convLinha($id))->status->toBe('closed')->resposta->toBe('Use o atalho por enquanto.');
});

test('UC-VOZ-37 o mesmo texto aberto é o mesmo chamado, e depois de concluído abre outro', function () {
    $primeiro = convRelatar($this);
    expect(convRelatar($this))->toBe($primeiro);

    convAgir($this, $primeiro, 'fechar', ['motivo' => 'resolvido', 'resposta' => 'Pronto.']);
    $segundo = convRelatar($this);
    expect($segundo)->not->toBe($primeiro);
    expect(convRelatar($this))->toBe($segundo);
});

test('UC-VOZ-38 a fila mostra 20 por vez, filtra por módulo, busca, e o link abre o chamado certo', function () {
    DB::table('voz_sinais')->delete();
    foreach (range(1, 25) as $n) {
        convRelatar($this, ['texto' => "Relato de número {$n}.", 'modulo' => $n > 22 ? 'Estoque' : 'Vendas']);
    }
    $velho = (int) DB::table('voz_sinais')->where('texto', 'Relato de número 1.')->value('id');

    $p = convLista($this);
    expect($p['sinais']['itens'])->toHaveCount(20);
    expect($p['sinais']['total'])->toBe(25);
    expect($p['sinais']['modulos'])->toBe([['nome' => 'Estoque', 'n' => 3], ['nome' => 'Vendas', 'n' => 22]]);
    expect(convLista($this, '?mostrar=40')['sinais']['itens'])->toHaveCount(25);
    expect(convLista($this, '?modulo=Estoque')['sinais']['itens'])->toHaveCount(3);
    expect(array_column(convLista($this, '?busca=' . urlencode('número 1.'))['sinais']['itens'], 'id'))->toBe([$velho]);
    expect(convLista($this, '?busca=%25')['sinais']['itens'])->toBe([]);

    convAgir($this, $velho, 'aceitar', ['titulo' => 'Corrigir o mais velho']);
    $aberto = convLista($this, "?chamado={$velho}");
    expect($aberto['filtro']['situacao'])->toBe('triaged');
    expect($aberto['sinais']['itens'][0]['id'])->toBe($velho);
});

test('UC-VOZ-39 o canal Chamados da Jana é só do superadmin, e quem deixa de ser não o vê mais', function () {
    $assuntos = app(Modules\Jana\Services\AssuntosDaJana::class);
    $canal = fn ($quem) => collect($assuntos->daPessoa($this->business->id, $quem->id))->where('nome', 'Chamados')->values();

    $this->dono = $this->usuarioComPermissoes(['superadmin', 'jana.access'], $this->business);
    convSer($this, $this->dono);
    expect($canal($this->dono))->toHaveCount(1);
    $conversa = $canal($this->dono)[0]['conversa_id'];
    expect($assuntos->daConversa($this->business->id, $this->dono->id, $conversa))
        ->toMatchArray(['nome' => 'Chamados', 'meu' => false, 'perguntas' => ['Quais chamados ainda ninguém pegou?']]);
    $this->get('/ia/unica?canal=chamados')->assertRedirect("/ia/unica?conversa={$conversa}");

    $equipe = $this->usuarioComPermissoes(['vozdocliente.triar'], $this->business);
    convSer($this, $equipe);
    expect($canal($equipe))->toHaveCount(0);
    // A lista do dono, pedida por outra pessoa, não traz o canal.
    expect($canal($this->dono))->toHaveCount(0);
});

test('UC-VOZ-39 quem já tinha um assunto chamado chamados fica com o dela, sem erro', function () {
    convSer($this, $this->dono);
    DB::table('jana_assuntos')->where('user_id', $this->dono->id)->delete();
    $assuntos = app(Modules\Jana\Services\AssuntosDaJana::class);
    $conversa = Modules\Jana\Entities\Conversa::create(['business_id' => $this->business->id, 'user_id' => $this->dono->id, 'titulo' => 'x', 'status' => 'assunto', 'iniciada_em' => now()]);
    Modules\Jana\Entities\Assunto::create(['business_id' => $this->business->id, 'user_id' => $this->dono->id, 'conversa_id' => $conversa->id, 'nome' => 'chamados', 'modulo' => null, 'criado_pela_pessoa' => true]);

    expect(collect($assuntos->daPessoa($this->business->id, $this->dono->id))->where('nome', 'chamados'))->toHaveCount(1);
    expect($assuntos->conversaDosChamados($this->business->id, $this->dono->id))->toBeNull();
});

test('UC-VOZ-40 a Manutenção traz as telas técnicas só para quem as abre', function () {
    App\System::addProperty('superadmin_version', '4.0');
    $telas = function (array $permissoes): array {
        convSer($this, $this->usuarioComPermissoes($permissoes, $this->business));
        App\Facades\Menu::create('admin-sidebar-menu', fn ($m) => $m->url('/home', 'Visão geral'));
        app(Modules\Superadmin\Http\Controllers\DataController::class)->modifyAdminMenu();
        $user = auth()->user();
        $item = collect(app(App\Services\ShellMenuBuilder::class)->build(request()->setUserResolver(fn () => $user)))->firstWhere('label', 'Super Admin');

        return collect($item['ghosts'])->where('area', 'Manutenção')->pluck('href')->all();
    };

    expect($telas(['superadmin', 'jana.mcp.usage.all', 'jana.cc.read.team']))
        ->toContain('/forja/saude', '/forja/mcp', '/forja/integrador', '/team-mcp/team', '/team-mcp/cc-sessions');
});

test('UC-VOZ-44 aceitar já entrega o chamado a uma pessoa da equipe', function () {
    config(['constants.operator_business_id' => $this->business->id]);
    $this->dono = $this->usuarioComPermissoes(['superadmin', 'jana.mcp.usage.all'], $this->business);
    $faz = $this->usuarioComPermissoes(['jana.mcp.usage.all'], $this->business);
    DB::table('users')->whereIn('id', [$this->dono->id, $faz->id])->update(['allow_login' => 1]);
    $login = \Modules\Jana\Services\TaskRegistry\PessoaDaTarefa::nome($faz->fresh());
    $id = convRelatar($this);

    convAgir($this, $id, 'aceitar', ['titulo' => 'Corrigir o total', 'quem' => 'quem-nao-existe'])->assertSessionHasErrors('quem');
    expect(convLinha($id)->status)->toBe('pending');
    convAgir($this, $id, 'aceitar', ['titulo' => 'Corrigir o total', 'quem' => $login])->assertSessionHasNoErrors();
    expect(McpTask::where('task_id', "CHAM-{$id}")->value('owner'))->toBe($login);

    // [T0] quem tria na empresa cliente não recebe os nomes da equipe, nem consegue escolher um deles.
    $outra = $this->seededSupportClientTenant();
    $la = $this->usuarioComPermissoes(['vozdocliente.triar'], $outra);
    $delas = convRelatar($this, ['texto' => 'Lá também não bate.'], $la, $outra);
    convSer($this, $la, $outra);
    $ajuda = $this->withHeaders([
        'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'VozDoCliente/Caixa', 'X-Inertia-Partial-Data' => 'ajuda',
    ])->get('/voz-do-cliente')->assertOk()->json('props.ajuda');
    expect($ajuda['equipe'])->toBe([]);
    $this->flushHeaders();
    $this->from('/voz-do-cliente')->post("/voz-do-cliente/{$delas}/aceitar", ['titulo' => 'Corrigir o total', 'quem' => $login])->assertSessionHasErrors('quem');
});
