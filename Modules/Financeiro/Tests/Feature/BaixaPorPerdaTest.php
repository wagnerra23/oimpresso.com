<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Financeiro\Http\Controllers\DashboardController;
use Modules\Financeiro\Http\Controllers\ImpostosController;
use Modules\Financeiro\Http\Controllers\UnificadoController;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\DreService;
use Modules\Financeiro\Services\ExportacaoContabilService;
use Modules\Financeiro\Services\FluxoRealizadoService;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Baixa por perda (decisão [W] 2026-12-18) — REGRA MESTRE DE VALOR: cada número sai de dois caminhos.
 *
 * Cenário à mão, empresa 98, maio/2032 (relógio parado em 2032-05-20):
 *   P  título a receber 1000,00, venceu em 2031-05-10, quitado por baixa `perda` 1000,00 em 2032-05-10
 *      (sem conta bancária) → NÃO é dinheiro: fora de recebido, fluxo realizado, DAS e exportação;
 *      entra na DRE de 2032-05 como "Perdas com clientes" −1000,00.
 *   N  título a receber  300,00, quitado por baixa `pix` 300,00 em 2032-05-12 → CONTROLE: conta em tudo.
 *   C  título a receber  200,00, quitado por baixa `compensacao` 200,00 em 2032-05-14 → a compensação
 *      segue como era antes desta mudança (decisão [W] 2026-12-19: mexer nela não foi pedido): conta
 *      no recebido, Dashboard e DAS; fica fora só do fluxo realizado, que já a tirava.
 *   empresa 99: perda 777,00 em 2032-05-10 → só na DRE da 99, nunca na 98.
 *
 * Esperado (DELTA antes→depois, o CT 100 não limpa a base entre runs): recebido +500 (não +1500),
 * fluxo realizado +300,
 * vencidos +0, DRE da 98 perdas −1000 (não −1777), DRE da 99 perdas −777.
 *
 * Tenant 98 (seededTenant, ADR 0358) × 99 (seededSupportClientTenant). NUNCA biz=1 nem 4.
 * Limpeza = rollback. ⚠️ SKIP em SQLite: leia as assertions (LC-13).
 */
const BPP_MES = '2032-05';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: fixture usa o schema MySQL do Financeiro (enum meio_pagamento).');
    }
    if (! Schema::hasTable('fin_titulo_baixas') || ! Schema::hasColumn('fin_titulos', 'deleted_at')) {
        $this->markTestSkipped('fin_titulo_baixas/fin_titulos ausentes — rode migrate.');
    }
    Carbon::setTestNow(Carbon::parse(BPP_MES.'-20 10:00:00'));
    \Carbon\CarbonImmutable::setTestNow(Carbon::parse(BPP_MES.'-20 10:00:00'));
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

function bppTitulo(int $biz, int $user, string $venc, string $valor): array
{
    $numero = 'BPP'.substr(uniqid(), -9);
    $id = (int) DB::table('fin_titulos')->insertGetId(['business_id' => $biz, 'numero' => $numero,
        'tipo' => 'receber', 'status' => 'quitado', 'cliente_descricao' => 'fixture baixa por perda', 'valor_total' => $valor,
        'valor_aberto' => '0.0000', 'moeda' => 'BRL', 'emissao' => $venc, 'vencimento' => $venc,
        'competencia_mes' => substr($venc, 0, 7), 'origem' => 'manual', 'created_by' => $user,
        'created_at' => now(), 'updated_at' => now()]);

    return [$id, $numero];
}

function bppBaixa(int $biz, int $user, int $titulo, string $valor, string $data, string $meio): int
{
    return (int) DB::table('fin_titulo_baixas')->insertGetId(['business_id' => $biz, 'titulo_id' => $titulo,
        'conta_bancaria_id' => null, 'valor_baixa' => $valor, 'juros' => 0, 'multa' => 0, 'desconto' => 0,
        'data_baixa' => $data, 'meio_pagamento' => $meio, 'idempotency_key' => (string) Str::uuid(),
        'created_by' => $user, 'created_at' => now()]);
}

/** Chama método privado do controller sem passar pelo construtor (middleware). */
function bppPrivado(string $classe, string $metodo, array $args): mixed
{
    $ref = new ReflectionClass($classe);
    $m = $ref->getMethod($metodo);
    $m->setAccessible(true);

    return $m->invokeArgs($ref->newInstanceWithoutConstructor(), $args);
}

/** O que cada consumidor mostra hoje para a empresa 98 em maio/2032. */
function bppLeitura(int $biz): array
{
    $ini = Carbon::parse(BPP_MES.'-01');
    $fim = Carbon::parse(BPP_MES.'-01')->endOfMonth();
    $kpis = bppPrivado(UnificadoController::class, 'kpisCore', [$biz, $ini, $fim, 'pagamento']);
    $dash = bppPrivado(DashboardController::class, 'calcularKpis', [$biz, BPP_MES.'-20', $ini->toDateString(), $fim->toDateString()]);
    $fluxo = collect(app(FluxoRealizadoService::class)->buscar($biz, 1)['meses'])->firstWhere('mes', BPP_MES);

    return [
        'kpis_recebido' => round((float) $kpis['recebido']['valor'], 2),
        'kpis_recebido_qtd' => (int) $kpis['recebido']['qtd'],
        'dash_recebido' => round((float) $dash['recebido_mes']['valor'], 2),
        'dash_vencidos_qtd' => (int) $dash['receber_aberto']['vencidos_qtd'],
        'fluxo_entradas' => round((float) ($fluxo['entradas'] ?? 0), 2),
        'das_receita' => round((float) bppPrivado(ImpostosController::class, 'receitaRecebidaMes', [$biz, $ini, $fim]), 2),
    ];
}

function bppPerdasDre(int $biz): float
{
    $dre = app(DreService::class)->montar($biz, 'mes', BPP_MES);
    $linha = collect($dre['linhas'])->first(fn ($l) => ($l['type'] ?? '') === 'i' && ($l['label'] ?? '') === DreService::PERDAS_NOME);

    return round((float) ($linha['v'] ?? 0), 2);
}

function bppCenario(object $t): array
{
    $u = (int) $t->user->id;
    [$tp, $numeroP] = bppTitulo($t->b98, $u, '2031-05-10', '1000.0000');
    $perda = bppBaixa($t->b98, $u, $tp, '1000.0000', BPP_MES.'-10', TituloBaixa::MEIO_PERDA);
    [$tn] = bppTitulo($t->b98, $u, BPP_MES.'-12', '300.0000');
    $normal = bppBaixa($t->b98, $u, $tn, '300.0000', BPP_MES.'-12', 'pix');
    [$tc] = bppTitulo($t->b98, $u, BPP_MES.'-14', '200.0000');
    bppBaixa($t->b98, $u, $tc, '200.0000', BPP_MES.'-14', TituloBaixa::MEIO_COMPENSACAO);
    [$t99] = bppTitulo($t->b99, $t->dono99, '2031-05-10', '777.0000');
    bppBaixa($t->b99, $t->dono99, $t99, '777.0000', BPP_MES.'-10', TituloBaixa::MEIO_PERDA);

    return ['perda' => $perda, 'normal' => $normal, 'numero_perda' => $numeroP];
}

it('perda entra nas duas listas de baixa sem dinheiro; semPerda não tira a compensação', function () {
    expect(TituloBaixa::MEIOS_SEM_CAIXA)->toBe(['compensacao', 'perda'])
        ->and(TituloBaixa::MEIOS_SEM_CAIXA)->not->toContain('retencao')
        ->and(FluxoRealizadoService::MEIO_SEM_CAIXA)->toBe('compensacao')
        // Cópia em app/ (que não importa de Modules/): tem de andar junto.
        ->and(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::MEIOS_SEM_DINHEIRO)->toBe(TituloBaixa::MEIOS_SEM_CAIXA);
    // semPerda tira a perda (e, desde 2026-12-22, o desconto concedido — BaixaPorDescontoTest), nunca a compensação.
    $q = TituloBaixa::semPerda(DB::table('fin_titulo_baixas'));
    expect($q->toSql())->toContain('meio_pagamento')
        ->and($q->getBindings())->toContain('perda')
        ->and($q->getBindings())->not->toContain('compensacao');
});

it('(a)(c) baixa por perda fica fora de Recebido, Dashboard, Fluxo realizado e DAS; pix e compensação seguem como antes', function () {
    $antes = bppLeitura($this->b98);
    bppCenario($this);
    $depois = bppLeitura($this->b98);

    $delta = fn (string $k) => round($depois[$k] - $antes[$k], 2);

    // pix 300,00 + compensação 200,00, como antes. Se a perda contasse, seriam 1500,00; se a
    // compensação tivesse saído (a mudança não pedida que este PR NÃO faz), seriam 300,00.
    expect($delta('kpis_recebido'))->toBe(500.0)
        ->and($delta('kpis_recebido_qtd'))->toBe(2.0)
        ->and($delta('dash_recebido'))->toBe(500.0)
        // O fluxo realizado já tirava a compensação antes: só o pix.
        ->and($delta('fluxo_entradas'))->toBe(300.0)
        ->and($delta('das_receita'))->toBe(500.0)
        // Título quitado pela perda não é vencido/inadimplente.
        ->and($delta('dash_vencidos_qtd'))->toBe(0.0);
});

it('(b) a DRE do mês da baixa mostra "Perdas com clientes" só com a perda da própria empresa', function () {
    $antes98 = bppPerdasDre($this->b98);
    $antes99 = bppPerdasDre($this->b99);
    bppCenario($this);

    // Linha de despesa (sinal −): −1000,00 na 98 (não −1777,00), −777,00 na 99. A baixa pix não entra.
    expect(round(bppPerdasDre($this->b98) - $antes98, 2))->toBe(-1000.0)
        ->and(round(bppPerdasDre($this->b99) - $antes99, 2))->toBe(-777.0);

    // Segundo caminho: a despesa operacional do cabeçalho anda o mesmo tanto.
    $dre = app(DreService::class)->montar($this->b98, 'mes', BPP_MES);
    $h = collect($dre['linhas'])->first(fn ($l) => ($l['label'] ?? '') === '(−) Despesas operacionais');
    expect((float) $h['v'])->toBeLessThanOrEqual(-1000.0);
});

it('(d) a exportação contábil não lança débito em banco nem pendência para a perda; a baixa pix segue no laço', function () {
    $c = bppCenario($this);
    $r = app(ExportacaoContabilService::class)->lancamentos($this->b98, BPP_MES);

    $pendPerda = array_filter($r['pendencias'], fn ($p) => str_starts_with($p, 'baixa #'.$c['perda'].' ('));
    $pendNormal = array_filter($r['pendencias'], fn ($p) => str_starts_with($p, 'baixa #'.$c['normal'].' ('));
    $lancPerda = array_filter($r['lancamentos'], fn ($l) => $l['documento'] === $c['numero_perda']);

    expect($pendPerda)->toBe([])
        ->and($lancPerda)->toBe([])
        // Controle: a baixa pix (sem conta bancária na fixture) É lida e vira pendência.
        ->and($pendNormal)->not->toBe([]);
});
