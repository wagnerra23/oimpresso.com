<?php

declare(strict_types=1);

// US-FIN-109 · cada venda, compra e despesa do mês chegou à DRE? Só leitura.

use App\Tenancy\ContextoEmpresa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\ConferenciaDaDre;
use Modules\Financeiro\Services\DreService;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * @covers-us US-FIN-109
 *
 * Mês 2099-05, tenant 98 (ADR 0358). Conta à mão das vendas:
 *
 *   V1  1.000,00 com conta ............................ chegou           na DRE 1.000,00
 *   V2    300,00 paga, conta cancelada ................ paga_cancelada   0
 *   V3    120,00 paga, sem conta ...................... sem_titulo       0
 *   V4    500,00 com conta no mês seguinte ............ outro_mes        0
 *   V5    200,00 com conta de 180,00 .................. valor_diferente  180,00
 *   V6    150,00 com conta sem plano .................. fora_do_resultado 0
 *   V7     90,00 com conta num plano de despesa ....... linha_errada     90,00
 *   V8     80,00 paga no caixa fechado (CX) ........... pelo_caixa       80,00
 *   V9    100,00 em duas partes (40 + 60) ............. chegou           100,00
 *   V10   110,00 migrada do sistema antigo ............ chegou           110,00
 *   desfeita 400,00 · rascunho 70,00 · bonificada 60,00: não são esperadas
 *
 *   lançado = 2.650,00 · na DRE = 1.560,00 · diferença = 1.090,00 · 10 vendas
 *
 * Compra recebida 250,00 e despesa 50,00 com conta: chegaram. Devolução de venda 30,00 com conta: chegou.
 * Devolução de compra 20,00 sem conta: não chegou.
 *
 * Segundo caminho, pela própria DRE:
 *   receita bruta = 1.000 + 180 + 80 + 100 + 110 = 1.470,00 (= 1.560 − os 90 da linha errada)
 *   resultado     = 1.470 − 30 − (250 + 50 + 90) = 1.050,00
 */
const CDD_MES = '2099-05';

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasColumn('fin_titulos', 'origem_chave')) {
        $this->markTestSkipped('Usa o schema MySQL do Financeiro.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    $this->uid = (int) DB::table('business')->where('id', $this->biz)->value('owner_id');

    $this->plano = fn (int $biz, string $tipo, string $linha) => (int) DB::table('fin_planos_conta')->insertGetId([
        'business_id' => $biz, 'codigo' => '9.'.substr(uniqid(), -8), 'nome' => "CDD {$linha}", 'tipo' => $tipo, 'nivel' => 4,
        'natureza' => $tipo === 'receita' ? 'credito' : 'debito', 'aceita_lancamento' => true, 'protegido' => false, 'ativo' => true,
        'dre_linha' => $linha, 'created_at' => now(), 'updated_at' => now()]);
    $this->operacao = fn (string $tipo, float $total, array $mais = [], ?int $biz = null) => (int) DB::table('transactions')->insertGetId(array_merge([
        'business_id' => $biz ?? $this->biz, 'location_id' => EstoqueFixture::locationId($biz ?? $this->biz), 'type' => $tipo,
        'status' => $tipo === 'purchase' ? 'received' : 'final', 'payment_status' => 'paid', 'transaction_date' => CDD_MES.'-31 23:30:00',
        'final_total' => $total, 'total_before_tax' => $total, 'created_by' => $this->uid, 'essentials_duration' => 0,
        'invoice_no' => 'CDD-'.uniqid(), 'created_at' => now(), 'updated_at' => now()], $mais));
    $this->conta = fn (string $origem, ?int $origemId, float $valor, ?int $plano, array $mais = []) => (int) DB::table('fin_titulos')->insertGetId(array_merge([
        'business_id' => $this->biz, 'numero' => 'CDD-'.uniqid(), 'tipo' => in_array($origem, ['compra', 'despesa'], true) ? 'pagar' : 'receber',
        'status' => 'aberto', 'cliente_descricao' => 'CDD', 'valor_total' => $valor, 'valor_aberto' => $valor, 'moeda' => 'BRL',
        'emissao' => CDD_MES.'-31', 'vencimento' => CDD_MES.'-31', 'competencia_mes' => CDD_MES, 'origem' => $origem, 'origem_id' => $origemId,
        'plano_conta_id' => $plano, 'created_by' => $this->uid, 'created_at' => now(), 'updated_at' => now()], $mais));
    /** Caixa fechado com uma linha da venda e o título CX dele. */
    $this->caixa = function (int $venda, float $valor): int {
        $caixa = (int) DB::table('cash_registers')->insertGetId(['business_id' => $this->biz, 'user_id' => $this->uid, 'status' => 'close',
            'closed_at' => CDD_MES.'-31 23:59:00', 'closing_amount' => $valor, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('cash_register_transactions')->insert(['cash_register_id' => $caixa, 'amount' => $valor, 'pay_method' => 'cash', 'type' => 'credit',
            'transaction_type' => 'sell', 'transaction_id' => $venda, 'created_at' => now(), 'updated_at' => now()]);

        return ($this->conta)('caixa', $caixa, $valor, $this->receita, ['status' => 'quitado', 'valor_aberto' => 0]);
    };
    $this->conferir = fn (?int $biz = null) => app(ContextoEmpresa::class)->comEmpresa($biz ?? $this->biz,
        fn () => app(ConferenciaDaDre::class)->mes($biz ?? $this->biz, CDD_MES));

    $this->receita = ($this->plano)($this->biz, 'receita', 'receita_bruta');
    $this->despesa = ($this->plano)($this->biz, 'despesa', 'despesas');
    $this->deducao = ($this->plano)($this->biz, 'receita', 'deducoes');
});

/** Monta o mês do cabeçalho. */
function cddMes(object $t): void
{
    ($t->conta)('venda', ($t->operacao)('sell', 1000), 1000, $t->receita);
    ($t->conta)('venda', ($t->operacao)('sell', 300), 300, $t->receita, ['status' => 'cancelado', 'valor_aberto' => 0]);
    ($t->operacao)('sell', 120);
    ($t->conta)('venda', ($t->operacao)('sell', 500), 500, $t->receita, ['competencia_mes' => '2099-06']);
    ($t->conta)('venda', ($t->operacao)('sell', 200), 180, $t->receita);
    ($t->conta)('venda', ($t->operacao)('sell', 150), 150, null);
    ($t->conta)('venda', ($t->operacao)('sell', 90), 90, $t->despesa);
    ($t->caixa)(($t->operacao)('sell', 80), 80);
    $pai = ($t->conta)('venda', ($t->operacao)('sell', 100), 40, $t->receita);
    ($t->conta)('manual', null, 60, $t->receita, ['titulo_pai_id' => $pai]);
    ($t->conta)('manual', null, 110, $t->receita, ['metadata' => json_encode(['transaction_id_resolved' => ($t->operacao)('sell', 110)])]);

    ($t->operacao)('sell', 400, ['cancelled_at' => CDD_MES.'-31 23:50:00']);
    ($t->operacao)('sell', 70, ['status' => 'draft']);
    ($t->operacao)('sell', 60, ['sub_type' => App\Transaction::SUB_TYPE_BONIFICACAO]);

    ($t->conta)('compra', ($t->operacao)('purchase', 250), 250, $t->despesa);
    ($t->conta)('despesa', ($t->operacao)('expense', 50), 50, $t->despesa);
    $devolucao = ($t->operacao)('sell_return', 30);
    ($t->conta)('manual', null, 30, $t->deducao, ['tipo' => 'pagar', 'origem_chave' => "devolucao_venda_sr:{$devolucao}"]);
    ($t->operacao)('purchase_return', 20);
}

it('US-FIN-109 · o quadro bate com a conta à mão, com uma causa por venda', function () {
    cddMes($this);
    $q = ($this->conferir)();
    $v = $q['operacoes']['sell'];

    expect([$v['qtd'], $v['esperado'], $v['na_dre'], $v['falta']])->toBe([10, 2650.0, 1560.0, 1090.0]);
    $causas = array_map(fn (array $s) => [$s['qtd'], $s['valor']], $v['situacoes']);
    ksort($causas);
    expect($causas)->toBe([
        'chegou' => [3, 1210.0], 'fora_do_resultado' => [1, 150.0], 'linha_errada' => [1, 90.0], 'outro_mes' => [1, 500.0],
        'paga_cancelada' => [1, 300.0], 'pelo_caixa' => [1, 80.0], 'sem_titulo' => [1, 120.0], 'valor_diferente' => [1, 200.0],
    ]);

    foreach (['purchase' => 250.0, 'expense' => 50.0, 'sell_return' => 30.0] as $tipo => $valor) {
        expect([$q['operacoes'][$tipo]['na_dre'], array_keys($q['operacoes'][$tipo]['situacoes'])])->toBe([$valor, ['chegou']]);
    }
    expect(array_keys($q['operacoes']['purchase_return']['situacoes']))->toBe(['sem_titulo']);
    expect($q['sobras'])->toBe([])->and(ConferenciaDaDre::temDivergencia($q))->toBeTrue();
});

it('US-FIN-109 · segundo caminho: o que a conferência diz que está na DRE é o que a DRE mostra', function () {
    cddMes($this);
    $linhas = collect(app(ContextoEmpresa::class)->comEmpresa($this->biz, fn () => app(DreService::class)->montar($this->biz, 'mes', CDD_MES)['linhas']))->keyBy('label');
    $ops = ($this->conferir)()['operacoes'];
    $receita = $ops['sell']['na_dre'] - $ops['sell']['situacoes']['linha_errada']['valor'];

    expect(round((float) $linhas['Receita operacional bruta']['v'], 2))->toBe(1470.0)->and($receita)->toBe(1470.0);
    expect(round((float) $linhas['Resultado operacional']['v'], 2))->toBe(1050.0);
});

it('US-FIN-109 · mês em que tudo chegou confere', function () {
    ($this->conta)('venda', ($this->operacao)('sell', 1000), 1000, $this->receita);
    ($this->caixa)(($this->operacao)('sell', 80), 80);
    $q = ($this->conferir)();

    expect(ConferenciaDaDre::temDivergencia($q))->toBeFalse()->and($q['operacoes']['sell']['falta'])->toBe(0.0);
});

it('US-FIN-109 · acusa o que a DRE conta a mais', function () {
    $desfeita = ($this->conta)('venda', ($this->operacao)('sell', 400, ['cancelled_at' => CDD_MES.'-31 23:50:00']), 400, $this->receita);
    $pedida = ($this->conta)('compra', ($this->operacao)('purchase', 70, ['status' => 'ordered']), 70, $this->despesa);
    // A venda entrou no fechamento do caixa e depois ganhou conta própria.
    $venda = ($this->operacao)('sell', 80);
    $cx = ($this->caixa)($venda, 80);
    ($this->conta)('venda', $venda, 80, $this->receita);

    expect(($this->conferir)()['sobras'])->toBe([
        'operacao_sem_valor' => ['qtd' => 1, 'valor' => 400.0, 'exemplos' => [$desfeita]],
        'compra_nao_recebida' => ['qtd' => 1, 'valor' => 70.0, 'exemplos' => [$pedida]],
        'venda_e_caixa' => ['qtd' => 1, 'valor' => 80.0, 'exemplos' => [$cx]],
    ]);
});

it('US-FIN-109 · Tier 0: uma empresa não vê a operação nem a conta da outra', function () {
    cddMes($this);
    expect(($this->conferir)($this->outra)['operacoes'])->toBe([]);

    // Conta da 98 apontando para a venda da 99 não faz a venda da 99 "chegar".
    $alheia = ($this->operacao)('sell', 700, [], $this->outra);
    ($this->conta)('venda', $alheia, 700, $this->receita);
    $q = ($this->conferir)($this->outra);

    expect(array_keys($q['operacoes']['sell']['situacoes']))->toBe(['sem_titulo'])->and($q['origens'])->toBe([]);
});

it('US-FIN-109 · só leitura: o comando não grava nada e não expõe valor fora do terminal', function () {
    cddMes($this);
    $escritas = [];
    DB::listen(function ($q) use (&$escritas) {
        if (preg_match('/^\s*(insert|update|delete|replace|alter|create|drop|truncate)\b/i', $q->sql)) {
            $escritas[] = $q->sql;
        }
    });

    $codigo = Artisan::call('financeiro:conferir-dre', ['--business' => $this->biz, '--de' => CDD_MES]);
    $saida = Artisan::output();

    expect($escritas)->toBe([])->and($codigo)->toBe(0);
    foreach (['há diferença', '2.650,00', '1.560,00', '1.090,00', 'Foi paga, e a conta no Financeiro foi cancelada'] as $trecho) {
        $this->assertStringContainsString($trecho, $saida, "a saída não mostra {$trecho}");
    }
});

it('US-FIN-109 · o comando recusa mês e empresa inválidos', function () {
    foreach ([['--de' => '2099-13'], ['--de' => '2099-05', '--ate' => '2099-04'], ['--business' => 'abc', '--de' => CDD_MES]] as $opcoes) {
        expect(Artisan::call('financeiro:conferir-dre', $opcoes))->toBe(1);
    }
});
