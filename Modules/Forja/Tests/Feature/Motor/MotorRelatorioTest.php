<?php

declare(strict_types=1);

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Forja\Entities\Motor\Relatorio;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\CasosComparaveis;
use Modules\Forja\Services\Motor\NaturezaDoValor;
use Modules\Forja\Services\Motor\RelatorioMensal;
use Modules\Forja\Services\Motor\ResultadoDaSemana;

uses(Tests\TestCase::class);

/**
 * Relatório mensal tratado × grupo de controle do motor (ADR 0496 item 5).
 *
 * Empresas 1 e 2 — nunca a 4, que é produção. Os números vêm dos resultados medidos
 * no mês; ganho e R$ atribuível só aparecem com ao menos 10 casos em cada grupo.
 * Era-sqlite: tabelas do motor pelas próprias migrations; só roda no sqlite :memory:.
 * Onda B (UC-MOTOR-189): o resultado da semana em uma linha sai da mesma base.
 *
 * @covers-us US-FORJA-014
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
 * Todos com a marca do sorteio, como o ciclo grava.
 */
function relatorioMotorCasos(int $biz, string $acao, string $grupo, int $n, int $sucessos, float $rsPorSucesso, string $medidoEm = '2026-11-20'): void
{
    static $seq = 0;
    for ($i = 0; $i < $n; $i++) {
        $seq++;
        $ok = $i < $sucessos;
        $tarefaId = DB::table('forja_motor_tarefas')->insertGetId([
            'business_id' => $biz, 'ciclo_data' => '2026-11-01', 'objetivo' => 'caixa', 'acao_tipo' => $acao,
            'acao_chave' => $acao.':x', 'chave' => 'caso:'.$seq, 'titulo' => 'Caso '.$seq, 'explicacao' => json_encode([CasosComparaveis::MARCA => 14]),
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

it('UC-MOTOR-74 · só entram resultados medidos no mês; não aprovado conta, e caso fora do sorteio não', function () {
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 3, 3, 100.0, '2026-11-30');
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 5, 5, 100.0, '2026-10-31'); // mês anterior
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 5, 5, 100.0, '2026-12-01'); // mês seguinte
    // Não aprovado (fora do peso) segue na comparação: tirá-lo deixaria só os casos escolhidos.
    DB::table('forja_motor_resultados')->where('medido_em', '2026-11-30')->limit(1)->update(['contou_para_peso' => false]);

    // Sem a marca do sorteio (antes da regra, ou pedido pelo dono): fora.
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 1, 1, 100.0, '2026-11-29');
    $sem = DB::table('forja_motor_resultados')->where('medido_em', '2026-11-29')->value('tarefa_id');
    DB::table('forja_motor_tarefas')->where('id', $sem)->update(['explicacao' => '{}']);

    $r = relatorioMotorGerar(1);

    expect($r->dados['linhas'][0]['tratados'])->toBe(3)
        ->and($r->dados['tratados'])->toBe(3);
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
        ->and($r->texto)->toBe('Relatório de novembro de 2026: ainda não há caso medido para comparar com o grupo de controle.');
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
        ->and(array_keys($tela))->toBe(['mes', 'texto', 'linhas', 'total_atribuivel', 'total_estimado'])
        ->and(array_keys($tela['linhas'][0]))->toBe(['acao', 'rotulo', 'natureza', 'tratados', 'controle', 'taxa_tratado', 'taxa_controle', 'uplift_por_caso', 'atribuivel', 'amostra_pequena'])
        ->and($tela['linhas'][0]['rotulo'])->toBe('Cobrar cliente com título vencido')
        ->and($tela['total_atribuivel'])->toEqual(800.0) // (120 − 40) × 10
        ->and(RelatorioMensal::paraTela(null))->toBeNull();
});

it('UC-MOTOR-79 · relatório exige empresa', function () {
    app(RelatorioMensal::class)->gerar(0, CarbonImmutable::parse('2026-11-01'));
})->throws(InvalidArgumentException::class);

// ── Onda B: resultado da semana em uma linha ───────────────────────────────────

function relatorioMotorSemana(int $biz, string $hoje = '2026-12-14'): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(ResultadoDaSemana::class)->calcular($biz, CarbonImmutable::parse($hoje)));
}

it('UC-MOTOR-189 · a semana passada em uma linha: quanto o motor trouxe a mais que o controle, em quantos cartões', function () {
    // Controle dos últimos 90 dias: 10 casos, 4 deram certo com 300 cada → 120 por caso.
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_CONTROLE, 10, 4, 300, '2026-11-20');
    // Semana de 07/12 a 13/12: 5 tratados, 4 deram certo com 500 cada → 2000 no total.
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 5, 4, 500, '2026-12-09');
    // Fora da semana (antes e no próprio dia): não entram.
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 3, 3, 900, '2026-12-06');
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 2, 2, 900, '2026-12-14');
    // Tipo sem controle suficiente: fica de fora, e a linha diz.
    relatorioMotorCasos(1, 'lembrar_orcamento', Tarefa::GRUPO_TRATADO, 2, 2, 700, '2026-12-10');
    // Outra empresa, mesma semana: não entra.
    relatorioMotorCasos(2, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 9, 9, 5000, '2026-12-09');

    $s = relatorioMotorSemana(1);

    expect($s['inicio'])->toBe('2026-12-07')
        ->and($s['fim'])->toBe('2026-12-13')
        ->and($s['suficiente'])->toBeTrue()
        ->and($s['a_mais'])->toEqual(1400.0) // 2000 − 5 × 120
        ->and($s['cartoes'])->toBe(5)
        ->and($s['sem_base'])->toBe(2)
        ->and($s['texto'])->toStartWith('Na semana passada (07/12 a 13/12), o motor trouxe ')
        ->and($s['texto'])->toContain('recebidos a mais que o grupo de controle, em 5 casos.')
        ->and($s['texto'])->toContain('2 casos ficaram de fora: o grupo de controle desse tipo ainda é pequeno.');

    // Qualquer dia da semana seguinte olha a mesma semana fechada.
    expect(relatorioMotorSemana(1, '2026-12-17')['a_mais'])->toEqual(1400.0);
});

it('UC-MOTOR-189 · sem dado suficiente, a linha diz isso em vez de inventar número', function () {
    $vazia = relatorioMotorSemana(1);
    expect($vazia['suficiente'])->toBeFalse()
        ->and($vazia['a_mais'])->toBeNull()
        ->and($vazia['cartoes'])->toBe(0)
        ->and($vazia['texto'])->toBe('Na semana passada (07/12 a 13/12), nenhum caso sorteado para o motor teve o resultado medido ainda: sem número para comparar com o grupo de controle.');

    // Tratados medidos, mas o controle ainda tem menos de 10 casos.
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_CONTROLE, 9, 3, 300, '2026-11-20');
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 1, 1, 500, '2026-12-08');
    $pequena = relatorioMotorSemana(1);
    expect($pequena['suficiente'])->toBeFalse()
        ->and($pequena['a_mais'])->toBeNull()
        ->and($pequena['texto'])->toContain('1 caso do motor teve o resultado medido, mas o grupo de controle ainda é pequeno (menos de 10 casos por tipo)')
        ->and($pequena['texto'])->not->toContain('R$');

    // Controle velho (mais de 90 dias antes do fim da semana) não conta como base.
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_CONTROLE, 5, 5, 300, '2026-08-01');
    expect(relatorioMotorSemana(1)['suficiente'])->toBeFalse();

    // Linha negativa, no singular: o controle trouxe mais.
    expect(ResultadoDaSemana::texto(CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-13'), -50.0, 1, 0))
        ->toContain('a menos que o grupo de controle, em 1 caso.')
        ->and(fn () => app(ResultadoDaSemana::class)->calcular(0, CarbonImmutable::parse('2026-12-14')))->toThrow(InvalidArgumentException::class);
});

// ── Comparação sem escolher os melhores casos, e recebido separado de estimado ──

it('UC-MOTOR-535 · motor sem efeito nenhum não vira ganho só porque o dono aprovou os melhores casos', function () {
    // 20 do motor e 20 do controle, metade paga 100 nos dois lados: efeito real zero.
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_TRATADO, 20, 10, 100.0);
    relatorioMotorCasos(1, 'cobrar_cliente', Tarefa::GRUPO_CONTROLE, 20, 10, 100.0);
    // O dono aprovou justamente os 10 que pagaram; os outros expiraram.
    $ruins = DB::table('forja_motor_resultados')->where('grupo', Tarefa::GRUPO_TRATADO)->where('sucesso', false)->pluck('tarefa_id');
    DB::table('forja_motor_resultados')->whereIn('tarefa_id', $ruins)->update(['contou_para_peso' => false]);
    DB::table('forja_motor_tarefas')->whereIn('id', $ruins)->update(['status' => Tarefa::EXPIRADA]);

    $l = relatorioMotorGerar(1)->dados['linhas'][0];

    // A conta antiga (só aprovados) dava 100 − 50 = 50 por caso, 500 no mês.
    expect($l['tratados'])->toBe(20)
        ->and($l['uplift_por_caso'])->toEqual(0.0)
        ->and($l['atribuivel'])->toEqual(0.0)
        ->and($l['confianca'])->toBe('diferença pode ser acaso');
});

it('UC-MOTOR-536 · o mesmo caso proposto de novo dentro do intervalo conta uma vez só', function () {
    $c = fn (string $ciclo, string $chave = 'cliente:10', string $acao = 'cobrar_cliente') => ['acao' => $acao, 'chave' => $chave, 'ciclo' => $ciclo, 'intervalo' => 14];

    $ficam = CasosComparaveis::umaPorCaso([$c('2026-11-17'), $c('2026-11-01'), $c('2026-11-09'), $c('2026-11-09', 'cliente:11'), $c('2026-11-09', 'cliente:10', 'lembrar_orcamento')]);

    // 01 conta, 09 cai (8 dias), 17 conta (16 dias depois do que contou); outro caso e outra ação não se misturam.
    expect(array_map(fn (array $x) => $x['ciclo'].' '.$x['acao'].' '.$x['chave'], $ficam))->toBe([
        '2026-11-01 cobrar_cliente cliente:10', '2026-11-09 cobrar_cliente cliente:11',
        '2026-11-09 lembrar_orcamento cliente:10', '2026-11-17 cobrar_cliente cliente:10',
    ])->and(CasosComparaveis::umaPorCaso([$c('2026-11-01'), $c('2026-11-15')]))->toHaveCount(2);
});

it('UC-MOTOR-537 · dinheiro recebido e valor estimado nunca se somam, nem em relatório já gravado', function () {
    foreach (['cobrar_cliente', 'retomar_negocio'] as $acao) {
        relatorioMotorCasos(1, $acao, Tarefa::GRUPO_TRATADO, 10, 6, 200.0);
        relatorioMotorCasos(1, $acao, Tarefa::GRUPO_CONTROLE, 10, 2, 200.0);
    }
    $r = relatorioMotorGerar(1);

    expect($r->dados['total_atribuivel'])->toEqual(800.0) // (120 − 40) × 10, só a cobrança
        ->and($r->dados['total_estimado'])->toEqual(800.0)
        ->and($r->texto)->toContain('Dinheiro recebido atribuível ao motor no mês: R$ 800,00')
        ->and($r->texto)->toContain('Valor estimado atribuível no mês: R$ 800,00. Não é dinheiro em caixa')
        ->and(NaturezaDoValor::de('cobrar_cliente:31-60'))->toBe('recebido')
        ->and(NaturezaDoValor::de('acao_que_nao_existe'))->toBe('estimado');

    // Relatório de antes da regra guardou a soma das duas: a tela separa pelas linhas.
    $r->update(['dados' => array_merge(array_diff_key($r->dados, ['total_estimado' => 1]), ['total_atribuivel' => 1600.0])]);
    $tela = RelatorioMensal::paraTela($r->refresh());
    expect($tela['total_atribuivel'])->toEqual(800.0)->and($tela['total_estimado'])->toEqual(800.0);
});

it('UC-MOTOR-537 · na semana, a parte estimada sai em frase própria', function () {
    relatorioMotorCasos(1, 'retomar_negocio', Tarefa::GRUPO_CONTROLE, 10, 5, 100, '2026-11-20');
    relatorioMotorCasos(1, 'retomar_negocio', Tarefa::GRUPO_TRATADO, 2, 2, 400, '2026-12-09');

    $s = relatorioMotorSemana(1);

    expect($s['a_mais'])->toBeNull()
        ->and($s['a_mais_estimado'])->toEqual(700.0) // 800 − 2 × 50
        ->and($s['suficiente'])->toBeTrue()
        ->and($s['texto'])->toContain('ainda sem dinheiro recebido para comparar')
        ->and($s['texto'])->toContain('Em valor estimado, que não é dinheiro em caixa, trouxe R$ 700,00 a mais que o controle, em 2 casos.');
});

it('UC-MOTOR-544 · o mesmo pagamento em duas ações conta uma vez, e o controle não perde nada', function () {
    $c = fn (string $acao, string $medido, array $baixas, string $grupo = Tarefa::GRUPO_TRATADO) => [
        'acao' => $acao, 'grupo' => $grupo, 'ciclo' => '2026-11-01', 'medido_em' => $medido, 'rs' => (float) array_sum($baixas), 'baixas' => $baixas,
    ];
    $casos = CasosComparaveis::semBaixaRepetida([
        $c('cobrar_cliente', '2026-11-20', [7 => 100.0, 8 => 50.0]),      // a 7 já contou no lembrete
        $c('lembrar_titulo_grande', '2026-11-10', [7 => 100.0]),
        $c('cobrar_cliente', '2026-11-25', [7 => 100.0], Tarefa::GRUPO_CONTROLE),
        ['acao' => 'cobrar_cliente', 'grupo' => Tarefa::GRUPO_TRATADO, 'ciclo' => '2026-11-01', 'medido_em' => '2026-11-26', 'rs' => 30.0], // medido antes desta regra
    ]);

    expect(array_map(fn (array $x) => [$x['acao'], $x['rs']], $casos))->toBe([
        ['lembrar_titulo_grande', 100.0], ['cobrar_cliente', 50.0], ['cobrar_cliente', 100.0], ['cobrar_cliente', 30.0],
    ]);
    // O motor soma 150 dos dois pagamentos (100 + 50), e não 250.
    $motor = array_filter(array_slice($casos, 0, 3), fn (array $x) => $x['grupo'] === Tarefa::GRUPO_TRATADO);
    expect(array_sum(array_column($motor, 'rs')))->toBe(150.0);
});

it('UC-MOTOR-544 · no relatório do mês, dez pagamentos vistos por duas ações somam dez, e não vinte', function () {
    foreach (['cobrar_cliente', 'lembrar_titulo_grande'] as $acao) {
        relatorioMotorCasos(1, $acao, Tarefa::GRUPO_TRATADO, 10, 10, 100.0);
        relatorioMotorCasos(1, $acao, Tarefa::GRUPO_CONTROLE, 10, 0, 0.0);
        $ids = DB::table('forja_motor_resultados')->where('acao_chave', $acao.':x')->where('grupo', Tarefa::GRUPO_TRATADO)->orderBy('id')->pluck('id');
        foreach ($ids as $i => $id) {
            DB::table('forja_motor_resultados')->where('id', $id)->update(['dados' => json_encode(['baixas' => [$i + 1 => 100.0]])]);
        }
    }

    expect(relatorioMotorGerar(1)->dados['total_atribuivel'])->toEqual(1000.0);
});

it('UC-MOTOR-544 · cada baixa vale até completar o que o título tinha em aberto', function () {
    $b = fn (int $id, int $titulo, float $valor) => (object) ['id' => $id, 'titulo_id' => $titulo, 'valor_baixa' => $valor];
    expect(Modules\Forja\Services\Motor\Coletores\TitulosVencidosColetor::ateOAberto([$b(1, 5, 60.0), $b(2, 5, 60.0), $b(3, 5, 10.0), $b(4, 6, 20.0), $b(5, 9, 99.0)], [5 => 100.0, 6 => 30.0]))
        ->toBe([1 => 60.0, 2 => 40.0, 4 => 20.0]);
});
