<?php

declare(strict_types=1);

/*
 * A soma da fatura (US-RB-072), direto no cálculo e sem banco. É o alvo do teste de mutação de dinheiro
 * (`mutation-gate.yml`): cada caso existe para derrubar uma troca de sinal, de limite ou de ordem no código.
 * O caminho pelo banco está em ContratoDaMensalidadeContratoTest e ConsertosDaMensalidadeContratoTest (MySQL).
 *
 * Os números esperados foram feitos à mão, em centavos. Em todo caso, `total` tem de ser a soma das linhas.
 */

use Modules\RecurringBilling\Models\Lancamento;
use Modules\RecurringBilling\Services\ValorDaFatura;

uses(Tests\TestCase::class);

/** Fatura de uma mensalidade com os lançamentos dados. @return array{0: int, 1: list<array{0: int|null, 1: string, 2: int}>} */
function vfcFatura(int $mensalidade, array $lancamentos): array
{
    $modelos = collect($lancamentos)->values()->map(function (array $campos, int $i): Lancamento {
        $l = new Lancamento;
        $l->forceFill($campos + ['id' => $i + 1, 'descricao' => "L{$i}", 'valor_centavos' => 0, 'consumido_centavos' => 0, 'percentual' => null]);

        return $l;
    });
    $conta = ValorDaFatura::compor([['id' => null, 'tipo' => 'mensalidade', 'descricao' => 'Plano', 'centavos' => $mensalidade]], $mensalidade, $mensalidade, $modelos);

    // 2º caminho: o total confere com a soma das linhas que o cliente vê.
    expect($conta['total'])->toBe(array_sum(array_column($conta['linhas'], 'centavos')));
    // Cada linha leva a descrição do lançamento dela: é o que o cliente lê na fatura.
    foreach ($conta['linhas'] as $linha) {
        expect($linha['descricao'] ?? null)->toBe($linha['id'] === null ? 'Plano' : 'L'.($linha['id'] - 1));
    }

    return [$conta['total'], array_map(fn (array $l) => [$l['id'], $l['tipo'], $l['centavos']], $conta['linhas'])];
}

it('fatura · sem lançamento é só a mensalidade', function () {
    expect(vfcFatura(10000, []))->toBe([10000, [[null, 'mensalidade', 10000]]]);
});

it('fatura · item e avulso somam, cada um na sua linha', function () {
    expect(vfcFatura(10000, [['tipo' => 'item', 'valor_centavos' => 1500], ['tipo' => 'unico', 'valor_centavos' => 701]]))
        ->toBe([12201, [[null, 'mensalidade', 10000], [1, 'item', 1500], [2, 'unico', 701]]]);
});

it('fatura · o desconto em % é da mensalidade, não do total com os itens', function () {
    // 10% de 100,00 = 10,00. Sobre 150,00 seriam 15,00.
    expect(vfcFatura(10000, [['tipo' => 'item', 'valor_centavos' => 5000], ['tipo' => 'desconto', 'percentual' => '10.00']]))
        ->toBe([14000, [[null, 'mensalidade', 10000], [1, 'item', 5000], [2, 'desconto', -1000]]]);
});

it('fatura · o centavo do desconto em % arredonda para o mais perto', function (int $mensalidade, string $percentual, int $abate) {
    expect(vfcFatura($mensalidade, [['tipo' => 'desconto', 'percentual' => $percentual]])[1][1][2])->toBe(-$abate);
})->with([
    '3,333 desce' => [3333, '10.00', 333],     // 333,3
    '3,336 sobe' => [3336, '10.00', 334],      // 333,6
    'meio centavo sobe' => [1005, '10.00', 101], // 100,5
    'percentual quebrado' => [9990, '12.50', 1249], // 1248,75
]);

it('fatura · o desconto em % entra antes do desconto em reais, na ordem em que o cliente lê', function () {
    expect(vfcFatura(10000, [['tipo' => 'desconto', 'valor_centavos' => 2500], ['tipo' => 'desconto', 'percentual' => '20.00']]))
        ->toBe([5500, [[null, 'mensalidade', 10000], [2, 'desconto', -2000], [1, 'desconto', -2500]]]);
});

it('fatura · desconto maior que o total para no zero e a linha mostra só o que abateu', function () {
    // 80% primeiro: sobram 20,00; dos 50,00 em reais só 20,00 cabem.
    expect(vfcFatura(10000, [['tipo' => 'desconto', 'valor_centavos' => 5000], ['tipo' => 'desconto', 'percentual' => '80.00']]))
        ->toBe([0, [[null, 'mensalidade', 10000], [2, 'desconto', -8000], [1, 'desconto', -2000]]]);
});

it('fatura · do crédito vale só o que ainda não foi usado', function () {
    expect(vfcFatura(10000, [['tipo' => 'credito', 'valor_centavos' => 5000, 'consumido_centavos' => 1200]]))
        ->toBe([6200, [[null, 'mensalidade', 10000], [1, 'credito', -3800]]]);
});

it('fatura · o crédito de um centavo entra; o que não abate nada não vira linha', function () {
    expect(vfcFatura(10000, [['tipo' => 'credito', 'valor_centavos' => 500, 'consumido_centavos' => 500], ['tipo' => 'credito', 'valor_centavos' => 1]]))
        ->toBe([9999, [[null, 'mensalidade', 10000], [2, 'credito', -1]]]);
});

it('fatura · o crédito é o último, abate até zerar e o seguinte fica para a próxima', function () {
    // 100,00 − 30% = 70,00. O 1º crédito leva 60,00, o 2º só 10,00, o 3º nem aparece.
    expect(vfcFatura(10000, [
        ['tipo' => 'credito', 'valor_centavos' => 6000], ['tipo' => 'credito', 'valor_centavos' => 4000], ['tipo' => 'credito', 'valor_centavos' => 900],
        ['tipo' => 'desconto', 'percentual' => '30.00'],
    ]))->toBe([0, [[null, 'mensalidade', 10000], [4, 'desconto', -3000], [1, 'credito', -6000], [2, 'credito', -1000]]]);
});

it('faixa · a quantidade no limite ainda fica na faixa, e uma acima passa para a próxima', function (int $quantidade, int $preco) {
    // Fora de ordem de propósito: quem ordena é o cálculo.
    $faixas = [['ate' => null, 'preco_centavos' => 6000], ['ate' => 10, 'preco_centavos' => 8000], ['ate' => 3, 'preco_centavos' => 10000]];
    expect(ValorDaFatura::precoDaFaixa($faixas, $quantidade))->toBe($preco);
})->with([[1, 10000], [3, 10000], [4, 8000], [10, 8000], [11, 6000], [5000, 6000]]);

it('faixa · sem faixa que sirva, ou com preço que não é centavo inteiro, não inventa preço', function () {
    expect(ValorDaFatura::precoDaFaixa([], 1))->toBeNull()
        ->and(ValorDaFatura::precoDaFaixa([['ate' => 3, 'preco_centavos' => 10000]], 4))->toBeNull()
        ->and(ValorDaFatura::precoDaFaixa([['ate' => 3, 'preco_centavos' => '100,00']], 1))->toBeNull()
        ->and(ValorDaFatura::precoDaFaixa([['ate' => 3], ['ate' => 10, 'preco_centavos' => 8000]], 1))->toBe(8000);
});

it('sobra · crédito vale até o último centavo; o resto vale enquanto não usou todas as vezes', function (array $campos, bool $sobra) {
    expect(ValorDaFatura::sobra((new Lancamento)->forceFill($campos + ['valor_centavos' => 0, 'consumido_centavos' => 0, 'vezes' => null, 'usadas' => 0])))->toBe($sobra);
})->with([
    'crédito com 1 centavo' => [['tipo' => 'credito', 'valor_centavos' => 100, 'consumido_centavos' => 99], true],
    'crédito esgotado' => [['tipo' => 'credito', 'valor_centavos' => 100, 'consumido_centavos' => 100], false],
    'desconto sem prazo' => [['tipo' => 'desconto', 'usadas' => 50], true],
    'última vez' => [['tipo' => 'desconto', 'vezes' => 3, 'usadas' => 2], true],
    'vezes acabaram' => [['tipo' => 'desconto', 'vezes' => 3, 'usadas' => 3], false],
]);
