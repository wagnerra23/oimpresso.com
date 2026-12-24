<?php

declare(strict_types=1);

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Modules\Financeiro\Services\DreService;

/**
 * US-FIN-095 — três defeitos de dinheiro achados na avaliação do Financeiro de 24/12/2026:
 *  1. venda e despesa recorrentes por mês ou ano nasciam de novo toda noite (Carbon 3 devolve
 *     fração em diffInMonths; `0,05 % 1` dá 0);
 *  2. movimento de conta aceitava uma conta que não é da empresa da sessão;
 *  3. no fim de mês comprido, o mês escolhido virava outro mês.
 *
 * Empresa 98 (própria) e 99 (vizinha), as duas fictícias. Nada sai para fora.
 *
 * @covers-us US-FIN-095
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    Mail::fake();
    Http::fake();
    Notification::fake();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

    $this->eu = $this->usuarioComPermissoes(['account.access', 'edit_account_transaction', 'sell.payments', 'purchase.payments',
        'edit_sell_payment', 'access_all_locations', 'financeiro.dashboard.view', 'financeiro.contas_receber.view',
        'financeiro.contas_pagar.view', 'financeiro.conciliacao.manage', 'financeiro.relatorios.view'], $this->seededTenant());
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;

    DB::table('business')->where('id', $this->biz)->update(['date_format' => 'd/m/Y', 'time_format' => 24, 'owner_id' => $this->eu->id,
        'enabled_modules' => json_encode(['account', 'subscription'])]);
    DB::table('currencies')->where('id', DB::table('business')->where('id', $this->biz)->value('currency_id'))
        ->update(['thousand_separator' => '.', 'decimal_separator' => ',']);
    $this->contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente RCM',
        'contact_id' => 'RCM-'.uniqid(), 'mobile' => '0', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($this->eu);
});

afterEach(fn () => $this->travelBack());

function rcmConta(int $biz): int
{
    return (int) DB::table('accounts')->insertGetId(['business_id' => $biz, 'name' => 'RCM-'.uniqid(), 'account_number' => '1',
        'created_at' => now(), 'updated_at' => now()]);
}

function rcmSaldo(int $conta): float
{
    return (float) DB::table('account_transactions')->where('account_id', $conta)->whereNull('deleted_at')
        ->selectRaw("COALESCE(SUM(IF(type='credit', amount, -amount)), 0) s")->value('s');
}

function rcmTransacao(object $t, string $tipo, float $total, array $extra = []): Transaction
{
    $local = \Tests\Support\EstoqueFixture::locationId($t->biz, '-RCM-'.uniqid());

    return Transaction::create($extra + ['business_id' => $t->biz, 'location_id' => $local, 'type' => $tipo, 'status' => 'final',
        'payment_status' => 'due', 'contact_id' => $t->contato, 'invoice_no' => 'RCM-'.uniqid(), 'ref_no' => 'RCM-'.uniqid(),
        'transaction_date' => now()->toDateTimeString(), 'total_before_tax' => $total, 'final_total' => $total, 'created_by' => $t->eu->id]);
}

/** Roda o comando às 23:30 de cada dia e devolve quantas nasceram. */
function rcmRodar(object $t, string $comando, int $origemId, array $dias): int
{
    foreach ($dias as $dia) {
        $t->travelTo("{$dia} 23:30:00");
        $t->artisan($comando);
    }

    return DB::table('transactions')->where('recur_parent_id', $origemId)->count();
}

it('US-FIN-095 · venda recorrente nasce uma vez por ciclo, não toda noite', function (string $tipo, array $semVencer, string $vence) {
    $this->travelTo('2031-01-10 08:00:00');
    $v = rcmTransacao($this, 'sell', 100, ['is_recurring' => 1, 'recur_interval' => 1, 'recur_interval_type' => $tipo, 'recur_repetitions' => 0]);

    expect(rcmRodar($this, 'pos:generateSubscriptionInvoices', (int) $v->id, $semVencer))->toBe(0)
        ->and(rcmRodar($this, 'pos:generateSubscriptionInvoices', (int) $v->id, [$vence]))->toBe(1);

    // Conta à mão: 1 venda de 100,00 = 100,00 a receber. Segundo caminho: a soma das contas criadas.
    $aReceber = (float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')
        ->whereIn('origem_id', DB::table('transactions')->where('recur_parent_id', $v->id)->pluck('id'))->sum('valor_aberto');
    expect($aReceber)->toBe(100.0);

    if ($tipo === 'days') {
        return; // a diária nasce mesmo toda noite
    }

    // Na noite seguinte ao vencimento não nasce outra.
    $depois = \Carbon\Carbon::parse($vence)->addDay()->toDateString();
    expect(rcmRodar($this, 'pos:generateSubscriptionInvoices', (int) $v->id, [$depois]))->toBe(1);
})->with([
    'mensal' => ['months', ['2031-01-11', '2031-01-12', '2031-02-09'], '2031-02-10'],
    'anual' => ['years', ['2031-01-11', '2031-12-31'], '2032-01-10'],
    'a cada dia' => ['days', [], '2031-01-11'],
]);

it('US-FIN-095 · despesa fixa mensal nasce uma vez por mês', function () {
    $this->travelTo('2031-01-10 08:00:00');
    $d = rcmTransacao($this, 'expense', 80, ['is_recurring' => 1, 'recur_interval' => 1, 'recur_interval_type' => 'months', 'recur_repetitions' => 0]);

    expect(rcmRodar($this, 'pos:generateRecurringExpense', (int) $d->id, ['2031-01-11', '2031-01-12']))->toBe(0)
        ->and(rcmRodar($this, 'pos:generateRecurringExpense', (int) $d->id, ['2031-02-10', '2031-02-11']))->toBe(1);
});

it('US-FIN-095 · transferência e depósito só mexem em conta da própria empresa', function () {
    [$a, $b, $fora] = [rcmConta($this->biz), rcmConta($this->biz), rcmConta($this->vizinha)];
    $quando = now()->format('d/m/Y H:i');

    $this->post('/account/fund-transfer', ['amount' => '500,00', 'from_account' => $fora, 'to_account' => $a, 'operation_date' => $quando]);
    $this->post('/account/fund-transfer', ['amount' => '500,00', 'from_account' => $a, 'to_account' => $fora, 'operation_date' => $quando]);
    $this->post('/account/deposit', ['amount' => '700,00', 'account_id' => $a, 'from_account' => $fora, 'operation_date' => $quando]);
    expect([rcmSaldo($a), rcmSaldo($fora)])->toBe([0.0, 0.0]);

    // A transferência própria segue funcionando, e o que sai de uma entra na outra.
    $this->post('/account/fund-transfer', ['amount' => '1.234,56', 'from_account' => $a, 'to_account' => $b, 'operation_date' => $quando]);
    expect([rcmSaldo($a), rcmSaldo($b)])->toBe([-1234.56, 1234.56]);

    // Depósito com origem própria: 100,00 saem de b e entram em a.
    $this->post('/account/deposit', ['amount' => '100,00', 'account_id' => $a, 'from_account' => $b, 'operation_date' => $quando]);
    expect([rcmSaldo($a), rcmSaldo($b)])->toBe([-1134.56, 1134.56]);

    // Editar a transferência não leva a outra perna para fora.
    $id = DB::table('account_transactions')->where('account_id', $a)->where('sub_type', 'fund_transfer')->value('id');
    $this->post("/account/update-account-transaction/{$id}", ['amount' => '1.234,56', 'account_id' => $a, 'to_account' => $fora, 'operation_date' => $quando]);
    expect(rcmSaldo($fora))->toBe(0.0)->and(rcmSaldo($b))->toBe(1134.56);
});

it('US-FIN-095 · receber e editar recebimento recusam conta de fora da empresa', function () {
    [$minha, $fora] = [rcmConta($this->biz), rcmConta($this->vizinha)];
    $venda = rcmTransacao($this, 'sell', 100);
    $corpo = ['amount' => '40,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')];

    $this->post('/payments', $corpo + ['transaction_id' => $venda->id, 'account_id' => $fora]);
    expect(rcmSaldo($fora))->toBe(0.0)->and(DB::table('transaction_payments')->where('transaction_id', $venda->id)->count())->toBe(0);

    $this->post('/payments', $corpo + ['transaction_id' => $venda->id, 'account_id' => $minha]);
    expect(rcmSaldo($minha))->toBe(40.0);

    $pagamento = DB::table('transaction_payments')->where('transaction_id', $venda->id)->value('id');
    $this->put("/payments/{$pagamento}", $corpo + ['account_id' => $fora]);
    expect(rcmSaldo($fora))->toBe(0.0)->and(rcmSaldo($minha))->toBe(40.0);

    $this->post('/payments/pay-contact-due', $corpo + ['contact_id' => $this->contato, 'due_payment_type' => 'sell', 'account_id' => $fora]);
    expect(rcmSaldo($fora))->toBe(0.0);
});

it('US-FIN-095 · o extrato importado não aponta para conta de fora da empresa', function () {
    $contaFora = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->vizinha, 'account_id' => rcmConta($this->vizinha),
        'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1', 'beneficiario_documento' => '0', 'beneficiario_razao_social' => 'T',
        'created_at' => now(), 'updated_at' => now()]);
    $ofx = UploadedFile::fake()->createWithContent('e.ofx',
        '<OFX><STMTTRN><TRNTYPE>CREDIT<DTPOSTED>20310110<TRNAMT>50.00<FITID>RCM'.uniqid().'<MEMO>X</STMTTRN></OFX>');

    $this->post('/financeiro/conciliacao/upload', ['arquivo' => $ofx, 'conta_bancaria_id' => $contaFora])->assertSessionHasErrors('conta_bancaria_id');
    expect(DB::table('fin_bank_statement_lines')->where('conta_bancaria_id', $contaFora)->count())->toBe(0);
});

it('US-FIN-095 · no dia 31 o mês escolhido no resultado é o mês mostrado', function () {
    $plano = (int) DB::table('fin_planos_conta')->insertGetId(['business_id' => $this->biz, 'codigo' => '3.1.01.991', 'nome' => 'Receita RCM',
        'tipo' => 'receita', 'nivel' => 4, 'natureza' => 'credito', 'aceita_lancamento' => 1, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['2031-11-15' => 1000, '2031-12-10' => 7] as $dia => $valor) {
        DB::table('fin_titulos')->insert(['business_id' => $this->biz, 'numero' => 'RCM-'.uniqid(), 'tipo' => 'receber', 'status' => 'aberto',
            'cliente_descricao' => 'RCM', 'valor_total' => $valor, 'valor_aberto' => $valor, 'moeda' => 'BRL', 'emissao' => $dia, 'vencimento' => $dia,
            'competencia_mes' => substr($dia, 0, 7), 'plano_conta_id' => $plano, 'origem' => 'manual', 'created_by' => $this->eu->id,
            'created_at' => now(), 'updated_at' => now()]);
    }

    $receita = function (string $hoje): float {
        $this->travelTo("{$hoje} 10:00:00");
        $dre = app(DreService::class)->montar($this->biz, 'mes', '2031-11');

        return (float) collect($dre['linhas'] ?? [])->firstWhere('label', 'Receita operacional bruta')['v'];
    };

    // O mesmo novembro, visto num dia 15 e num dia 31.
    expect($receita('2031-12-15'))->toBe($receita('2031-12-31'))->and($receita('2031-12-31'))->toBe(1000.0);
});
