<?php

declare(strict_types=1);

use App\Services\Suprimentos\CaixaFechada;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;
use Tests\Support\VendaPelaTela as V;

/**
 * Só caixa fechada (US-ESTOQUE-093, UC-SUPRI-244 a 247). Empresa 98, vizinha 99 (ADR 0358). Vende pelas rotas da tela.
 *
 * CONTA À MÃO: caixa de 12, saldo 120 (10 caixas). 30 não fecha: 24 (2 caixas) ou 36 (3 caixas). Com 36, sobram 84 (7 caixas).
 *
 * @covers-us US-ESTOQUE-093
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    V::preparar($this);
    $this->peca = S::produtoComSaldo($this->loja, 120);
    $this->lote = (int) DB::table('purchase_lines')->where('variation_id', $this->peca->variationId())->value('id');
});

/** Liga a regra e marca a peça com caixa de 12, pela tela. Devolve o registro. */
function cxfMarcar(object $t): int
{
    Painel::ligar(CaixaFechada::REGRA);
    Painel::gravar($t, 'vendas/caixa-fechada', ['produto' => $t->peca->variationId(), 'caixa' => 12])->assertOk();

    return (int) DB::table(CaixaFechada::TABELA)->where('business_id', S::BIZ)->where('product_id', $t->peca->productId)->value('id');
}

it('UC-SUPRI-244 · caixa de 12: 30 é recusado propondo 24 ou 36, e com 36 o saldo vai de 120 a 84, que são 7 caixas', function () {
    cxfMarcar($this);
    foreach ([[], ['status' => 'quotation'], ['type' => 'sales_order', 'status' => 'ordered']] as $como) {
        expect(V::vender($this, $this->peca, 30, [], $como))->toBe(0)
            ->and(V::motivo())->toContain('só vende caixa fechada de 12, e 30 não fecha. Use 24 (2 caixas) ou 36 (3 caixas).');
    }
    expect(session('errors')->first('item.'.$this->peca->variationId()))->toContain('24 (2 caixas) ou 36 (3 caixas)')
        ->and(S::saldo($this->peca, $this->loja))->toBe(120.0)->and(V::saiuDoLote($this->lote))->toBe(0.0);

    $venda = V::vender($this, $this->peca, 36);
    expect($venda)->toBeGreaterThan(0, V::falhou());
    // Dois caminhos: o saldo da loja e o que resta no lote.
    expect(S::saldo($this->peca, $this->loja))->toBe(84.0)->and(120.0 - V::saiuDoLote($this->lote))->toBe(84.0)->and(84.0 / 12)->toBe(7.0);

    // Editar para uma quantidade quebrada também não passa; para outra que fecha, sim.
    expect(V::editar($this, $venda, 30))->toBe(0)->and(V::motivo())->toContain('Use 24')->and(V::quantidade($venda))->toBe(36.0)->and(S::saldo($this->peca, $this->loja))->toBe(84.0)
        ->and(V::editar($this, $venda, 24))->toBe(1, V::falhou())->and(S::saldo($this->peca, $this->loja))->toBe(96.0)->and(V::saiuDoLote($this->lote))->toBe(24.0);

    // 3 caixas vendidas como caixa são as mesmas 36 unidades. Menos que uma caixa só tem uma saída.
    expect(CaixaFechada::fecha(3 * 12.0, 12))->toBeTrue()->and(CaixaFechada::motivo(5, 12))->toEndWith('Use 12 (1 caixa).')
        ->and(CaixaFechada::fecha(0.3, 0.1))->toBeTrue()->and(CaixaFechada::fecha(1.25, 0.5))->toBeFalse();
});

it('UC-SUPRI-245 · com a regra desligada, ou em produto sem caixa, vende 30 como sempre', function () {
    cxfMarcar($this);
    $outra = S::produtoComSaldo($this->loja, 40);
    expect(V::vender($this, $outra, 30))->toBeGreaterThan(0, V::falhou())->and(S::saldo($outra, $this->loja))->toBe(10.0);

    app(RegrasDeSuprimentos::class)->definir(S::BIZ, CaixaFechada::REGRA, null);
    expect(V::vender($this, $this->peca, 30))->toBeGreaterThan(0, V::falhou())->and(S::saldo($this->peca, $this->loja))->toBe(90.0);
    $this->get('/suprimentos/vendas/caixa-fechada')->assertNotFound();
});

it('UC-SUPRI-246 · venda antiga quebrada salva como estava; o orçamento antigo quebrado não vira venda', function () {
    $venda = V::vender($this, $this->peca, 30);
    $orcamento = V::vender($this, $this->peca, 30, [], ['status' => 'quotation']);
    expect($venda)->toBeGreaterThan(0, V::falhou())->and($orcamento)->toBeGreaterThan(0, V::falhou());
    cxfMarcar($this);

    expect(V::editar($this, $venda, 30))->toBe(1, V::falhou())->and(S::saldo($this->peca, $this->loja))->toBe(90.0)
        ->and(V::editar($this, $venda, 31))->toBe(0)->and(V::quantidade($venda))->toBe(30.0);

    $this->get("/sells/convert-to-draft/{$orcamento}")->assertStatus(302);
    expect(V::motivo())->toContain('caixa fechada')->and(V::editar($this, $orcamento, 30, 'final'))->toBe(0)
        ->and(DB::table('transactions')->where('id', $orcamento)->value('status'))->toBe('draft')->and(S::saldo($this->peca, $this->loja))->toBe(90.0);
});

it('UC-SUPRI-247 · a gerente libera 30 para um cliente: vale para ele, uma vez só; sem permissão e de outra empresa não passa', function () {
    $id = cxfMarcar($this);
    $onde = 'vendas/caixa-fechada';
    $liberar = ['cliente' => $this->cliente, 'quantidade' => 30];
    Painel::gravar($this, $onde, ['produto' => $this->peca->variationId(), 'caixa' => 6])->assertStatus(422); // já tem caixa
    Painel::agir($this, $onde, $id, 'liberar', ['quantidade' => 36] + $liberar)->assertStatus(422); // não precisa
    Painel::agir($this, $onde, $id, 'liberar', ['cliente' => V::cliente('Cliente da vizinha', S::VIZINHA), 'quantidade' => 30])->assertStatus(422);
    Painel::gravar($this, $onde, ['produto' => S::produtoComSaldo(S::local(S::VIZINHA), 1, 10, S::VIZINHA)->variationId(), 'caixa' => 12])->assertStatus(422);
    $alheio = (int) DB::table(CaixaFechada::TABELA)->insertGetId(['business_id' => S::VIZINHA, 'product_id' => S::produtoComSaldo(S::local(S::VIZINHA), 1, 10, S::VIZINHA)->productId, 'multiplo' => 12,
        'created_by' => EstoqueFixture::userId(S::VIZINHA)]);
    Painel::agir($this, $onde, $alheio, 'tirar')->assertStatus(422);
    expect(DB::table(CaixaFechada::TABELA)->where('id', $alheio)->exists())->toBeTrue();

    // A vendedora vê a lista e não libera.
    S::entrar($this, array_values(array_diff(V::PODE, ['sell.delete'])));
    expect(Painel::linhas($this, $onde)[$id]['acoes'])->toBe([]);
    Painel::agir($this, $onde, $id, 'liberar', $liberar)->assertForbidden();

    S::entrar($this, V::PODE);
    Painel::agir($this, $onde, $id, 'liberar', $liberar)->assertOk();
    Painel::agir($this, $onde, $id, 'liberar', $liberar)->assertStatus(422); // clique duplo não libera duas
    expect(Painel::linhas($this, $onde)[$id]['liberado'])->toBe('30 para Ana Fictícia');

    expect(V::vender($this, $this->peca, 30, [], ['contact_id' => V::cliente('Bia Fictícia')]))->toBe(0)->and(V::vender($this, $this->peca, 29))->toBe(0);
    $venda = V::vender($this, $this->peca, 30);
    expect($venda)->toBeGreaterThan(0, V::falhou())->and(S::saldo($this->peca, $this->loja))->toBe(90.0)
        ->and((int) DB::table(CaixaFechada::LIBERACOES)->where('business_id', S::BIZ)->value('transaction_id'))->toBe($venda)
        ->and(V::vender($this, $this->peca, 30))->toBe(0)->and(S::saldo($this->peca, $this->loja))->toBe(90.0);
});
