<?php

declare(strict_types=1);
// Cobre UC-VLOJ-642 a UC-VLOJ-645 (carnê recebido não vira rascunho, edição recusada cedo não quebra, crédito vencido não paga, pagamento editado acerta o crédito).

use App\Domain\Devolucao\Services\CreditoDoCliente;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * CONTA À MÃO
 *   carnê de 100,00 em 4 × 25,00 com uma parcela recebida: 25,00 recebidos + 75,00 a receber. Em rascunho, os 25,00 ficariam sem venda.
 *   saldo de 100,00 = 60,00 de crédito vencido ontem + 40,00 de sinal, que não vence: hoje paga 40,00 e não 100,00.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos') || ! CreditoDoCliente::ligado()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    $this->regra = fn (string $r, bool $sim) => app(RegrasDaLoja::class)->definir($this->loja->biz, $r, $sim);
    ($this->regra)('crediario', true);
    $this->pessoa = $this->usuarioComPermissoes(['sell.create', 'sell.view', 'sell.update', 'direct_sell.view', 'direct_sell.access', 'direct_sell.update', 'edit_product_price_from_sale_screen',
        'edit_sell_payment', 'delete_sell_payment', 'sell.payments', 'access_all_locations'], $this->loja->empresa);
    $this->loja->como($this->pessoa);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Carnê');
    $this->carne = fn () => $this->loja->vender($this->cliente, 100, [], ['parcelas_plano' => array_map(fn ($m) => ['valor' => '25.00', 'vencimento' => now()->addMonthsNoOverflow($m)->toDateString(),
        'forma_pagamento' => 'outro'], [1, 2, 3, 4])]);
    $this->editar = function (int $id, array $extra = [], array $linha = []) {
        $l = DB::table('transaction_sell_lines')->where('transaction_id', $id)->first();
        $v = DB::table('transactions')->where('id', $id)->first();
        $pt = fn ($n) => number_format((float) $n, 4, ',', '');

        return $this->from("/sells/{$id}/edit")->put("/pos/{$id}", $extra + [
            'transaction_date' => \Carbon\Carbon::parse($v->transaction_date)->format('d/m/Y H:i'), 'contact_id' => $v->contact_id, 'location_id' => $v->location_id, 'status' => 'final',
            'pay_term_number' => $v->pay_term_number, 'pay_term_type' => $v->pay_term_type, 'discount_type' => 'fixed', 'discount_amount' => $pt(0), 'tax_rate_id' => null,
            'shipping_charges' => $pt(0), 'calcular_total_no_servidor' => 1,
            'products' => [array_diff_key(['transaction_sell_lines_id' => $l->id, 'product_id' => $l->product_id, 'variation_id' => $l->variation_id, 'quantity' => $pt(1),
                'unit_price' => $pt($l->unit_price), 'unit_price_inc_tax' => $pt($l->unit_price_inc_tax), 'item_tax' => $pt(0), 'tax_id' => null,
                'line_discount_amount' => $pt(0), 'line_discount_type' => 'fixed', 'imei_number' => ''], array_flip($linha))],
        ]);
    };
    $this->status = fn (int $v) => (string) DB::table('transactions')->where('id', $v)->value('status');
    $this->abertas = fn (int $v) => DB::table('fin_titulos')->where('business_id', $this->loja->biz)->where('origem', 'venda')->where('origem_id', $v)->whereIn('status', ['aberto', 'parcial'])->pluck('valor_aberto')
        ->map(fn ($x) => (float) $x)->all();
    $this->pagos = fn (int $v) => DB::table('transaction_payments')->where('transaction_id', $v)->where('is_return', 0)->orderBy('id')->pluck('amount')->map(fn ($x) => (float) $x)->all();
});

it('UC-VLOJ-642 · venda com carnê e parcela recebida não volta a rascunho, tenha recebido na ficha, na venda ou no Financeiro', function (string $onde) {
    $venda = ($this->carne)();
    match ($onde) {
        'ficha' => $this->loja->receberDivida($this->cliente, '25,00'),
        'venda' => $this->postJson("/sells/{$venda}/quick-payment", ['amount' => 25, 'method' => 'cash'])->assertOk(),
        'financeiro' => $this->loja->receberNoFinanceiro($venda, 25),
    };
    $this->loja->como($this->pessoa);
    expect(array_sum(($this->abertas)($venda)))->toBe(75.0);
    foreach (['draft', 'quotation'] as $status) {
        ($this->editar)($venda, ['status' => $status]);
        expect((string) session('status.msg'))->toBe('Esta venda tem carnê com R$ 25,00 já recebidos, então não volta a rascunho. Desfaça os recebimentos antes, ou faça a devolução.');
    }
    expect(($this->status)($venda))->toBe('final')->and(array_sum(($this->abertas)($venda)))->toBe(75.0);
})->with(['ficha', 'venda', 'financeiro']);

it('UC-VLOJ-642 · carnê sem recebimento volta a rascunho e as parcelas saem da dívida; sem a chave, segue como antes', function () {
    $venda = ($this->carne)();
    expect(($this->abertas)($venda))->toBe([25.0, 25.0, 25.0, 25.0]);
    ($this->editar)($venda, ['status' => 'draft']);
    expect(($this->status)($venda))->toBe('draft', (string) session('status.msg'))->and(($this->abertas)($venda))->toBe([]);

    $outra = ($this->carne)();
    $this->postJson("/sells/{$outra}/quick-payment", ['amount' => 25, 'method' => 'cash'])->assertOk();
    ($this->regra)('crediario', false);
    ($this->editar)($outra, ['status' => 'draft']);
    expect(($this->status)($outra))->toBe('draft', (string) session('status.msg'));
});

it('UC-VLOJ-643 · edição recusada antes de gravar volta com o aviso, em vez de erro 500, e a venda não muda', function () {
    $venda = $this->loja->vender($this->cliente, 100);
    foreach (['final', 'draft'] as $status) {
        DB::beginTransaction(); // a recusa vem antes da transação da edição, e o rollBack dela desfaria a deste teste
        ($this->editar)($venda, ['status' => $status, 'staff_note' => 'quebrou'], ['quantity', 'unit_price_inc_tax'])->assertRedirect()->assertSessionHas('status.success', 0);
    }
    DB::beginTransaction();
    $this->put("/pos/{$venda}", ['contact_id' => $this->cliente])->assertStatus(200)->assertJson(['success' => 0]); // pedido sem nada, como o PDV fala
    $r = DB::table('transactions')->where('id', $venda)->first();
    expect([(float) $r->final_total, $r->status, $r->staff_note])->toBe([100.0, 'final', null]);
});

it('UC-VLOJ-644 · crédito que venceu ontem não paga hoje, mesmo antes da rotina da madrugada; o que não vence continua valendo', function (string $porta) {
    $saldo = fn () => (float) DB::table('contacts')->where('id', $this->cliente)->value('balance');
    DB::table('contacts')->where('id', $this->cliente)->update(['balance' => 100]);
    $credito = app(CreditoDoCliente::class)->registrar($this->loja->biz, $this->cliente, $this->loja->vender($this->cliente, 10, ['cash' => 10]), null, 0, '60', $this->pessoa->id);
    $vence = fn (string $dia) => DB::table('cliente_creditos')->where('id', $credito)->update(['vence_em' => $dia]);
    /** Paga a venda de 100,00 com o saldo; devolve quanto entrou de crédito nela. */
    $pagar = function (float $valor) use ($porta): float {
        $venda = $porta === 'venda nova' ? $this->loja->vender($this->cliente, 100, ['advance' => $valor]) : $this->loja->vender($this->cliente, 100);
        match ($porta) {
            'venda nova' => null,
            'pagamento rápido' => $this->postJson("/sells/{$venda}/quick-payment", ['amount' => $valor, 'method' => 'advance']),
            'pagamentos' => $this->post('/payments', ['transaction_id' => $venda, 'amount' => number_format($valor, 2, ',', ''), 'method' => 'advance', 'paid_on' => now()->format('d/m/Y H:i'), 'note' => '']),
            'editar venda' => ($this->editar)($venda, ['payment' => [['method' => 'advance', 'amount' => number_format($valor, 2, ',', ''), 'paid_on' => now()->format('d/m/Y H:i'), 'note' => '']]]),
        };

        return (float) DB::table('transaction_payments')->where('transaction_id', $venda)->where('method', 'advance')->sum('amount');
    };

    $vence(now()->toDateString()); // vence hoje: hoje ainda vale
    expect($pagar(10))->toBe(10.0)->and($saldo())->toBe(90.0);
    $vence(now()->subDay()->toDateString()); // sobraram 50,00 do crédito e 40,00 do sinal
    // Com a chave desligada, como sempre foi: o crédito vale até a rotina passar.
    expect($pagar(1))->toBe(1.0)->and($saldo())->toBe(89.0);
    app(RegrasDaLoja::class)->definir($this->loja->biz, 'credito_vence_na_hora', true);
    expect($pagar(40))->toBe(0.0)->and($pagar(39))->toBe(39.0)->and($saldo())->toBe(0.0); // 89 − 50 vencidos = 39
    $r = DB::table('cliente_creditos')->where('id', $credito)->first();
    expect([(float) $r->usado, (float) $r->vencido, $r->vencido_em !== null])->toBe([10.0, 50.0, true]);
    // A rotina da madrugada não tira de novo.
    expect(app(CreditoDoCliente::class)->vencer($this->loja->biz))->toBe(['creditos' => 0, 'valor' => 0.0]);
})->with(['venda nova', 'pagamento rápido', 'pagamentos', 'editar venda']);

it('UC-VLOJ-644 · pagar com o saldo aqui não vence o crédito da empresa vizinha nem o de outra cliente', function () {
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $dela = $this->loja->cliente('Cliente Fictícia Vizinha', [], $vizinha);
    $outra = $this->loja->cliente('Cliente Fictícia Outra');
    DB::table('contacts')->whereIn('id', [$dela, $outra, $this->cliente])->update(['balance' => 50]);
    $ids = [];
    foreach ([[$vizinha, $dela], [$this->loja->biz, $outra]] as [$biz, $c]) {
        $ids[] = $id = app(CreditoDoCliente::class)->registrar($biz, $c, 0, null, 0, '50', null);
        DB::table('cliente_creditos')->where('id', $id)->update(['vence_em' => now()->subDay()->toDateString()]);
    }
    app(RegrasDaLoja::class)->definir($this->loja->biz, 'credito_vence_na_hora', true);
    expect($this->loja->vender($this->cliente, 50, ['advance' => 50]))->toBeGreaterThan(0);
    expect(DB::table('cliente_creditos')->whereIn('id', $ids)->whereNull('vencido_em')->count())->toBe(2)->and((float) DB::table('contacts')->where('id', $dela)->value('balance'))->toBe(50.0);
});

it('UC-VLOJ-645 · editar a venda trocando dinheiro por crédito tira do saldo; trocar de volta devolve; sem saldo, recusa', function () {
    $saldo = fn () => (float) DB::table('contacts')->where('id', $this->cliente)->value('balance');
    DB::table('contacts')->where('id', $this->cliente)->update(['balance' => 50]);
    $venda = $this->loja->vender($this->cliente, 100, ['cash' => 30]);
    $id = (int) DB::table('transaction_payments')->where('transaction_id', $venda)->where('method', 'cash')->value('id');
    $trocar = function (string $forma, string $valor, array $novos = []) use ($venda, $id) {
        ($this->editar)($venda, ['payment' => [...$novos, ['payment_id' => $id, 'method' => $forma, 'amount' => $valor, 'paid_on' => now()->format('d/m/Y H:i'), 'note' => '']]]);
    };
    $linhas = fn () => DB::table('transaction_payments')->where('transaction_id', $venda)->where('is_return', 0)->orderBy('id')->get(['method', 'amount'])->map(fn ($p) => [$p->method, (float) $p->amount])->all();
    $novo = fn (string $valor) => ['method' => 'advance', 'amount' => $valor, 'paid_on' => now()->format('d/m/Y H:i'), 'note' => ''];

    // Saldo 50: 60 não dá; 30 deixa 20; 45 deixa 5; de volta para dinheiro, 50 de novo.
    $trocar('advance', '60,00');
    expect($linhas())->toBe([['cash', 30.0]])->and($saldo())->toBe(50.0)->and((string) session('status.msg'))->toBe(__('lang_v1.required_advance_balance_not_available'));
    $trocar('advance', '30,00');
    expect($linhas())->toBe([['advance', 30.0]])->and($saldo())->toBe(20.0);
    $trocar('advance', '30,00'); // salvar sem mudar nada não cobra de novo
    expect($saldo())->toBe(20.0);
    $trocar('advance', '45,00');
    expect($saldo())->toBe(5.0);
    // Uma linha nova junto: 45 + 6 = 51 não cabe em 50; 45 + 5 cabe.
    $trocar('advance', '45,00', [$novo('6,00')]);
    expect($saldo())->toBe(5.0)->and($linhas())->toBe([['advance', 45.0]]);
    $trocar('advance', '45,00', [$novo('5,00')]);
    expect($saldo())->toBe(0.0)->and($linhas())->toBe([['advance', 45.0], ['advance', 5.0]]);
    $trocar('cash', '45,00'); // e a linha de 5,00 saiu da venda
    expect($linhas())->toBe([['cash', 45.0]])->and($saldo())->toBe(50.0);

    // Pela tela do pagamento, crédito não entra.
    $this->put("/payments/{$id}", ['amount' => '45,00', 'method' => 'advance', 'paid_on' => now()->format('d/m/Y H:i'), 'note' => ''])->assertSessionHas('status.success', false);
    expect($linhas())->toBe([['cash', 45.0]])->and($saldo())->toBe(50.0);
});
