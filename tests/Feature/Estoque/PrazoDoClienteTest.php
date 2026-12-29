<?php

declare(strict_types=1);

use App\Services\Suprimentos\PrazoDoCliente;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;
use Tests\Support\VendaPelaTela as V;

/**
 * Validade mínima por cliente (US-ESTOQUE-091, UC-SUPRI-248 a 251). Empresa 98, vizinha 99 (ADR 0358). Vende pelas rotas da tela.
 *
 * CONTA À MÃO: lote A tem 60 e vence em 20 dias; lote B tem 100 e vence em 120. O cliente aceita no mínimo 60 dias e pede 80.
 * Saem 80 do B: ficam 20 no B e 60 no A. Só com "vence primeiro" sairiam os 60 do A, 600,00 a 10,00 cada, para o cliente recusar.
 *
 * @covers-us US-ESTOQUE-091
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    V::preparar($this);
    $this->peca = EstoqueFixture::singleProduct(S::BIZ);
    $this->a = S::lote($this->peca, $this->loja, 60, 10, ['exp_date' => now()->addDays(20)->toDateString()], 2);
    $this->b = S::lote($this->peca, $this->loja, 100, 10, ['exp_date' => now()->addDays(120)->toDateString()], 1);
    EstoqueFixture::setStock($this->peca, 0, $this->loja, 160);
    Painel::ligar('vence_primeiro_sai_primeiro');
});

function pzcMarcar(object $t, int $dias = 60, ?int $variacao = null): void
{
    Painel::ligar(PrazoDoCliente::REGRA);
    Painel::gravar($t, 'vendas/prazo-do-cliente', ['cliente' => $t->cliente, 'dias' => $dias, 'produto' => $variacao])->assertOk();
}

/** Quanto resta no A e no B pelo lote, e o saldo da loja. @return list<float> */
function pzcRestam(object $t): array
{
    expect([V::ligadoAoLote($t->a), V::ligadoAoLote($t->b)])->toBe([V::saiuDoLote($t->a), V::saiuDoLote($t->b)]);

    return [60 - V::saiuDoLote($t->a), 100 - V::saiuDoLote($t->b), S::saldo($t->peca, $t->loja)];
}

it('UC-SUPRI-248 · cliente que aceita 60 dias pede 80: saem 80 do lote B, ficam 20 no B e 60 no A', function () {
    pzcMarcar($this);
    expect(V::vender($this, $this->peca, 80))->toBeGreaterThan(0, V::falhou())->and(pzcRestam($this))->toBe([60.0, 20.0, 80.0]);

    // O lote curto é oferecido a outro cliente, que não tem prazo.
    expect(V::vender($this, $this->peca, 60, [], ['contact_id' => V::cliente('Bia Fictícia')]))->toBeGreaterThan(0, V::falhou())->and(pzcRestam($this))->toBe([0.0, 20.0, 20.0]);
});

it('UC-SUPRI-249 · com a regra desligada vence primeiro, sai primeiro: 60 do A e 20 do B', function () {
    pzcMarcar($this);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, PrazoDoCliente::REGRA, null);
    expect(V::vender($this, $this->peca, 80))->toBeGreaterThan(0, V::falhou())->and(pzcRestam($this))->toBe([0.0, 80.0, 80.0]);
    $this->get('/suprimentos/vendas/prazo-do-cliente')->assertNotFound();
});

it('UC-SUPRI-250 · sem lote aceito que baste, diz quanto falta e não troca calado, nem na empresa que vende sem saldo', function () {
    pzcMarcar($this);
    foreach ([false, true] as $semSaldo) {
        V::semSaldo($semSaldo);
        // Pediu 120, só 100 servem: faltam 20, e há 60 que ele não aceita.
        expect(V::vender($this, $this->peca, 120))->toBe(0)
            ->and(V::motivo())->toContain('faltam 20 com a validade que este cliente aceita (mínimo de 60 dias')->toContain('Há 60 com validade menor')
            ->and(pzcRestam($this))->toBe([60.0, 100.0, 160.0]);
    }
    expect(session('errors')->first('item.'.$this->peca->variationId()))->toBe('Falta lote com a validade que este cliente aceita.');

    // Escolher o lote curto na mão também não passa.
    expect(V::vender($this, $this->peca, 10, ['lot_no_line_id' => $this->a]))->toBe(0)->and(V::motivo())->toContain('faltam 10');

    // Aumentar uma venda já feita segue a mesma conta; cancelar o aumento não mexe em nada.
    $venda = V::vender($this, $this->peca, 80);
    expect($venda)->toBeGreaterThan(0, V::falhou())->and(V::editar($this, $venda, 110))->toBe(0)->and(V::motivo())->toContain('faltam 10')->and(pzcRestam($this))->toBe([60.0, 20.0, 80.0])
        ->and(V::editar($this, $venda, 100))->toBe(1, V::falhou())->and(pzcRestam($this))->toBe([60.0, 0.0, 60.0]);
});

it('UC-SUPRI-251 · o prazo do produto vale no lugar do geral; produto sem validade vende normal; repetido, sem permissão e de outra empresa não grava', function () {
    pzcMarcar($this, 200);
    expect(V::vender($this, $this->peca, 1))->toBe(0);
    pzcMarcar($this, 10, $this->peca->variationId());
    expect(V::vender($this, $this->peca, 60))->toBeGreaterThan(0, V::falhou())->and(pzcRestam($this))->toBe([0.0, 100.0, 100.0]);

    // O geral, de 200 dias, não impede o que não tem validade.
    $semData = S::produtoComSaldo($this->loja, 5);
    expect(V::vender($this, $semData, 5))->toBeGreaterThan(0, V::falhou())->and(S::saldo($semData, $this->loja))->toBe(0.0);

    $onde = 'vendas/prazo-do-cliente';
    Painel::gravar($this, $onde, ['cliente' => $this->cliente, 'dias' => 5])->assertStatus(422);
    Painel::gravar($this, $onde, ['cliente' => V::cliente('Cliente da vizinha', S::VIZINHA), 'dias' => 5])->assertStatus(422);
    Painel::gravar($this, $onde, ['cliente' => S::fornecedor(), 'dias' => 5])->assertStatus(422);
    $alheio = (int) DB::table(PrazoDoCliente::TABELA)->insertGetId(['business_id' => S::VIZINHA, 'contact_id' => V::cliente('Outro da vizinha', S::VIZINHA), 'dias' => 7, 'created_by' => EstoqueFixture::userId(S::VIZINHA)]);
    Painel::agir($this, $onde, $alheio, 'mudar', ['dias' => 1])->assertStatus(422);
    expect((int) DB::table(PrazoDoCliente::TABELA)->where('id', $alheio)->value('dias'))->toBe(7)->and(count(Painel::linhas($this, $onde)))->toBe(2);

    S::entrar($this, array_values(array_diff(V::PODE, ['customer.update'])));
    Painel::gravar($this, $onde, ['cliente' => V::cliente('Caio Fictício'), 'dias' => 5])->assertForbidden();
});
