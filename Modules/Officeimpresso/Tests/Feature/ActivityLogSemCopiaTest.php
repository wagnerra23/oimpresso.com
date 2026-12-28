<?php

declare(strict_types=1);

/**
 * `officeimpresso:activity-log-sem-copia`: apaga do activity_log as cópias de
 * licenca_log que não são ação de admin (2026-12-22, decisão [W]).
 *
 * `DatabaseTransactions` desfaz tudo, inclusive o que o `--apply` apagar das
 * cópias que já existem no staging. O backup gravado em disco é apagado no fim.
 * Tenant 98 (ADR 0358). MySQL-only: o schema de activity_log/licenca_log vem
 * das migrations do UltimatePOS.
 */

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Officeimpresso\Entities\LicencaLog;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS exige MySQL (ADR 0358).');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->backups = [];
});

afterEach(function () {
    foreach ($this->backups as $b) {
        if (is_file($b)) {
            unlink($b);
        }
    }
});

/** Linha de licenca_log + a cópia no activity_log, gravadas cruas (o model já não copia API). */
function oiCopiaCriar(int $biz, string $source, bool $origemExiste = true): array
{
    $logId = (int) DB::table('licenca_log')->insertGetId([
        'business_id' => $biz,
        'event'       => $source === 'admin_action' ? 'maquina_bloqueada' : 'api_call',
        'endpoint'    => 'connector/api/oicopia-'.uniqid(),
        'source'      => $source,
        'created_at'  => now(),
    ]);

    $activityId = (int) DB::table('activity_log')->insertGetId([
        'log_name'     => 'default',
        'description'  => 'created',
        'subject_type' => LicencaLog::class,
        'subject_id'   => $logId,
        'event'        => 'created',
        'properties'   => json_encode(['attributes' => ['event' => 'api_call', 'source' => $source]]),
        'created_at'   => now(),
        'updated_at'   => now(),
    ]);

    if (! $origemExiste) {
        DB::table('licenca_log')->where('id', $logId)->delete();
    }

    return [$logId, $activityId];
}

function oiCopiaRodar(object $t, array $args = []): array
{
    $code = Artisan::call('officeimpresso:activity-log-sem-copia', $args);
    $out = Artisan::output();
    if (preg_match('/backup: (\S+)/', $out, $m)) {
        $t->backups[] = $m[1];
    }

    return [$code, $out];
}

function oiCopiaExiste(int $activityId): bool
{
    return DB::table('activity_log')->where('id', $activityId)->exists();
}

it('dry-run mede e não apaga nada', function () {
    [, $api] = oiCopiaCriar($this->biz, 'delphi_middleware');

    [$code, $out] = oiCopiaRodar($this);

    expect($code)->toBe(0);
    expect($out)->toContain('dry-run');
    expect($out)->not->toContain('backup:');
    expect(oiCopiaExiste($api))->toBeTrue();
});

it('--apply apaga a cópia de API e de login, mantém admin e origem apagada, e guarda backup', function () {
    [, $api] = oiCopiaCriar($this->biz, 'delphi_middleware');
    [, $login] = oiCopiaCriar($this->biz, 'passport_event');
    [, $admin] = oiCopiaCriar($this->biz, 'admin_action');
    [, $orfa] = oiCopiaCriar($this->biz, 'delphi_middleware', origemExiste: false);

    [$code] = oiCopiaRodar($this, ['--apply' => true, '--batch' => 2]);
    expect($code)->toBe(0);

    expect(oiCopiaExiste($api))->toBeFalse();
    expect(oiCopiaExiste($login))->toBeFalse();
    expect(oiCopiaExiste($admin))->toBeTrue();
    expect(oiCopiaExiste($orfa))->toBeTrue();

    expect($this->backups)->toHaveCount(1);
    $ids = [];
    foreach (array_filter(explode("\n", (string) gzdecode((string) file_get_contents($this->backups[0])))) as $l) {
        $ids[] = (int) json_decode($l, true)['id'];
    }
    expect($ids)->toContain($api, $login);
    expect($ids)->not->toContain($admin);
});

it('é idempotente: a segunda passada não acha mais nada', function () {
    oiCopiaCriar($this->biz, 'delphi_middleware');

    oiCopiaRodar($this, ['--apply' => true]);
    [, $out] = oiCopiaRodar($this, ['--apply' => true]);

    expect($out)->toMatch('/apagadas: 0\b/');
});

it('--optimize sem --apply falha sem apagar', function () {
    [, $api] = oiCopiaCriar($this->biz, 'delphi_middleware');

    [$code] = oiCopiaRodar($this, ['--optimize' => true]);

    expect($code)->toBe(1);
    expect(oiCopiaExiste($api))->toBeTrue();
});
