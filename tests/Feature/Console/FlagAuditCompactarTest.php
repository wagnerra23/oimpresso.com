<?php

declare(strict_types=1);

/**
 * `flag:audit-compactar`: enxuga linhas antigas de `feature_flag_audits`
 * (lista inteira de regras → {rule, rules_count}), com dry-run e backup.
 *
 * `DatabaseTransactions` desfaz o que o teste grava. A tabela nasce se faltar
 * (sqlite `:memory:` da lane do CI); no MySQL do CT 100 ela já existe. O
 * comando varre a tabela inteira, então no staging só pega linhas reais se
 * houver alguma, e a transação desfaz também essas. O backup que o comando
 * grava em disco é apagado no fim de cada teste.
 */

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('feature_flag_audits')) {
        Schema::create('feature_flag_audits', function ($t) {
            $t->bigIncrements('id');
            $t->timestamp('created_at')->nullable();
            $t->unsignedInteger('actor_id')->nullable();
            $t->string('actor_label', 80);
            $t->string('flag_key', 100);
            $t->string('action', 40);
            $t->string('environment', 50)->nullable();
            $t->json('payload_before')->nullable();
            $t->json('payload_after')->nullable();
            $t->text('diff_summary')->nullable();
        });
    }

    $this->backups = [];
});

afterEach(function () {
    foreach ($this->backups as $b) {
        if (is_file($b)) {
            unlink($b);
        }
    }
});

function regrasFicticiasCompactar(int $n): array
{
    $rules = [];
    for ($i = 1; $i <= $n; $i++) {
        $rules[] = ['id' => 'biz-'.(7000 + $i), 'type' => 'force', 'value' => 'true', 'enabled' => true];
    }

    return $rules;
}

function auditCompactar(string $action, ?array $before, ?array $after, string $summary): int
{
    return (int) DB::table('feature_flag_audits')->insertGetId([
        'created_at' => now(),
        'actor_label' => 'cli:tinker',
        'flag_key' => 'useV2TesteCompactar',
        'action' => $action,
        'environment' => 'production',
        'payload_before' => $before === null ? null : json_encode($before),
        'payload_after' => $after === null ? null : json_encode($after),
        'diff_summary' => $summary,
    ]);
}

function payloadCompactar(int $id): array
{
    $r = DB::table('feature_flag_audits')->where('id', $id)->first();

    return [json_decode((string) $r->payload_before, true), json_decode((string) $r->payload_after, true)];
}

/** Roda o comando e guarda o caminho do backup que ele imprimiu, para o afterEach apagar. */
function rodarCompactar(object $t, array $args = []): array
{
    $code = Artisan::call('flag:audit-compactar', $args);
    $out = Artisan::output();
    if (preg_match('/backup: (\S+)/', $out, $m)) {
        $t->backups[] = $m[1];
    }

    return [$code, $out];
}

it('dry-run mede e nao escreve nada', function () {
    $outras = regrasFicticiasCompactar(30);
    $alvo = ['id' => 'biz-98', 'type' => 'force', 'value' => 'true', 'enabled' => true];
    $id = auditCompactar('rule_upsert', ['rules' => $outras], ['rules' => array_merge([$alvo], $outras)], 'Rule biz-98 setada (value=true)');
    $original = payloadCompactar($id);

    [$code, $out] = rodarCompactar($this);

    expect($code)->toBe(0);
    expect($out)->toContain('dry-run');
    expect($out)->not->toContain('backup:');
    expect(payloadCompactar($id))->toBe($original);
});

it('--apply enxuga upsert e remove, grava backup e nao toca o resto', function () {
    $outras = regrasFicticiasCompactar(30);
    $alvo = ['id' => 'biz-98', 'type' => 'force', 'value' => 'true', 'enabled' => true];

    $upsert = auditCompactar('rule_upsert', ['rules' => $outras], ['rules' => array_merge([$alvo], $outras)], 'Rule biz-98 setada (value=true)');
    $remove = auditCompactar('rule_remove', ['rules' => array_merge([$alvo], $outras)], ['rules' => $outras], 'Rule biz-98 removida');
    $toggle = auditCompactar('env_toggle', ['enabled' => true], ['enabled' => false], 'Environment production desligado');
    $jaEnxuta = auditCompactar('rule_upsert', ['rule' => null, 'rules_count' => 2], ['rule' => $alvo, 'rules_count' => 3], 'Rule biz-98 setada (value=true)');
    $semRegra = auditCompactar('rule_upsert', ['rules' => $outras], ['rules' => $outras], 'mudança manual sem id');

    $originalUpsert = DB::table('feature_flag_audits')->where('id', $upsert)->value('payload_before');
    $antesIntocadas = [$toggle => payloadCompactar($toggle), $jaEnxuta => payloadCompactar($jaEnxuta), $semRegra => payloadCompactar($semRegra)];

    [$code, $out] = rodarCompactar($this, ['--apply' => true, '--batch' => 2]);
    expect($code)->toBe(0);

    expect(payloadCompactar($upsert))->toBe([
        ['rule' => null, 'rules_count' => 30],
        ['rule' => $alvo, 'rules_count' => 31],
    ]);
    expect(payloadCompactar($remove))->toBe([
        ['rule' => $alvo, 'rules_count' => 31],
        ['rule' => null, 'rules_count' => 30],
    ]);

    foreach ($antesIntocadas as $id => $payload) {
        expect(payloadCompactar($id))->toBe($payload, "linha #{$id} nao devia mudar");
    }
    expect($out)->toMatch('/ids pulados[^\n]*\b'.$semRegra.'\b/');

    // O backup tem o payload ORIGINAL da linha enxugada.
    expect($this->backups)->toHaveCount(1);
    $linhas = array_filter(explode("\n", (string) gzdecode((string) file_get_contents($this->backups[0]))));
    $porId = [];
    foreach ($linhas as $l) {
        $j = json_decode($l, true);
        $porId[$j['id']] = $j;
    }
    expect($porId)->toHaveKey($upsert);
    expect(json_decode($porId[$upsert]['payload_before'], true))->toBe(json_decode($originalUpsert, true));
});

it('e idempotente: a segunda passada nao muda nada', function () {
    $outras = regrasFicticiasCompactar(10);
    $alvo = ['id' => 'biz-98', 'type' => 'force', 'value' => 'false', 'enabled' => true];
    $id = auditCompactar('rule_upsert', ['rules' => $outras], ['rules' => array_merge([$alvo], $outras)], 'Rule biz-98 setada (value=false)');

    rodarCompactar($this, ['--apply' => true]);
    $depois = payloadCompactar($id);

    [, $out] = rodarCompactar($this, ['--apply' => true]);

    expect(payloadCompactar($id))->toBe($depois);
    expect($out)->toMatch('/linhas enxugadas: 0\b/');
});

it('--optimize sem --apply falha sem escrever', function () {
    [$code] = rodarCompactar($this, ['--optimize' => true]);

    expect($code)->toBe(1);
});

it('regraDoResumo le o id so do formato que o servico escreve', function () {
    $c = \App\Console\Commands\FeatureFlag\FlagAuditCompactarCommand::class;

    expect($c::regraDoResumo('Rule biz-4 setada (value=true)'))->toBe('biz-4');
    expect($c::regraDoResumo('Rule biz-98 removida'))->toBe('biz-98');
    expect($c::regraDoResumo('Environment production desligado'))->toBeNull();
    expect($c::regraDoResumo('Rule biz-4 qualquer coisa'))->toBeNull();
});
