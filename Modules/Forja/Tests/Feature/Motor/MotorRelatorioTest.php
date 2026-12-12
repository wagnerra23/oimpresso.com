<?php

declare(strict_types=1);

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Forja\Entities\Motor\Relatorio;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\RelatorioMensal;

uses(Tests\TestCase::class);

/**
 * Relatório mensal tratado × grupo de controle do motor (ADR 0496 item 5).
 *
 * Empresas 1 e 2 — nunca a 4, que é produção. Os números vêm dos resultados medidos
 * no mês; ganho e R$ atribuível só aparecem com ao menos 10 casos em cada grupo.
 * Era-sqlite: tabelas do motor pelas próprias migrations; só roda no sqlite :memory:.
 */
function relatorioMotorMigrations(): array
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

function relatorioMotorDerrubar(): void
{
    foreach (array_reverse(relatorioMotorMigrations()) as $m) {
        $m->down();
    }
}

/**
 * Cria $n casos medidos (tarefa + resultado) de uma ação e grupo.
 * Tratado entra aprovado e contando para o peso; controle entra como controle.
 */
function relatorioMotorCasos(int $biz, string $acao, string $grupo, int $n, int $sucessos, float $rsPorSucesso, string $medidoEm = '2026-11-20'): void
{
    static $seq = 0;
    for ($i = 0; $i < $n; $i++) {
        $seq++;
        $ok = $i < $sucessos;
        $tarefaId = DB::table('forja_motor_tarefas')->insertGetId([
            'business_id' => $biz, 'ciclo_data' => '2026-11-01', 'objetivo' => 'caixa', 'acao_tipo' => $acao,
            'acao_chave' => $acao.':x', 'chave' => 'caso:'.$seq, 'titulo' => 'Caso '.$seq, 'explicacao' => '{}',
            'rs_em_jogo' => 1000, 'chance' => 0.5, 'urgencia' => 1, 'minutos_dono' => 3, 'risco' => 0.1, 'pontuacao' => 1,
            'grupo' => $grupo, 'aviso' => null,
            'status' => $grupo === Tarefa::GRUPO_CONTROLE ? Tarefa::CONTROLE : Tarefa::APROVADA,
        ]);
        DB::table('forja_motor_resultados')->insert([
            'business_id' => $biz, 'tarefa_id' => $tarefaId, 'acao_chave' => $acao.':x', 'grupo' => $grupo,
            'contou_para_peso' => $grupo === Tarefa::GRUPO_TRATADO, 'sucesso' => $ok,
            'rs_em_jogo' => 1000, 'rs_recuperado' => $ok ? $rsPorSucesso : 0, 'medido_em' => $medidoEm,
        ]);
    }
}

function relatorioMotorGerar(int $biz, string $mes = '2026-11-01'): Relatorio
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(RelatorioMensal::class)->gerar($biz, CarbonImmutable::parse($mes)));
}

function relatorioMotorContar(int $biz): int
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => Relatorio::query()->where('business_id', $biz)->count());
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: tabelas sintéticas só no sqlite :memory:');
    }
    relatorioMotorDerrubar();
    foreach (relatorioMotorMigrations() as $m) {
        $m->up();
    }
});

afterEach(function () {
    if (config('database.default') !== 'sqlite') {
        return;
    }
    relatorioMotorDerrubar();
});

it('UC-MOTOR-71 · o relatório compara tratado e controle por ação com as contas certas', function () {
    // tratados: 20 casos, 12 deram certo, R$ 500 cada → R$ 300 por caso, 60%
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 20, 12, 500.0);
    // controle: 10 casos, 3 deram certo, R$ 500 cada → R$ 150 por caso, 30%
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_CONTROLE, 10, 3, 500.0);

    $r = relatorioMotorGerar(1);
    $l = $r->dados['linhas'][0];

    expect($r->business_id)->toBe(1)
        ->and($r->mes->toDateString())->toBe('2026-11-01')
        ->and($l['acao'])->toBe('cobrar_cliente')
        ->and($l['tratados'])->toBe(20)
        ->and($l['controle'])->toBe(10)
        ->and($l['taxa_tratado'])->toEqual(0.6)
        ->and($l['taxa_controle'])->toEqual(0.3)
        ->and($l['rs_por_caso_tratado'])->toEqual(300.0)
        ->and($l['rs_por_caso_controle'])->toEqual(150.0)
        ->and($l['uplift_por_caso'])->toEqual(150.0)
        ->and($l['atribuivel'])->toEqual(3000.0) // 150 × 20 tratados
        ->and($l['amostra_pequena'])->toBeFalse()
        ->and($r->dados['total_atribuivel'])->toEqual(3000.0)
        ->and($r->texto)->toContain('novembro de 2026')
        ->and($r->texto)->toContain('R$ 3.000,00');
});

it('UC-MOTOR-72 · com menos de 10 casos em um dos grupos diz amostra pequena e não afirma efeito', function () {
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 30, 25, 800.0);
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_CONTROLE, 9, 1, 800.0);
    relatorioMotorCasos(1, 'lembrar_orcamento', Tarefa::GRUPO_TRATADO, 4, 2, 100.0);

    $r = relatorioMotorGerar(1);
    $linhas = collect($r->dados['linhas'])->keyBy('acao');

    expect($linhas['cobrar_cliente']['amostra_pequena'])->toBeTrue()
        ->and($linhas['cobrar_cliente']['atribuivel'])->toBeNull()
        ->and($linhas['cobrar_cliente']['confianca'])->toBe('amostra pequena')
        ->and($linhas['lembrar_orcamento']['amostra_pequena'])->toBeTrue()
        ->and($linhas['lembrar_orcamento']['uplift_por_caso'])->toBeNull() // sem controle não há comparação
        ->and($r->dados['total_atribuivel'])->toBeNull()
        ->and($r->texto)->toContain('amostra pequena')
        ->and($r->texto)->toContain('ainda sem amostra suficiente')
        ->and($r->texto)->not->toContain('Ganho de');
});

it('UC-MOTOR-73 · o relatório de uma empresa não lê casos de outra', function () {
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 10, 5, 100.0);
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_CONTROLE, 10, 5, 100.0);
    relatorioMotorCasos(2, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 50, 50, 9999.0);
    relatorioMotorCasos(2, 'reativar_cliente', Tarefa::GRUPO_CONTROLE, 15, 0, 0.0);

    $r1 = relatorioMotorGerar(1);
    $r2 = relatorioMotorGerar(2);

    expect($r1->dados['linhas'])->toHaveCount(1)
        ->and($r1->dados['linhas'][0]['tratados'])->toBe(10)
        ->and($r1->dados['linhas'][0]['uplift_por_caso'])->toEqual(0.0)
        ->and($r1->texto)->not->toContain('9.999')
        ->and(collect($r2->dados['linhas'])->pluck('acao')->all())->toBe(['cobrar_cliente', 'reativar_cliente'])
        ->and(relatorioMotorContar(1))->toBe(1)
        ->and(relatorioMotorContar(2))->toBe(1);
});

it('UC-MOTOR-74 · só entram resultados medidos no mês e tratado não aprovado fica fora', function () {
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 3, 3, 100.0, '2026-11-30');
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 5, 5, 100.0, '2026-10-31'); // mês anterior
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 5, 5, 100.0, '2026-12-01'); // mês seguinte
    // tratado que não contou para o peso (não aprovado) não é "tratado" no relatório
    DB::table('forja_motor_resultados')->where('medido_em', '2026-11-30')->limit(1)->update(['contou_para_peso' => false]);

    $r = relatorioMotorGerar(1);

    expect($r->dados['linhas'][0]['tratados'])->toBe(2)
        ->and($r->dados['tratados'])->toBe(2);
});

it('UC-MOTOR-75 · gerar de novo o mesmo mês reescreve, sem duplicar', function () {
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 2, 1, 100.0);
    relatorioMotorGerar(1);
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 3, 3, 100.0);
    $r = relatorioMotorGerar(1, '2026-11-15');

    expect(relatorioMotorContar(1))->toBe(1)
        ->and($r->dados['linhas'][0]['tratados'])->toBe(5);
});

it('UC-MOTOR-76 · mês sem casos medidos gera relatório vazio e honesto', function () {
    $r = relatorioMotorGerar(1);

    expect($r->dados['linhas'])->toBe([])
        ->and($r->dados['total_atribuivel'])->toBeNull()
        ->and($r->texto)->toBe('Relatório de novembro de 2026: nenhum caso do motor foi medido no mês.');
});

it('UC-MOTOR-77 · a nota de confiança separa ganho provável de acaso', function () {
    $ganho = RelatorioMensal::linha('cobrar_cliente', ['n' => 50, 'ok' => 40, 'rs' => 20000.0], ['n' => 50, 'ok' => 15, 'rs' => 6000.0]);
    $acaso = RelatorioMensal::linha('cobrar_cliente', ['n' => 12, 'ok' => 6, 'rs' => 600.0], ['n' => 12, 'ok' => 5, 'rs' => 500.0]);
    $pior = RelatorioMensal::linha('cobrar_cliente', ['n' => 50, 'ok' => 10, 'rs' => 1000.0], ['n' => 50, 'ok' => 35, 'rs' => 3500.0]);

    expect($ganho['confianca'])->toBe('ganho provável')
        ->and($ganho['atribuivel'])->toEqual(14000.0) // (400 − 120) × 50
        ->and($acaso['confianca'])->toBe('diferença pode ser acaso')
        ->and($pior['confianca'])->toBe('controle foi melhor')
        ->and($pior['uplift_por_caso'])->toBeLessThan(0.0);
});

it('UC-MOTOR-78 · a tela recebe o relatório no formato do componente', function () {
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 10, 6, 200.0);
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_CONTROLE, 10, 2, 200.0);
    relatorioMotorGerar(1, '2026-10-01');
    relatorioMotorGerar(1, '2026-11-01');
    relatorioMotorGerar(2, '2026-12-01'); // de outra empresa e mais novo: não pode aparecer

    $tela = app(ContextoEmpresa::class)->comEmpresa(1, fn () => RelatorioMensal::paraTela(RelatorioMensal::ultimo(1)));

    expect($tela['mes'])->toBe('2026-11')
        ->and(array_keys($tela))->toBe(['mes', 'texto', 'linhas', 'total_atribuivel'])
        ->and(array_keys($tela['linhas'][0]))->toBe(['acao', 'rotulo', 'tratados', 'controle', 'taxa_tratado', 'taxa_controle', 'uplift_por_caso', 'atribuivel', 'amostra_pequena'])
        ->and($tela['linhas'][0]['rotulo'])->toBe('Cobrar cliente com título vencido')
        ->and($tela['total_atribuivel'])->toEqual(800.0) // (120 − 40) × 10
        ->and(RelatorioMensal::paraTela(null))->toBeNull();
});

it('UC-MOTOR-79 · relatório exige empresa', function () {
    app(RelatorioMensal::class)->gerar(0, CarbonImmutable::parse('2026-11-01'));
})->throws(InvalidArgumentException::class);
