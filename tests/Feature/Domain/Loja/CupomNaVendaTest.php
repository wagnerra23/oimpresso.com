<?php

declare(strict_types=1);
// Cobre UC-VLOJ-209 a UC-VLOJ-214 (cupom de desconto: cadastro, uso na venda, limite e devolução do uso).

use App\Services\Loja\RegrasDaLoja;
use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Sells\CupomDaVenda;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * O cupom avaliava, mas a venda não aplicava nem gastava (P61). Peça de 80,00; cupom de 10%.
 * Contas à mão: 2 × 80 = 160 − 16 = 144,00.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->vendedora = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete', 'direct_sell.delete'], $empresa);
    $this->gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'discount.view', 'discount.manage'], $empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 20.0]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'cupom', true);
    CaixaDaLoja::entrar($this, $this->vendedora);
    $this->cupom = function (array $mais = []): int {
        CaixaDaLoja::entrar($this, $this->gerente);
        $id = (int) $this->postJson('/descontos/loja/cupons', $mais + ['codigo' => 'bemvinda10', 'tipo' => 'percentual', 'valor' => 10, 'acumula_promocao' => false])
            ->assertOk()->json('id');
        CaixaDaLoja::entrar($this, $this->vendedora);

        return $id;
    };
    $this->usos = fn (int $id) => (int) DB::table('sell_coupons')->where('id', $id)->value('usos');
    $this->duas = [CaixaDaLoja::linha($this->peca, 0, 2, 80)];
    $this->vender = fn (array $linhas, float $total, string $codigo, float $desconto, array $mais = [], ?array $pago = null) => CaixaDaLoja::vender(
        $this, $this->loja, $this->cliente, $linhas, $total, $pago ?? ['cash' => $total], $mais + ['cupom_codigo' => $codigo, 'cupom_desconto' => $desconto]);
    $this->conta = fn (array $linhas, string $codigo, array $mais = []) => $this->postJson('/sells/descontos-da-loja', $mais + ['products' => $linhas,
        'location_id' => $this->loja, 'contact_id' => $this->cliente, 'discount_type' => 'percentage', 'discount_amount' => 0, 'cupom_codigo' => $codigo])->assertOk()->json('cupom');
});

it('UC-VLOJ-209 · cupom de 10% na venda: 160,00 sai por 144,00, gasta um uso, e a devolução de uma peça credita 72,00', function () {
    $id = ($this->cupom)();
    expect(($this->conta)($this->duas, ' bemvinda10 '))->toMatchArray(['ok' => true, 'codigo' => 'BEMVINDA10', 'desconto' => 16.0]);
    expect(($this->usos)($id))->toBe(0); // conferir não gasta

    $venda = ($this->vender)($this->duas, 144, 'BEMVINDA10', 16);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    $t = DB::table('transactions')->find($venda);
    expect([(float) $t->total_before_tax, $t->discount_type, (float) $t->discount_amount, (float) $t->final_total, $t->payment_status])->toBe([160.0, 'fixed', 16.0, 144.0, 'paid'])
        ->and(($this->usos)($id))->toBe(1)
        ->and((float) DB::table('sell_coupon_usos')->where('transaction_id', $venda)->value('desconto'))->toBe(16.0);
    // Segundo caminho: soma das linhas menos o desconto = total = pagamento.
    expect((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->sum(DB::raw('quantity * unit_price_inc_tax')) - 16)->toBe(144.0)
        ->and((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBe(144.0);

    // Uma peça volta por 80 − 10% = 72,00 (o desconto que a tela da devolução sugere é o da venda, 10%).
    $linha = (int) CaixaDaLoja::gravada($venda, $this->peca->variations[0]['variation_id'])->id;
    $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['financeiro' => ['opcao' => 'vale'], 'desconto_tipo' => 'percentage', 'desconto_valor' => 10,
        'itens' => [['sell_line_id' => $linha, 'quantidade' => 1, 'motivo' => 'desistencia']]])->assertOk()->assertJsonPath('ocorrencia.total', 72);
});

it('UC-VLOJ-210 · o servidor confere: valor diferente, cupom vencido, abaixo do mínimo ou inexistente não grava nem gasta', function () {
    $id = ($this->cupom)(['valor_minimo' => 150]);
    expect(($this->vender)($this->duas, 120, 'BEMVINDA10', 40))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('agora é R$ 16,00');
    expect(($this->vender)([CaixaDaLoja::linha($this->peca, 0, 1, 80)], 72, 'BEMVINDA10', 8))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('valor mínimo');
    expect(($this->vender)($this->duas, 144, 'NAOEXISTE', 16))->toBe(0)->and(CaixaDaLoja::recusa())->toBe('Cupom não encontrado.');
    expect(($this->vender)($this->duas, 144, 'BEMVINDA10', 16, ['status' => 'quotation'], []))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('venda finalizada');
    DB::table('sell_coupons')->where('id', $id)->update(['valido_ate' => now()->subMinute()]);
    expect(($this->vender)($this->duas, 144, 'BEMVINDA10', 16))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('fora da validade');
    expect(($this->usos)($id))->toBe(0)->and(DB::table('sell_coupon_usos')->where('sell_coupon_id', $id)->count())->toBe(0)
        ->and(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(20.0);
});

it('UC-VLOJ-211 · cupom com desconto da vendedora e com promoção: cada um entra uma vez só', function () {
    ($this->cupom)();
    // 160 − 5% dela (8) − cupom de 10% dos itens (16) = 136. O limite dela, de 5%, não vê o cupom.
    $this->vendedora->forceFill(['max_sales_discount_percent' => 5])->save();
    $venda = ($this->vender)($this->duas, 136, 'BEMVINDA10', 16, ['discount_amount' => 5]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())
        ->and((float) DB::table('transactions')->where('id', $venda)->value('discount_amount'))->toBe(24.0);
    expect(($this->vender)($this->duas, 134.4, 'BEMVINDA10', 16, ['discount_amount' => 6]))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('acima do seu limite');

    // P em promoção por 76 (4,00 a menos em cada, 8,00 nas duas). O cupom que não soma vale 16 sobre 160: completa mais 8.
    $this->regras->definir($this->biz, 'promocao_no_caixa', true);
    CaixaDaLoja::promocao($this->biz, $this->loja, 'fixed', 4, [], [$this->peca->variations[0]['variation_id']]);
    $emPromocao = [CaixaDaLoja::linha($this->peca, 0, 2, 76)];
    expect(($this->conta)($emPromocao, 'BEMVINDA10'))->toMatchArray(['ok' => true, 'desconto' => 8.0, 'valor_cheio' => 16.0]);
    $venda = ($this->vender)($emPromocao, 144, 'BEMVINDA10', 8);
    expect((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(144.0); // o mesmo que sem promoção
    // Promoção maior que o cupom: o cupom é recusado e a cliente fica com a promoção.
    DB::table('discounts')->where('business_id', $this->biz)->update(['discount_amount' => 20]);
    expect(($this->conta)([CaixaDaLoja::linha($this->peca, 0, 2, 60)], 'BEMVINDA10'))->toMatchArray(['ok' => false, 'motivo' => 'promocao_maior', 'desconto' => 0.0]);
});

it('UC-VLOJ-212 · venda cancelada ou excluída devolve o uso, uma vez só', function () {
    $id = ($this->cupom)(['limite_usos' => 1]);
    // Sem pagamento, para poder cancelar e excluir.
    $venda = ($this->vender)($this->duas, 144, 'BEMVINDA10', 16, [], []);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->usos)($id))->toBe(1);
    // Esgotado: a segunda venda não entra.
    expect(($this->vender)($this->duas, 144, 'BEMVINDA10', 16, [], []))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('número máximo');

    app(CancelamentoDaVenda::class)->aplicar($this->biz, $venda, 'teste');
    expect(($this->usos)($id))->toBe(0);
    app(CancelamentoDaVenda::class)->aplicar($this->biz, $venda, 'teste');
    expect(app(CupomDaVenda::class)->devolverDaVenda($this->biz, $venda))->toBeFalse()->and(($this->usos)($id))->toBe(0);

    $outra = ($this->vender)($this->duas, 144, 'BEMVINDA10', 16, [], []);
    expect($outra)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->usos)($id))->toBe(1);
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/pos/{$outra}")->assertOk();
    expect(DB::table('transactions')->where('id', $outra)->exists())->toBeFalse()->and(($this->usos)($id))->toBe(0);
});

it('UC-VLOJ-213 · o último uso gasto entre a conferência e a gravação desfaz a venda inteira', function () {
    $id = ($this->cupom)(['limite_usos' => 1]);
    // Outra venda gasta o último uso depois da conferência: no instante em que esta grava as linhas.
    DB::listen(function ($q) use ($id) {
        static $feito = false;
        if (! $feito && str_starts_with($q->sql, 'insert into `transactions`')) {
            $feito = true;
            DB::table('sell_coupons')->where('id', $id)->update(['usos' => 1]);
        }
    });
    expect(($this->vender)($this->duas, 144, 'BEMVINDA10', 16))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('acabou de ser usado');
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(20.0)
        ->and(DB::table('sell_coupon_usos')->where('sell_coupon_id', $id)->count())->toBe(0);
});

it('UC-VLOJ-214 · cadastro, chave desligada e empresa vizinha', function () {
    $id = ($this->cupom)();
    // Vizinha: o código da 98 não vale na 99, que pode ter o mesmo código.
    $this->regras->definir((int) $this->vizinha->id, 'cupom', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'discount.manage'], $this->vizinha));
    expect(($this->conta)($this->duas, 'BEMVINDA10')['motivo'])->toBe('invalido');
    $this->postJson('/descontos/loja/cupons', ['id' => $id, 'codigo' => 'ROUBADO', 'tipo' => 'valor', 'valor' => 1, 'acumula_promocao' => false])->assertUnprocessable();
    $this->postJson('/descontos/loja/cupons', ['codigo' => 'BEMVINDA10', 'tipo' => 'valor', 'valor' => 1, 'acumula_promocao' => false])->assertOk();

    CaixaDaLoja::entrar($this, $this->gerente);
    $this->postJson('/descontos/loja/cupons', ['codigo' => 'bemvinda10', 'tipo' => 'percentual', 'valor' => 120, 'acumula_promocao' => false])
        ->assertUnprocessable()->assertJsonValidationErrors(['codigo', 'valor']);
    ($this->vender)($this->duas, 144, 'BEMVINDA10', 16);
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->get('/descontos/loja')->assertOk()->assertInertia(fn ($p) => $p->where('campanhas', null)->where('cupons.0.codigo', 'BEMVINDA10')->where('cupons.0.usos', 1)
        ->where('cupons.0.desconto', 16)->etc());
    $this->postJson("/descontos/loja/cupom/{$id}/alternar", ['ligar' => false])->assertOk();
    expect(($this->conta)($this->duas, 'BEMVINDA10')['motivo'])->toBe('invalido');

    // Desligada: a conta não existe, a venda com código é recusada, e sem código é a de sempre.
    $this->regras->definir($this->biz, 'cupom', false);
    CaixaDaLoja::entrar($this, $this->vendedora);
    $this->postJson('/sells/descontos-da-loja', ['products' => $this->duas])->assertNotFound();
    $this->postJson('/sells/cupom', ['codigo' => 'BEMVINDA10', 'subtotal' => 160])->assertNotFound();
    expect(($this->vender)($this->duas, 144, 'BEMVINDA10', 16))->toBe(0);
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, $this->duas, 160, ['cash' => 160]);
    expect((float) DB::table('transactions')->where('id', $venda)->value('discount_amount'))->toBe(0.0);
});

it('UC-VLOJ-240 · venda com cupom ainda sem pagamento: mudar peça ou valor é recusado; a observação segue livre', function () {
    $id = ($this->cupom)();
    $venda = ($this->vender)($this->duas, 144, 'BEMVINDA10', 16, [], []);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->usos)($id))->toBe(1);
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id');
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.update', 'direct_sell.update'], $this->seededTenant()));
    $editar = fn (float $qtd, float $total, string $obs) => $this->put("/pos/{$venda}", ['location_id' => $this->loja, 'contact_id' => $this->cliente,
        'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final', 'tax_rate_id' => null, 'discount_type' => 'fixed', 'discount_amount' => 16,
        'products' => [['transaction_sell_lines_id' => $linha] + CaixaDaLoja::linha($this->peca, 0, $qtd, 80)], 'is_direct_sale' => 1, 'sale_note' => $obs,
        'staff_note' => '', 'shipping_details' => '', 'shipping_address' => '', 'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '',
        'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00', 'final_total' => $total]);
    // 3 × 80 − 16 = 224: levaria o desconto de duas peças numa venda de três.
    $editar(3, 224, '');
    expect(CaixaDaLoja::recusa())->toContain('cupom ou leve e pague')->and((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(144.0)
        ->and((float) DB::table('transaction_sell_lines')->where('id', $linha)->value('quantity'))->toBe(2.0);
    $editar(2, 144, 'embrulhar');
    $t = DB::table('transactions')->find($venda);
    expect([(float) $t->final_total, $t->additional_notes])->toBe([144.0, 'embrulhar'])->and(($this->usos)($id))->toBe(1);
});

it('UC-VLOJ-244 · quem só tem a permissão de venda direta também calcula o cupom que a venda dela vai conferir', function () {
    ($this->cupom)();
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['direct_sell.access', 'access_all_locations'], $this->seededTenant()));
    expect(($this->conta)($this->duas, 'BEMVINDA10'))->toMatchArray(['ok' => true, 'desconto' => 16.0]);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['product.view'], $this->seededTenant()));
    $this->postJson('/sells/descontos-da-loja', ['products' => $this->duas])->assertForbidden();
});
