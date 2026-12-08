<?php

declare(strict_types=1);

// @covers-us UC-EST-04 CU-DEV-09

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Vestuario\Services\DevolucaoService;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

/**
 * UC-EST-04 — Devolução Vestuario REINTEGRA estoque. DOC-RAIZ-ESTOQUE §3 (`sell_return` → ENTRA).
 *
 * Era RED-SPEC (bug Tier 0: `Modules\Vestuario\Services\DevolucaoService::registrarDevolucao` não
 * reintegrava `qty_available`). CORRIGIDO (Wagner-aprovado 2026-07-02, regra mestre VALOR/ESTOQUE):
 * o service agora reintegra a quantidade devolvida no LOCAL da venda, via ProductUtil (auditável —
 * LogsActivity + respeita enable_stock: INV-1/INV-5), dentro do DB::transaction (INV-3), com guard
 * Tier 0 cross-tenant (ADR 0093). Vale pra todos os tipos (o item físico volta; a reposição de uma
 * troca é venda separada, não modelada aqui).
 *
 * biz=1 dogfood (ADR 0101). Skip gracioso em sqlite.
 *
 * @see Modules/Vestuario/Services/DevolucaoService.php::reintegrarEstoque
 * @see app/Utils/TransactionUtil.php::addSellReturn (o núcleo espelhado — linha 6189)
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('vestuario_devolucoes')) {
        $this->markTestSkipped('Schema UltimatePOS/Vestuario ausente — rode na lane MySQL (estoque-pest) ou CT 100.');
    }

    $this->biz = EstoqueFixture::businessId();
    $this->userId = EstoqueFixture::userId($this->biz);
    session(['user.business_id' => $this->biz]);
});

it('UC-EST-04 · devolução estorno_dinheiro REINTEGRA qty_available pela quantidade devolvida', function () {
    $loc = EstoqueFixture::locationId($this->biz);
    $produto = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($produto, 0, $loc, 8.0); // saldo pós-venda de 5

    $venda = EstoqueFixture::saleWithLine($produto, 0, $loc, 5.0);

    app(DevolucaoService::class)->registrarDevolucao($this->biz, [
        'transaction_id' => $venda['transaction_id'],
        'transaction_sell_line_id' => $venda['sell_line_id'],
        'quantidade_devolvida' => 2,
        'valor_devolvido' => 40.0,
        'tipo' => 'estorno_dinheiro',
        'aprovacao_supervisor' => true,
        'motivo' => 'Defeito — item volta pro estoque',
        'processed_by_user_id' => $this->userId,
    ]);

    expect(EstoqueFixture::currentStock($produto, 0, $loc))->toBe(10.0); // 8 + 2
});

it('UC-EST-04 · devolução credito_ficha também REINTEGRA (estoque é reason-agnostic)', function () {
    $loc = EstoqueFixture::locationId($this->biz);
    $produto = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($produto, 0, $loc, 5.0);

    $venda = EstoqueFixture::saleWithLine($produto, 0, $loc, 5.0);
    $contactId = (int) (DB::table('contacts')->where('business_id', $this->biz)->value('id') ?? 1);

    app(DevolucaoService::class)->registrarDevolucao($this->biz, [
        'transaction_id' => $venda['transaction_id'],
        'transaction_sell_line_id' => $venda['sell_line_id'],
        'contact_id' => $contactId,
        'quantidade_devolvida' => 1,
        'valor_devolvido' => 20.0,
        'tipo' => 'credito_ficha',
        'motivo' => 'Arrependimento CDC Art. 49',
        'processed_by_user_id' => $this->userId,
    ]);

    expect(EstoqueFixture::currentStock($produto, 0, $loc))->toBe(6.0); // 5 + 1
});

it('UC-EST-04 · Tier 0: devolver sell_line de OUTRO business é rejeitado (não reintegra)', function () {
    $biz2 = EstoqueFixture::secondBusinessId();
    if ($biz2 === null) {
        $this->markTestSkipped('Sem 2º business semeado pra testar cross-tenant.');
    }

    // Venda pertence ao biz=2; tentamos devolver "como" biz=1.
    $loc2 = EstoqueFixture::locationId($biz2);
    $prod2 = EstoqueFixture::singleProduct($biz2);
    EstoqueFixture::setStock($prod2, 0, $loc2, 8.0);
    $venda2 = EstoqueFixture::saleWithLine($prod2, 0, $loc2, 5.0);

    expect(fn () => app(DevolucaoService::class)->registrarDevolucao($this->biz, [
        'transaction_id' => $venda2['transaction_id'],
        'transaction_sell_line_id' => $venda2['sell_line_id'],
        'quantidade_devolvida' => 2,
        'valor_devolvido' => 40.0,
        'tipo' => 'estorno_dinheiro',
        'aprovacao_supervisor' => true,
        'motivo' => 'Tentativa cross-tenant',
        'processed_by_user_id' => $this->userId,
    ]))->toThrow(InvalidArgumentException::class);

    // Saldo do biz=2 intocado (transação abortada — nada reintegrado).
    expect(EstoqueFixture::currentStock($prod2, 0, $loc2))->toBe(8.0);
});

// ── CU-DEV-09 · Devolução do Vestuário precisa de lastro na venda ([W] 2026-12-08 "corrija") ──
// Regra: CASOS-USO-DEVOLUCAO.md §CU-DEV-09 (mesma do núcleo, CU-DEV-08, e da ADR 0465 R1).
// Conta à mão em cada caso; leitura do banco em qty_available e vestuario_devolucoes.

function vestDevolver(int $biz, int $userId, array $venda, int $qtd, array $extra = []): array
{
    return app(DevolucaoService::class)->registrarDevolucao($biz, array_merge([
        'transaction_id' => $venda['transaction_id'],
        'transaction_sell_line_id' => $venda['sell_line_id'],
        'quantidade_devolvida' => $qtd,
        'valor_devolvido' => 20.0 * $qtd,
        'tipo' => 'estorno_dinheiro',
        'aprovacao_supervisor' => true,
        'motivo' => 'CU-DEV-09',
        'processed_by_user_id' => $userId,
    ], $extra));
}

function vestDevolucoesDaLinha(int $biz, int $sellLineId): int
{
    return (int) DB::table('vestuario_devolucoes')
        ->where('business_id', $biz)
        ->where('transaction_sell_line_id', $sellLineId)
        ->count();
}

it('CU-DEV-09 · venda de 5: devolver 3 e depois 2 passa (saldo exato); o estoque sobe 5', function () {
    $loc = EstoqueFixture::locationId($this->biz);
    $produto = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($produto, 0, $loc, 10.0);
    $venda = EstoqueFixture::saleWithLine($produto, 0, $loc, 5.0);

    vestDevolver($this->biz, $this->userId, $venda, 3);
    vestDevolver($this->biz, $this->userId, $venda, 2);

    expect(EstoqueFixture::currentStock($produto, 0, $loc))->toBe(15.0); // 10 + 3 + 2
    expect(vestDevolucoesDaLinha($this->biz, $venda['sell_line_id']))->toBe(2);
});

it('CU-DEV-09 · venda de 5: devolver 6 é recusado e nada é gravado nem creditado', function () {
    $loc = EstoqueFixture::locationId($this->biz);
    $produto = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($produto, 0, $loc, 10.0);
    $venda = EstoqueFixture::saleWithLine($produto, 0, $loc, 5.0);

    expect(fn () => vestDevolver($this->biz, $this->userId, $venda, 6))
        ->toThrow(InvalidArgumentException::class, 'Devolução acima do vendido: vendido 5, já devolvido 0, pedido 6.');

    expect(EstoqueFixture::currentStock($produto, 0, $loc))->toBe(10.0);
    expect(vestDevolucoesDaLinha($this->biz, $venda['sell_line_id']))->toBe(0);
});

it('CU-DEV-09 · depois de devolver 4 de 5, devolver 2 é recusado (o saldo é 1)', function () {
    $loc = EstoqueFixture::locationId($this->biz);
    $produto = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($produto, 0, $loc, 10.0);
    $venda = EstoqueFixture::saleWithLine($produto, 0, $loc, 5.0);

    vestDevolver($this->biz, $this->userId, $venda, 4); // 10 → 14

    expect(fn () => vestDevolver($this->biz, $this->userId, $venda, 2))
        ->toThrow(InvalidArgumentException::class, 'já devolvido 4, pedido 2');

    expect(EstoqueFixture::currentStock($produto, 0, $loc))->toBe(14.0);
    expect(vestDevolucoesDaLinha($this->biz, $venda['sell_line_id']))->toBe(1);
});

it('CU-DEV-09 · o que o núcleo já devolveu (quantity_returned) conta no saldo', function () {
    $loc = EstoqueFixture::locationId($this->biz);
    $produto = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($produto, 0, $loc, 10.0);
    $venda = EstoqueFixture::saleWithLine($produto, 0, $loc, 5.0);
    DB::table('transaction_sell_lines')->where('id', $venda['sell_line_id'])->update(['quantity_returned' => 5]);

    expect(fn () => vestDevolver($this->biz, $this->userId, $venda, 1))
        ->toThrow(InvalidArgumentException::class, 'já devolvido 5, pedido 1');

    expect(EstoqueFixture::currentStock($produto, 0, $loc))->toBe(10.0);
});

it('CU-DEV-09 · linha inexistente ou de outra venda é recusada, sem crédito ao cliente', function () {
    $loc = EstoqueFixture::locationId($this->biz);
    $produto = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($produto, 0, $loc, 10.0);
    $vendaA = EstoqueFixture::saleWithLine($produto, 0, $loc, 5.0);
    $vendaB = EstoqueFixture::saleWithLine($produto, 0, $loc, 5.0);
    $contactId = (int) (DB::table('contacts')->where('business_id', $this->biz)->value('id') ?? 1);
    $credito = fn () => (float) DB::table('vestuario_creditos_cliente')
        ->where('business_id', $this->biz)->where('contact_id', $contactId)->value('saldo_credito');
    $antes = $credito();

    $inexistente = ['transaction_id' => $vendaA['transaction_id'], 'sell_line_id' => 999999999];
    expect(fn () => vestDevolver($this->biz, $this->userId, $inexistente, 1, ['tipo' => 'credito_ficha', 'contact_id' => $contactId]))
        ->toThrow(InvalidArgumentException::class, 'Linha da venda não encontrada');

    $trocada = ['transaction_id' => $vendaA['transaction_id'], 'sell_line_id' => $vendaB['sell_line_id']];
    expect(fn () => vestDevolver($this->biz, $this->userId, $trocada, 1, ['tipo' => 'credito_ficha', 'contact_id' => $contactId]))
        ->toThrow(InvalidArgumentException::class, 'não é desta venda');

    expect($credito())->toBe($antes);
    expect(EstoqueFixture::currentStock($produto, 0, $loc))->toBe(10.0);
});

it('CU-DEV-09 · quantidade fracionada é recusada (a coluna é inteira)', function () {
    $loc = EstoqueFixture::locationId($this->biz);
    $produto = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($produto, 0, $loc, 10.0);
    $venda = EstoqueFixture::saleWithLine($produto, 0, $loc, 5.0);

    expect(fn () => app(DevolucaoService::class)->registrarDevolucao($this->biz, [
        'transaction_id' => $venda['transaction_id'],
        'transaction_sell_line_id' => $venda['sell_line_id'],
        'quantidade_devolvida' => 1.5,
        'valor_devolvido' => 30.0,
        'tipo' => 'estorno_dinheiro',
        'aprovacao_supervisor' => true,
        'motivo' => 'CU-DEV-09',
        'processed_by_user_id' => $this->userId,
    ]))->toThrow(InvalidArgumentException::class, 'número inteiro');

    expect(EstoqueFixture::currentStock($produto, 0, $loc))->toBe(10.0);
});
