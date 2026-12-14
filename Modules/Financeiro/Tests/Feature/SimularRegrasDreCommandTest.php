<?php

declare(strict_types=1);

// ADR 0482 · D-G6 — simulação das regras D4, D2 e D3 na DRE. Só leitura.

use App\Tenancy\ContextoEmpresa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\Simulacao\SimuladorRegrasDre;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Mês 2099-03, tenant 98 (ADR 0358), sem nenhum outro título. Conta à mão do resultado operacional:
 *
 *   T1 receber 1.000,00 com plano de receita ...... entra hoje
 *   T2 receber   200,00 sem plano ................. fora hoje; +D4 entra como receita a classificar
 *   T3 pagar      50,00 sem plano ................. fora hoje; +D4 entra como despesa a classificar
 *   T4 receber    80,00 sem plano, origem caixa ... fora hoje; +D4 entra; +D3 sai
 *   V1 venda paga 300,00, título CANCELADO ........ +D2 entra (a venda não foi desfeita)
 *   V2 venda paga 120,00 sem título ............... +D2 entra
 *   V3 venda a prazo 777,00, título cancelado ..... fica fora: não está paga
 *   V4 venda paga 400,00 DESFEITA, título cancelado  fica fora: a operação foi desfeita (cancelled_at)
 *   99: título receber 5.000,00 com plano ......... nunca entra (outra empresa)
 *
 *   hoje = 1.000,00
 *   +D4  = 1.000 + 200 − 50 + 80 = 1.230,00
 *   +D2  = 1.230 + 300 + 120     = 1.650,00
 *   +D3  = 1.650 − 80            = 1.570,00
 */
const SRD_MES = '2099-03';

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasColumn('fin_titulos', 'competencia_mes')) {
        $this->markTestSkipped('Usa o schema MySQL do Financeiro.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    $this->uid = (int) DB::table('business')->where('id', $this->biz)->value('owner_id');

    $this->plano = fn (int $biz) => (int) DB::table('fin_planos_conta')->insertGetId([
        'business_id' => $biz, 'codigo' => '3.1.01.'.substr(uniqid(), -6), 'nome' => 'SRD receita', 'tipo' => 'receita', 'nivel' => 4,
        'natureza' => 'credito', 'aceita_lancamento' => true, 'protegido' => false, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
    $this->titulo = fn (int $biz, string $tipo, float $valor, ?int $plano, string $status = 'aberto', string $origem = 'manual', ?int $origemId = null) =>
        DB::table('fin_titulos')->insertGetId([
            'business_id' => $biz, 'numero' => 'SRD-'.uniqid(), 'tipo' => $tipo, 'status' => $status, 'cliente_descricao' => 'SRD',
            'valor_total' => $valor, 'valor_aberto' => $status === 'aberto' ? $valor : 0, 'moeda' => 'BRL',
            'emissao' => SRD_MES.'-10', 'vencimento' => SRD_MES.'-10', 'competencia_mes' => SRD_MES, 'origem' => $origem,
            'origem_id' => $origemId, 'plano_conta_id' => $plano, 'created_by' => $this->uid, 'created_at' => now(), 'updated_at' => now()]);
    $this->venda = fn (float $total, string $pagamento) => DB::table('transactions')->insertGetId([
        'business_id' => $this->biz, 'location_id' => EstoqueFixture::locationId($this->biz), 'type' => 'sell', 'status' => 'final',
        'payment_status' => $pagamento, 'transaction_date' => SRD_MES.'-10 10:00:00', 'final_total' => $total, 'total_before_tax' => $total,
        'created_by' => $this->uid, 'essentials_duration' => 0, 'invoice_no' => 'SRD-'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);

    ($this->titulo)($this->biz, 'receber', 1000, ($this->plano)($this->biz));
    ($this->titulo)($this->biz, 'receber', 200, null);
    ($this->titulo)($this->biz, 'pagar', 50, null);
    ($this->titulo)($this->biz, 'receber', 80, null, 'quitado', 'caixa');
    ($this->titulo)($this->biz, 'receber', 300, null, 'cancelado', 'venda', ($this->venda)(300, 'paid'));
    ($this->venda)(120, 'paid');
    ($this->titulo)($this->biz, 'receber', 777, null, 'cancelado', 'venda', ($this->venda)(777, 'due'));
    $desfeita = ($this->venda)(400, 'paid');
    DB::table('transactions')->where('id', $desfeita)->update(['cancelled_at' => SRD_MES.'-11 09:00:00']);
    ($this->titulo)($this->biz, 'receber', 400, null, 'cancelado', 'venda', $desfeita);
    ($this->titulo)($this->outra, 'receber', 5000, ($this->plano)($this->outra));
});

it('D-G6 · os quatro cenários batem com a conta à mão, e o "hoje" bate com a DRE oficial', function () {
    $m = app(ContextoEmpresa::class)->comEmpresa($this->biz,
        fn () => app(SimuladorRegrasDre::class)->simularMes($this->biz, SRD_MES));

    expect([$m['hoje'], $m['d4'], $m['d2'], $m['d3']])->toBe([1000.0, 1230.0, 1650.0, 1570.0]);
    expect($m['dre_oficial'])->toBe(1000.0)->and($m['confere'])->toBeTrue();
    expect($m['contagem'])->toBe(['sem_plano' => 3, 'pago_cancelado' => 1, 'pago_sem_titulo' => 1, 'caixa' => 1]);
});

it('D-G6 · só leitura: nenhum INSERT, UPDATE ou DELETE durante a simulação', function () {
    $escritas = [];
    DB::listen(function ($q) use (&$escritas) {
        if (preg_match('/^\s*(insert|update|delete|replace|alter|create|drop|truncate)\b/i', $q->sql)) {
            $escritas[] = $q->sql;
        }
    });

    app(ContextoEmpresa::class)->comEmpresa($this->biz, fn () => app(SimuladorRegrasDre::class)->simularMes($this->biz, SRD_MES));

    expect($escritas)->toBe([]);
});

it('D-G6 · a empresa 99 só vê o título dela', function () {
    $m = app(ContextoEmpresa::class)->comEmpresa($this->outra,
        fn () => app(SimuladorRegrasDre::class)->simularMes($this->outra, SRD_MES));

    expect([$m['hoje'], $m['d4'], $m['d2'], $m['d3']])->toBe([5000.0, 5000.0, 5000.0, 5000.0]);
});

it('D-G6 · o comando exige empresa e --dry-run, e mostra o antes → depois', function () {
    expect(Artisan::call('financeiro:simular-regras-dre', ['--de' => SRD_MES, '--dry-run' => true]))->toBe(1);
    expect(Artisan::call('financeiro:simular-regras-dre', ['--business' => $this->biz, '--de' => SRD_MES]))->toBe(1);
    expect(Artisan::call('financeiro:simular-regras-dre', ['--business' => $this->biz, '--de' => '2099-13', '--dry-run' => true]))->toBe(1);

    $codigo = Artisan::call('financeiro:simular-regras-dre', ['--business' => $this->biz, '--de' => SRD_MES, '--dry-run' => true]);
    $saida = Artisan::output();

    expect($codigo)->toBe(0);
    foreach (['1.000,00', '1.230,00', '1.650,00', '1.570,00'] as $valor) {
        $this->assertStringContainsString($valor, $saida, "a saída não mostra {$valor}");
    }
});

it('D-G6 · no máximo 36 meses', function () {
    expect(SimuladorRegrasDre::meses('2096-01', '2099-12'))->toHaveCount(36)
        ->and(SimuladorRegrasDre::meses('2099-11', '2100-02'))->toBe(['2099-11', '2099-12', '2100-01', '2100-02']);
});
