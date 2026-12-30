<?php

declare(strict_types=1);

use App\Contracts\Motor\TelaDoDono;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

/**
 * Contador de decisões no item Jana do menu (RUNBOOK-tela-unica, etapa 2 · UC-SB-23).
 * Empresas fictícias 98 e 99 (ADR 0358). Tabela sintética: só roda no sqlite :memory:.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabela sintética: só no sqlite em memória.');
    }
    Schema::dropIfExists('forja_motor_tarefas');
    Schema::create('forja_motor_tarefas', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('status');
        $t->string('grupo');
        $t->string('aviso', 10)->nullable();
    });
    $linha = fn (int $biz, string $status, string $grupo = 'tratado', ?string $aviso = 'resumo') => ['business_id' => $biz, 'status' => $status, 'grupo' => $grupo, 'aviso' => $aviso];
    DB::table('forja_motor_tarefas')->insert([
        $linha(98, 'proposta'), $linha(98, 'proposta', 'tratado', 'imediato'),
        // Pode esperar: fica dentro de Tarefas, fora do número do menu.
        $linha(98, 'proposta', 'tratado', 'lista'), $linha(98, 'proposta', 'tratado', null),
        $linha(98, 'proposta', 'controle'), $linha(98, 'aprovada'), $linha(98, 'recusada'),
        $linha(99, 'proposta'), $linha(99, 'proposta'), $linha(99, 'proposta'),
    ]);
});

/** Pedido de quem é `Admin#{adminDe}` com a sessão em `$empresa`. */
function cjmPedido(int $empresa, ?int $adminDe): Request
{
    session()->flush();
    session(['user.business_id' => $empresa, 'user.id' => 10]);
    $req = Request::create('/ia', 'GET');
    $req->setLaravelSession(app('session.store'));
    $req->setUserResolver(fn () => new class($adminDe)
    {
        public int $id = 10;

        public function __construct(private ?int $adminDe) {}

        public function hasRole(string $papel): bool
        {
            return $this->adminDe !== null && $papel === 'Admin#'.$this->adminDe;
        }

        public function can(): bool
        {
            return false;
        }
    });

    return $req;
}

function cjmNoMenu(Request $req): int
{
    return (new ReflectionMethod(HandleInertiaRequests::class, 'decisoesEsperando'))->invoke(app(HandleInertiaRequests::class), $req);
}

it('UC-SB-23 · [T0] conta só as decisões para hoje da empresa da sessão, e só para o dono dela', function (int $empresa, ?int $adminDe, int $esperado) {
    expect(cjmNoMenu(cjmPedido($empresa, $adminDe)))->toBe($esperado);
})->with([
    'dono da 98' => [98, 98, 2],
    'dono da 99' => [99, 99, 3],
    'usuário comum' => [98, null, 0],
    'dono da 98 com a sessão na 99' => [99, 98, 0],
]);

it('UC-SB-23 · sem a tabela do motor o menu abre sem número', function () {
    Schema::drop('forja_motor_tarefas');
    expect(cjmNoMenu(cjmPedido(98, 98)))->toBe(0);
});

it('UC-SB-23 · sem a Forja instalada não há número', function () {
    app()->bind(TelaDoDono::class, App\Contracts\Motor\Nulo\SemTelaDoDono::class);
    expect(cjmNoMenu(cjmPedido(98, 98)))->toBe(0);
});
