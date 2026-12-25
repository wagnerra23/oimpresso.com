<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;
use Tests\Support\TokenPassport;

/**
 * Comissão por valor recebido × devolução, pelo relatório da tela e pelo do app (os dois têm de dar igual).
 *
 * CONTA À MÃO (vendedora com 5%)
 *   UC-13  vendeu 100 e recebeu 100 · devolveu e reembolsou 100 em dinheiro
 *          chave desligada: base 100, comissão 5,00 · ligada: base 0, comissão 0,00
 *   UC-14  vendeu 100 pago · devolveu tudo por vale de 100 · a cliente gastou o vale numa peça de 100
 *          desligada: base 200 (a mesma nota de 100 contada 2 vezes) · ligada: 200 − 100 = 100, comissão 5,00
 *          parcela a pagar de 100 em outra venda: base 200 até o Financeiro pagar; paga, 100
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos') || ! Schema::hasTable('devolucao_ocorrencias')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Comissão');
    $pos = (array) json_decode((string) DB::table('business')->where('id', $this->loja->biz)->value('pos_settings'), true);
    DB::table('business')->where('id', $this->loja->biz)->update(['pos_settings' => json_encode(['cmmsn_calculation_type' => 'payment_received'] + $pos)]);
    $this->loja->vendedora->forceFill(['cmmsn_percent' => 5])->save();
    $this->vender = function (float $valor, array $pago) {
        $this->loja->como($this->loja->vendedora);
        $venda = $this->loja->vender($this->cliente, $valor, $pago);
        DB::table('transactions')->where('id', $venda)->update(['commission_agent' => $this->loja->vendedora->id]);

        return $venda;
    };
    /** [base, comissão] na tela, com o app conferido junto. */
    $this->comissao = function (?string $de = null, ?string $ate = null) {
        $this->loja->como($this->loja->gerente);
        [$de, $ate] = [$de ?? now()->startOfMonth()->toDateString(), $ate ?? now()->endOfMonth()->toDateString()];
        $tela = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/reports/sales-representative-total-commission?'
            .http_build_query(['start_date' => $de, 'end_date' => $ate, 'commission_agent' => $this->loja->vendedora->id]))->assertOk()->json();
        if ($de === now()->startOfMonth()->toDateString()) {
            TokenPassport::chaves();
            Passport::actingAs($this->loja->gerente, [], 'api');
            $app = collect($this->getJson('/api/app/relatorios?aba=comissoes')->assertOk()->json('comissoes.vendedores'))->firstWhere('id', $this->loja->vendedora->id);
            expect([(float) $app['recebido'], (float) $app['comissao']])
                ->toBe([(float) $tela['total_payment_with_commission'], (float) $tela['total_commission']], 'app e tela divergem');
        }

        return [(float) $tela['total_payment_with_commission'], (float) $tela['total_commission']];
    };
    $this->ligar = fn (bool $v, ?int $biz = null) => app(RegrasDaLoja::class)->definir($biz ?? $this->loja->biz, 'comissao_desconta_devolucao', $v);
});

it('UC-VLOJ-13 · [T0] venda paga e reembolsada não paga comissão, com e sem a chave', function () {
    $venda = ($this->vender)(100, ['cash' => 100]);
    $this->loja->devolverEReembolsar($venda);

    // Vale para toda empresa (US-FIN-096); com a chave, o desconto não sai duas vezes.
    expect(($this->comissao)())->toBe([0.0, 0.0]);
    ($this->ligar)(true);
    expect(($this->comissao)())->toBe([0.0, 0.0]);

    // Segundo caminho: dinheiro que entrou menos o que saiu, direto dos pagamentos da venda e da devolução.
    expect((float) DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')
        ->where('t.contact_id', $this->cliente)->selectRaw("SUM(IF(t.type = 'sell', p.amount, -p.amount)) AS s")->value('s'))->toBe(0.0);

    // O desconto cai no mês em que o dinheiro voltou: o mês anterior, já pago, não muda.
    DB::table('transaction_payments')->where('transaction_id', $venda)->update(['paid_on' => now()->subMonthNoOverflow()->startOfMonth()]);
    $passado = now()->subMonthNoOverflow();
    expect(($this->comissao)($passado->copy()->startOfMonth()->toDateString(), $passado->copy()->endOfMonth()->toDateString()))->toBe([100.0, 5.0])
        ->and(($this->comissao)())->toBe([-100.0, -5.0]);
});

it('UC-VLOJ-14 · vale-troca também sai da base, e a parcela a pagar só quando é paga', function () {
    $venda = ($this->vender)(100, ['cash' => 100]);
    $this->loja->devolver($venda, ['opcao' => 'vale'])->assertOk();
    expect((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'))->toBe(100.0);
    ($this->vender)(100, ['advance' => 100]);

    expect(($this->comissao)())->toBe([100.0, 5.0]);
    ($this->ligar)(true);
    expect(($this->comissao)())->toBe([100.0, 5.0]);

    // Outra venda paga, devolvida com parcela a pagar para daqui a 7 dias: nada voltou ainda.
    $outra = ($this->vender)(100, ['cash' => 100]);
    $this->loja->devolver($outra, ['opcao' => 'parcela', 'forma' => 'pix', 'vencimento' => now()->addDays(7)->toDateString()])->assertOk();
    expect(($this->comissao)())->toBe([200.0, 10.0]);
    ($this->ligar)(false);
    ($this->ligar)(true, (int) $this->loja->vizinha->id);
    expect(($this->comissao)())->toBe([100.0, 5.0]); // sem a chave, já sai no dia da devolução
    ($this->ligar)(true);
    $parcela = (int) DB::table('fin_titulos')->where('business_id', $this->loja->biz)->where('tipo', 'pagar')->where('cliente_id', $this->cliente)->sole()->id;
    $this->loja->pagarNoFinanceiro($parcela, 100);
    expect(($this->comissao)())->toBe([100.0, 5.0]);
});
