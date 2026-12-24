<?php

declare(strict_types=1);

use App\Services\Contas\ContasDoNucleo;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

/**
 * US-FIN-098 — a projeção do caixa parte do dinheiro que a empresa tem e não esquece o que já venceu.
 *
 * Pelas rotas das telas Contas bancárias e Fluxo de caixa. Empresa 98 (própria) e 99 (vizinha), fictícias.
 * Os números são a diferença para o que a base de teste já tinha.
 *
 * @covers-us US-FIN-098
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requer MySQL (schema fin_*).');
    }
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    Carbon::setTestNow('2031-03-20 10:00:00');
    CarbonImmutable::setTestNow('2031-03-20 10:00:00');
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    $this->eu = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_bancarias.manage', 'access_all_locations'], $this->seededTenant());
    $this->actingAs($this->eu);
    DB::table('currencies')->where('id', DB::table('business')->where('id', $this->biz)->value('currency_id'))
        ->update(['thousand_separator' => '.', 'decimal_separator' => ',']);
    $this->antes = fsvFluxo($this);
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

function fsvFluxo(object $t): array
{
    $manifesto = public_path('build-inertia/manifest.json');
    $r = $t->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1',
        'X-Inertia-Partial-Data' => 'saldo_hoje,saldo_30d,pior_dia,conta,dias', 'X-Inertia-Partial-Component' => 'Financeiro/Fluxo/Index'])
        ->get('/financeiro/fluxo')->assertOk();
    $t->flushHeaders();

    return $r->json('props');
}

function fsvContaNova(object $t, string $nome, string $abertura): int
{
    $t->post('/financeiro/contas-bancarias', ['name' => $nome, 'opening_balance' => $abertura])->assertRedirect();

    return (int) DB::table('accounts')->where('business_id', $t->biz)->where('name', $nome)->value('id');
}

function fsvTitulo(object $t, int $biz, string $tipo, float $aberto, string $vence, string $status = 'aberto'): void
{
    DB::table('fin_titulos')->insert(['business_id' => $biz, 'numero' => 'FSV-'.substr(uniqid(), -8), 'tipo' => $tipo, 'status' => $status,
        'cliente_descricao' => 'FSV', 'valor_total' => max($aberto, 1), 'valor_aberto' => $aberto, 'emissao' => '2031-01-01', 'vencimento' => $vence,
        'competencia_mes' => substr($vence, 0, 7), 'origem' => 'manual', 'created_by' => $t->eu->id, 'created_at' => now(), 'updated_at' => now()]);
}

it('US-FIN-098 · o saldo de abertura da conta entra no saldo de hoje, e o do banco vale quando existe', function () {
    // Conta só do núcleo: 1.500,00 - 200,00 = 1.300,00.
    $a = fsvContaNova($this, 'FSV caixa', '1.500,00');
    DB::table('account_transactions')->insert([
        ['account_id' => $a, 'type' => 'debit', 'amount' => 200, 'operation_date' => now(), 'created_by' => $this->eu->id, 'deleted_at' => null],
        ['account_id' => $a, 'type' => 'credit', 'amount' => 777, 'operation_date' => now(), 'created_by' => $this->eu->id, 'deleted_at' => now()],
    ]);
    // Conta com saldo do banco: 400,00. Os 50,00 de abertura do núcleo não somam por cima.
    $b = fsvContaNova($this, 'FSV banco', '50,00');
    DB::table('fin_contas_bancarias')->insert(['business_id' => $this->biz, 'account_id' => $b, 'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1',
        'beneficiario_documento' => '0', 'beneficiario_razao_social' => 'FSV', 'saldo_cached' => 400]);
    // Encerrada e de outra empresa: fora.
    DB::table('accounts')->where('id', fsvContaNova($this, 'FSV encerrada', '9.000,00'))->update(['is_closed' => 1]);
    $alheia = DB::table('accounts')->insertGetId(['business_id' => $this->vizinha, 'name' => 'FSV 99', 'account_number' => '1']);
    DB::table('account_transactions')->insert(['account_id' => $alheia, 'type' => 'credit', 'amount' => 8000, 'operation_date' => now(), 'created_by' => $this->eu->id]);

    $d = fsvFluxo($this);
    // 1.300,00 + 400,00 = 1.700,00, hoje e daqui a 30 dias (nenhum título novo).
    expect(round($d['saldo_hoje'] - $this->antes['saldo_hoje'], 2))->toBe(1700.0)
        ->and(round($d['saldo_30d'] - $this->antes['saldo_30d'], 2))->toBe(1700.0)
        ->and($d['conta'])->not->toBe('Sem conta cadastrada');

    // Segundo caminho: o saldo da conta do núcleo é o que a tela Contas bancárias mostra.
    $daTela = app(ContasDoNucleo::class)->consulta($this->biz, $this->eu)->where('accounts.id', $a)->groupBy('accounts.id')->first();
    expect((float) $daTela->getAttribute('balance'))->toBe(1300.0);
});

it('US-FIN-098 · o que venceu e segue aberto entra hoje, em linha própria, um total por lado', function () {
    // A pagar vencido: 9.000,00 + 500,00 (o que falta do parcial) = 9.500,00. A receber vencido: 2.000,00.
    fsvTitulo($this, $this->biz, 'pagar', 9000, '2031-03-19');
    fsvTitulo($this, $this->biz, 'pagar', 500, '2030-12-01', 'parcial');
    fsvTitulo($this, $this->biz, 'receber', 2000, '2031-03-01');
    // Vence hoje: entra como sempre entrou, com a linha dele. Pago, cancelado e de outra empresa: fora.
    fsvTitulo($this, $this->biz, 'receber', 100, '2031-03-20');
    fsvTitulo($this, $this->biz, 'pagar', 0, '2031-03-19', 'quitado');
    fsvTitulo($this, $this->biz, 'pagar', 7000, '2031-03-19', 'cancelado');
    fsvTitulo($this, $this->vizinha, 'pagar', 6000, '2031-03-19');

    $d = fsvFluxo($this);
    $hoje = fn (array $f) => collect($f['dias'])->firstWhere('is_today', true);
    $vencidos = collect($hoje($d)['eventos'])->where('descricao', 'Vencidos em aberto')->pluck('valor', 'kind');

    expect($vencidos->all())->toEqual(['receivable' => 2000, 'payable' => 9500])
        // Hoje e daqui a 30 dias: 2.000,00 + 100,00 - 9.500,00 = -7.400,00.
        ->and(round($hoje($d)['saldo_acumulado'] - $hoje($this->antes)['saldo_acumulado'], 2))->toBe(-7400.0)
        ->and(round($d['saldo_30d'] - $this->antes['saldo_30d'], 2))->toBe(-7400.0)
        ->and(round($d['pior_dia']['saldo'] - $this->antes['pior_dia']['saldo'], 2))->toBe(-7400.0)
        ->and($d['saldo_hoje'])->toEqual($this->antes['saldo_hoje'])
        // O passado do gráfico não muda: o vencido não aconteceu ontem.
        ->and(collect($d['dias'])->where('is_past', true)->pluck('saldo_acumulado')->all())
        ->toEqual(collect($this->antes['dias'])->where('is_past', true)->pluck('saldo_acumulado')->all());
});
