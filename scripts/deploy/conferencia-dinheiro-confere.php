<?php

/**
 * Confere, só lendo, se a conferência diária do dinheiro está ligada e agendada em produção e quantas
 * pessoas da equipe recebem o aviso. Não roda a conferência, não grava e não imprime nome de ninguém.
 */

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$evento = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
    ->first(fn ($e) => str_contains((string) $e->command, 'financeiro:conferir-dinheiro'));
$equipe = Modules\Financeiro\Console\Commands\ConferirDinheiroCommand::equipe();

echo json_encode([
    '_meta' => ['schema' => 'conferencia-dinheiro-confere/v1'],
    'ligada' => (bool) config('financeiro.conferencia_diaria.enabled'),
    'agendada' => $evento?->expression,
    'fuso' => $evento ? (string) ($evento->timezone ?: config('app.timezone')) : null,
    'roda_neste_ambiente' => $evento !== null && $evento->runsInEnvironment(app()->environment()) && $evento->filtersPass(app()),
    'pessoas_da_equipe' => $equipe->count(),
    'sino_mostra' => app(App\Utils\ModuleUtil::class)->isModuleInstalled('Financeiro'),
], JSON_UNESCAPED_UNICODE), "\n";
