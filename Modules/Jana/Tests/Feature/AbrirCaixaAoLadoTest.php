<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\Modulos\EncontrarAoLado;

uses(Tests\TestCase::class);

/**
 * Pedir no chat abre o caixa previsto ao lado (UC-JUNICA-31): o prazo dito vira os dias à frente, de 7
 * a 30, com a permissão do fluxo de caixa, e a ficha do caixa confere de novo. Passa pela etiqueta, como
 * a ferramenta. Empresa fictícia 98 (ADR 0358). Tabelas sintéticas e vazias: só no sqlite em memória.
 */
const ACX_TABELAS = [
    'accounts' => ['business_id', 'name', 'deleted_at'],
    'fin_contas_bancarias' => ['business_id', 'account_id', 'saldo_cached', 'ativo_para_boleto', 'deleted_at'],
    'fin_categorias' => ['business_id', 'nome', 'deleted_at'],
    'fin_titulos' => ['business_id', 'numero', 'tipo', 'status', 'cliente_descricao', 'categoria_id', 'valor_aberto', 'vencimento', 'deleted_at'],
    'fin_titulo_baixas' => ['business_id', 'titulo_id', 'valor_baixa', 'data_baixa', 'meio_pagamento', 'estorno_de_id'],
];

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    $this->travelTo('2026-12-14 10:00:00');
    session()->flush();
    foreach (ACX_TABELAS as $tabela => $colunas) {
        Schema::dropIfExists($tabela);
        Schema::create($tabela, function ($t) use ($colunas) {
            $t->increments('id');
            foreach ($colunas as $c) {
                match (true) {
                    str_ends_with($c, '_id') || $c === 'ativo_para_boleto' => $t->unsignedInteger($c)->nullable(),
                    (bool) preg_match('/saldo|valor/', $c) => $t->decimal($c, 22, 4)->nullable(),
                    default => $t->string($c)->nullable(),
                };
            }
        });
    }
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (array_keys(ACX_TABELAS) as $t) {
            Schema::dropIfExists($t);
        }
    }
});

function acxUsuario(string ...$pode): Authorizable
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

function acxAchar(string $pedido, Authorizable $u): array
{
    return array_column(app(EncontrarAoLado::class)->procurar($u, 98, 'caixa', $pedido), 'id');
}

it('UC-JUNICA-31: o caixa da semana abre sozinho, com o título da ficha', function () {
    expect(app(EncontrarAoLado::class)->procurar(acxUsuario('financeiro.dashboard.view'), 98, 'caixa', 'o caixa da semana'))
        ->toBe([['tipo' => 'caixa', 'id' => 7, 'titulo' => 'Caixa da semana']])
        // Sem prazo dito, a semana.
        ->and(acxAchar('caixa', acxUsuario('financeiro.dashboard.view')))->toBe([7]);
});

it('UC-JUNICA-31: o prazo dito vira os dias à frente', function () {
    $u = acxUsuario('financeiro.dashboard.view');

    expect(app(EncontrarAoLado::class)->procurar($u, 98, 'caixa', 'caixa dos próximos 15 dias'))
        ->toBe([['tipo' => 'caixa', 'id' => 15, 'titulo' => 'Caixa dos próximos 15 dias']])
        ->and(acxAchar('o caixa de 2 semanas', $u))->toBe([14])
        ->and(acxAchar('o caixa do mês', $u))->toBe([30])
        ->and(acxAchar('caixa da quinzena', $u))->toBe([15]);
});

it('UC-JUNICA-31: prazo fora de 7 a 30 dias não vira outro prazo', function () {
    $u = acxUsuario('financeiro.dashboard.view');

    expect(acxAchar('caixa dos próximos 90 dias', $u))->toBe([])
        ->and(acxAchar('caixa de 3 dias', $u))->toBe([])
        ->and(acxAchar('caixa de dezembro 2027', $u))->toBe([]);
});

it('UC-JUNICA-31 [T0]: sem a permissão do fluxo de caixa, nada', function () {
    expect(acxAchar('o caixa da semana', acxUsuario('financeiro.contas_receber.view')))->toBe([]);
});
