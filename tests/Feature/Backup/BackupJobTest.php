<?php

declare(strict_types=1);

// @covers-us UC-BKP-03 UC-BKP-04 UC-BKP-10

use App\Jobs\RunBackupJob;
use App\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * ONDA 2 da migracao do Backup — geracao fora da requisicao.
 *
 * Roda NO CT 100 contra o MySQL real, NUNCA local nem sqlite (proibicoes.md secao Ambiente).
 *
 * O caso que da nome a este arquivo NAO e "despachou o job" — e "o job despachado tem
 * QUEM O EXECUTE". Medido em app/Console/Kernel.php (2026-08-19): quem drena a fila
 * `default` esta atras de `config('queue.backlog_worker_enabled')`, default FALSE. Um
 * backup despachado pra `default` ficaria parado na tabela `jobs` sem ninguem reclamar —
 * a tela diria "backup na fila" e o backup nunca aconteceria.
 *
 * Por isso o par de casos aqui e:
 *   1. o job vai pra fila `backups` (nao `default`);
 *   2. existe comando agendado drenando `backups` — perguntado ao REGISTRY do scheduler,
 *      nao por grep no arquivo (o disco diz que o texto existe; o registry diz que o
 *      comando esta registrado).
 *
 * @see app/Jobs/RunBackupJob.php
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('business') || ! Schema::hasTable('users')) {
        $this->markTestSkipped('Schema UltimatePOS ausente — rode no CT 100 (MySQL real). NAO sqlite.');
    }

    Permission::firstOrCreate(['name' => 'backup', 'guard_name' => 'web']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->biz = $this->seededTenant();                 // biz=98 ficticio (ADR 0358)

    // ->fresh() obrigatorio: o UserFactory nao declara `user_type`/`allow_login` (NOT NULL com
    // DEFAULT no banco), entao a instancia do factory traz os dois NULL — o Eloquent nao rele a
    // linha apos o INSERT. O actingAs autentica ESSA instancia e o middleware CheckUserLogin
    // aborta 403 antes de qualquer permissao. Medido no run 33912397069 (desenho B/A/B):
    // com fresh 200, sem fresh 403, com can('backup')=true nos dois.
    $this->admin = User::factory()->create(['business_id' => $this->biz->id])->fresh();
    $this->admin->givePermissionTo('backup');

    $this->actingAs($this->admin);
    session(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id]);
});

// UC-BKP-03 — gerar backup sem travar a tela
test('UC-BKP-03 · gerar backup despacha o job em vez de rodar na requisicao', function () {
    Queue::fake();

    $this->from('/backup')->post('/backup')->assertRedirect('/backup');

    Queue::assertPushed(RunBackupJob::class);
});

test('UC-BKP-04 · o job vai para a fila backups, nunca para a default', function () {
    Queue::fake();

    $this->from('/backup')->post('/backup');

    Queue::assertPushed(RunBackupJob::class, function (RunBackupJob $job) {
        return $job->queue === 'backups';
    });
});

// UC-BKP-04 — o backup despachado tem quem o execute
test('UC-BKP-04 · existe worker agendado drenando a fila backups', function () {
    $comandos = collect(app(Schedule::class)->events())
        ->map(fn ($evento) => (string) $evento->command);

    $drenam = $comandos->filter(
        fn (string $c) => str_contains($c, 'queue:work') && str_contains($c, '--queue=backups')
    );

    expect($drenam)->not->toBeEmpty(
        'Sem worker agendado pra fila `backups`, o job fica parado na tabela jobs e o '
        .'backup nunca roda — a tela mentiria dizendo "backup na fila".'
    );
});

test('o job nao repete: um backup pela metade e pior que nenhum', function () {
    $job = new RunBackupJob(1);

    expect($job->tries)->toBe(1);
    expect($job->timeout)->toBeGreaterThanOrEqual(1800);
});

// UC-BKP-09 — o backup:run engole a excecao e devolve codigo != 0
test('UC-BKP-09 · backup que falha na fila vira aviso na tela, e o proximo que der certo apaga o aviso', function () {
    Cache::forget(RunBackupJob::CHAVE_FALHA);
    Artisan::shouldReceive('output')->andReturn('disco cheio');
    Artisan::shouldReceive('call')->with('backup:run')->twice()->andReturn(1, 0);

    $job = new RunBackupJob(1);
    try {
        $job->handle();
        $this->fail('o codigo 1 passou como sucesso');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toContain('disco cheio');
        $job->failed($e);
    }
    expect(Cache::get(RunBackupJob::CHAVE_FALHA))->not->toBeNull();

    $job->handle();
    expect(Cache::get(RunBackupJob::CHAVE_FALHA))->toBeNull();
});

// UC-BKP-10 — em demo, nada dispara
test('UC-BKP-10 · em demo nao despacha job nenhum', function () {
    config(['app.env' => 'demo']);
    Queue::fake();

    $this->from('/backup')->post('/backup');

    Queue::assertNothingPushed();
});

test('sem a permissao backup nao despacha job', function () {
    // ->fresh() aqui e o que impede o verde tautologico: sem ele o 403 viria do CheckUserLogin
    // (user_type NULL na instancia do factory), e o caso passaria sem provar nada sobre permissao.
    $semPermissao = User::factory()->create(['business_id' => $this->biz->id])->fresh();
    $this->actingAs($semPermissao);
    Queue::fake();

    $this->post('/backup')->assertForbidden();

    Queue::assertNothingPushed();
});
