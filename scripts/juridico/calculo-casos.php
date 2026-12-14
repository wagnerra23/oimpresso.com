<?php

/*
 * Runner PHP puro dos casos de referência do cálculo previdenciário (US-JURIDICO-009). Roda sem vendor:
 *
 *     php scripts/juridico/calculo-casos.php            # casos + propriedades
 *     php scripts/juridico/calculo-casos.php --memoria  # imprime também a memória de um cálculo completo
 *
 * Sai 0 se todos os casos batem com o esperado (tolerância de 1 centavo), 1 se algum diverge.
 */

declare(strict_types=1);

$raiz = dirname(__DIR__, 2);
if (! function_exists('config')) {
    // O SimuladorLc142 do Direitos lê config() só para o texto do aviso; fora do Laravel devolve o padrão.
    function config($chave = null, $padrao = null)
    {
        return $padrao;
    }
}
foreach (['DadoOficialAusente', 'Tabelas', 'Tempo', 'SalarioDeBeneficio', 'FatorPrevidenciario', 'RendaMensalInicial', 'RegrasDeAposentadoria', 'CalculadoraPrevidenciaria'] as $classe) {
    require_once "{$raiz}/Modules/Juridico/Services/Calculo/{$classe}.php";
}
require_once "{$raiz}/Modules/Direitos/Services/SimuladorLc142.php";

use Modules\Direitos\Services\SimuladorLc142;
use Modules\Juridico\Services\Calculo\CalculadoraPrevidenciaria;
use Modules\Juridico\Services\Calculo\RendaMensalInicial;
use Modules\Juridico\Services\Calculo\Tabelas;

$tabelas = new Tabelas();
$ctx = ['tabelas' => $tabelas, 'renda' => new RendaMensalInicial($tabelas), 'calc' => new CalculadoraPrevidenciaria($tabelas, new SimuladorLc142()), 'lc142' => new SimuladorLc142()];

function bate(mixed $obtido, mixed $esperado): bool
{
    if (is_float($esperado) || is_float($obtido)) {
        return is_numeric($obtido) && abs((float) $obtido - (float) $esperado) <= 0.0051;
    }

    return $obtido === $esperado;
}

$casos = require "{$raiz}/Modules/Juridico/Tests/Unit/Calculo/casos-referencia.php";
$falhas = 0;
foreach ($casos as $caso) {
    try {
        $obtido = ($caso['executar'])($ctx);
    } catch (Throwable $e) {
        $obtido = ['erro' => $e->getMessage()];
    }
    $ok = true;
    $linhas = [];
    foreach ($caso['esperado'] as $k => $esp) {
        $got = $obtido[$k] ?? ($obtido['erro'] ?? null);
        $b = bate($got, $esp);
        $ok = $ok && $b;
        $linhas[] = sprintf('    %-30s esperado %-12s obtido %-12s %s', $k, var_export($esp, true), var_export($got, true), $b ? 'ok' : 'DIVERGE');
    }
    $falhas += $ok ? 0 : 1;
    printf("%s %s · %s%s\n", $ok ? '✔' : '✘', $caso['id'], $caso['titulo'], isset($caso['divergencia']) ? ' [fonte corrigida]' : '');
    if (! $ok || in_array('-v', $argv, true)) {
        echo implode("\n", $linhas), "\n";
    }
}

// Propriedades: RMI entre piso e teto; regra de 100% nunca abaixo da de 60%+2% para o mesmo SB.
$renda = $ctx['renda'];
mt_srand(20261204);
$prop = 0;
for ($i = 0; $i < 2000; $i++) {
    $ano = mt_rand(2020, 2026);
    $dib = sprintf('%d-%02d-01', $ano, mt_rand(1, 12));
    $sb = mt_rand(100, 2000000) / 100;
    $sexo = mt_rand(0, 1) ? 'M' : 'F';
    $dias = mt_rand(0, 45 * 365);
    $c = $renda->coeficienteEc103($sexo, $dias)['coeficiente'];
    $r60 = $renda->rmi($sb, $c, $dib);
    $r100 = $renda->rmi($sb, 1.0, $dib);
    // A EC 103 não limita o coeficiente a 100% (art. 26 §2º): acima de 40 anos (H) / 35 (M) a regra de 60%+2% passa
    // a de 100% — a comparação só vale até esse tempo (ver CALC-25).
    $ateCem = intdiv($dias, 365) <= ($sexo === 'M' ? 40 : 35);
    if ($r60['rmi'] < $r60['piso'] - 1e-9 || $r60['rmi'] > $r60['teto'] + 1e-9 || ($ateCem && $r100['rmi'] + 1e-9 < $r60['rmi'])) {
        $prop++;
        printf("✘ propriedade violada: dib %s sb %.2f coef %.2f → %.2f / %.2f\n", $dib, $sb, $c, $r60['rmi'], $r100['rmi']);
    }
}
printf("%s propriedades (2.000 sorteios): piso ≤ RMI ≤ teto e 100%% ≥ 60%%+2%% (até 40 anos H / 35 M)\n", $prop === 0 ? '✔' : '✘');

if (in_array('--memoria', $argv, true)) {
    $salarios = [];
    for ($a = 1995; $a <= 2026; $a++) {
        for ($m = 1; $m <= 12; $m++) {
            if (sprintf('%d-%02d', $a, $m) < '2026-06') {
                $salarios[sprintf('%d-%02d', $a, $m)] = 1000 + ($a - 1995) * 120;
            }
        }
    }
    $r = $ctx['calc']->calcular(['sexo' => 'F', 'nascimento' => '1965-03-10', 'referencia' => '2026-06-15', 'periodos' => [['inicio' => '1995-01-01', 'fim' => null]], 'salarios' => $salarios]);
    unset($r['valores']['salario_de_beneficio']['memoria']['linhas']);
    echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
}

printf("\n%d casos · %d batem · %d divergem\n", count($casos), count($casos) - $falhas, $falhas);
exit($falhas + $prop > 0 ? 1 : 0);
