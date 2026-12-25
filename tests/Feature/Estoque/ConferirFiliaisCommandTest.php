<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture as S;

/**
 * UC-EST-40: a conferência de filiais conta o que está fora do lugar e não altera nada.
 *
 * @covers-us US-ESTOQUE-006
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
});

/** Linhas da tabela do comando para a empresa 98: ['o que|tipo' => quantos]. */
function conferirFiliais98(): array
{
    Artisan::call('estoque:conferir-filiais', ['--business' => S::BIZ]);
    preg_match_all('/^\|\s*98\s*\|\s*(.+?)\s*\|\s*(\S+)\s*\|\s*(\d+)\s*\|$/mu', Artisan::output(), $m, PREG_SET_ORDER);

    return array_combine(array_map(fn ($l) => $l[1].'|'.$l[2], $m), array_map(fn ($l) => (int) $l[3], $m));
}

it('UC-EST-40 · conta saldo, compra, fornecedor e produto de outra empresa, e não altera nada', function () {
    $antes = conferirFiliais98();
    $meu = S::local();
    $vizinho = S::local(S::VIZINHA);
    S::produtoComSaldo($meu, 7); // certo: não conta
    $errado = S::produtoComSaldo($vizinho, 5); // saldo e compra da 98 em filial da 99
    $doVizinho = EstoqueFixture::singleProduct(S::VIZINHA);
    $linha = S::lote(EstoqueFixture::singleProduct(S::BIZ), $meu, 1);
    DB::table('purchase_lines')->where('id', $linha)->update(['product_id' => $doVizinho->productId, 'variation_id' => $doVizinho->variationId()]);
    DB::table('transactions')->where('id', DB::table('purchase_lines')->where('id', $linha)->value('transaction_id'))
        ->update(['contact_id' => S::fornecedor(S::VIZINHA)]);
    $linhasAntes = DB::table('transactions')->count();

    $depois = conferirFiliais98();
    $a_mais = fn (string $chave): int => ($depois[$chave] ?? 0) - ($antes[$chave] ?? 0);

    expect($a_mais('saldo em filial de outra empresa|saldo'))->toBe(1)
        ->and($a_mais('documento em filial de outra empresa|purchase'))->toBe(1)
        ->and($a_mais('documento com contato de outra empresa|purchase'))->toBe(1)
        ->and($a_mais('documento com produto de outra empresa|purchase'))->toBe(1)
        ->and(S::saldo($errado, $vizinho))->toBe(5.0)
        ->and(DB::table('transactions')->count())->toBe($linhasAntes);
});
