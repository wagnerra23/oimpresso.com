<?php

declare(strict_types=1);

use App\Services\Sells\VendaPreenchida;
use App\Services\Suprimentos\PedidoAEntregar;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;
use Tests\Support\VendaPelaTela as V;

/**
 * Pedidos a entregar (US-ESTOQUE-094, UC-SUPRI-257, 258 e 260). Empresa 98, vizinha 99 (ADR 0358). A venda é a de sempre: abre a
 * Nova venda com o pedido e grava por POST /pos.
 *
 * CONTA À MÃO: 100 peças a 20,00 com 1,00 de desconto cada = 1.900,00, menos 100,00 no pedido = 1.800,00. Há 60.
 * Primeira parte: 60 × 19,00 = 1.140,00, menos 60,00 = 1.080,00. Segunda: 40 × 19,00 = 760,00, menos 40,00 = 720,00. Soma: 1.800,00.
 *
 * @covers-us US-ESTOQUE-094
 */
uses(DatabaseTransactions::class);

const PAE_ONDE = 'vendas/a-entregar';

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    V::preparar($this);
    $this->peca = S::produtoComSaldo($this->loja, 60);
    $this->pedido = V::vender($this, $this->peca, 100, ['unit_price' => 20, 'unit_price_inc_tax' => 19, 'line_discount_type' => 'fixed', 'line_discount_amount' => 1],
        ['type' => 'sales_order', 'status' => 'ordered', 'discount_type' => 'fixed', 'discount_amount' => 100, 'final_total' => 1800]);
    expect($this->pedido)->toBeGreaterThan(0, V::falhou());
    $this->item = (int) DB::table('transaction_sell_lines')->where('transaction_id', $this->pedido)->value('id');
});

/** O que a Nova venda recebe ao abrir com o pedido. */
function paeAbrir(object $t, int $pedido): ?array
{
    $pagina = $t->get("/sells/create?pedido={$pedido}")->assertOk()->viewData('page');

    return json_decode((string) json_encode($pagina['props']['prefill']), true);
}

/** Salva a venda aberta com o pedido, como a tela manda (pedidoAEntregar.ts). */
function paeSalvar(object $t, array $aberta): int
{
    $i = $aberta['itens'][0];
    $o = $i['do_pedido'];
    $desconto = round($aberta['pedido']['desconto'] * $i['quantity'] * $o['preco'] / $aberta['pedido']['valor_que_falta'], 2);
    $venda = V::vender($t, $t->peca, (float) $i['quantity'], ['unit_price' => $o['cheio'], 'unit_price_inc_tax' => $o['preco'], 'line_discount_type' => $o['desconto_tipo'], 'line_discount_amount' => $o['desconto'],
        'item_tax' => $o['imposto'], 'tax_id' => $o['tax_id'], 'so_line_id' => $o['so_line_id']],
        ['sales_order_ids' => [$aberta['pedido']['id']], 'location_id' => $aberta['location_id'], 'contact_id' => $aberta['cliente']['id'], 'discount_type' => 'fixed', 'discount_amount' => $desconto,
            'final_total' => round($i['quantity'] * $o['preco'] - $desconto, 2)]);
    expect($venda)->toBeGreaterThan(0, V::falhou());

    return $venda;
}

it('UC-SUPRI-257 · a lista mostra pedido, já saiu, falta e livre, e o que está reservado para outro não é livre', function () {
    Painel::ligar(PedidoAEntregar::REGRA);
    expect(Painel::linhas($this, PAE_ONDE)[$this->item])->toMatchArray(['quantidade' => 100, 'saiu' => 0, 'falta' => 100, 'livre' => 60, 'situacao' => ['Dá em parte', 'warning'],
        'faturar' => ['Faturar agora', "/sells/create?pedido={$this->pedido}"]]);

    $outro = V::vender($this, $this->peca, 25, [], ['type' => 'sales_order', 'status' => 'ordered']);
    DB::table('stock_reservations')->insert(['business_id' => S::BIZ, 'transaction_id' => $outro, 'product_id' => $this->peca->productId, 'variation_id' => $this->peca->variationId(), 'location_id' => $this->loja,
        'qty_reserved' => 25, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    $doOutro = (int) DB::table('transaction_sell_lines')->where('transaction_id', $outro)->value('id');
    $linhas = Painel::linhas($this, PAE_ONDE);
    expect($linhas[$this->item]['livre'])->toBe(35)->and($linhas[$doOutro]['livre'])->toBe(60)->and($linhas[$doOutro]['situacao'][0])->toBe('Dá para entregar');
});

it('UC-SUPRI-258 · a Nova venda abre com 60, no preço e com o desconto do pedido; as duas partes somam o pedido', function () {
    Painel::ligar(PedidoAEntregar::REGRA);
    DB::table('variations')->where('id', $this->peca->variationId())->update(['default_sell_price' => 35, 'sell_price_inc_tax' => 35]); // o preço de hoje não vale
    $aberta = paeAbrir($this, $this->pedido);
    expect($aberta['itens'])->toHaveCount(1)->and((float) $aberta['itens'][0]['quantity'])->toBe(60.0)->and((float) $aberta['itens'][0]['unit_price'])->toBe(19.0)
        ->and($aberta['cliente']['id'])->toBe($this->cliente)->and($aberta['location_id'])->toBe($this->loja)->and((float) $aberta['pedido']['desconto'])->toBe(100.0)
        ->and($aberta['avisos'][0])->toContain('faltam 100 e há 60 livres');
    $primeira = paeSalvar($this, $aberta);
    expect(S::saldo($this->peca, $this->loja))->toBe(0.0)->and(Painel::linhas($this, PAE_ONDE)[$this->item])->toMatchArray(['saiu' => 60, 'falta' => 40, 'livre' => 0, 'faturar' => null]);

    S::comprar($this, $this->loja, S::fornecedor(), [S::item($this->peca, '50')], '500');
    $aberta = paeAbrir($this, $this->pedido);
    expect((float) $aberta['itens'][0]['quantity'])->toBe(40.0)->and((float) $aberta['pedido']['desconto'])->toBe(40.0);
    $segunda = paeSalvar($this, $aberta);

    // Dois caminhos: o total gravado nas notas e a conta refeita pelos itens.
    $notas = DB::table('transactions')->whereIn('id', [$primeira, $segunda])->orderBy('id')->get(['final_total', 'discount_amount']);
    $itens = (float) DB::table('transaction_sell_lines')->whereIn('transaction_id', [$primeira, $segunda])->selectRaw('SUM(quantity * unit_price_inc_tax) as v')->value('v');
    expect($notas->map(fn ($n) => (float) $n->final_total)->all())->toBe([1080.0, 720.0])->and(round($itens - (float) $notas->sum('discount_amount'), 2))->toBe(1800.0)
        ->and((float) DB::table('transactions')->where('id', $this->pedido)->value('final_total'))->toBe(1800.0)
        ->and((float) DB::table('transaction_sell_lines')->where('transaction_id', $primeira)->value('unit_price'))->toBe(19.0)
        ->and(DB::table('transactions')->where('id', $this->pedido)->value('status'))->toBe('completed')->and(S::saldo($this->peca, $this->loja))->toBe(10.0)
        ->and(Painel::linhas($this, PAE_ONDE))->not->toHaveKey($this->item);
});

it('UC-SUPRI-260 · desligada, sem permissão, de outra pessoa, de outra loja e de outra empresa: nem lista nem Nova venda', function () {
    $nada = fn (int $pedido) => expect(paeAbrir($this, $pedido))->toMatchArray(['itens' => [], 'cliente' => null, 'avisos' => [VendaPreenchida::AVISO_PEDIDO]]);
    $this->get('/suprimentos/'.PAE_ONDE)->assertNotFound();
    $nada($this->pedido);

    Painel::ligar(PedidoAEntregar::REGRA);
    app(RegrasDeSuprimentos::class)->definir(S::VIZINHA, PedidoAEntregar::REGRA, true);
    $alheio = (int) DB::table('transactions')->insertGetId(['business_id' => S::VIZINHA, 'location_id' => S::local(S::VIZINHA), 'contact_id' => V::cliente('Cliente da vizinha', S::VIZINHA), 'type' => 'sales_order',
        'status' => 'ordered', 'transaction_date' => now(), 'total_before_tax' => 0, 'final_total' => 0, 'created_by' => EstoqueFixture::userId(S::VIZINHA), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $daVizinha = S::produtoComSaldo(S::local(S::VIZINHA), 5, 10, S::VIZINHA);
    $itemAlheio = (int) DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $alheio, 'product_id' => $daVizinha->productId, 'variation_id' => $daVizinha->variationId(), 'quantity' => 5, 'quantity_returned' => 0,
        'unit_price_before_discount' => 0, 'unit_price' => 0, 'unit_price_inc_tax' => 0, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    expect(array_keys(Painel::linhas($this, PAE_ONDE)))->toContain($this->item)->not->toContain($itemAlheio);
    $nada($alheio);

    // Só os próprios pedidos; e só os da loja dela.
    S::entrar($this, ['so.view_own', 'direct_sell.access', 'sell.create']);
    expect(Painel::linhas($this, PAE_ONDE))->toBe([]);
    $nada($this->pedido);
    S::entrar($this, V::PODE, [S::local()]);
    expect(Painel::linhas($this, PAE_ONDE))->toBe([]);
    $nada($this->pedido);

    // Vê o pedido, mas não vende: sem botão, e a rota da venda recusa.
    S::entrar($this, ['so.view_all']);
    expect(Painel::linhas($this, PAE_ONDE)[$this->item]['faturar'])->toBeNull();
    $this->get("/sells/create?pedido={$this->pedido}")->assertForbidden();
    // Vende, mas não vê pedido.
    S::entrar($this, ['direct_sell.access', 'sell.create']);
    $this->get('/suprimentos/'.PAE_ONDE)->assertNotFound();
    $nada($this->pedido);
});
