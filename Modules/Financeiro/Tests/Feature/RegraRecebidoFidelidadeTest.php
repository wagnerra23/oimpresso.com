<?php

declare(strict_types=1);

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Financeiro\Services\FluxoRealizadoService;
use Modules\Financeiro\Services\Simulacao\SimuladorRegraRecebido;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Fidelidade das RÉPLICAS do `financeiro:simular-regra-recebido`: o "antes" da tabela antes →
 * depois só vale se a réplica de cada cálculo atual der exatamente o que a tela mostra hoje.
 * Para o mesmo cenário, a réplica (SimuladorRegraRecebido) é comparada com a prop que o
 * controller devolve numa requisição Inertia de verdade:
 *   B  /financeiro/relatorios → fluxo.totais.realizado_receber|pagar
 *   C  /financeiro/relatorios → resumo.recebido_periodo|pago_periodo
 *   D  /financeiro/unificado  → kpis.recebido|pago, com data_campo=vencimento e =pagamento
 *   E  /financeiro/impostos   → receita_recebida (mês corrente; relógio parado em 2031-03-20)
 * E as réplicas também conferem com a conta à mão do cenário (delta antes/depois — o CT 100 não
 * limpa a base entre runs). Nenhuma prop destas é Inertia::defer (todas eager, medido no main
 * f425abeab4); se alguma virar defer, este teste precisa do header de partial reload.
 *
 * Tenant 98 (seededTenant, ADR 0358), adversário 99. NUNCA biz=1 nem 4. Rollback limpa.
 * ⚠️ SKIP em SQLite e quando o gate do módulo devolve 403/404: leia assertions, não "0 failed".
 */
const RRF_MES = '2031-03';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: fixture usa o schema MySQL do Financeiro.');
    }
    if (! Schema::hasTable('fin_titulo_baixas') || ! Schema::hasColumn('fin_titulos', 'deleted_at')) {
        $this->markTestSkipped('fin_titulo_baixas/fin_titulos ausentes — rode migrate.');
    }
    $agora = Carbon::parse(RRF_MES.'-20 10:00:00');
    Carbon::setTestNow($agora);
    CarbonImmutable::setTestNow($agora);
    config(['inertia.testing.ensure_pages_exist' => false]);
    $biz = $this->seededTenant();
    $this->b98 = (int) $biz->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->dono99 = (int) DB::table('business')->where('id', $this->b99)->value('owner_id');
    $this->user = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.relatorios.view'], $biz);
    session([
        'user.business_id' => $this->b98, 'user.id' => $this->user->id, 'business.id' => $this->b98,
        'business.name' => $biz->name, 'business' => ['id' => $this->b98, 'name' => $biz->name, 'currency_symbol' => 'R$'],
    ]);
    $this->sim = app(SimuladorRegraRecebido::class);
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

function rrfTitulo(int $biz, int $user, string $tipo, string $venc, string $status = 'quitado', bool $deletado = false): int
{
    return (int) DB::table('fin_titulos')->insertGetId(['business_id' => $biz, 'numero' => 'RRF'.substr(uniqid(), -9),
        'tipo' => $tipo, 'status' => $status, 'cliente_descricao' => 'fixture fidelidade', 'valor_total' => '1000.0000',
        'valor_aberto' => '0.0000', 'moeda' => 'BRL', 'emissao' => $venc, 'vencimento' => $venc,
        'competencia_mes' => substr($venc, 0, 7), 'origem' => 'manual', 'created_by' => $user,
        'deleted_at' => $deletado ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
}

function rrfBaixa(int $biz, int $user, int $titulo, string $valor, string $data, string $meio = 'pix', array $extra = []): int
{
    return (int) DB::table('fin_titulo_baixas')->insertGetId(array_merge(['business_id' => $biz, 'titulo_id' => $titulo,
        'conta_bancaria_id' => null, 'valor_baixa' => $valor, 'juros' => 0, 'multa' => 0, 'desconto' => 0,
        'data_baixa' => $data, 'meio_pagamento' => $meio, 'idempotency_key' => (string) Str::uuid(),
        'created_by' => $user, 'created_at' => now()], $extra));
}

/** Mesmo cenário do BaixasRealizadasRegraUnicaTest (b1..b8, p1, empresa 99) — ver a conta lá. */
function rrfCenario(object $t): void
{
    $u = (int) $t->user->id;
    $m = RRF_MES;
    rrfBaixa($t->b98, $u, rrfTitulo($t->b98, $u, 'receber', "{$m}-05"), '100.0000', "{$m}-05");
    rrfBaixa($t->b98, $u, rrfTitulo($t->b98, $u, 'receber', "{$m}-06"), '200.0000', "{$m}-06", 'pix',
        ['juros' => '10.0000', 'multa' => '5.0000', 'desconto' => '3.0000']);
    rrfBaixa($t->b98, $u, rrfTitulo($t->b98, $u, 'receber', '2031-04-10'), '300.0000', "{$m}-07", 'dinheiro');
    $t4 = rrfTitulo($t->b98, $u, 'receber', "{$m}-08");
    $b4 = rrfBaixa($t->b98, $u, $t4, '400.0000', "{$m}-08");
    rrfBaixa($t->b98, $u, $t4, '-400.0000', "{$m}-09", 'pix', ['estorno_de_id' => $b4]);
    rrfBaixa($t->b98, $u, rrfTitulo($t->b98, $u, 'receber', "{$m}-10"), '500.0000', "{$m}-10", FluxoRealizadoService::MEIO_SEM_CAIXA);
    rrfBaixa($t->b98, $u, rrfTitulo($t->b98, $u, 'receber', "{$m}-11", 'cancelado'), '600.0000', "{$m}-11");
    rrfBaixa($t->b98, $u, rrfTitulo($t->b98, $u, 'receber', "{$m}-12", 'quitado', true), '700.0000', "{$m}-12");
    rrfBaixa($t->b98, $u, rrfTitulo($t->b98, $u, 'receber', '2031-02-15'), '50.0000', '2031-02-15');
    rrfBaixa($t->b98, $u, rrfTitulo($t->b98, $u, 'pagar', "{$m}-05"), '80.0000', "{$m}-05", 'pix', ['juros' => '2.0000']);
    rrfBaixa($t->b99, $t->dono99, rrfTitulo($t->b99, $t->dono99, 'receber', "{$m}-05"), '9999.0000', "{$m}-05");
}

/** @return array<string, array{valor: float, qtd: int}|null> */
function rrfReplicas(object $t): array
{
    $de = RRF_MES.'-01';
    $ate = RRF_MES.'-31';
    $out = [];
    foreach (['receber', 'pagar'] as $tipo) {
        $out["B_{$tipo}"] = $t->sim->calculoB($t->b98, $de, $ate, $tipo);
        $out["C_{$tipo}"] = $t->sim->calculoC($t->b98, $de, $ate, $tipo);
        $out["Dv_{$tipo}"] = $t->sim->calculoD($t->b98, $de, $ate, $tipo, 'vencimento');
        $out["Dp_{$tipo}"] = $t->sim->calculoD($t->b98, $de, $ate, $tipo, 'pagamento');
    }
    $out['E_receber'] = $t->sim->calculoE($t->b98, $de, $ate);

    return $out;
}

/**
 * Lê as props da tela como o browser lê. Prop em `Inertia::defer` não vem na 1ª carga: com
 * `$parcial` (componente + props), faz o partial reload que o browser faz em seguida.
 *
 * @param  array{0: string, 1: string}|null  $parcial
 */
function rrfGet(object $t, string $url, ?array $parcial = null): array
{
    $req = $t->actingAs($t->user);
    if ($parcial !== null) {
        $manifest = public_path('build-inertia/manifest.json');
        $req = $req->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
            'X-Inertia-Partial-Component' => $parcial[0],
            'X-Inertia-Partial-Data' => $parcial[1],
            'Accept' => 'text/html',
        ]);
    }
    $resp = $req->get($url);
    if (in_array($resp->status(), [403, 404], true)) {
        test()->markTestSkipped("Gate do módulo bloqueia {$url} neste env ({$resp->status()}).");
    }
    $resp->assertOk();

    return $parcial !== null ? $resp->json('props') : $resp->viewData('page')['props'];
}

it('as réplicas B, C, D e E dão a conta à mão do cenário (o "antes" de cada tela)', function () {
    $antes = rrfReplicas($this);
    rrfCenario($this);
    $depois = rrfReplicas($this);

    $delta = [];
    foreach ($depois as $k => $v) {
        $delta[$k] = ['valor' => round($v['valor'] - $antes[$k]['valor'], 2), 'qtd' => $v['qtd'] - $antes[$k]['qtd']];
    }

    // Desde 2026-12-24 (US-FIN-098) nenhuma soma o b4 (400), que foi estornado.
    // B: com deletado e cancelado: 100+200+300+500+600+700.
    // C: tira o deletado (SoftDeletes do whereHas), soma encargos do b2 (+12): 1.700 + 12.
    // D venc.: título vencendo em março, sem cancelado/deletado/estornado: b1 b2 b5 = 800 + 12.
    // D pagto: baixa em março, sem cancelado/deletado/estornado: b1 b2 b3 b5 = 1.100 + 12.
    // E: a mesma do D por pagamento.
    // Pagar: p1 80 (B, sem encargos) e 80 + 2 (C, D).
    expect($delta)->toBe([
        'B_receber' => ['valor' => 2400.0, 'qtd' => 6], 'C_receber' => ['valor' => 1712.0, 'qtd' => 5],
        'Dv_receber' => ['valor' => 812.0, 'qtd' => 3], 'Dp_receber' => ['valor' => 1112.0, 'qtd' => 4],
        'B_pagar' => ['valor' => 80.0, 'qtd' => 1], 'C_pagar' => ['valor' => 82.0, 'qtd' => 1],
        'Dv_pagar' => ['valor' => 82.0, 'qtd' => 1], 'Dp_pagar' => ['valor' => 82.0, 'qtd' => 1],
        'E_receber' => ['valor' => 1112.0, 'qtd' => 4],
    ]);
});

it('réplicas B e C = o que /financeiro/relatorios devolve hoje', function () {
    rrfCenario($this);
    $r = rrfReplicas($this);
    $props = rrfGet($this, '/financeiro/relatorios?data_de='.RRF_MES.'-01&data_ate='.RRF_MES.'-31', ['Financeiro/Relatorios/Index', 'fluxo,resumo']);

    expect((float) $props['fluxo']['totais']['realizado_receber'])->toEqualWithDelta($r['B_receber']['valor'], 0.005)
        ->and((float) $props['fluxo']['totais']['realizado_pagar'])->toEqualWithDelta($r['B_pagar']['valor'], 0.005)
        ->and((float) $props['resumo']['recebido_periodo']['valor'])->toEqualWithDelta($r['C_receber']['valor'], 0.005)
        ->and((int) $props['resumo']['recebido_periodo']['qtd'])->toBe($r['C_receber']['qtd'])
        ->and((float) $props['resumo']['pago_periodo']['valor'])->toEqualWithDelta($r['C_pagar']['valor'], 0.005)
        ->and((int) $props['resumo']['pago_periodo']['qtd'])->toBe($r['C_pagar']['qtd'])
        // não-vácuo: a fixture está dentro do que a tela somou
        ->and((float) $props['fluxo']['totais']['realizado_receber'])->toBeGreaterThanOrEqual(2400.0);
});

it('réplica D = os cartões da /financeiro/unificado, por vencimento e por data de pagamento', function () {
    rrfCenario($this);
    $r = rrfReplicas($this);

    foreach (['vencimento' => 'Dv', 'pagamento' => 'Dp'] as $campo => $k) {
        $kpis = rrfGet($this, '/financeiro/unificado?data_campo='.$campo.'&data_inicio='.RRF_MES.'-01&data_fim='.RRF_MES.'-31')['kpis'];

        expect((float) $kpis['recebido']['valor'])->toEqualWithDelta($r["{$k}_receber"]['valor'], 0.005, "recebido {$campo}")
            ->and((int) $kpis['recebido']['qtd'])->toBe($r["{$k}_receber"]['qtd'], "qtd recebido {$campo}")
            ->and((float) $kpis['pago']['valor'])->toEqualWithDelta($r["{$k}_pagar"]['valor'], 0.005, "pago {$campo}")
            ->and((int) $kpis['pago']['qtd'])->toBe($r["{$k}_pagar"]['qtd'], "qtd pago {$campo}")
            ->and((float) $kpis['recebido']['valor'])->toBeGreaterThanOrEqual(812.0);
    }
});

it('réplica E = a receita recebida (base do DAS) que /financeiro/impostos devolve', function () {
    rrfCenario($this);
    $r = rrfReplicas($this);
    $props = rrfGet($this, '/financeiro/impostos');

    expect((float) $props['receita_recebida'])->toEqualWithDelta($r['E_receber']['valor'], 0.005)
        ->and((float) $props['receita_recebida'])->toBeGreaterThanOrEqual(1112.0);
});

it('as réplicas não somam a empresa 99 na conta da 98', function () {
    $antes = rrfReplicas($this);
    $dono99 = $this->dono99;
    rrfBaixa($this->b99, $dono99, rrfTitulo($this->b99, $dono99, 'receber', RRF_MES.'-05'), '9999.0000', RRF_MES.'-05');
    $depois = rrfReplicas($this);

    expect($depois)->toBe($antes);
});
