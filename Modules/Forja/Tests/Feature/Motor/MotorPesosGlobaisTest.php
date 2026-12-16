<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Services\Motor\ChanceComPrior;
use Modules\Forja\Services\Motor\PesosEntreEmpresas;
use Modules\Forja\Services\Motor\Regras;

uses(Tests\TestCase::class);

/**
 * Aprendizado entre empresas do motor, só em contagem agregada (ADR 0496 item 5).
 *
 * Empresas 1, 2, 3, 5, 6, 7 e 8 — nunca a 4, que é produção. A soma por tipo de ação
 * só existe com ao menos 5 empresas que compartilham; a tabela global não guarda
 * empresa, cliente, valor nem nome. Era-sqlite: tabelas do motor pelas próprias
 * migrations; só roda no sqlite :memory:.
 */
function pesosGlobaisMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');
    $arquivos = [
        '2026_12_12_100000_create_forja_motor_tables.php',
        '2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        '2026_12_12_300000_motor_fase3_execucao.php', // de outra frente da fase 3; entra se existir
        '2026_12_12_310000_motor_fase3_pesos_globais_e_relatorio.php',
    ];
    $saida = [];
    foreach ($arquivos as $a) {
        if (file_exists($dir.$a)) {
            $saida[] = require $dir.$a;
        }
    }

    return $saida;
}

function pesosGlobaisDerrubar(): void
{
    foreach (array_reverse(pesosGlobaisMigrations()) as $m) {
        $m->down();
    }
}

function pesosGlobaisPeso(int $biz, string $acaoChave, int $sucessos, int $tentativas): void
{
    DB::table('forja_motor_pesos')->insert(['business_id' => $biz, 'acao_chave' => $acaoChave, 'sucessos' => $sucessos, 'tentativas' => $tentativas]);
}

function pesosGlobaisPolitica(int $biz, bool $compartilha): void
{
    DB::table('forja_motor_politicas')->insert(['business_id' => $biz, 'ligado' => true, 'compartilha_aprendizado' => $compartilha]);
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: tabelas sintéticas só no sqlite :memory:');
    }
    config(['projectmgmt.motor.pesos_globais_min_empresas' => 5]);
    pesosGlobaisDerrubar();
    foreach (pesosGlobaisMigrations() as $m) {
        $m->up();
    }
});

afterEach(function () {
    if (config('database.default') !== 'sqlite') {
        return;
    }
    pesosGlobaisDerrubar();
});

it('UC-MOTOR-65 · com menos de 5 empresas não nasce taxa global', function () {
    foreach ([1, 2, 3, 5] as $biz) {
        pesosGlobaisPeso($biz, 'cobrar_cliente:31-60', 6, 10);
    }

    $r = app(PesosEntreEmpresas::class)->recalcular(CarbonImmutable::parse('2026-12-14'));

    expect($r['acoes'])->toBe(0)
        ->and($r['abaixo_do_minimo'])->toBe(1)
        ->and(DB::table('forja_motor_pesos_globais')->count())->toBe(0)
        ->and(PesosEntreEmpresas::globais())->toBe([]);
});

it('UC-MOTOR-66 · com 5 ou mais empresas a soma é gravada por tipo de ação', function () {
    foreach ([1, 2, 3, 5, 6] as $i => $biz) {
        pesosGlobaisPeso($biz, 'cobrar_cliente:31-60', $i + 1, 10); // 1+2+3+4+5 = 15 de 50
    }
    pesosGlobaisPeso(7, 'lembrar_orcamento:enviado', 3, 4); // uma empresa só: não entra

    $r = app(PesosEntreEmpresas::class)->recalcular(CarbonImmutable::parse('2026-12-14'));

    expect($r['acoes'])->toBe(1);
    $g = DB::table('forja_motor_pesos_globais')->where('acao_chave', 'cobrar_cliente:31-60')->first();
    expect((int) $g->sucessos)->toBe(15)
        ->and((int) $g->tentativas)->toBe(50)
        ->and((int) $g->empresas)->toBe(5)
        ->and((string) $g->atualizado_em)->toStartWith('2026-12-14')
        ->and(DB::table('forja_motor_pesos_globais')->where('acao_chave', 'lembrar_orcamento:enviado')->exists())->toBeFalse()
        ->and(PesosEntreEmpresas::globais())->toBe(['cobrar_cliente:31-60' => ['sucessos' => 15, 'tentativas' => 50]]);
});

it('UC-MOTOR-67 · empresa que não compartilha fica fora da soma e da contagem', function () {
    foreach ([1, 2, 3, 5, 6] as $biz) {
        pesosGlobaisPeso($biz, 'cobrar_cliente:31-60', 5, 10);
    }
    pesosGlobaisPeso(7, 'cobrar_cliente:31-60', 100, 100);
    pesosGlobaisPolitica(7, false);
    pesosGlobaisPolitica(8, true); // política sem peso: não muda nada

    app(PesosEntreEmpresas::class)->recalcular(CarbonImmutable::parse('2026-12-14'));
    $g = DB::table('forja_motor_pesos_globais')->where('acao_chave', 'cobrar_cliente:31-60')->first();
    expect((int) $g->sucessos)->toBe(25)->and((int) $g->tentativas)->toBe(50)->and((int) $g->empresas)->toBe(5);

    // uma das cinco desliga o compartilhamento: cai abaixo do mínimo e a linha some
    pesosGlobaisPolitica(6, false);
    $r = app(PesosEntreEmpresas::class)->recalcular(CarbonImmutable::parse('2026-12-21'));
    expect($r['removidas'])->toBe(1)
        ->and(DB::table('forja_motor_pesos_globais')->count())->toBe(0);
});

it('UC-MOTOR-68 · a tabela global não guarda empresa, cliente, valor nem nome', function () {
    foreach ([1, 2, 3, 5, 6, 7, 8] as $biz) {
        pesosGlobaisPeso($biz, 'cobrar_cliente:0-30', 4, 9);
    }
    app(PesosEntreEmpresas::class)->recalcular(CarbonImmutable::parse('2026-12-14'));

    $colunas = Schema::getColumnListing('forja_motor_pesos_globais');
    sort($colunas);
    expect($colunas)->toBe(['acao_chave', 'atualizado_em', 'empresas', 'id', 'sucessos', 'tentativas']);
    foreach ($colunas as $c) {
        expect($c)->not->toContain('business')->not->toContain('cliente')->not->toContain('contact')->not->toContain('rs_');
    }

    // uma linha por tipo de ação, nunca uma por empresa
    expect(DB::table('forja_motor_pesos_globais')->count())->toBe(1);
    $linha = (array) DB::table('forja_motor_pesos_globais')->first();
    expect($linha['empresas'])->toEqual(7)
        ->and($linha['tentativas'])->toEqual(63)
        ->and(array_keys($linha))->not->toContain('business_id');
});

it('UC-MOTOR-69 · recalcular de novo não duplica (idempotente)', function () {
    foreach ([1, 2, 3, 5, 6] as $biz) {
        pesosGlobaisPeso($biz, 'cobrar_cliente:61-90', 2, 4);
    }
    $p = app(PesosEntreEmpresas::class);
    $p->recalcular(CarbonImmutable::parse('2026-12-14'));
    DB::table('forja_motor_pesos')->where('business_id', 1)->update(['sucessos' => 4, 'tentativas' => 8]);
    $p->recalcular(CarbonImmutable::parse('2026-12-21'));

    expect(DB::table('forja_motor_pesos_globais')->count())->toBe(1);
    $g = DB::table('forja_motor_pesos_globais')->first();
    expect((int) $g->sucessos)->toBe(12)->and((int) $g->tentativas)->toBe(24);
});

it('UC-MOTOR-70 · chance com ponto de partida entre empresas', function () {
    // sem taxa global: a regra de sempre
    expect(ChanceComPrior::chance(3, 5))->toBe(Regras::chance(3, 5))
        ->and(ChanceComPrior::chance(3, 5, null, null, 4))->toBe(Regras::chance(3, 5))
        ->and(ChanceComPrior::chance(3, 5, 0, 0, 4))->toBe(Regras::chance(3, 5))
        ->and(ChanceComPrior::chance(3, 5, 80, 100, 0))->toBe(Regras::chance(3, 5)); // k = 0 desliga

    // empresa nova, outras acertam 80%: (0 + 4×0,8 + 1) ÷ (0 + 4 + 2) = 0,7
    expect(ChanceComPrior::chance(0, 0, 80, 100, 4))->toEqualWithDelta(0.7, 1e-9);
    // taxa global de 50% mantém a empresa nova no neutro
    expect(ChanceComPrior::chance(0, 0, 50, 100, 4))->toEqualWithDelta(0.5, 1e-9);
    // com histórico próprio grande, manda o que a empresa mediu
    $propria = Regras::chance(10, 100);
    expect(abs(ChanceComPrior::chance(10, 100, 90, 100, 4) - $propria))->toBeLessThan(0.04);
    // entre 0 e 1 sempre
    expect(ChanceComPrior::chance(5, 2, 999, 10, 4))->toBeLessThanOrEqual(1.0)->toBeGreaterThan(0.0);

    expect(ChanceComPrior::fonte(0, null, null))->toBe('sem histórico: chance neutra 50%')
        ->and(ChanceComPrior::fonte(3, null, null))->toBe('histórico desta empresa')
        ->and(ChanceComPrior::fonte(0, 80, 100, 4))->toContain('80%');
});
