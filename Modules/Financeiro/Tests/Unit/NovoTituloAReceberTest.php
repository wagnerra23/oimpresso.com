<?php

declare(strict_types=1);

// @covers-us US-FIN-085

use Modules\Financeiro\Dto\NovoTituloAReceber;

/**
 * US-FIN-085 — o pedido de título a receber de outro módulo valida a entrada antes de tocar
 * no banco. Sem banco: roda em qualquer máquina.
 */
function pedidoAReceber(array $sobre = []): NovoTituloAReceber
{
    $a = $sobre + [
        'businessId' => 98, 'contatoId' => 10, 'valor' => '150.5', 'vencimento' => '2026-12-10',
        'descricao' => 'Pacote 10 sessões', 'origemTipo' => 'fisio_pacote', 'origemId' => 7,
    ];

    return new NovoTituloAReceber(...$a);
}

it('normaliza o valor para 2 casas com ponto e a data para AAAA-MM-DD', function () {
    $p = pedidoAReceber(['valor' => 150.5, 'vencimento' => new DateTimeImmutable('2026-12-10 15:00')]);

    expect($p->valor)->toBe('150.50')
        ->and($p->vencimento)->toBe('2026-12-10');
});

it('monta a chave de origem por tipo, id e parcela', function () {
    expect(pedidoAReceber()->chaveDeOrigem())->toBe('fisio_pacote:7')
        ->and(pedidoAReceber(['parcelaNumero' => 2])->chaveDeOrigem())->toBe('fisio_pacote:7:p2');
});

it('recusa as origens que o próprio Financeiro sincroniza', function (string $tipo) {
    pedidoAReceber(['origemTipo' => $tipo]);
})->with(['venda', 'compra', 'despesa', 'caixa', 'manual'])->throws(InvalidArgumentException::class);

it('recusa valor zero, negativo ou com vírgula', function (string|float $valor) {
    pedidoAReceber(['valor' => $valor]);
})->with([0, -10.0, '10,50', 'abc'])->throws(InvalidArgumentException::class);

it('recusa empresa, origem ou data inválidas', function (array $sobre) {
    pedidoAReceber($sobre);
})->with([
    'sem empresa' => [['businessId' => 0]],
    'origem sem id' => [['origemId' => 0]],
    'tipo fora do padrão' => [['origemTipo' => 'Fisio Pacote']],
    'data em pt-BR' => [['vencimento' => '10/12/2026']],
    'data impossível' => [['vencimento' => '2026-02-30']],
    'descrição vazia' => [['descricao' => '  ']],
    'competência errada' => [['competenciaMes' => '12/2026']],
    'parcela zero' => [['parcelaNumero' => 0]],
])->throws(InvalidArgumentException::class);
