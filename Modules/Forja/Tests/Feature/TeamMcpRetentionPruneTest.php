<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Comportamento de BANCO do `team-mcp:retention-prune` (incidente 2026-12-22:
 * `mcp_cc_messages` com 1 GB levou o banco além da cota de 2 GB do Hostinger).
 *
 * ── POR QUE O PRAZO DE 20.000 DIAS ───────────────────────────────────────────
 * O comando apaga em TODA a tabela, não por empresa. No CT 100 o MySQL é
 * persistente e tem dado real ingerido; com o prazo de 90 dias o teste apagaria
 * transcripts de verdade do staging. Com 20.000 dias (~55 anos) o corte cai em
 * ~1971: nenhuma linha real (ingestão começou em 2026-04) entra, só as que este
 * teste grava com data de 1970. A transação (`DatabaseTransactions`) desfaz o
 * resto. Os dois juntos: se um falhar, o outro ainda protege.
 *
 * Tabelas: no MySQL já existem (migradas) e nenhum DDL roda; no sqlite
 * `:memory:` nascem aqui — mesmo idioma do `CcSecretSweepTest`.
 */
const RETENCAO_DIAS_TESTE = 20000;

beforeEach(function () {
    if (! Schema::hasTable('mcp_cc_sessions')) {
        Schema::create('mcp_cc_sessions', function ($t) {
            $t->bigIncrements('id');
            $t->string('session_uuid', 36)->unique();
            $t->unsignedInteger('user_id')->nullable();
            $t->unsignedInteger('business_id')->nullable();
            $t->string('project_path', 500)->nullable();
            $t->timestamps();
        });
    }

    if (! Schema::hasTable('mcp_cc_messages')) {
        Schema::create('mcp_cc_messages', function ($t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('session_id');
            $t->string('msg_uuid', 36)->unique();
            $t->unsignedInteger('user_id')->nullable();
            $t->unsignedInteger('business_id')->nullable();
            $t->string('msg_type', 20);
            $t->mediumText('content_text')->nullable();
            $t->unsignedBigInteger('blob_id')->nullable();
            $t->timestamp('ts')->nullable();
            $t->timestamps();
        });
    }

    if (! Schema::hasTable('mcp_cc_blobs')) {
        Schema::create('mcp_cc_blobs', function ($t) {
            $t->bigIncrements('id');
            $t->string('hash_sha256', 64)->unique();
            $t->string('blob_type', 30)->nullable();
            $t->unsignedBigInteger('size_original_bytes')->default(0);
            $t->unsignedBigInteger('size_compressed_bytes')->default(0);
            $t->binary('compressed_data')->nullable();
            $t->unsignedInteger('refs_count')->default(1);
            $t->timestamp('first_seen_at')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });
    }

    config([
        'retention_mcp.enabled' => true,
        'retention_mcp.entities.mcp_cc_messages' => RETENCAO_DIAS_TESTE,
        'retention_mcp.entities.mcp_cc_blobs' => RETENCAO_DIAS_TESTE,
    ]);

    $userId = Schema::hasTable('users') ? DB::table('users')->orderBy('id')->value('id') : null;
    $this->userId = $userId === null ? null : (int) $userId;

    $this->sessaoId = (int) DB::table('mcp_cc_sessions')->insertGetId([
        'session_uuid' => 'prune-'.bin2hex(random_bytes(8)),
        'user_id' => $this->userId,
        // ADR 0358: tenant fictício 98 — nunca biz=4 (cliente) em teste.
        'business_id' => 98,
        'project_path' => 'D:/teste/retention-prune',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

/** Antes do corte de 20.000 dias (~1971): o que o comando deve apagar. */
function dataVelhaPrune(): string
{
    return '1970-06-01 12:00:00';
}

function msgPrune(object $t, string $ts, ?int $blobId = null): int
{
    return (int) DB::table('mcp_cc_messages')->insertGetId([
        'session_id' => $t->sessaoId,
        'msg_uuid' => 'prune-'.bin2hex(random_bytes(8)),
        'user_id' => $t->userId,
        'business_id' => 98,
        'msg_type' => 'tool_result',
        'content_text' => 'saida de teste da retencao',
        'blob_id' => $blobId,
        'ts' => $ts,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function blobPrune(string $lastUsedAt): int
{
    $conteudo = 'blob de teste '.bin2hex(random_bytes(8));
    $comprimido = zlib_encode($conteudo, ZLIB_ENCODING_DEFLATE, 6);

    return (int) DB::table('mcp_cc_blobs')->insertGetId([
        'hash_sha256' => hash('sha256', $conteudo),
        'blob_type' => 'stdout',
        'size_original_bytes' => strlen($conteudo),
        'size_compressed_bytes' => strlen((string) $comprimido),
        'compressed_data' => $comprimido,
        'refs_count' => 1,
        'first_seen_at' => $lastUsedAt,
        'last_used_at' => $lastUsedAt,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function existeMsg(int $id): bool
{
    return DB::table('mcp_cc_messages')->where('id', $id)->exists();
}

function existeBlob(int $id): bool
{
    return DB::table('mcp_cc_blobs')->where('id', $id)->exists();
}

it('apaga mensagem e blob vencidos e preserva o recente e o blob ainda referenciado', function () {
    $msgVelha = msgPrune($this, dataVelhaPrune());
    $msgNova = msgPrune($this, now()->toDateTimeString());

    $blobOrfaoVelho = blobPrune(dataVelhaPrune());
    $blobNovo = blobPrune(now()->toDateTimeString());

    // Velho pela data, mas uma mensagem RECENTE ainda aponta pra ele: fica.
    $blobVelhoEmUso = blobPrune(dataVelhaPrune());
    $msgNovaComBlob = msgPrune($this, now()->toDateTimeString(), $blobVelhoEmUso);

    // Velho e só referenciado por mensagem velha: a mensagem sai no mesmo run,
    // o blob fica órfão e sai junto.
    $blobDeMsgVelha = blobPrune(dataVelhaPrune());
    $msgVelhaComBlob = msgPrune($this, dataVelhaPrune(), $blobDeMsgVelha);

    expect(Artisan::call('team-mcp:retention-prune', ['--sleep-ms' => 0]))->toBe(0);

    expect(existeMsg($msgVelha))->toBeFalse('mensagem de 1970 sobreviveu à retenção');
    expect(existeMsg($msgVelhaComBlob))->toBeFalse('mensagem velha com blob sobreviveu');
    expect(existeMsg($msgNova))->toBeTrue('apagou mensagem dentro do prazo');
    expect(existeMsg($msgNovaComBlob))->toBeTrue('apagou mensagem dentro do prazo');

    expect(existeBlob($blobOrfaoVelho))->toBeFalse('blob órfão vencido sobreviveu');
    expect(existeBlob($blobDeMsgVelha))->toBeFalse('blob que ficou órfão no mesmo run sobreviveu');
    expect(existeBlob($blobNovo))->toBeTrue('apagou blob dentro do prazo');
    expect(existeBlob($blobVelhoEmUso))->toBeTrue('apagou blob ainda apontado por mensagem recente');
});

it('com a retenção DESLIGADA só conta: nada é apagado', function () {
    config(['retention_mcp.enabled' => false]);

    $msgVelha = msgPrune($this, dataVelhaPrune());
    $blobVelho = blobPrune(dataVelhaPrune());

    expect(Artisan::call('team-mcp:retention-prune', ['--sleep-ms' => 0]))->toBe(0);
    expect(Artisan::output())->toContain('DESLIGADA');

    expect(existeMsg($msgVelha))->toBeTrue('apagou com TEAM_MCP_RETENTION_ENABLED desligado');
    expect(existeBlob($blobVelho))->toBeTrue('apagou blob com a retenção desligada');
});

it('--dry-run com a retenção ligada não apaga', function () {
    $msgVelha = msgPrune($this, dataVelhaPrune());

    expect(Artisan::call('team-mcp:retention-prune', ['--dry-run' => true, '--sleep-ms' => 0]))->toBe(0);

    expect(existeMsg($msgVelha))->toBeTrue('--dry-run apagou');
});

it('apaga em lotes e para no limite de lotes; o resto sai na execução seguinte', function () {
    $ids = [msgPrune($this, dataVelhaPrune()), msgPrune($this, dataVelhaPrune()), msgPrune($this, dataVelhaPrune())];

    Artisan::call('team-mcp:retention-prune', ['--batch' => 1, '--max-batches' => 2, '--sleep-ms' => 0]);

    $restantes = DB::table('mcp_cc_messages')->whereIn('id', $ids)->count();
    expect($restantes)->toBe(1, 'com 2 lotes de 1 deviam sair exatamente 2 das 3 linhas');
    expect(Artisan::output())->toContain('limite de lotes atingido');

    Artisan::call('team-mcp:retention-prune', ['--batch' => 1, '--max-batches' => 2, '--sleep-ms' => 0]);

    expect(DB::table('mcp_cc_messages')->whereIn('id', $ids)->count())->toBe(0);
});

it('prazo ausente ou zero falha sem apagar nada (nunca vira "apaga tudo")', function () {
    config(['retention_mcp.entities.mcp_cc_messages' => 0]);

    $msgNova = msgPrune($this, now()->toDateTimeString());
    $msgVelha = msgPrune($this, dataVelhaPrune());

    expect(Artisan::call('team-mcp:retention-prune', ['--sleep-ms' => 0]))->toBe(1);

    expect(existeMsg($msgNova))->toBeTrue();
    expect(existeMsg($msgVelha))->toBeTrue();
});

it('retention-mcp.php é carregado no config (sem isso o comando leria prazo 0 em produção)', function () {
    // O beforeEach sobrescreve enabled e os prazos; `strategy` e
    // `notice_period_days` não, então só existem no config se o
    // mergeConfigFrom do ForjaServiceProvider rodou.
    $arquivo = require base_path('Modules/Forja/Config/retention-mcp.php');

    expect(config('retention_mcp.notice_period_days'))->toBe($arquivo['notice_period_days']);
    expect(config('retention_mcp.entities.mcp_audit_log'))->toBe($arquivo['entities']['mcp_audit_log']);
});
