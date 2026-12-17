<?php

declare(strict_types=1);

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Modules\Governance\Services\PlanHealthBriefLineService;

uses(Tests\TestCase::class);

/**
 * Qual binário as sondas do Daily Brief chamam (trait RodaSondaNode).
 *
 * O brief:generate roda no cron do Hostinger, que não herda o PATH do nvm: chamar
 * 'node' cru dava exit 127 e as 8 linhas saíam "não medido". O trait agora resolve
 * config → PATH → ~/.nvm (maior versão) → 'node'. Aqui o processo é fakeado e o
 * que se confere é o argv[0] que ele recebeu.
 */
function binarioUsadoPelaSonda(): ?string
{
    $usado = null;
    Process::fake(['*' => Process::result(output: '{"ok":true,"planos":0,"fail":0,"warn":0,"findings":[]}')]);
    (new PlanHealthBriefLineService())->line();
    Process::assertRan(function (PendingProcess $p) use (&$usado) {
        $usado = is_array($p->command) ? $p->command[0] : null;

        return true;
    });

    return $usado;
}

it('config governance.node_binary manda no binário', function () {
    config(['governance.node_binary' => '/opt/node-x/bin/node']);

    expect(binarioUsadoPelaSonda())->toBe('/opt/node-x/bin/node');
});

it('sem config e sem node no PATH → usa o nvm do HOME, maior versão', function () {
    config(['governance.node_binary' => null]);
    $home = sys_get_temp_dir().'/roda-sonda-node-'.bin2hex(random_bytes(4));
    foreach (['v9.11.0', 'v24.15.0', 'v20.1.0'] as $v) {
        $dir = "{$home}/.nvm/versions/node/{$v}/bin";
        mkdir($dir, 0755, true);
        file_put_contents("{$dir}/node", "#!/bin/sh\n");
        chmod("{$dir}/node", 0755);
    }
    $homeAntes = getenv('HOME');
    $pathAntes = getenv('PATH');
    putenv("HOME={$home}");
    putenv('PATH=/caminho-que-nao-existe');

    try {
        expect(binarioUsadoPelaSonda())->toBe("{$home}/.nvm/versions/node/v24.15.0/bin/node");
    } finally {
        putenv($homeAntes === false ? 'HOME' : "HOME={$homeAntes}");
        putenv($pathAntes === false ? 'PATH' : "PATH={$pathAntes}");
        exec('rm -rf '.escapeshellarg($home));
    }
});

it('sem config, sem PATH e sem nvm → cai em "node" (e a linha diz não medido se faltar)', function () {
    config(['governance.node_binary' => null]);
    $home = sys_get_temp_dir().'/roda-sonda-vazio-'.bin2hex(random_bytes(4));
    mkdir($home, 0755, true);
    $homeAntes = getenv('HOME');
    $pathAntes = getenv('PATH');
    putenv("HOME={$home}");
    putenv('PATH=/caminho-que-nao-existe');

    try {
        expect(binarioUsadoPelaSonda())->toBe('node');
    } finally {
        putenv($homeAntes === false ? 'HOME' : "HOME={$homeAntes}");
        putenv($pathAntes === false ? 'PATH' : "PATH={$pathAntes}");
        rmdir($home);
    }
});
