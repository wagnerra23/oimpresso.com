<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Cms\Console\Commands\CmsHealthCommand;
use Modules\Cms\Entities\CmsSiteDetail;

/**
 * `cms:health` reprova quando o site está quebrado, e o aviso chega ao brief (`mcp_tasks`).
 *
 * As tabelas `cms_*` são globais (sem business_id): não há tenant aqui. Tudo roda em transação
 * revertida. ⚠️ SKIP em SQLite: leia assertions, não só "0 failed" (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

const TASK_CMS_HEALTH = 'HITL-CMS-HEALTH';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: requer o schema MySQL do UltimatePOS.');
    }
    expect(Schema::hasTable('mcp_tasks'))->toBeTrue('a lane precisa de mcp_tasks para provar o aviso');

    // Partida saudável: home no ar, destinatário real, conteúdo recente.
    DB::table('mcp_tasks')->where('task_id', TASK_CMS_HEALTH)->delete();
    DB::table('cms_pages')->where('layout', 'home')->delete();
    DB::table('cms_pages')->insert([
        'type' => 'page', 'layout' => 'home', 'title' => 'Home de teste', 'content' => '<p>x</p>',
        'priority' => 0, 'is_enabled' => 1, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    CmsSiteDetail::createOrUpdateSiteDetails(['notifiable_email' => 'contato@exemplo.test']);
});

function cmsHealthTask(): ?object
{
    return DB::table('mcp_tasks')->where('task_id', TASK_CMS_HEALTH)->first();
}

it('aprova o site saudável e não abre task', function () {
    $this->artisan('cms:health', ['--notify' => true])->assertExitCode(0);

    expect(cmsHealthTask())->toBeNull();
});

it('reprova quando a home está desligada, mesmo com outra página publicada', function () {
    DB::table('cms_pages')->where('layout', 'home')->update(['is_enabled' => 0]);
    DB::table('cms_pages')->insert([
        'type' => 'page', 'title' => 'Outra', 'content' => '<p>x</p>', 'priority' => 0,
        'is_enabled' => 1, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->artisan('cms:health', ['--detail' => true])
        ->expectsOutputToContain('[FAIL] home_published')
        ->assertExitCode(1);
});

it('reprova quando os contatos do site não têm para onde ir', function (?string $email) {
    CmsSiteDetail::createOrUpdateSiteDetails(['notifiable_email' => $email]);

    $this->artisan('cms:health', ['--detail' => true])
        ->expectsOutputToContain('[FAIL] lead_recipient')
        ->assertExitCode(1);
})->with([
    'nulo' => [null],
    'em branco' => ['  '],
    'valor de fábrica' => [CmsHealthCommand::EMAIL_DE_FABRICA],
    'inválido' => ['nao-e-email'],
]);

it('reprova o conteúdo parado há mais de um ano', function () {
    DB::table('cms_pages')->update(['updated_at' => now()->subDays(400)]);

    $this->artisan('cms:health', ['--detail' => true])
        ->expectsOutputToContain('[FAIL] last_update_age')
        ->assertExitCode(1);
});

it('com --notify a falha vira uma task só, para o dono; sem --notify não abre nada', function () {
    CmsSiteDetail::createOrUpdateSiteDetails(['notifiable_email' => null]);

    $this->artisan('cms:health')->assertExitCode(1);
    expect(cmsHealthTask())->toBeNull();

    $this->artisan('cms:health', ['--notify' => true])->assertExitCode(1);
    $this->artisan('cms:health', ['--notify' => true])->assertExitCode(1);

    $task = cmsHealthTask();
    expect($task)->not->toBeNull()
        ->and($task->status)->toBe('blocked')
        ->and($task->owner)->toBe('wagner')
        ->and($task->description)->toContain('lead_recipient')
        ->and(DB::table('mcp_tasks')->where('task_id', TASK_CMS_HEALTH)->count())->toBe(1);
});

it('a agenda existe e só roda em produção', function () {
    $evento = collect(app(Schedule::class)->events())
        ->first(fn (Event $e) => str_contains((string) $e->command, 'cms:health'));

    expect($evento)->not->toBeNull()
        ->and($evento->command)->toContain('--notify')
        ->and($evento->runsInEnvironment('live'))->toBeTrue()
        ->and($evento->runsInEnvironment('testing'))->toBeFalse();
});
