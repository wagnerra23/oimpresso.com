<?php

/**
 * Confere, só lendo, como uma feature flag avalia para algumas empresas em produção.
 *
 * Uso: php scripts/deploy/flag-confere.php <flag> <business_id> [<business_id> ...]
 * Imprime JSON com o valor de FeatureFlagService::isOn para cada empresa. Não grava nada.
 */

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$flag = (string) ($argv[1] ?? '');
$bizs = array_map('intval', array_slice($argv, 2));
if ($flag === '' || $bizs === []) {
    fwrite(STDERR, "uso: php scripts/deploy/flag-confere.php <flag> <business_id>...\n");
    exit(2);
}

$svc = app(App\Services\FeatureFlagService::class);
$svc->clearCache();
$saida = ['_meta' => ['schema' => 'flag-confere/v1', 'flag' => $flag], 'empresas' => []];
foreach ($bizs as $b) {
    $saida['empresas'][(string) $b] = $svc->isOn($flag, ['business_id' => $b]);
}
echo json_encode($saida, JSON_UNESCAPED_UNICODE), "\n";
