<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato: cópia externa do backup que não saiu vira 1 alerta por dia; cópia em dia não vira nada.
 * Quem chama é scripts/infra/backup-externo-ct100.sh (testado em scripts/infra/backup-externo.test.sh).
 */
function alertasDoBackupExterno()
{
    return DB::table('mcp_alertas_eventos')->where('tipo', 'drift_backup_externo');
}

beforeEach(function () {
    // delete() e não truncate(): truncate fecha a transação do teste.
    alertasDoBackupExterno()->delete();
});

it('grava um alerta alto quando a cópia não sai', function (string $veredito, string $trecho) {
    $this->artisan('governance:backup-externo-alert', [
        '--veredito' => $veredito,
        '--motivo' => 'motivo de teste',
        '--arquivo' => '2026-12-14-01-30-04.zip',
    ])->assertExitCode(0);

    $linha = alertasDoBackupExterno()->first();
    $evidencia = json_decode($linha->metadata, true)['evidence'];

    expect($linha->severidade)->toBe('high')
        ->and($linha->status)->toBe('aberto')
        ->and($linha->business_id)->toBeNull()
        ->and($linha->descricao)->toContain($trecho)
        ->and($evidencia['veredito'])->toBe($veredito)
        ->and($evidencia['arquivo'])->toBe('2026-12-14-01-30-04.zip');
})->with([
    'cópia falhou' => ['falhou', 'para fora da Hostinger falhou'],
    'produção sem backup' => ['origem-velha', 'não rodou na última noite'],
]);

it('não grava nada quando a cópia está em dia ou o veredito é desconhecido', function (string $veredito) {
    $this->artisan('governance:backup-externo-alert', ['--veredito' => $veredito])->assertExitCode(0);

    expect(alertasDoBackupExterno()->count())->toBe(0);
})->with(['em-dia', '', 'qualquer']);

it('repetido no mesmo dia continua um alerta só', function () {
    foreach (range(1, 3) as $vez) {
        $this->artisan('governance:backup-externo-alert', ['--veredito' => 'falhou', '--motivo' => 'x'])->assertExitCode(0);
    }

    expect(alertasDoBackupExterno()->count())->toBe(1);
});
