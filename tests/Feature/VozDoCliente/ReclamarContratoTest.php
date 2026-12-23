<?php

declare(strict_types=1);
// @covers-us US-INFRA-002
// Cobre UC-SHELL-05, UC-SHELL-06, UC-SHELL-07, UC-SHELL-08 (resources/js/Layouts/AppShellV2.casos.md)
// e UC-VOZ-14, UC-VOZ-17 (resources/js/Pages/VozDoCliente/Caixa.casos.md).
// @covers-us US-VOZDOCLIENTE-004
// @covers-us US-VOZDOCLIENTE-005

use App\Http\Middleware\HandleInertiaRequests;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\VozDoCliente\Entities\Sinal;
use Modules\VozDoCliente\Http\Controllers\SinalController;

/**
 * Botão "Reclamar ou sugerir" do AppShellV2 (ADR 0105). Contrato do POST /voz-do-cliente/sinal
 * como o botão chama (fetch JSON com tipo, texto, severidade, url_vista e tela) e do portão que
 * decide se o botão aparece (`shell.voz_do_cliente`).
 *
 * Mesma lane do CaixaContratoTest (acessos-pest.yml, MySQL): autentica, monta papel Spatie e
 * bate na rota com sessão de negócio. Tenant de teste 98 × cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('business_locations')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }
    // Sem a tabela e as colunas novas a lane NÃO mediu — falha alto em vez de pular (LC-13).
    expect(Schema::hasTable('voz_sinais'))->toBeTrue()
        ->and(Schema::hasColumn('voz_sinais', 'tela'))->toBeTrue()
        ->and(Schema::hasColumn('voz_sinais', 'tipo'))->toBeTrue();

    $this->business = $this->seededTenant();
});

test('Tier 0 voz_sinais tem FK para business (RESTRICT) e para users (SET NULL) — ADR 0093', function () {
    $porColuna = collect(Schema::getForeignKeys('voz_sinais'))
        ->mapWithKeys(fn ($fk) => [implode(',', $fk['columns']) => $fk]);

    expect($porColuna->get('business_id')['foreign_table'] ?? null)->toBe('business')
        ->and(strtolower((string) ($porColuna->get('business_id')['on_delete'] ?? '')))->toBe('restrict')
        ->and($porColuna->get('user_id')['foreign_table'] ?? null)->toBe('users')
        ->and(strtolower((string) ($porColuna->get('user_id')['on_delete'] ?? '')))->toBe('set null')
        ->and($porColuna->get('triado_por')['foreign_table'] ?? null)->toBe('users')
        ->and(strtolower((string) ($porColuna->get('triado_por')['on_delete'] ?? '')))->toBe('set null');

    // A FK morde: chamado de empresa inexistente é recusado pelo banco.
    expect(fn () => DB::table('voz_sinais')->insert([
        'business_id' => 2147483000, 'hash_origem' => str_repeat('f', 64), 'canal' => 'sistema',
        'tipo' => 'problema', 'texto' => 'empresa que não existe', 'status' => 'pending',
    ]))->toThrow(\Illuminate\Database\QueryException::class);
});

function reclamarEntrar($teste, array $permissoes, $business = null)
{
    $business ??= $teste->business;
    $user = $teste->usuarioComPermissoes($permissoes, $business);
    $teste->actingAs($user);
    session(['user.business_id' => $business->id, 'user.id' => $user->id, 'business.id' => $business->id]);

    return $user;
}

function reclamarEnviar($teste, array $corpo = [])
{
    return $teste->postJson('/voz-do-cliente/sinal', array_merge([
        'tipo' => 'problema',
        'texto' => 'Cliquei em Salvar e a tela não respondeu.',
        'severidade' => 3,
        'url_vista' => '/fisio/pacientes/12?aba=documentos',
        'tela' => 'Fisio · Ficha do paciente · Exames e receitas',
    ], $corpo));
}

test('UC-SHELL-05 o botão aparece para todo usuário logado, sem pacote nem permissão (ADR 0495)', function () {
    $middleware = app(HandleInertiaRequests::class);

    // O pacote não é mais consultado: se fosse, o mock reprovaria o teste.
    $this->mock(ModuleUtil::class, fn ($m) => $m->shouldNotReceive('hasThePermissionInSubscription'));

    // Usuário sem nenhuma permissão, em empresa sem o módulo no pacote: o botão aparece.
    $semNada = reclamarEntrar($this, []);
    expect($middleware->vozDoClienteAtivo((int) $this->business->id, $semNada))->toBeTrue();

    // Sem empresa não há a quem pertencer o chamado: o botão some.
    expect($middleware->vozDoClienteAtivo(0, $semNada))->toBeFalse();

    // E é isso que a tela recebe: a prop `shell.voz_do_cliente` numa visita Inertia de verdade.
    // Aqui o ModuleUtil volta a ser o real: outros atalhos do shell consultam o pacote na mesma visita.
    $this->forgetMock(ModuleUtil::class);
    $pagina = $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $middleware->version(request()),
        'X-Requested-With' => 'XMLHttpRequest',
    ])->get('/home')->assertOk();
    expect($pagina->json('props.shell.voz_do_cliente'))->toBeTrue();
});

test('UC-SHELL-05 erro ao decidir o botão esconde o botão e deixa rastro no log, sem nome da pessoa', function () {
    $user = reclamarEntrar($this, []);
    $middleware = app(HandleInertiaRequests::class);

    Route::shouldReceive('has')->andThrow(new RuntimeException('falha simulada'));
    Log::spy();

    expect($middleware->vozDoClienteAtivo((int) $this->business->id, $user))->toBeFalse();

    Log::shouldHaveReceived('warning')->once()->withArgs(function ($mensagem, $contexto) use ($user) {
        return str_contains($mensagem, 'Reclamar ou sugerir')
            && $contexto['business_id'] === (int) $this->business->id
            && $contexto['user_id'] === $user->getAuthIdentifier()
            && $contexto['erro'] === RuntimeException::class
            // Só ids e o tipo do erro: nenhum campo de nome, e-mail ou mensagem livre.
            && array_keys($contexto) === ['business_id', 'user_id', 'erro', 'onde'];
    });
});

test('UC-SHELL-06 o envio grava tela, URL, tipo, severidade e autor no negócio da sessão', function () {
    $user = reclamarEntrar($this, ['vozdocliente.reportar']);

    $r = reclamarEnviar($this, ['business_id' => 99])->assertCreated();
    expect($r->json('msg'))->toBe(SinalController::MSG_RECEBIDO)
        ->and($r->json('msg'))->toBe('Recebido. Obrigado — isso vai para a fila de melhorias.');

    $linha = DB::table('voz_sinais')->where('id', $r->json('id'))->first();
    expect((int) $linha->business_id)->toBe((int) $this->business->id) // business do corpo ignorado
        ->and((int) $linha->user_id)->toBe((int) $user->id)
        ->and($linha->tela)->toBe('Fisio · Ficha do paciente · Exames e receitas')
        ->and($linha->url_vista)->toBe('/fisio/pacientes/12') // sem a query string
        ->and($linha->tipo)->toBe('problema')
        ->and((int) $linha->severidade)->toBe(3)
        ->and($linha->status)->toBe('pending')
        ->and($linha->canal)->toBe('sistema');

    // Clicar duas vezes não vira duas linhas (dedup por business + texto).
    reclamarEnviar($this)->assertOk();
    expect(DB::table('voz_sinais')->where('business_id', $this->business->id)->count())->toBe(1);

    // Sugestão sem severidade nem tela também vale.
    $s = reclamarEnviar($this, ['tipo' => 'sugestao', 'texto' => 'Poderia ter atalho para repetir a venda.', 'severidade' => null, 'tela' => null])->assertCreated();
    $sug = DB::table('voz_sinais')->where('id', $s->json('id'))->first();
    expect($sug->tipo)->toBe('sugestao')->and($sug->severidade)->toBeNull()->and($sug->tela)->toBeNull();
});

test('UC-SHELL-06 a URL gravada é só o caminho: sem a busca da query string nem o Referer cru', function () {
    reclamarEntrar($this, []);

    // A busca da lista (nome, documento) vem na query e não pode ir para o chamado.
    $r = reclamarEnviar($this, ['texto' => 'A busca de cliente travou.', 'url_vista' => '/contacts?q=Fulano+de+Tal#topo'])->assertCreated();
    expect(DB::table('voz_sinais')->where('id', $r->json('id'))->value('url_vista'))->toBe('/contacts');

    // Sem url_vista no corpo, vale o Referer — também só o caminho, sem host nem query.
    $r = $this->withHeaders(['Referer' => 'https://oimpresso.com/sells?search=Fulano'])
        ->postJson('/voz-do-cliente/sinal', ['tipo' => 'problema', 'texto' => 'A lista de vendas não abriu.'])
        ->assertCreated();
    expect(DB::table('voz_sinais')->where('id', $r->json('id'))->value('url_vista'))->toBe('/sells');

    // Pelo contrato direto, a mesma regra.
    $abrir = app(\Modules\VozDoCliente\Services\AbrirChamado::class);
    $c = $abrir->abrir((int) $this->business->id, 'web_form', 'Formulário sem resposta.', ['url_vista' => '/form?email=x']);
    expect(DB::table('voz_sinais')->where('id', $c->id)->value('url_vista'))->toBe('/form');
});

test('UC-SHELL-07 o relato de uma empresa não aparece para outra', function () {
    reclamarEntrar($this, ['vozdocliente.reportar']);
    reclamarEnviar($this, ['texto' => 'relato da empresa de teste'])->assertCreated();

    $outro = $this->seededSupportClientTenant();
    reclamarEntrar($this, ['vozdocliente.triar'], $outro);

    // Controle positivo: o relato da própria empresa 99 aparece para ela, no mesmo pedido.
    reclamarEnviar($this, ['texto' => 'relato do cliente fictício'])->assertCreated();

    expect(Sinal::query()->where('texto', 'relato da empresa de teste')->exists())->toBeFalse()
        ->and(Sinal::query()->where('texto', 'relato do cliente fictício')->exists())->toBeTrue();

    $lista = $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'VozDoCliente/Caixa',
        'X-Inertia-Partial-Data' => 'sinais',
    ])->get('/voz-do-cliente')->assertOk();
    // Lê o JSON já decodificado: no corpo cru o acento vem como \u00ed e o controle positivo nunca casaria.
    expect(array_column($lista->json('props.sinais.data'), 'texto'))->toBe(['relato do cliente fictício']);
});

test('UC-SHELL-08 sem login não grava; qualquer usuário logado grava; tipo inválido e texto curto 422', function () {
    $this->post('/voz-do-cliente/sinal', ['texto' => 'sem login aqui'])->assertStatus(302);

    reclamarEntrar($this, []);
    reclamarEnviar($this, ['tipo' => 'xingamento'])->assertUnprocessable()->assertJsonValidationErrors('tipo');
    reclamarEnviar($this, ['texto' => 'oi'])->assertUnprocessable()->assertJsonValidationErrors('texto');
    reclamarEnviar($this, ['tela' => str_repeat('x', 121)])->assertUnprocessable()->assertJsonValidationErrors('tela');
    expect(DB::table('voz_sinais')->where('business_id', $this->business->id)->count())->toBe(0);

    // ADR 0495: usuário sem nenhuma permissão abre chamado (antes era 403).
    reclamarEnviar($this)->assertCreated();
    expect(DB::table('voz_sinais')->where('business_id', $this->business->id)->count())->toBe(1);
});

test('UC-VOZ-17 dois envios simultâneos do mesmo texto viram um chamado só, sem erro 500', function () {
    reclamarEntrar($this, []);
    $bizId = (int) $this->business->id;
    $texto = 'A impressora parou no meio do pedido.';

    // Simula a corrida: outro pedido grava o mesmo texto entre a consulta do dedup e o INSERT.
    $rival = null;
    Sinal::creating(function (Sinal $s) use (&$rival, $bizId, $texto) {
        if ($rival !== null || (int) $s->business_id !== $bizId || $s->hash_origem !== Sinal::hashDe($bizId, $texto)) {
            return;
        }
        $rival = DB::table('voz_sinais')->insertGetId([
            'business_id' => $bizId,
            'hash_origem' => Sinal::hashDe($bizId, $texto),
            'canal'       => 'sistema',
            'tipo'        => 'problema',
            'texto'       => $texto,
            'status'      => 'pending',
        ]);
    });

    $r = reclamarEnviar($this, ['texto' => $texto])->assertOk(); // 200 = já existia; nunca 500
    expect($rival)->not->toBeNull()
        ->and((int) $r->json('id'))->toBe((int) $rival)
        ->and(DB::table('voz_sinais')->where('business_id', $bizId)->where('texto', $texto)->count())->toBe(1);

    // Controle: outro texto, sem rival, segue criando chamado novo (201).
    reclamarEnviar($this, ['texto' => 'Outro relato, sem corrida.'])->assertCreated();
    expect(DB::table('voz_sinais')->where('business_id', $bizId)->count())->toBe(2);
});

test('UC-VOZ-14 a caixa mostra a tela e o tipo que o botão mandou', function () {
    reclamarEntrar($this, ['vozdocliente.reportar', 'vozdocliente.triar']);
    reclamarEnviar($this, ['tipo' => 'elogio', 'texto' => 'A agenda nova ficou ótima.', 'severidade' => null])->assertCreated();

    $item = $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'VozDoCliente/Caixa',
        'X-Inertia-Partial-Data' => 'sinais',
    ])->get('/voz-do-cliente')->assertOk()->json('props.sinais.data.0');

    expect($item['tela'])->toBe('Fisio · Ficha do paciente · Exames e receitas')
        ->and($item['tipo'])->toBe('elogio')
        ->and($item['onde'])->toBe('/fisio/pacientes/12');
});

test('UC-VOZ-17 outro módulo abre chamado pelo contrato, na empresa certa, sem depender da sessão', function () {
    // Sessão da empresa de teste (como o atendente da WR2) abrindo chamado do cliente fictício.
    reclamarEntrar($this, []);
    $cliente = $this->seededSupportClientTenant();
    $abrir = app(\Modules\VozDoCliente\Services\AbrirChamado::class);

    $chamado = $abrir->abrir((int) $cliente->id, 'whatsapp', '  O boleto não chegou  ', ['autor_nome' => 'Cliente do WhatsApp']);
    $linha = DB::table('voz_sinais')->where('id', $chamado->id)->first();
    expect((int) $linha->business_id)->toBe((int) $cliente->id)
        ->and($linha->canal)->toBe('whatsapp')
        ->and($linha->texto)->toBe('  O boleto não chegou  ') // literal, nunca reescrito
        ->and($linha->status)->toBe('pending')
        ->and($linha->user_id)->toBeNull();

    // Mesmo texto (normalizado) na mesma empresa = o mesmo chamado, mesmo vindo de fora da sessão dela.
    expect($abrir->abrir((int) $cliente->id, 'whatsapp', 'o boleto não chegou')->id)->toBe($chamado->id);
    // O mesmo texto em outra empresa é outro chamado.
    expect($abrir->abrir((int) $this->business->id, 'sistema', 'o boleto não chegou')->id)->not->toBe($chamado->id);

    // A caixa da empresa da sessão não mostra o chamado do cliente, mas mostra o dela (controle positivo).
    expect(Sinal::query()->where('texto', '  O boleto não chegou  ')->exists())->toBeFalse()
        ->and(Sinal::query()->where('texto', 'o boleto não chegou')->exists())->toBeTrue();

    // Canal, tipo e empresa inválidos são recusados.
    expect(fn () => $abrir->abrir((int) $cliente->id, 'telegram', 'texto qualquer'))->toThrow(InvalidArgumentException::class);
    expect(fn () => $abrir->abrir((int) $cliente->id, 'sistema', 'texto qualquer', ['tipo' => 'xingamento']))->toThrow(InvalidArgumentException::class);
    expect(fn () => $abrir->abrir(0, 'sistema', 'texto qualquer'))->toThrow(InvalidArgumentException::class);
});
