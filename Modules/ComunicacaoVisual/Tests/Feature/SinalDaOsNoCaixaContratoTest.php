<?php
// @covers-us US-FIN-117

declare(strict_types=1);

use App\TransactionPayment;
use App\Utils\CashRegisterUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\SaldoDaOs;
use Modules\ComunicacaoVisual\Tests\Support\CenarioDaGrafica;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Tests\Support\EstoqueFixture;

/**
 * O sinal da OS em dinheiro, com `gaveta_completa` e "OS vira venda" ligadas: entra uma vez no caixa de quem recebeu, e virar
 * pagamento da venda não mexe em caixa nenhum. Contrato: `Sells/Caixa/Index.casos.md` UC-SCAIXA-30. Tenant 98 (ADR 0358).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDaGrafica::class);

beforeEach(function () {
    $this->montarGrafica('comvis_recebimentos', ['saldo_da_os']);
    app(RecursosDoFinanceiro::class)->definir($this->biz->id, 'gaveta_completa', true, $this->user->id);
    $this->local = EstoqueFixture::locationId($this->biz->id, '-CV');
    foreach (['sku_material' => 'CVM-', 'sku_servico' => 'CVS-'] as $chave => $prefixo) {
        config(["comunicacao-visual.faturamento.{$chave}" => $prefixo.strtoupper(bin2hex(random_bytes(4)))]);
    }
    $this->ligar('faturar_os'); // cria os dois produtos com os códigos acima
    $this->colega = $this->usuarioComPermissoes(['comvis.os.update_status', 'comvis.os.view', 'comvis.orcamento.create', 'comvis.orcamento.view'], $this->biz);
    $this->abrir = function ($quem): int {
        $id = $this->por('cash_registers', ['location_id' => $this->local, 'user_id' => $quem->id, 'status' => 'open']);
        DB::table('cash_register_transactions')->insert(['cash_register_id' => $id, 'amount' => 50, 'pay_method' => 'cash', 'type' => 'credit', 'transaction_type' => 'initial', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    };
    // Pela mesma conta do fechamento.
    $this->gaveta = function (int $caixa): float {
        $d = app(CashRegisterUtil::class)->getRegisterDetails($caixa);

        return round((float) $d->cash_in_hand + (float) $d->total_cash - (float) $d->total_cash_refund - (float) $d->total_cash_expense, 2);
    };
    $this->receber = fn (int $os, float $v, $quem = null) => $this->como($quem ?? $this->user, 'POST', "api/os/{$os}/recebimentos", ['valor' => $v, 'forma' => 'cash'])->assertCreated()->json('id');
    $this->nova = function () {
        $orc = app(OrcamentoGravador::class)->gravar($this->biz->id, app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-10-10', 'contato_id' => $this->cliente(), 'custo_instalacao' => 350,
            'itens' => [['descricao' => 'Painel', 'largura_m' => 4, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 300]]]), 'enviado');

        return app(OrcamentoViraOs::class)->aprovar($this->biz->id, $orc->id)[0]; // 1.550
    };
    $this->concluir = function ($os, $quem = null): int {
        $this->actingAs($quem ?? $this->user);
        session(['business' => App\Business::findOrFail($this->biz->id)]);
        $os->update(['status_etapa' => 'concluida']);

        return (int) $os->fresh()->transaction_id;
    };
});
afterEach(fn () => Carbon::setTestNow());

it('UC-SCAIXA-30 [V0] a OS vira venda: o sinal segue no caixa em que entrou, uma vez, e nenhum outro muda', function (string $quando) {
    $meu = ($this->abrir)($this->user);
    $os = ($this->nova)();
    ($this->receber)((int) $os->id, 500);
    expect(($this->gaveta)($meu))->toBe(550.0);

    $outro = null;
    if ($quando === 'no dia seguinte') {
        DB::table('cash_registers')->where('id', $meu)->update(['status' => 'close', 'closed_at' => now()]);
        Carbon::setTestNow('2026-10-21 08:00:00');
        $outro = ($this->abrir)($this->user);
    } elseif ($quando === 'por outra pessoa') {
        $outro = ($this->abrir)($this->colega);
    }
    $venda = ($this->concluir)($os, $quando === 'por outra pessoa' ? $this->colega : null);

    expect((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBe(500.0)
        ->and(($this->gaveta)($meu))->toBe(550.0);
    if ($outro !== null) {
        expect(($this->gaveta)($outro))->toBe(50.0);
    }
})->with(['no mesmo dia', 'no dia seguinte', 'por outra pessoa']);

it('UC-SCAIXA-30 [V0] entrega em partes usa o sinal aos poucos sem mexer no caixa; apagar o pagamento na venda tira só a parte dela', function () {
    $meu = ($this->abrir)($this->user);
    $os = ($this->nova)();
    ($this->receber)((int) $os->id, 1000);
    $this->actingAs($this->user);
    session(['business' => App\Business::findOrFail($this->biz->id)]);
    foreach ([400, 300] as $total) {
        $id = $this->por('transactions', ['location_id' => $this->local, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => $this->cliente(), 'transaction_date' => now(), 'final_total' => $total, 'total_before_tax' => $total, 'created_by' => $this->user->id, 'invoice_no' => 'SC'.uniqid()]);
        app(SaldoDaOs::class)->lancarNaVenda($this->biz->id, (int) $os->id, App\Transaction::findOrFail($id), $this->user->id);
        expect(($this->gaveta)($meu))->toBe(1050.0);
    }
    TransactionPayment::deletePayment(TransactionPayment::where('transaction_id', $id)->sole());
    expect(($this->gaveta)($meu))->toBe(750.0);
});

it('UC-SCAIXA-30 [V0] o que foi engano ou voltou para o cliente sai do caixa', function () {
    $meu = ($this->abrir)($this->user);
    $os = ($this->nova)();
    $id = ($this->receber)((int) $os->id, 500);
    $this->api('POST', "recebimentos/{$id}/desfazer")->assertOk();
    expect(($this->gaveta)($meu))->toBe(50.0);

    ($this->receber)((int) $os->id, 500);
    DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'cancelada']);
    $this->api('POST', "os/{$os->id}/devolucoes", ['valor' => 380, 'forma' => 'cash'])->assertCreated();
    expect(($this->gaveta)($meu))->toBe(170.0);
});
