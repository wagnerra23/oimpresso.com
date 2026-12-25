<?php

declare(strict_types=1);

use App\Transaction;
use App\TransactionPayment;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Financeiro\Http\Controllers\DashboardController;
use Modules\Financeiro\Http\Controllers\ImpostosController;
use Modules\Financeiro\Http\Controllers\UnificadoController;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\DreService;
use Modules\Financeiro\Services\ExportacaoContabilService;
use Modules\Financeiro\Services\FluxoRealizadoService;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Baixa por desconto concedido (decisão [W] 2026-12-22) — REGRA MESTRE DE VALOR: cada número sai de
 * dois caminhos. Casos UC-FDC-01..04 em resources/js/Pages/Financeiro/Unificado/Index.casos.md.
 *
 * Cenário à mão, empresa 98, julho/2032 (relógio parado em 2032-07-20):
 *   D  título a receber 100,00, quitado por baixa `pix` 60,00 + baixa `desconto` 40,00 em 2032-07-10
 *      → recebido, Dashboard, fluxo realizado e DAS andam 60,00 (o desconto não é dinheiro);
 *      a DRE de 2032-07 mostra "Descontos concedidos" −40,00 em (−) Deduções.
 *   empresa 99: desconto 7,00 em 2032-07-10 → só na DRE da 99, nunca na 98.
 *   comando: venda de 230,71 paga com 230,70 → a sobra de 0,01 vira desconto, título quitado e venda paga.
 *
 * Esperado em DELTA antes→depois (o CT 100 não limpa a base entre runs). Tenant 98 (seededTenant,
 * ADR 0358) × 99 (seededSupportClientTenant). NUNCA biz=1 nem 4. Limpeza = rollback.
 * ⚠️ SKIP em SQLite: leia as assertions (LC-13).
 */
const BPD_MES = '2032-07';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: fixture usa o schema MySQL do Financeiro (enum meio_pagamento).');
    }
    if (! Schema::hasTable('fin_titulo_baixas') || ! Schema::hasColumn('fin_titulos', 'deleted_at')) {
        $this->markTestSkipped('fin_titulo_baixas/fin_titulos ausentes — rode migrate.');
    }
    Carbon::setTestNow(Carbon::parse(BPD_MES.'-20 10:00:00'));
    \Carbon\CarbonImmutable::setTestNow(Carbon::parse(BPD_MES.'-20 10:00:00'));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->user = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant());
    $this->dono99 = (int) DB::table('business')->where('id', $this->b99)->value('owner_id');
    session(['user.business_id' => $this->b98, 'business.id' => $this->b98]);
});

afterEach(function () {
    Carbon::setTestNow();
    \Carbon\CarbonImmutable::setTestNow();
});

function bpdTitulo(int $biz, int $user, string $venc, string $valor): array
{
    $numero = 'BPD'.substr(uniqid(), -9);
    $id = (int) DB::table('fin_titulos')->insertGetId(['business_id' => $biz, 'numero' => $numero,
        'tipo' => 'receber', 'status' => 'quitado', 'cliente_descricao' => 'fixture desconto concedido', 'valor_total' => $valor,
        'valor_aberto' => '0.0000', 'moeda' => 'BRL', 'emissao' => $venc, 'vencimento' => $venc,
        'competencia_mes' => substr($venc, 0, 7), 'origem' => 'manual', 'created_by' => $user,
        'created_at' => now(), 'updated_at' => now()]);

    return [$id, $numero];
}

function bpdBaixa(int $biz, int $user, int $titulo, string $valor, string $data, string $meio): int
{
    return (int) DB::table('fin_titulo_baixas')->insertGetId(['business_id' => $biz, 'titulo_id' => $titulo,
        'conta_bancaria_id' => null, 'valor_baixa' => $valor, 'juros' => 0, 'multa' => 0, 'desconto' => 0,
        'data_baixa' => $data, 'meio_pagamento' => $meio, 'idempotency_key' => (string) Str::uuid(),
        'created_by' => $user, 'created_at' => now()]);
}

function bpdPrivado(string $classe, string $metodo, array $args): mixed
{
    $ref = new ReflectionClass($classe);
    $m = $ref->getMethod($metodo);
    $m->setAccessible(true);

    return $m->invokeArgs($ref->newInstanceWithoutConstructor(), $args);
}

function bpdLeitura(int $biz): array
{
    $ini = Carbon::parse(BPD_MES.'-01');
    $fim = Carbon::parse(BPD_MES.'-01')->endOfMonth();
    $kpis = bpdPrivado(UnificadoController::class, 'kpisCore', [$biz, $ini, $fim, 'pagamento']);
    $dash = bpdPrivado(DashboardController::class, 'calcularKpis', [$biz, BPD_MES.'-20', $ini->toDateString(), $fim->toDateString()]);
    $fluxo = collect(app(FluxoRealizadoService::class)->buscar($biz, 1)['meses'])->firstWhere('mes', BPD_MES);

    return [
        'kpis_recebido' => round((float) $kpis['recebido']['valor'], 2),
        'dash_recebido' => round((float) $dash['recebido_mes']['valor'], 2),
        'fluxo_entradas' => round((float) ($fluxo['entradas'] ?? 0), 2),
        'das_receita' => round((float) bpdPrivado(ImpostosController::class, 'receitaRecebidaMes', [$biz, $ini, $fim]), 2),
    ];
}

function bpdLinhaDre(int $biz, string $label): float
{
    $dre = app(DreService::class)->montar($biz, 'mes', BPD_MES);
    $linha = collect($dre['linhas'])->first(fn ($l) => ($l['label'] ?? '') === $label);

    return round((float) ($linha['v'] ?? 0), 2);
}

function bpdCenario(object $t): array
{
    $u = (int) $t->user->id;
    [$td, $numero] = bpdTitulo($t->b98, $u, BPD_MES.'-10', '100.0000');
    $pix = bpdBaixa($t->b98, $u, $td, '60.0000', BPD_MES.'-10', 'pix');
    $desc = bpdBaixa($t->b98, $u, $td, '40.0000', BPD_MES.'-10', TituloBaixa::MEIO_DESCONTO);
    [$t99] = bpdTitulo($t->b99, $t->dono99, BPD_MES.'-10', '7.0000');
    bpdBaixa($t->b99, $t->dono99, $t99, '7.0000', BPD_MES.'-10', TituloBaixa::MEIO_DESCONTO);

    return ['pix' => $pix, 'desconto' => $desc, 'numero' => $numero];
}

it('UC-FDC-02 desconto fica fora do caixa e do recebido, mas não entra na lista que a venda espelha', function () {
    // A venda conta o desconto como quitação (o cliente pagou o combinado): a lista espelhada fica igual.
    // US-FIN-104: o vale da troca quita a venda e também não é dinheiro novo.
    expect(TituloBaixa::MEIOS_SEM_CAIXA)->toBe(['compensacao', 'perda'])
        ->and(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::MEIOS_SEM_DINHEIRO)->toBe(TituloBaixa::MEIOS_SEM_CAIXA)
        ->and(TituloBaixa::MEIOS_FORA_DO_CAIXA)->toBe(['compensacao', 'perda', 'desconto', 'vale'])
        ->and(TituloBaixa::MEIOS_NAO_RECEBIDOS)->toBe(['perda', 'desconto', 'vale']);
    $q = TituloBaixa::semPerda(DB::table('fin_titulo_baixas'));
    expect($q->getBindings())->toBe(['perda', 'desconto', 'vale']);
});

it('UC-FDC-02 baixa por desconto fica fora de Recebido, Dashboard, Fluxo realizado e DAS; o pix conta', function () {
    $antes = bpdLeitura($this->b98);
    bpdCenario($this);
    $depois = bpdLeitura($this->b98);
    $delta = fn (string $k) => round($depois[$k] - $antes[$k], 2);

    // Só o pix 60,00. Se o desconto contasse como dinheiro, seriam 100,00.
    expect($delta('kpis_recebido'))->toBe(60.0)
        ->and($delta('dash_recebido'))->toBe(60.0)
        ->and($delta('fluxo_entradas'))->toBe(60.0)
        ->and($delta('das_receita'))->toBe(60.0);
});

it('UC-FDC-03 a DRE do mês mostra "Descontos concedidos" em Deduções só com o desconto da própria empresa', function () {
    $antes98 = bpdLinhaDre($this->b98, DreService::DESCONTOS_NOME);
    $antes99 = bpdLinhaDre($this->b99, DreService::DESCONTOS_NOME);
    $antesDed = bpdLinhaDre($this->b98, '(−) Deduções');
    bpdCenario($this);

    // Linha de dedução (sinal −): −40,00 na 98 (não −47,00), −7,00 na 99.
    expect(round(bpdLinhaDre($this->b98, DreService::DESCONTOS_NOME) - $antes98, 2))->toBe(-40.0)
        ->and(round(bpdLinhaDre($this->b99, DreService::DESCONTOS_NOME) - $antes99, 2))->toBe(-7.0)
        // Segundo caminho: o cabeçalho (−) Deduções anda o mesmo tanto.
        ->and(round(bpdLinhaDre($this->b98, '(−) Deduções') - $antesDed, 2))->toBe(-40.0);
});

it('UC-FDC-03 a exportação contábil não lança nem pede conta para o desconto; o pix segue no laço', function () {
    $c = bpdCenario($this);
    $r = app(ExportacaoContabilService::class)->lancamentos($this->b98, BPD_MES);

    $pendDesc = array_filter($r['pendencias'], fn ($p) => str_starts_with($p, 'baixa #'.$c['desconto'].' ('));
    $pendPix = array_filter($r['pendencias'], fn ($p) => str_starts_with($p, 'baixa #'.$c['pix'].' ('));

    expect($pendDesc)->toBe([])
        // Controle: a baixa pix (sem conta bancária na fixture) é lida e vira pendência.
        ->and($pendPix)->not->toBe([]);
});

/** Venda final a prazo paga com um valor redondo: o observer cria o título e a baixa do pagamento. */
function bpdVendaPagaComSobra(int $biz, int $local, int $user, float $total, float $pago): Transaction
{
    $tx = Transaction::create([
        'business_id' => $biz, 'location_id' => $local, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'pay_term_number' => 30, 'pay_term_type' => 'days', 'contact_id' => null,
        'invoice_no' => 'BPD-'.Str::random(8), 'transaction_date' => '2099-06-10 10:00:00',
        'total_before_tax' => $total, 'final_total' => $total, 'created_by' => $user,
    ]);
    TransactionPayment::create([
        'transaction_id' => $tx->id, 'business_id' => $biz, 'amount' => $pago, 'method' => 'bank_transfer',
        'paid_on' => '2099-06-20 10:00:00', 'created_by' => $user,
    ]);
    app(TransactionUtil::class)->updatePaymentStatus($tx->id, $tx->final_total);

    return $tx->fresh();
}

function bpdTituloDaVenda(Transaction $tx): Titulo
{
    // SUPERADMIN: leitura do teste por business_id explícito
    return Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $tx->business_id)
        ->where('origem', 'venda')->where('origem_id', $tx->id)->whereNull('parcela_numero')->firstOrFail();
}

function bpdBaixasDoTitulo(Titulo $t): \Illuminate\Support\Collection
{
    // SUPERADMIN: leitura do teste por business_id explícito
    return TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)
        ->where('business_id', $t->business_id)->where('titulo_id', $t->id)->get();
}

it('UC-FDC-01 comando abate a sobra de centavos como desconto: simula, grava só com --apply e não repete', function () {
    Carbon::setTestNow();
    \Carbon\CarbonImmutable::setTestNow();
    $local = EstoqueFixture::locationId($this->b98, '-BPD-'.uniqid());
    $user = EstoqueFixture::userId($this->b98);
    $tx = bpdVendaPagaComSobra($this->b98, $local, $user, 230.71, 230.70);
    $alta = bpdVendaPagaComSobra($this->b98, $local, $user, 100.00, 90.00);

    $titulo = bpdTituloDaVenda($tx);
    expect($tx->payment_status)->toBe('partial')
        ->and((float) $titulo->valor_aberto)->toBe(0.01);

    $args = ['--business' => $this->b98, '--transacao' => [$tx->id, $alta->id]];

    // Simulação: não grava nada.
    $this->artisan('financeiro:abater-sobra-como-desconto', $args)
        ->expectsOutputToContain('0 abatida(s)')->assertExitCode(0);
    expect(bpdBaixasDoTitulo(bpdTituloDaVenda($tx))->where('meio_pagamento', TituloBaixa::MEIO_DESCONTO))->toHaveCount(0);

    // --apply: 0,01 vira desconto na data do pagamento; a de 10,00 passa do limite e fica.
    $this->artisan('financeiro:abater-sobra-como-desconto', $args + ['--apply' => true])
        ->expectsOutputToContain('1 abatida(s)')->assertExitCode(0);
    $titulo = bpdTituloDaVenda($tx);
    $baixas = bpdBaixasDoTitulo($titulo);
    $desconto = $baixas->firstWhere('meio_pagamento', TituloBaixa::MEIO_DESCONTO);
    expect($titulo->status)->toBe('quitado')
        ->and((float) $titulo->valor_aberto)->toBe(0.0)
        // Segundo caminho: bruto − Σ baixas = 0.
        ->and(round((float) $titulo->valor_total - (float) $baixas->sum('valor_baixa'), 2))->toBe(0.0)
        ->and((float) $desconto->valor_baixa)->toBe(0.01)
        ->and($desconto->data_baixa->toDateString())->toBe('2099-06-20')
        ->and($desconto->conta_bancaria_id)->toBeNull()
        // O cliente pagou o combinado: a venda fica paga.
        ->and(DB::table('transactions')->where('id', $tx->id)->value('payment_status'))->toBe('paid')
        ->and((float) bpdTituloDaVenda($alta)->valor_aberto)->toBe(10.0);

    // Rodar de novo não duplica.
    $this->artisan('financeiro:abater-sobra-como-desconto', $args + ['--apply' => true])
        ->expectsOutputToContain('0 abatida(s)')->assertExitCode(0);
    expect(bpdBaixasDoTitulo(bpdTituloDaVenda($tx))->where('meio_pagamento', TituloBaixa::MEIO_DESCONTO))->toHaveCount(1);
});

it('UC-FDC-04 comando sem --business ou sem --transacao recusa', function () {
    $this->artisan('financeiro:abater-sobra-como-desconto', ['--business' => $this->b98])->assertExitCode(1);
    $this->artisan('financeiro:abater-sobra-como-desconto', ['--transacao' => [1]])->assertExitCode(1);
});
