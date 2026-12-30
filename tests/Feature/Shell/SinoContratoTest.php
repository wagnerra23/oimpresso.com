<?php

declare(strict_types=1);
// Cobre UC-SHELL-27, UC-SHELL-28, UC-SHELL-29, UC-SHELL-36 e UC-SHELL-37 (resources/js/Layouts/AppShellV2.casos.md).

use App\Http\Middleware\HandleInertiaRequests;
use App\Notifications\AvisoDaLojaNotification;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;

/**
 * Sino do layout em React: lê as notificações do Laravel da própria pessoa (as mesmas do sino antigo).
 * Lane MySQL (acessos-pest.yml). Empresa de teste 98 e a vizinha 99 (ADR 0358).
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('business_locations')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory): rode com DB_CONNECTION=mysql.');
    }
    expect(Schema::hasTable('notifications'))->toBeTrue(); // sem a tabela a lane não mediu (LC-13)

    $this->business = $this->seededTenant();
    $this->entrar = function ($business = null): User {
        $business ??= $this->business;
        $pessoa = $this->usuarioComPermissoes([], $business);
        $this->actingAs($pessoa);
        session(['user.business_id' => $business->id, 'user.id' => $pessoa->id, 'business.id' => $business->id]);

        return $pessoa;
    };
    /** Grava um aviso do jeito que as rotinas gravam (direto na tabela) e devolve o id. */
    $this->aviso = function (User $pessoa, string $texto, string $url = '/home', ?string $lidaEm = null, int $minutosAtras = 0): string {
        $id = Uuid::uuid4()->toString();
        $quando = now()->subMinutes($minutosAtras);
        DB::table('notifications')->insert([
            'id' => $id, 'type' => AvisoDaLojaNotification::class, 'notifiable_type' => User::class, 'notifiable_id' => $pessoa->id,
            'data' => json_encode(['mensagem' => $texto, 'url' => $url, 'dia' => $id], JSON_UNESCAPED_UNICODE),
            'read_at' => $lidaEm, 'created_at' => $quando, 'updated_at' => $quando,
        ]);

        return $id;
    };
});

test('UC-SHELL-27 o sino conta e lista só as notificações da própria pessoa, da mais nova para a mais antiga', function () {
    $eu = ($this->entrar)();
    $colega = $this->usuarioComPermissoes([], $this->business);
    $deOutraEmpresa = $this->usuarioComPermissoes([], $this->seededSupportClientTenant());
    ($this->aviso)($eu, 'WhatsApp fora do ar: canal #11 & companhia', '/atendimento/canais', null, 5);
    ($this->aviso)($eu, 'Já vista', '/home', now()->toDateTimeString(), 60);
    ($this->aviso)($colega, 'Do colega');
    ($this->aviso)($deOutraEmpresa, 'Da outra empresa');

    $r = $this->getJson('/sino')->assertOk()->json();

    expect($r['nao_lidas'])->toBe(1)
        ->and(array_column($r['itens'], 'texto'))->toBe(['WhatsApp fora do ar: canal #11 & companhia', 'Já vista'])
        ->and(array_column($r['itens'], 'lida'))->toBe([false, true])
        ->and($r['itens'][0]['url'])->toEndWith('/atendimento/canais')
        ->and($r['itens'][0]['quando'])->not->toBe('');

    // A conferência periódica do layout pede só o número.
    expect($this->getJson('/sino?resumo=1')->assertOk()->json())->toBe(['nao_lidas' => 1]);

    // E é esse número que toda tela recebe em `shell.sino`.
    $pedido = Illuminate\Http\Request::create('/home');
    $pedido->setLaravelSession(session()->driver());
    $pedido->setUserResolver(fn () => $eu);
    expect(value(app(HandleInertiaRequests::class)->share($pedido)['shell']['sino']))->toBe(1);
});

test('UC-SHELL-28 marcar todas como lidas mexe só nas da própria pessoa, e repetir não muda nada', function () {
    $eu = ($this->entrar)();
    $colega = $this->usuarioComPermissoes([], $this->business);
    $deOutraEmpresa = $this->usuarioComPermissoes([], $this->seededSupportClientTenant());
    $antiga = ($this->aviso)($eu, 'Lida ontem', '/home', '2026-12-01 08:00:00', 600);
    ($this->aviso)($eu, 'Nova 1');
    ($this->aviso)($eu, 'Nova 2');
    $doColega = ($this->aviso)($colega, 'Do colega');
    $daOutra = ($this->aviso)($deOutraEmpresa, 'Da outra empresa');

    foreach ([1, 2] as $_) {
        $this->postJson('/sino/lidas')->assertOk()->assertExactJson(['nao_lidas' => 0]);
    }

    $lidaEm = fn (string $id) => DB::table('notifications')->where('id', $id)->value('read_at');
    expect(DB::table('notifications')->where('notifiable_id', $eu->id)->whereNull('read_at')->count())->toBe(0)
        ->and((string) $lidaEm($antiga))->toBe('2026-12-01 08:00:00') // a que já estava lida mantém a data
        ->and($lidaEm($doColega))->toBeNull()
        ->and($lidaEm($daOutra))->toBeNull()
        ->and($this->getJson('/sino?resumo=1')->json('nao_lidas'))->toBe(0);
});

test('UC-SHELL-29 sem entrar no sistema o sino é recusado na rota', function () {
    $alguem = $this->usuarioComPermissoes([], $this->business);
    $id = ($this->aviso)($alguem, 'Não pode vazar');

    expect($this->getJson('/sino')->status())->toBeIn([401, 302, 419])
        ->and($this->postJson('/sino/lidas')->status())->toBeIn([401, 302, 419])
        ->and(DB::table('notifications')->where('id', $id)->value('read_at'))->toBeNull();
});

test('UC-SHELL-36 clicar num aviso marca só aquele, e só se for da própria pessoa', function () {
    $eu = ($this->entrar)();
    $colega = $this->usuarioComPermissoes([], $this->business);
    $a = ($this->aviso)($eu, 'Primeiro');
    $b = ($this->aviso)($eu, 'Segundo');
    $doColega = ($this->aviso)($colega, 'Do colega');
    $lidaEm = fn (string $id) => DB::table('notifications')->where('id', $id)->value('read_at');

    $this->postJson('/sino/lidas', ['id' => $a])->assertOk()->assertExactJson(['nao_lidas' => 1]);
    expect($lidaEm($a))->not->toBeNull()->and($lidaEm($b))->toBeNull();

    // O id de outra pessoa não marca nada, nem o dela nem os meus.
    $this->postJson('/sino/lidas', ['id' => $doColega])->assertOk()->assertExactJson(['nao_lidas' => 1]);
    expect($lidaEm($doColega))->toBeNull()->and($lidaEm($b))->toBeNull();
});

test('UC-SHELL-37 o número conta só o que a lista mostra, e a lista continua em páginas', function () {
    $eu = ($this->entrar)();
    // Tipo que nenhum módulo sabe traduzir: não aparece na lista, então não entra no número.
    DB::table('notifications')->insert([
        'id' => Uuid::uuid4()->toString(), 'type' => 'App\\Notifications\\TipoQueNinguemTraduz', 'notifiable_type' => User::class,
        'notifiable_id' => $eu->id, 'data' => '{}', 'read_at' => null, 'created_at' => now(), 'updated_at' => now(),
    ]);
    foreach (range(1, 23) as $i) {
        ($this->aviso)($eu, "Aviso {$i}", '/home', null, $i);
    }

    $primeira = $this->getJson('/sino')->assertOk()->json();
    expect($primeira['nao_lidas'])->toBe(23)
        ->and($primeira['itens'])->toHaveCount(20)
        ->and($primeira['itens'][0]['texto'])->toBe('Aviso 1')
        ->and($primeira['tem_mais'])->toBeTrue()
        ->and($this->getJson('/sino?resumo=1')->json('nao_lidas'))->toBe(23);

    $segunda = $this->getJson('/sino?pagina=2')->assertOk()->json();
    expect(array_column($segunda['itens'], 'texto'))->toBe(['Aviso 21', 'Aviso 22', 'Aviso 23'])
        ->and($segunda['tem_mais'])->toBeFalse();
});

test('UC-SHELL-37 abrir o sino das telas antigas não marca nada como lido', function () {
    $eu = ($this->entrar)();
    $id = ($this->aviso)($eu, 'Ainda não li');

    $this->get('/load-more-notifications?page=1')->assertOk()->assertSee('Ainda não li');

    expect(DB::table('notifications')->where('id', $id)->value('read_at'))->toBeNull()
        ->and($this->getJson('/sino?resumo=1')->json('nao_lidas'))->toBe(1);
});
