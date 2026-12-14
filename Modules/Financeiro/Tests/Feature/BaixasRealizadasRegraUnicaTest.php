<?php

declare(strict_types=1);

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Financeiro\Services\FluxoRealizadoService;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Regra única do "recebido/pago no período" (preparação [W] 2026-12-10) — REGRA MESTRE DE VALOR:
 * cada número é conferido por DOIS caminhos independentes.
 *   (a) cenário montado à mão, total calculado à mão no comentário;
 *   (b) o mesmo dado conferido contra o FluxoRealizadoService::buscar (a aba Realizado do Fluxo),
 *       mês a mês, receber e pagar.
 * Mais: isolamento 98 × 99 fora de sessão (é como o comando roda) e o comando de simulação não
 * escreve nada.
 *
 * Tenant 98 (seededTenant, ADR 0358) contra o 99 (seededSupportClientTenant). NUNCA biz=1 nem 4.
 * Mês isolado no futuro (2031-03, relógio parado em 2031-03-20). O caminho (a) mede o DELTA (antes
 * e depois da fixture): o CT 100 não limpa a base entre runs e um resto no mesmo mês não pode
 * mascarar a conta. Limpeza = rollback da transação. ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
const RRU_MES = '2031-03';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: fixture usa o schema MySQL do Financeiro.');
    }
    if (! Schema::hasTable('fin_titulo_baixas') || ! Schema::hasColumn('fin_titulos', 'deleted_at')) {
        $this->markTestSkipped('fin_titulo_baixas/fin_titulos ausentes — rode migrate.');
    }
    $agora = Carbon::parse(RRU_MES.'-20 10:00:00');
    Carbon::setTestNow($agora);
    CarbonImmutable::setTestNow($agora);
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->user = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant());
    $this->dono99 = (int) DB::table('business')->where('id', $this->b99)->value('owner_id');
    session(['user.business_id' => $this->b98, 'business.id' => $this->b98]);
    $this->svc = app(FluxoRealizadoService::class);
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

function rruTitulo(int $biz, int $user, string $tipo, string $venc, string $status = 'quitado', bool $deletado = false): int
{
    return (int) DB::table('fin_titulos')->insertGetId(['business_id' => $biz, 'numero' => 'RRU'.substr(uniqid(), -9),
        'tipo' => $tipo, 'status' => $status, 'cliente_descricao' => 'fixture regra única', 'valor_total' => '1000.0000',
        'valor_aberto' => '0.0000', 'moeda' => 'BRL', 'emissao' => $venc, 'vencimento' => $venc,
        'competencia_mes' => substr($venc, 0, 7), 'origem' => 'manual', 'created_by' => $user,
        'deleted_at' => $deletado ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
}

function rruBaixa(int $biz, int $user, int $titulo, string $valor, string $data, string $meio = 'pix', array $extra = []): int
{
    return (int) DB::table('fin_titulo_baixas')->insertGetId(array_merge(['business_id' => $biz, 'titulo_id' => $titulo,
        'conta_bancaria_id' => null, 'valor_baixa' => $valor, 'juros' => 0, 'multa' => 0, 'desconto' => 0,
        'data_baixa' => $data, 'meio_pagamento' => $meio, 'idempotency_key' => (string) Str::uuid(),
        'created_by' => $user, 'created_at' => now()], $extra));
}

/**
 * O cenário à mão (receber, março/2031, salvo indicação):
 *   b1 100,00 pix                              → entra
 *   b2 200,00 pix, juros 10, multa 5, desc. 3  → entra (principal 200; encargos +12)
 *   b3 300,00 dinheiro (título vence em ABRIL) → entra (a regra olha a data da baixa)
 *   b4 400,00 pix, ESTORNADA por e4 −400,00    → b4 e e4 ficam de fora
 *   b5 500,00 compensação                      → fora (sem dinheiro)
 *   b6 600,00 pix, título CANCELADO            → ENTRA (a regra do Realizado só tira o deletado)
 *   b7 700,00 pix, título DELETADO             → fora
 *   b8  50,00 pix em FEVEREIRO                 → só em fevereiro
 *   pagar: p1 80,00 pix, juros 2               → pago de março
 *   empresa 99: 9.999,00 recebido em março     → nunca na conta da 98
 */
function rruCenario(object $t): void
{
    $u = (int) $t->user->id;
    $m = RRU_MES;
    rruBaixa($t->b98, $u, rruTitulo($t->b98, $u, 'receber', "{$m}-05"), '100.0000', "{$m}-05");
    rruBaixa($t->b98, $u, rruTitulo($t->b98, $u, 'receber', "{$m}-06"), '200.0000', "{$m}-06", 'pix',
        ['juros' => '10.0000', 'multa' => '5.0000', 'desconto' => '3.0000']);
    rruBaixa($t->b98, $u, rruTitulo($t->b98, $u, 'receber', '2031-04-10'), '300.0000', "{$m}-07", 'dinheiro');
    $t4 = rruTitulo($t->b98, $u, 'receber', "{$m}-08");
    $b4 = rruBaixa($t->b98, $u, $t4, '400.0000', "{$m}-08");
    rruBaixa($t->b98, $u, $t4, '-400.0000', "{$m}-09", 'pix', ['estorno_de_id' => $b4]);
    rruBaixa($t->b98, $u, rruTitulo($t->b98, $u, 'receber', "{$m}-10"), '500.0000', "{$m}-10", FluxoRealizadoService::MEIO_SEM_CAIXA);
    rruBaixa($t->b98, $u, rruTitulo($t->b98, $u, 'receber', "{$m}-11", 'cancelado'), '600.0000', "{$m}-11");
    rruBaixa($t->b98, $u, rruTitulo($t->b98, $u, 'receber', "{$m}-12", 'quitado', true), '700.0000', "{$m}-12");
    rruBaixa($t->b98, $u, rruTitulo($t->b98, $u, 'receber', '2031-02-15'), '50.0000', '2031-02-15');
    rruBaixa($t->b98, $u, rruTitulo($t->b98, $u, 'pagar', "{$m}-05"), '80.0000', "{$m}-05", 'pix', ['juros' => '2.0000']);
    rruBaixa($t->b99, $t->dono99, rruTitulo($t->b99, $t->dono99, 'receber', "{$m}-05"), '9999.0000', "{$m}-05");
}

function rruDelta(array $depois, array $antes): array
{
    $d = ['qtd' => $depois['qtd'] - $antes['qtd']];
    foreach (['principal', 'juros', 'multa', 'desconto', 'total_com_encargos'] as $k) {
        $d[$k] = round($depois[$k] - $antes[$k], 2);
    }

    return $d;
}

it('caminho (a): a regra única dá o total calculado à mão, com a decomposição de encargos', function () {
    $mar = fn (string $tipo, bool $semCanc = false) => $this->svc->realizadoNoPeriodo($this->b98, RRU_MES.'-01', RRU_MES.'-31', $tipo, $semCanc);
    $fev = fn () => $this->svc->realizadoNoPeriodo($this->b98, '2031-02-01', '2031-02-28', 'receber');
    $antes = ['r' => $mar('receber'), 'rs' => $mar('receber', true), 'p' => $mar('pagar'), 'f' => $fev()];

    rruCenario($this);

    // Recebido de março: b1 + b2 + b3 + b6 = 100 + 200 + 300 + 600 = 1.200,00 em 4 baixas.
    // Encargos só do b2: juros 10, multa 5, desconto 3 → com encargos 1.200 + 10 + 5 − 3 = 1.212,00.
    expect(rruDelta($mar('receber'), $antes['r']))->toBe(['qtd' => 4, 'principal' => 1200.0, 'juros' => 10.0,
        'multa' => 5.0, 'desconto' => 3.0, 'total_com_encargos' => 1212.0]);
    // Sem o cancelado (a leitura alternativa para [W]): 100 + 200 + 300 = 600,00 em 3.
    expect(rruDelta($mar('receber', true), $antes['rs']))->toMatchArray(['qtd' => 3, 'principal' => 600.0, 'total_com_encargos' => 612.0]);
    // Pago de março: p1 80,00 + juros 2 → 82,00 com encargos.
    expect(rruDelta($mar('pagar'), $antes['p']))->toMatchArray(['qtd' => 1, 'principal' => 80.0, 'juros' => 2.0, 'total_com_encargos' => 82.0]);
    // Fevereiro: só b8.
    expect(rruDelta($fev(), $antes['f']))->toMatchArray(['qtd' => 1, 'principal' => 50.0]);
});

it('caminho (b): mês a mês a regra única dá o mesmo que a aba Realizado do Fluxo (receber e pagar)', function () {
    rruCenario($this);
    $fluxo = $this->svc->buscar($this->b98, 12);

    expect($fluxo['meses'])->toHaveCount(12);
    $conferidos = 0;
    foreach ($fluxo['meses'] as $mes) {
        $ini = CarbonImmutable::createFromFormat('!Y-m', $mes['mes']);
        $de = $ini->toDateString();
        $ate = $ini->endOfMonth()->toDateString();
        $r = $this->svc->realizadoNoPeriodo($this->b98, $de, $ate, 'receber');
        $p = $this->svc->realizadoNoPeriodo($this->b98, $de, $ate, 'pagar');

        expect($r['principal'])->toBe($mes['entradas'], "entradas de {$mes['mes']}")
            ->and($p['principal'])->toBe($mes['saidas'], "saídas de {$mes['mes']}")
            ->and($r['qtd'] + $p['qtd'])->toBe($mes['qtd_baixas'], "qtd de {$mes['mes']}");
        $conferidos++;
    }
    // A fixture está dentro da janela: março tem pelo menos o 1.200,00 do cenário.
    $marco = collect($fluxo['meses'])->firstWhere('mes', RRU_MES);
    expect($conferidos)->toBe(12)
        ->and($marco['entradas'])->toBeGreaterThanOrEqual(1200.0)
        ->and($marco['saidas'])->toBeGreaterThanOrEqual(80.0);
});

it('isolamento 98 × 99: fora de sessão (como o comando roda) cada empresa só vê as próprias baixas', function () {
    $mar = fn (int $biz) => $this->svc->realizadoNoPeriodo($biz, RRU_MES.'-01', RRU_MES.'-31', 'receber');
    session()->flush();
    $antes98 = $mar($this->b98);
    $antes99 = $mar($this->b99);

    rruCenario($this);

    expect(rruDelta($mar($this->b98), $antes98)['principal'])->toBe(1200.0)
        ->and(rruDelta($mar($this->b99), $antes99))->toMatchArray(['qtd' => 1, 'principal' => 9999.0]);
});

it('o comando de simulação roda, mostra a regra única e não escreve nada no banco', function () {
    rruCenario($this);
    $escritas = [];
    DB::listen(function ($q) use (&$escritas) {
        if (! preg_match('/^\s*(select|show|set|savepoint|release)\b/i', $q->sql)) {
            $escritas[] = $q->sql;
        }
    });

    $codigo = Artisan::call('financeiro:simular-regra-recebido', [
        'business_id' => $this->b98, '--inicio' => RRU_MES.'-01', '--fim' => RRU_MES.'-31',
    ]);
    $saida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($escritas)->toBe([])
        ->and($saida)->toContain('SÓ LEITURA')
        ->and($saida)->toContain('REGRA ÚNICA');
});

it('o comando recusa business_id inválido e período invertido', function () {
    expect(Artisan::call('financeiro:simular-regra-recebido', ['business_id' => 0]))->toBe(1)
        ->and(Artisan::call('financeiro:simular-regra-recebido', ['business_id' => $this->b98, '--inicio' => '2031-03-31', '--fim' => '2031-03-01']))->toBe(1);
});
