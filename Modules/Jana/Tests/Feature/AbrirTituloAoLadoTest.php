<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\Modulos\EncontrarAoLado;

uses(Tests\TestCase::class);

/**
 * Pedir no chat abre o título do Financeiro ao lado (UC-JUNICA-31): pelo número ou pelo cliente/
 * fornecedor, só os tipos que a pessoa vê, e a ficha do título confere de novo. Passa pela etiqueta,
 * como a ferramenta. Empresas fictícias 98 e 99 (ADR 0358). Tabela sintética: só no sqlite em memória.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabela sintética: só no sqlite em memória.');
    }
    session()->flush();
    Schema::dropIfExists('fin_titulos');
    Schema::create('fin_titulos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        foreach (['numero', 'tipo', 'status', 'cliente_descricao'] as $c) {
            $t->string($c)->nullable();
        }
        $t->decimal('valor_total', 22, 4);
        $t->decimal('valor_aberto', 22, 4);
        $t->date('vencimento')->nullable();
        $t->unsignedInteger('parcela_numero')->nullable();
        $t->unsignedInteger('parcela_total')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    $base = ['business_id' => 98, 'numero' => '2231', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_descricao' => 'Padaria Central',
        'valor_total' => 100, 'valor_aberto' => 100, 'vencimento' => '2026-12-20', 'parcela_numero' => 1, 'parcela_total' => 1, 'deleted_at' => null];
    DB::table('fin_titulos')->insert([
        ['id' => 1] + $base,
        ['id' => 2, 'numero' => '2232', 'status' => 'quitado'] + $base,
        ['id' => 3, 'numero' => '2233'] + $base,
        ['id' => 4, 'numero' => '9001', 'business_id' => 99] + $base,
        ['id' => 5, 'numero' => '7001', 'tipo' => 'pagar', 'cliente_descricao' => 'Lona Sul Fornecedora'] + $base,
        ['id' => 6, 'numero' => '2234', 'deleted_at' => '2026-12-01 00:00:00'] + $base,
    ]);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        Schema::dropIfExists('fin_titulos');
    }
});

function atlUsuario(string ...$pode): Authorizable
{
    return new class($pode) implements Authorizable
    {
        public function __construct(private array $pode) {}

        public function can($abilities, $arguments = [])
        {
            return in_array($abilities, $this->pode, true);
        }
    };
}

function atlAchar(string $pedido, Authorizable $u, int $empresa = 98): array
{
    return array_column(app(EncontrarAoLado::class)->procurar($u, $empresa, 'titulo', $pedido), 'id');
}

it('UC-JUNICA-31: o número vem sozinho, com o título da ficha', function () {
    expect(app(EncontrarAoLado::class)->procurar(atlUsuario('financeiro.contas_receber.view'), 98, 'titulo', 'o título 2231'))
        ->toBe([['tipo' => 'titulo', 'id' => 1, 'titulo' => 'Título 2231']])
        ->and(atlAchar('boleto nº 2233', atlUsuario('financeiro.contas_receber.view')))->toBe([3])
        // Número que não existe não cai na busca por nome.
        ->and(atlAchar('título 5555', atlUsuario('financeiro.contas_receber.view')))->toBe([]);
});

it('UC-JUNICA-31: pelo cliente devolve a lista, os em aberto primeiro, sem o apagado', function () {
    expect(atlAchar('a conta da Padaria', atlUsuario('financeiro.contas_receber.view')))->toBe([3, 1, 2]);
});

it('UC-JUNICA-31 [T0]: só os tipos que a pessoa vê, e nunca de outra empresa', function () {
    expect(atlAchar('Lona Sul', atlUsuario('financeiro.contas_receber.view')))->toBe([])
        ->and(atlAchar('conta a pagar da Lona Sul', atlUsuario('financeiro.contas_pagar.view')))->toBe([5])
        ->and(atlAchar('Padaria', atlUsuario('financeiro.contas_pagar.view')))->toBe([])
        // A visão geral vê os dois tipos.
        ->and(atlAchar('7001', atlUsuario('financeiro.dashboard.view')))->toBe([5])
        ->and(atlAchar('9001', atlUsuario('financeiro.contas_receber.view')))->toBe([])
        ->and(atlAchar('título 9001', atlUsuario('financeiro.contas_receber.view'), 99))->toBe([4])
        ->and(atlAchar('título 2231', atlUsuario('financeiro.contas_receber.view'), 99))->toBe([])
        ->and(atlAchar('título 2231', atlUsuario('customer.view')))->toBe([]);
});
