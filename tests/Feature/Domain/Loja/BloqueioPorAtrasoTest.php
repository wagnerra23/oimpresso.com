<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * Chave `bloqueio_por_atraso` = dias de tolerância. Com 10 dias: parcela vencida há 10 ainda passa, há 11 barra.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    $this->loja->como($this->loja->vendedora);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Atraso');
    $this->ligar = fn (?int $dias, ?int $biz = null) => app(RegrasDaLoja::class)->definir($biz ?? $this->loja->biz, 'bloqueio_por_atraso', $dias);
});

it('UC-VLOJ-07 · [T0] sem a chave a venda a prazo passa como antes, e a chave da vizinha não vale aqui', function () {
    expect($this->loja->venderVencida($this->cliente, 100, 90))->toBeGreaterThan(0);
    ($this->ligar)(10, (int) $this->loja->vizinha->id);

    expect($this->loja->vender($this->cliente, 80))->toBeGreaterThan(0);

    // Ligada aqui, atraso de um cadastro da vizinha com o mesmo número não barra ninguém.
    ($this->ligar)(10);
    $emDia = $this->loja->cliente('Cliente em Dia');
    DB::table('fin_titulos')->insert(['business_id' => $this->loja->vizinha->id, 'numero' => 'VLOJ-98', 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_id' => $emDia, 'valor_total' => 500, 'valor_aberto' => 500, 'moeda' => 'BRL', 'emissao' => now()->subYear(),
        'vencimento' => now()->subYear(), 'competencia_mes' => '2025-01', 'origem' => 'manual', 'created_by' => $this->loja->gerente->id,
        'created_at' => now(), 'updated_at' => now()]);
    expect($this->loja->vender($emDia, 80))->toBeGreaterThan(0);
});

it('UC-VLOJ-08 · com a chave, quem tem parcela vencida além do prazo só leva à vista', function () {
    ($this->ligar)(10);
    $noLimite = $this->loja->cliente('Cliente No Limite');
    $this->loja->venderVencida($noLimite, 100, 10);
    expect($this->loja->vender($noLimite, 80))->toBeGreaterThan(0, '10 dias de atraso ainda é tolerado');

    $atrasada = $this->loja->venderVencida($this->cliente, 100, 11);
    $estoque = fn () => (float) DB::table('variation_location_details')->where('location_id', $this->loja->loc)->sum('qty_available');
    $antes = $estoque();
    expect($this->loja->vender($this->cliente, 80))->toBe(0)->and($estoque())->toBe($antes);
    expect((string) session('status.msg'))->toContain('R$ 100,00')->toContain('11 dias')->toContain('10 dias')
        ->and(session('errors')->first('venda'))->toBe(session('status.msg'));

    // Entrada de 30 numa venda de 80 ainda deixa 50 a prazo: barra. Paga inteira, passa. Orçamento, passa.
    expect($this->loja->vender($this->cliente, 80, ['cash' => 30]))->toBe(0)
        ->and($this->loja->vender($this->cliente, 80, ['cash' => 80]))->toBeGreaterThan(0)
        ->and($orcamento = $this->loja->vender($this->cliente, 80, [], ['status' => 'quotation']))->toBeGreaterThan(0);

    // O orçamento não é atalho: virar venda passa pela mesma porta.
    $this->get("/sells/convert-to-draft/{$orcamento}")->assertRedirect(); // a rota tem esse nome e converte em venda
    expect(DB::table('transactions')->where('id', $orcamento)->value('status'))->toBe('draft');

    $linha = DB::table('transaction_sell_lines')->where('transaction_id', $orcamento)->first(['id', 'product_id', 'variation_id']);
    $this->put("/pos/{$orcamento}", ['status' => 'final', 'location_id' => $this->loja->loc, 'contact_id' => $this->cliente, 'final_total' => 80,
        'transaction_date' => now()->format('d/m/Y H:i'), 'discount_type' => 'fixed', 'discount_amount' => 0, 'is_direct_sale' => 1, 'products' => [[
            'transaction_sell_lines_id' => $linha->id, 'product_id' => $linha->product_id, 'variation_id' => $linha->variation_id, 'quantity' => 1,
            'unit_price' => 80, 'unit_price_inc_tax' => 80, 'item_tax' => 0, 'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'enable_stock' => 1,
        ]]]);
    expect((string) session('status.msg'))->toContain('Venda a prazo recusada')
        ->and(DB::table('transactions')->where('id', $orcamento)->value('status'))->toBe('draft');

    // Quitou a atrasada no Financeiro: volta a comprar a prazo.
    $this->loja->receberNoFinanceiro($atrasada, 100);
    expect($this->loja->vender($this->cliente, 80))->toBeGreaterThan(0);
    $this->get("/sells/convert-to-draft/{$orcamento}")->assertRedirect();
    expect(DB::table('transactions')->where('id', $orcamento)->value('status'))->toBe('final');
});

it('UC-VLOJ-09 · o administrador da empresa libera; conta avulsa vencida também barra', function () {
    ($this->ligar)(10);
    DB::table('fin_titulos')->insert(['business_id' => $this->loja->biz, 'numero' => 'VLOJ-AV', 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_id' => $this->cliente, 'valor_total' => 45.5, 'valor_aberto' => 45.5, 'moeda' => 'BRL', 'emissao' => now()->subDays(60),
        'vencimento' => now()->subDays(40), 'competencia_mes' => now()->format('Y-m'), 'origem' => 'manual', 'created_by' => $this->loja->gerente->id,
        'created_at' => now(), 'updated_at' => now()]);

    expect($this->loja->vender($this->cliente, 80))->toBe(0)->and((string) session('status.msg'))->toContain('R$ 45,50');
    $this->loja->como($this->loja->admin());
    expect($this->loja->vender($this->cliente, 80))->toBeGreaterThan(0);
});
