<?php

declare(strict_types=1);

use Spatie\Backup\Tasks\Backup\DbDumperFactory;

/**
 * O dump do backup leva as rotinas (procedures) do banco.
 *
 * O 1º teste de restauração com o zip de produção (2026-12-14) mostrou 2 procedures do resumo
 * diário da Jana fora do zip: o mysqldump só as inclui com `--routines`. Restaurado o banco, a
 * tabela `migrations` já as dá por criadas, então nada as recria depois.
 */
it('o comando de dump do backup inclui as rotinas do banco', function () {
    $comando = DbDumperFactory::createFromConnection('mysql')->getDumpCommand('/tmp/dump.sql', '/tmp/credenciais');

    expect($comando)->toContain('--routines');
});
