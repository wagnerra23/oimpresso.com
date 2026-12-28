<?php

declare(strict_types=1);
// Cobre UC-VLOJ-372 a UC-VLOJ-375 (o caixa espera o banco confirmar o Pix).

use App\Services\Loja\RegrasDaLoja;
use App\Services\Sells\CancelamentoDaVenda;
use App\TransactionPayment;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BancoDePix;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/** CONTA À MÃO: peça de 80,00 no Pix. Sem confirmação: nenhuma venda, saldo 5. Confirmada: uma venda de 80,00 paga, saldo 4, um recebimento. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    Cache::flush();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha])->update(['common_settings' => null]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'pix_confirmado_no_caixa', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->vendedora = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'direct_sell.access'], $empresa);
    $this->banco = BancoDePix::ligar($this->biz, (int) $this->vendedora->id);
    CaixaDaLoja::entrar($this, $this->vendedora);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P'], 80.0, [$this->loja => 5.0]);
    $this->vender = fn (array $mais = [], array $pagos = ['custom_pay_1' => 80]) => CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 80)], 80, $pagos, $mais);
    $this->cobrar = fn (float $v = 80) => $this->postJson('/loja/pix-no-caixa', ['valor' => $v, 'location_id' => $this->loja, 'contact_id' => $this->cliente]);
    $this->saldo = fn () => EstoqueFixture::currentStock($this->peca, 0, $this->loja);
    $this->cobranca = fn (int $id) => (int) DB::table('loja_pix_no_caixa')->where('id', $id)->value('cobranca_id');
});

it('UC-VLOJ-372 · sem o banco confirmar a venda não grava; confirmado, grava uma vez e o recebimento é um só', function () {
    expect(($this->vender)())->toBe(0)->and(CaixaDaLoja::recusa())->toContain('Falta o banco confirmar o Pix');
    $r = ($this->cobrar)()->assertOk();
    $id = (int) $r->json('id');
    expect($r->json('copia_cola'))->toContain('SIMULADO-8000')->and($this->banco->emitidas[0]->origemType)->toBe('avulsa');
    $this->getJson("/loja/pix-no-caixa/{$id}")->assertOk()->assertJsonPath('pago', false);
    expect(($this->vender)(['pix_confirmado' => $id]))->toBe(0)->and(($this->saldo)())->toBe(5.0);

    BancoDePix::avisar($this->biz, ($this->cobranca)($id));
    $this->getJson("/loja/pix-no-caixa/{$id}")->assertJsonPath('pago', true);
    $venda = ($this->vender)(['pix_confirmado' => $id]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    expect(DB::table('transactions')->where('id', $venda)->value('payment_status'))->toBe('paid')->and(($this->saldo)())->toBe(4.0)
        ->and(DB::table('transaction_payments')->where('transaction_id', $venda)->pluck('amount', 'method')->map(fn ($v) => (float) $v)->all())->toBe(['custom_pay_1' => 80.0]);
    // O mesmo Pix não paga outra venda, e o aviso repetido do banco não muda nada.
    expect(($this->vender)(['pix_confirmado' => $id]))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('já foi usado');
    expect(BancoDePix::avisar($this->biz, ($this->cobranca)($id)))->toBeFalse()->and((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBe(80.0);
});

it('UC-VLOJ-373 · quando o aviso não chega, o caixa pergunta ao banco; Pix menor que a venda não serve; outra forma passa direto', function () {
    $id = (int) ($this->cobrar)()->json('id');
    $this->banco->pagas[($this->cobranca)($id)] = true; // pago no banco, sem aviso
    $this->getJson("/loja/pix-no-caixa/{$id}")->assertJsonPath('pago', true);

    $menor = (int) ($this->cobrar)(50)->json('id');
    BancoDePix::avisar($this->biz, ($this->cobranca)($menor));
    expect(($this->vender)(['pix_confirmado' => $menor]))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('é de R$ 50,00 e a venda cobra R$ 80,00');
    expect(($this->vender)([], ['cash' => 80]))->toBeGreaterThan(0)->and(($this->vender)(['pix_confirmado' => $menor], ['cash' => 30, 'custom_pay_1' => 50]))->toBeGreaterThan(0, CaixaDaLoja::recusa());
});

it('UC-VLOJ-374 · Pix pago e sem venda aparece para usar; cancelado não aceita mais; só a gerente conclui sem confirmação', function () {
    $id = (int) ($this->cobrar)()->json('id');
    BancoDePix::avisar($this->biz, ($this->cobranca)($id));
    expect($this->getJson("/loja/pix-no-caixa/sobras?location_id={$this->loja}")->assertOk()->json('sobras.0.id'))->toBe($id);
    $this->postJson("/loja/pix-no-caixa/{$id}/cancelar")->assertStatus(422)->assertJsonPath('message', 'O cliente já pagou este Pix. Use-o nesta venda.');
    ($this->vender)(['pix_confirmado' => $id]);
    expect($this->getJson("/loja/pix-no-caixa/sobras?location_id={$this->loja}")->json('sobras'))->toBe([]);

    $outro = (int) ($this->cobrar)()->json('id');
    $this->postJson("/loja/pix-no-caixa/{$outro}/cancelar")->assertOk();
    expect(DB::table('cobrancas')->where('id', ($this->cobranca)($outro))->value('status'))->toBe('cancelada');

    expect(($this->vender)(['pix_sem_confirmacao' => 1]))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('Só a gerente');
    $gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete'], $this->seededTenant());
    CaixaDaLoja::entrar($this, $gerente);
    $venda = ($this->vender)(['pix_sem_confirmacao' => 1]);
    expect((string) DB::table('transactions')->where('id', $venda)->value('staff_note'))->toContain('Pix sem confirmação do banco, liberado por');
});

it('UC-VLOJ-375 · [T0] desligada ou sem conta de cobrança é como antes; a vizinha não usa o Pix da outra', function () {
    $id = (int) ($this->cobrar)()->json('id');
    BancoDePix::avisar($this->biz, ($this->cobranca)($id));
    $this->regras->definir($this->biz, 'pix_confirmado_no_caixa', false);
    ($this->cobrar)()->assertNotFound();
    expect(($this->vender)())->toBeGreaterThan(0);
    $this->regras->definir($this->biz, 'pix_confirmado_no_caixa', true);
    DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->update(['payment_gateway_credential_id' => null]);
    expect(($this->vender)())->toBeGreaterThan(0);

    $this->regras->definir($this->vizinha, 'pix_confirmado_no_caixa', true);
    $dela = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->seededSupportClientTenant());
    CaixaDaLoja::entrar($this, $dela);
    $this->getJson("/loja/pix-no-caixa/{$id}")->assertNotFound(); // sem conta de cobrança
    BancoDePix::ligar($this->vizinha, (int) $dela->id);
    $this->getJson("/loja/pix-no-caixa/{$id}")->assertNotFound();
    $this->postJson("/loja/pix-no-caixa/{$id}/cancelar")->assertNotFound();
});

it('UC-VLOJ-539 · rascunho que vira venda com Pix também espera o banco', function () {
    $rascunho = ($this->vender)(['status' => 'draft'], []);
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $rascunho)->value('id');
    $virar = function (array $mais = [], array $pagos = ['custom_pay_1' => 80]) use ($rascunho, $linha) {
        $l = CaixaDaLoja::linha($this->peca, 0, 1, 80) + ['transaction_sell_lines_id' => $linha];
        $this->put("/pos/{$rascunho}", $mais + ['location_id' => $this->loja, 'contact_id' => $this->cliente, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final', 'products' => [$l],
            'discount_type' => 'percentage', 'discount_amount' => 0, 'tax_rate_id' => null, 'final_total' => 80, 'rp_redeemed' => 0, 'rp_redeemed_amount' => 0, 'shipping_charges' => 0,
            'payment' => array_map(fn ($f, $v) => ['method' => $f, 'amount' => $v, 'paid_on' => '', 'account_id' => null, 'note' => ''], array_keys($pagos), array_values($pagos))]);

        return [DB::table('transactions')->where('id', $rascunho)->value('status'), ($this->saldo)()];
    };
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'direct_sell.access', 'sell.update'], $this->seededTenant()));
    expect($virar())->toBe(['draft', 5.0])->and(CaixaDaLoja::recusa())->toContain('Falta o banco confirmar o Pix');
    $id = (int) ($this->cobrar)()->json('id');
    expect($virar(['pix_confirmado' => $id]))->toBe(['draft', 5.0]); // cobrado e ainda não pago
    BancoDePix::avisar($this->biz, ($this->cobranca)($id));
    expect($virar(['pix_confirmado' => $id]))->toBe(['final', 4.0], CaixaDaLoja::recusa());
    expect((int) DB::table('loja_pix_no_caixa')->where('id', $id)->value('transaction_id'))->toBe($rascunho)
        ->and(DB::table('transactions')->where('id', $rascunho)->value('payment_status'))->toBe('paid');
    // Já é venda: salvar de novo não pede outro Pix. E o mesmo Pix não serve para outra venda.
    expect(($this->vender)(['pix_confirmado' => $id]))->toBe(0);
});

it('UC-VLOJ-540 · venda guardada sem internet não entra com Pix que o banco não confirmou', function () {
    $this->regras->definir($this->biz, 'venda_sem_internet', true);
    $enviar = fn (string $forma) => $this->postJson('/pos', ['location_id' => $this->loja, 'contact_id' => $this->cliente, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final',
        'products' => [CaixaDaLoja::linha($this->peca, 0, 1, 80)], 'discount_type' => 'percentage', 'discount_amount' => 0, 'tax_rate_id' => null, 'is_direct_sale' => 1, 'is_save_and_print' => 0,
        'payment' => [['method' => $forma, 'amount' => 80, 'paid_on' => '', 'account_id' => null, 'note' => '']], 'final_total' => 80, 'offline_uuid' => (string) Str::uuid(), 'offline_vendida_em' => now()->toIso8601String()]);
    $r = $enviar('custom_pay_1')->assertStatus(422)->json();
    expect($r['success'])->toBe(0)->and($r['msg'])->toContain('Pix')->and(($this->saldo)())->toBe(5.0);
    expect($enviar('cash')->assertOk()->json('success'))->toBe(1)->and(($this->saldo)())->toBe(4.0);
    // Sem a conferência do Pix, a fila aceita como antes.
    $this->regras->definir($this->biz, 'pix_confirmado_no_caixa', false);
    expect($enviar('custom_pay_1')->assertOk()->json('success'))->toBe(1)->and(($this->saldo)())->toBe(3.0);
});

it('UC-VLOJ-541 · pagamento removido ou venda desfeita solta o Pix, que segue na lista até alguém usar, sem prazo', function (string $como) {
    $id = (int) ($this->cobrar)()->json('id');
    BancoDePix::avisar($this->biz, ($this->cobranca)($id));
    $sobras = fn () => array_column($this->getJson("/loja/pix-no-caixa/sobras?location_id={$this->loja}")->assertOk()->json('sobras'), 'valor', 'id');
    $venda = ($this->vender)(['pix_confirmado' => $id]);
    expect($sobras())->toBe([]);
    $pagamento = TransactionPayment::where('transaction_id', $venda)->firstOrFail();
    if ($como === 'excluída') {
        // Com pagamento a tela recusa; o acerto, que desfaz a venda inteira, exclui com ele.
        expect(app(TransactionUtil::class)->deleteSale($this->biz, $venda, true))->toMatchArray(['success' => true]);
    } else {
        TransactionPayment::deletePayment($pagamento);
    }
    expect($sobras())->toEqual([$id => 80.0]);
    if ($como === 'cancelada') {
        app(CancelamentoDaVenda::class)->aplicar($this->biz, $venda, 'desistiu');
        expect($sobras())->toEqual([$id => 80.0]);
    }
    // Três dias depois o dinheiro continua lá, e paga outra venda.
    $this->travel(3)->days();
    expect($sobras())->toEqual([$id => 80.0]);
    expect(($this->vender)(['pix_confirmado' => $id]))->toBeGreaterThan(0, CaixaDaLoja::recusa())->and($sobras())->toBe([]);
})->with(['pagamento removido', 'cancelada', 'excluída']);
