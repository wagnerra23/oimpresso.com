<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateway\Repositories\CobrancaQuery;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * UC-COB-11 — cobrança emitida que venceu há mais de 5 dias CONTA como vencida na tela.
 *
 * Derivado do que foi medido em produção (2026-12-09), não do código: depois de corrigir o status
 * vazio (#12162), 1.968 cobranças importadas ficaram `emitida` — várias vencidas há meses — e o
 * funil e o KPI "Vencido" só contavam as 59 que o banco marcou. Decisão [W]: "Sim, calcular".
 *
 * A regra deriva na LEITURA (`CobrancaQuery`), sem gravar: o status que o banco mandar continua
 * valendo. Os números esperados abaixo foram feitos à mão, a partir das datas da fixture, e o teste
 * compara DELTAS (antes × depois de inserir) para não depender do que o seed do tenant já tem.
 *
 * @covers-us US-FIN-090
 *
 * MySQL · tenant 98 (ADR 0358), adversário = 99. DatabaseTransactions.
 */
function cvdCobranca(int $biz, string $status, string $vencimento, int $centavos): int
{
    return (int) DB::table('cobrancas')->insertGetId([
        'business_id' => $biz, 'tipo' => 'boleto', 'status' => $status, 'valor_centavos' => $centavos,
        'vencimento' => $vencimento, 'descricao' => 'teste vencida por data',
        'idempotency_key' => 'cvd-'.uniqid('', true), 'origem_type' => 'avulsa',
        'paga_em' => $status === 'paga' ? '2026-12-01 10:00:00' : null,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** @return array{kpis: array<string, mixed>, funil: array<string, mixed>} */
function cvdRetrato(CobrancaQuery $q, int $biz, CarbonImmutable $hoje): array
{
    return ['kpis' => $q->kpis($biz, $hoje), 'funil' => $q->funil($biz, $hoje)];
}

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('cobrancas')) {
        $this->markTestSkipped('Schema MySQL ausente — roda na lane paymentgateway-pest.');
    }
    $this->biz = $this->seededTenant()->id;
    $this->outra = $this->seededSupportClientTenant()->id;
    $this->hoje = CarbonImmutable::parse('2026-12-09');
    $this->q = app(CobrancaQuery::class);
});

it('UC-COB-11 · emitida vencida há mais de 5 dias soma em Vencido e sai de Em aberto', function () {
    $antes = cvdRetrato($this->q, $this->biz, $this->hoje);

    // Fixture com hoje = 09/12. Limite: vencimento ANTES de 04/12 conta como vencida.
    $ativa = cvdCobranca($this->biz, 'emitida', '2026-12-06', 10000);  // 3 dias de atraso → cobrança ativa
    $borda = cvdCobranca($this->biz, 'emitida', '2026-12-04', 160000); // 5 dias exatos → ainda ativa
    $velha = cvdCobranca($this->biz, 'emitida', '2026-11-29', 20000);  // 10 dias → conta como vencida
    $banco = cvdCobranca($this->biz, 'vencida', '2026-11-19', 40000);  // o banco já disse vencida
    $futura = cvdCobranca($this->biz, 'emitida', '2026-12-11', 80000); // vence em 2 dias → lembrete
    cvdCobranca($this->biz, 'paga', '2026-11-01', 999900);             // paga não entra em nada daqui
    // Adversário: a mesma situação da "velha" em outra empresa não pode contar no 98.
    $alheia = cvdCobranca($this->outra, 'emitida', '2026-11-29', 320000);

    $depois = cvdRetrato($this->q, $this->biz, $this->hoje);
    $delta = fn (string $bloco, string $chave, string $campo) => $depois[$bloco][$chave][$campo] - $antes[$bloco][$chave][$campo];

    // Conta à mão — Vencido: velha + banco = 2 cobranças, 200,00 + 400,00 = 600,00.
    expect($delta('kpis', 'vencido', 'qtd'))->toBe(2)
        ->and(round($delta('kpis', 'vencido', 'valor'), 2))->toBe(600.0)
        // Em aberto: ativa + borda + futura = 3, 100,00 + 1.600,00 + 800,00 = 2.500,00.
        ->and($delta('kpis', 'aberto', 'qtd'))->toBe(3)
        ->and(round($delta('kpis', 'aberto', 'valor'), 2))->toBe(2500.0)
        ->and($delta('funil', 'aberto', 'qtd'))->toBe(3)
        ->and(round($delta('funil', 'aberto', 'valor'), 2))->toBe(2500.0)
        // Funil por etapa: ativa + borda em "cobrança ativa"; futura em "lembrete"; velha + banco no vencido.
        ->and($depois['funil']['cobranca_ativa']['qtd'] - $antes['funil']['cobranca_ativa']['qtd'])->toBe(2)
        ->and($depois['funil']['lembrete']['qtd'] - $antes['funil']['lembrete']['qtd'])->toBe(1)
        ->and($delta('funil', 'vencido_5d', 'qtd'))->toBe(2)
        ->and(round($delta('funil', 'vencido_5d', 'valor'), 2))->toBe(600.0);

    // A lista mostra a velha como vencida; as outras seguem com o status gravado.
    $porId = collect($this->q->listar($this->biz, [], $this->hoje))->keyBy('id');
    expect($porId[$velha]['status'])->toBe('vencida')
        ->and($porId[$banco]['status'])->toBe('vencida')
        ->and($porId[$ativa]['status'])->toBe('emitida')
        ->and($porId[$borda]['status'])->toBe('emitida')
        ->and($porId[$futura]['status'])->toBe('emitida')
        ->and($porId->has($alheia))->toBeFalse();

    // Nada foi gravado: a velha continua emitida no banco.
    expect(DB::table('cobrancas')->where('id', $velha)->value('status'))->toBe('emitida');
});

it('UC-COB-11 · os filtros Vencidas e Em aberto seguem a mesma regra', function () {
    $ativa = cvdCobranca($this->biz, 'emitida', '2026-12-06', 10000);
    $velha = cvdCobranca($this->biz, 'emitida', '2026-11-29', 20000);
    $banco = cvdCobranca($this->biz, 'vencida', '2026-11-19', 40000);
    $alheia = cvdCobranca($this->outra, 'emitida', '2026-11-29', 320000);

    $vencidas = collect($this->q->listar($this->biz, ['status' => 'vencida'], $this->hoje))->pluck('id');
    $abertas = collect($this->q->listar($this->biz, ['status' => 'emitida'], $this->hoje))->pluck('id');

    expect($vencidas)->toContain($velha)->toContain($banco)->not->toContain($ativa)->not->toContain($alheia)
        ->and($abertas)->toContain($ativa)->not->toContain($velha)->not->toContain($banco)->not->toContain($alheia);
});
