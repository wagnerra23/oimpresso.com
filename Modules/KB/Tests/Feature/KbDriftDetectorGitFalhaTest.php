<?php

declare(strict_types=1);

/**
 * KbDriftDetectorGitFalhaTest — bite-test do "verde sem medir" (auditoria KB 2026-12-22, item F).
 *
 * Antes: se o `git log` falhasse, gitDeletedPaths() devolvia [] e o comando dizia
 * "Nenhum path deletado" com exit 0 (proibicoes §5 2026-07-29 — instrumento afirmar
 * verde quando não conseguiu medir). Agora: exit 2 + log error.
 *
 * Hermético: o binário do git é trocado via config('kb.drift.git_binary') por
 *   - um caminho inexistente           → Process lança/falha  → exit 2
 *   - um script que sai 128 (sem repo) → isSuccessful() false → exit 2
 *   - um script que sai 0 sem saída    → git mediu, nada mudou → exit 0
 * Não depende de o checkout do CI/CT 100 ser um repo git.
 *
 * Tenant fictício 98 (ADR 0358).
 *
 * @see Modules/KB/Console/Commands/KbDriftDetectorCommand.php :: gitDeletedPaths
 */

beforeEach(function () {
    kbBootstrapSchema();
    kbCreateBusinessRow(98);
    $this->fakeGitDir = sys_get_temp_dir().'/kb-drift-fake-git-'.uniqid();
    @mkdir($this->fakeGitDir, 0777, true);
});

afterEach(function () {
    foreach (glob($this->fakeGitDir.'/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($this->fakeGitDir);
    kbTeardownSchema();
});

function kbFakeGit(string $dir, int $exitCode, string $stdout = ''): string
{
    $path = $dir.'/git-exit-'.$exitCode;
    $body = "#!/bin/sh\n";
    if ($stdout !== '') {
        $body .= 'printf '.escapeshellarg($stdout)."\n";
    }
    $body .= "exit {$exitCode}\n";
    file_put_contents($path, $body);
    chmod($path, 0755);

    return $path;
}

it('git binário inexistente → exit 2 (NÃO MEDIU), nunca "nada mudou" exit 0', function () {
    config(['kb.drift.git_binary' => $this->fakeGitDir.'/nao-existe-git']);

    $this->artisan('kb:drift-detector', ['--business-id' => 98])
        ->expectsOutputToContain('NÃO MEDIU')
        ->assertExitCode(2);
});

it('git sai com erro (128, cwd sem repo) → exit 2 (NÃO MEDIU)', function () {
    if (PHP_OS_FAMILY === 'Windows') {
        $this->markTestSkipped('script /bin/sh — Pest roda só no CI/CT 100 (Linux)');
    }
    config(['kb.drift.git_binary' => kbFakeGit($this->fakeGitDir, 128)]);

    $this->artisan('kb:drift-detector', ['--business-id' => 98])
        ->expectsOutputToContain('NÃO MEDIU')
        ->assertExitCode(2);
});

it('git responde sem paths deletados → exit 0 (mediu, nada mudou)', function () {
    if (PHP_OS_FAMILY === 'Windows') {
        $this->markTestSkipped('script /bin/sh — Pest roda só no CI/CT 100 (Linux)');
    }
    config(['kb.drift.git_binary' => kbFakeGit($this->fakeGitDir, 0)]);

    $this->artisan('kb:drift-detector', ['--business-id' => 98])
        ->expectsOutputToContain('Nenhum path deletado')
        ->assertExitCode(0);
});

it('git responde com path deletado citado por artigo do 98 → exit 1 (drift)', function () {
    if (PHP_OS_FAMILY === 'Windows') {
        $this->markTestSkipped('script /bin/sh — Pest roda só no CI/CT 100 (Linux)');
    }
    \DB::table('kb_nodes')->insert([
        'business_id' => 98,
        'type' => 'article',
        'slug' => 'artigo-drift-git-fake',
        'title' => 'Artigo cita path removido',
        'is_editable' => true,
        'body_blocks' => json_encode([
            ['kind' => 'para', 'text' => 'Ver Modules/Removido/FakeService.php'],
        ]),
        'status' => 'ok',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    config(['kb.drift.git_binary' => kbFakeGit($this->fakeGitDir, 0, "Modules/Removido/FakeService.php\n")]);

    $this->artisan('kb:drift-detector', ['--business-id' => 98])
        ->assertExitCode(1);
});
