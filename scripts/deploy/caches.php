<?php

/**
 * Limpa e refaz os caches do Laravel num processo só. Roda no deploy, com o site em maintenance
 * (scripts/deploy/janela-remota.sh), depois que o código novo entrou.
 *
 * Eram seis `php artisan` em sequência, e cada um subia a aplicação de novo (~1,3 s no servidor).
 * O bootstrap/cache/config.php sai ANTES de subir: com ele, os comandos rodariam com a config do
 * código anterior (por exemplo, limpando o cache store errado).
 *
 * Sem route:cache de propósito: em produção o routes-v7.php some logo depois de gerado e toda
 * rota autenticada dá 500 (hotfix 2026-05-27).
 *
 * Sai 1 no primeiro comando que falhar.
 */

declare(strict_types=1);

$raiz = getcwd();
@unlink($raiz . '/bootstrap/cache/config.php');
if (is_file($raiz . '/bootstrap/cache/config.php')) {
    fwrite(STDERR, "não consegui apagar bootstrap/cache/config.php\n");
    exit(1);
}

define('LARAVEL_START', microtime(true));
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$artisan = $app->make(Illuminate\Contracts\Console\Kernel::class);

// config:cache por último: ele sobe outra aplicação e troca a que as facades usam.
foreach (['route:clear', 'view:clear', 'cache:clear', 'package:discover', 'config:cache'] as $comando) {
    try {
        $rc = $artisan->call($comando);
    } catch (Throwable $e) {
        $rc = 1;
        fwrite(STDERR, $e->getMessage() . "\n");
    }
    echo "$comando: " . ($rc === 0 ? 'ok' : "FALHOU ($rc)") . "\n";
    if ($rc !== 0) {
        fwrite(STDERR, $artisan->output());
        exit(1);
    }
}
if (! is_file($raiz . '/bootstrap/cache/config.php')) {
    fwrite(STDERR, "config:cache não deixou o bootstrap/cache/config.php\n");
    exit(1);
}
