<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Http\Controllers\Admin\ChannelsController;
use Tests\Support\WithSeededTenant;

/**
 * UC-CXU-25 · O `status` do canal converge a saúde quando a sessão voltou.
 *
 * Defeito [W] 2026-12-10: canal `active` marcado `disconnected` era re-pareado pelo QR, o `status`
 * respondia `connected`, mas só gravava `healthy` se o canal NÃO estivesse `active`. A faixa
 * "reconectar" da Caixa recarregava `unhealthyChannels` e o canal seguia lá até o probe de 3min.
 *
 * Tenant 98 contra 99 (ADR 0358). Daemon falso. Transação revertida. ⚠️ SKIP em SQLite (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer MySQL com a tabela channels real.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    session(['user.business_id' => $this->biz->id]);
    config(['whatsapp.whatsmeow.daemon_url' => 'https://whatsmeow-falso-saude.test']);

    $this->canal = fn (int $biz, string $health) => Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Jana teste',
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'channel_health' => $health,
        'config_json' => ['whatsmeow_user_token' => 'tok-saude-'.Str::random(8)],
    ]);
    $this->daemon = fn (bool $logado) => Http::fake([
        '*/session/status' => Http::response(['data' => ['Connected' => true, 'LoggedIn' => $logado]], 200),
    ]);
    $this->saude = fn (int $id) => DB::table('channels')->where('id', $id)->value('channel_health');
});

it('UC-CXU-25 · canal active e disconnected volta a healthy quando o status diz connected', function () {
    ($this->daemon)(true);
    $canal = ($this->canal)($this->biz->id, 'disconnected');

    $r = app(ChannelsController::class)->status($canal->id);

    expect($r->getData(true)['state'])->toBe('connected')
        ->and(($this->saude)($canal->id))->toBe('healthy');
});

it('UC-CXU-25 · sem sessão logada (QR pendente) a saúde não muda', function () {
    ($this->daemon)(false);
    $canal = ($this->canal)($this->biz->id, 'disconnected');

    $r = app(ChannelsController::class)->status($canal->id);

    expect($r->getData(true)['state'])->toBe('qr_required')
        ->and(($this->saude)($canal->id))->toBe('disconnected');
});

it('UC-CXU-25 · canal de outra empresa dá 404 e não é tocado', function () {
    ($this->daemon)(true);
    $alheio = ($this->canal)($this->outra->id, 'disconnected');

    expect(fn () => app(ChannelsController::class)->status($alheio->id))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect(($this->saude)($alheio->id))->toBe('disconnected');
});
