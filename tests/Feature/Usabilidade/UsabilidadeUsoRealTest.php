<?php

declare(strict_types=1);

use App\Console\Commands\UsabilidadeRelatorioCommand;
use App\Http\Controllers\UsabilidadeEventoController;
use App\Models\UsabilidadeEvento;
use App\Services\Usabilidade\RelatorioUsabilidade;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

// Tests\TestCase já aplicado globalmente em tests/Pest.php — NÃO redeclarar uses() aqui.

/**
 * Uso real das tarefas principais — coleta (POST /usabilidade/eventos), escopo por
 * empresa e relatório (usabilidade:relatorio).
 *
 * Sqlite-only: roda a MIGRATION real (duas vezes — idempotência) sobre uma tabela
 * `business` mínima criada aqui; nada de migrate completo. No MySQL o teste pula. Tenants fictícios 98 e
 * 99 (ADR 0358) — nunca a empresa do cliente.
 */
function usabMigrar(): void
{
    if (! Schema::hasTable('business')) {
        Schema::create('business', function ($t) {
            $t->increments('id');
            $t->string('name')->nullable();
        });
    }
    $migracao = require base_path('database/migrations/2026_12_07_000100_create_usabilidade_eventos_table.php');
    $migracao->up();
    $migracao->up(); // idempotente: a 2ª chamada não pode quebrar
    foreach ([98, 99] as $id) {
        if (! DB::table('business')->where('id', $id)->exists()) {
            DB::table('business')->insert(['id' => $id, 'name' => "Ficticia {$id}"]);
        }
    }
}

/** Evento válido pelo contrato do coletor. */
function usabEvento(array $sobrescreve = []): array
{
    return array_merge([
        'tarefa' => 'venda_balcao',
        'tela' => 'Sells/Create',
        'resultado' => 'concluiu',
        'duracao_ms' => 20_000,
        'cliques' => 7,
        'campos' => 3,
        'erros_validacao' => 0,
        'erros_console' => 0,
        'v' => 1,
    ], $sobrescreve);
}

/** Chama o controller com sessão de empresa $biz e o usuário dado. */
function usabPost(array $lote, int $biz = 98, array $usuario = ['id' => 7, 'user_type' => 'user']): \Illuminate\Http\Response
{
    $request = Request::create('/usabilidade/eventos', 'POST', ['lote' => json_encode($lote)]);
    $sessao = app('session.store');
    $sessao->put('user.business_id', $biz);
    $request->setLaravelSession($sessao);
    $user = new GenericUser($usuario);
    $request->setUserResolver(fn () => $user);

    return app(UsabilidadeEventoController::class)->store($request);
}

function usabTotal(): int
{
    // SUPERADMIN: teste conta o total da tabela sem sessão de empresa.
    return UsabilidadeEvento::withoutGlobalScopes()->count();
}

beforeEach(function () {
    // Só sqlite :memory: (banco novo a cada teste). No MySQL persistente da lane
    // noturna a `business` real e a migration já existem — e criar/apagar tabela
    // lá corromperia o schema dos outros testes. Por isso pula, e não há teardown.
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('sqlite-only: cria `business` mínima e roda a migration em :memory:');
    }
    config(['usabilidade.telemetria.ligada' => true]);
    usabMigrar();
});

it('a rota está registrada com o stack autenticado do UltimatePOS', function () {
    $rota = Route::getRoutes()->getByName('usabilidade.eventos.store');
    expect($rota)->not->toBeNull()
        ->and($rota->methods())->toContain('POST')
        ->and($rota->gatherMiddleware())->toContain('auth')
        ->and($rota->gatherMiddleware())->toContain('SetSessionData')
        ->and($rota->gatherMiddleware())->toContain('throttle:30,1');
});

it('grava o lote com business_id e papel do SERVIDOR e hash de sessão, sem user_id', function () {
    $resp = usabPost([usabEvento(), usabEvento(['resultado' => 'abandonou', 'tela' => 'Sells/CreateV3'])], 98);

    expect($resp->getStatusCode())->toBe(204)
        ->and(usabTotal())->toBe(2);
    $linha = (array) DB::table('usabilidade_eventos')->first();
    expect($linha['business_id'])->toBe(98)
        ->and(strlen((string) $linha['sessao_hash']))->toBe(12)
        ->and(array_keys($linha))->not->toContain('user_id');
});

it('lote com campo de texto (PII) é recusado inteiro e nada é gravado', function () {
    $resp = usabPost([usabEvento(), usabEvento(['cliente' => 'Maria da Silva'])], 98);

    expect($resp->getStatusCode())->toBe(422)
        ->and(usabTotal())->toBe(0);
});

it('business_id enviado pelo cliente é recusado (a empresa vem só da sessão)', function () {
    $resp = usabPost([usabEvento(['business_id' => 99])], 98);

    expect($resp->getStatusCode())->toBe(422)
        ->and(usabTotal())->toBe(0);
});

it('tarefa ou tela fora da lista do config é recusada — não há texto livre', function () {
    expect(usabPost([usabEvento(['tela' => '12345678900'])])->getStatusCode())->toBe(422)
        ->and(usabPost([usabEvento(['tarefa' => 'qualquer'])])->getStatusCode())->toBe(422)
        ->and(usabPost([usabEvento(['cliques' => '7'])])->getStatusCode())->toBe(422)
        ->and(usabTotal())->toBe(0);
});

it('lote acima do limite de eventos é recusado', function () {
    $lote = array_fill(0, 51, usabEvento());

    expect(usabPost($lote)->getStatusCode())->toBe(422)
        ->and(usabTotal())->toBe(0);
});

it('chave desligada não registra nada', function () {
    config(['usabilidade.telemetria.ligada' => false]);

    expect(usabPost([usabEvento()])->getStatusCode())->toBe(204)
        ->and(usabTotal())->toBe(0);
});

it('usuário interno (superadmin) não entra na medição', function () {
    expect(usabPost([usabEvento()], 98, ['id' => 1, 'user_type' => 'superadmin'])->getStatusCode())->toBe(204)
        ->and(usabTotal())->toBe(0);
});

it('isolamento: evento da empresa 98 não aparece para a 99 (scope e relatório)', function () {
    usabPost([usabEvento(['duracao_ms' => 1_000])], 98);
    usabPost([usabEvento(['duracao_ms' => 9_000]), usabEvento(['duracao_ms' => 9_000])], 99);

    // Global scope com sessão da 99.
    $this->actingAs(new GenericUser(['id' => 7, 'user_type' => 'user']));
    session(['user.business_id' => 99]);
    expect(UsabilidadeEvento::count())->toBe(2)
        ->and(UsabilidadeEvento::pluck('business_id')->unique()->all())->toBe([99]);

    // Relatório da 99 (CLI, sem sessão).
    $r = app(RelatorioUsabilidade::class)->porTarefa(99, now()->subDay());
    expect($r['venda_balcao']['tentativas'])->toBe(2)
        ->and($r['venda_balcao']['mediana_ms'])->toBe(9_000);
});

it('o agregado do relatório confere com o cálculo à mão', function () {
    // 10 tentativas de venda: 8 concluídas (tempos 1..8 s), 2 abandonos.
    $lote = [];
    foreach ([5, 1, 8, 3, 2, 7, 4, 6] as $i => $s) {
        $lote[] = usabEvento(['duracao_ms' => $s * 1000, 'cliques' => $s, 'erros_validacao' => $i === 0 ? 2 : 0]);
    }
    $lote[] = usabEvento(['resultado' => 'abandonou', 'duracao_ms' => 60_000, 'cliques' => 1, 'erros_console' => 3]);
    $lote[] = usabEvento(['resultado' => 'abandonou', 'duracao_ms' => 30_000, 'cliques' => 2]);
    expect(usabPost($lote, 98)->getStatusCode())->toBe(204);

    $r = app(RelatorioUsabilidade::class)->porTarefa(98, now()->subDay())['venda_balcao'];

    // À mão: concluídas ordenadas = 1..8 s (n=8).
    // mediana = posição ceil(0,5·8)=4 → 4 s; p90 = posição ceil(0,9·8)=8 → 8 s.
    // cliques médios das concluídas = (1+…+8)/8 = 36/8 = 4,5.
    // erros de validação por tentativa = 2/10 = 0,2; de console = 3/10 = 0,3.
    expect($r)->toBe([
        'tentativas' => 10,
        'concluidas' => 8,
        'abandonos' => 2,
        'taxa_conclusao' => 80.0,
        'mediana_ms' => 4_000,
        'p90_ms' => 8_000,
        'cliques_medio' => 4.5,
        'campos_medio' => 3.0,
        'erros_validacao' => 0.2,
        'erros_console' => 0.3,
    ]);
});

it('percentil por rank mais próximo: casos de borda', function () {
    expect(RelatorioUsabilidade::percentil([], 0.5))->toBeNull()
        ->and(RelatorioUsabilidade::percentil([42], 0.9))->toBe(42)
        ->and(RelatorioUsabilidade::percentil([1, 2, 3, 4, 5, 6, 7, 8, 9, 10], 0.9))->toBe(9);
});

it('o comando imprime o agregado da empresa pedida e só dela', function () {
    usabPost([usabEvento(['tarefa' => 'os_oficina', 'tela' => 'OficinaAuto/ServiceOrders/Create'])], 98);
    usabPost([usabEvento(['tarefa' => 'cliente_novo', 'tela' => 'Cliente/Create'])], 99);

    $this->artisan('usabilidade:relatorio', ['business' => 99, '--dias' => 7])
        ->expectsOutputToContain('Empresa 99')
        ->doesntExpectOutputToContain('os_oficina')
        ->assertExitCode(0);
});

it('markdown da seção gerada não carrega valor em reais nem nome', function () {
    $md = UsabilidadeRelatorioCommand::markdown(98, 7, [
        'venda_balcao' => [
            'tentativas' => 3, 'concluidas' => 2, 'abandonos' => 1, 'taxa_conclusao' => 66.7,
            'mediana_ms' => 21_900, 'p90_ms' => 30_000, 'cliques_medio' => 7.0, 'campos_medio' => 3.0,
            'erros_validacao' => 0.33, 'erros_console' => 0.0,
        ],
    ], '2026-12-07');

    expect($md)->toContain('| venda_balcao | 3 | 66,7% | 21,9 s | 30 s |')
        ->and($md)->not->toContain('R$');
});
