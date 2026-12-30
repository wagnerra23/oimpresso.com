<?php

declare(strict_types=1);

/**
 * Escreve tests/Feature/Architecture/rotas-que-gravam.json (que teste prova cada rota) e rotas-sem-prova.txt.
 *
 *   GRAVACOES_DE_OUTRA_PESSOA=/tmp/rotas.jsonl vendor/bin/pest <arquivos de teste>
 *   php scripts/tests/rotas-que-gravam.php /tmp/rotas.jsonl [--so-somar]
 *
 * Com --so-somar, junta ao que já existe (uma rota nova); sem, refaz tudo. Escolhe os testes para provar todas com poucos.
 */
$raiz = dirname(__DIR__, 2);
$pasta = "{$raiz}/tests/Feature/Architecture";
$somar = in_array('--so-somar', $argv, true);
$provas = $somar ? json_decode((string) file_get_contents("{$pasta}/rotas-que-gravam.json"), true) : [];

$provaDe = [];
foreach (array_filter(array_slice($argv, 1), fn (string $a): bool => $a[0] !== '-') as $relatorio) {
    foreach (file($relatorio) as $linha) {
        $l = json_decode($linha, true);
        if (isset($l['gravou']) && ! isset($provas[$l['rota']])) {
            $provaDe[json_encode(['arquivo' => $l['arquivo'], 'teste' => $l['teste']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)][$l['rota']] = true;
        }
    }
}
while ($provaDe !== []) { // o teste que prova mais rotas ainda sem prova, até acabar
    uasort($provaDe, fn (array $a, array $b): int => count($b) <=> count($a));
    $teste = (string) array_key_first($provaDe);
    foreach (array_keys($provaDe[$teste]) as $rota) {
        $provas[$rota] = json_decode($teste, true);
    }
    $provaDe = array_filter(array_map(fn (array $rotas): array => array_diff_key($rotas, $provas), $provaDe));
}
ksort($provas);
file_put_contents("{$pasta}/rotas-que-gravam.json", json_encode($provas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
echo count($provas).' rotas provadas por '.count(array_unique(array_map(json_encode(...), $provas)))." testes\n";
