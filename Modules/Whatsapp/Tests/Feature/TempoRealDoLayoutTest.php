<?php

declare(strict_types=1);
// Cobre UC-SHELL-32 e UC-SHELL-33 (resources/js/Layouts/AppShellV2.casos.md).

use App\Notifications\AvisoDaLojaNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Services\Centrifugo\CentrifugoPublisher;
use Modules\Whatsapp\Services\Centrifugo\CentrifugoTokenIssuer;
use Tests\Support\WithSeededTenant;

/**
 * Conexão única de tempo real do layout: o token que toda tela recebe em `tempo_real` e o aviso que o
 * sino da pessoa recebe quando o Laravel grava uma notificação.
 *
 * Empresa 98 contra a 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('channel_user_access')) {
        $this->markTestSkipped('Requer MySQL com o schema omnichannel.');
    }
    config(['whatsapp.centrifugo.token_hmac_secret' => 'segredo-de-teste', 'whatsapp.centrifugo.enabled' => true,
        'whatsapp.centrifugo.ws_url' => 'wss://tempo-real.test/connection/websocket']);
    $this->biz = $this->seededTenant();
    $this->outra = $this->seededSupportClientTenant();

    $this->canal = fn (int $biz, string $rotulo) => Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => $rotulo,
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'channel_health' => 'healthy',
        'display_identifier' => '+55 47 3'.random_int(100, 999).'-'.random_int(1000, 9999),
    ]);
    $this->entrar = function (array $permissoes) {
        $user = $this->usuarioComPermissoes($permissoes);
        $this->actingAs($user);
        session(['user.business_id' => $this->biz->id, 'user.id' => $user->id, 'business.id' => $this->biz->id]);

        return $user;
    };
    /** O que a tela recebe: a prop compartilhada `tempo_real`, do jeito que o Inertia a resolve. */
    $this->canaisDaTela = function (): ?array {
        $config = value(Inertia::getShared('tempo_real'));

        return $config === null ? null : app(CentrifugoTokenIssuer::class)->verify($config['token'])['channels'];
    };
    $this->pessoa = fn (int $biz, int $userId) => "omnichannel:business:{$biz}:user:{$userId}";
    $this->doCanal = fn (int $biz, int $canalId) => "omnichannel:business:{$biz}:channel:{$canalId}";
});

it('UC-SHELL-32 · toda tela recebe o token com o canal da própria pessoa e só os canais de atendimento liberados para ela', function () {
    $meu = ($this->canal)($this->biz->id, 'Suporte');
    $alheio = ($this->canal)($this->biz->id, 'Financeiro');
    $deFora = ($this->canal)($this->outra->id, 'Outra empresa');

    // Quem não atende também tem conexão: é por ela que o sino fica sabendo.
    $user = ($this->entrar)([]);
    expect(($this->canaisDaTela)())->toBe([($this->pessoa)($this->biz->id, $user->id)]);
    expect(value(Inertia::getShared('tempo_real'))['wsUrl'])->toBe('wss://tempo-real.test/connection/websocket');

    DB::table('channel_user_access')->insert([
        'business_id' => $this->biz->id, 'channel_id' => $meu->id, 'user_id' => $user->id,
        'granted_by_user_id' => $user->id, 'granted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(($this->canaisDaTela)())->toBe([($this->doCanal)($this->biz->id, $meu->id), ($this->pessoa)($this->biz->id, $user->id)]);

    $chefe = ($this->entrar)(['whatsapp.access', 'whatsapp.view-all-phones']);
    $todos = collect(($this->canaisDaTela)());
    expect($todos)->toContain(($this->doCanal)($this->biz->id, $meu->id))
        ->and($todos)->toContain(($this->doCanal)($this->biz->id, $alheio->id))
        ->and($todos)->toContain(($this->pessoa)($this->biz->id, $chefe->id))
        ->and($todos)->not->toContain(($this->pessoa)($this->biz->id, $user->id))
        ->and($todos->filter(fn ($c) => str_contains($c, "business:{$this->outra->id}:"))->all())->toBe([])
        ->and($todos)->not->toContain(($this->doCanal)($this->biz->id, $deFora->id));
});

it('UC-SHELL-32 · sem entrar, sem empresa na sessão ou com o tempo real desligado a tela não recebe token', function () {
    expect(value(Inertia::getShared('tempo_real')))->toBeNull(); // ninguém entrou

    ($this->entrar)([]);
    expect(value(Inertia::getShared('tempo_real')))->not->toBeNull();

    session(['user.business_id' => null]);
    expect(value(Inertia::getShared('tempo_real')))->toBeNull();

    session(['user.business_id' => $this->biz->id]);
    config(['whatsapp.centrifugo.enabled' => false]);
    expect(value(Inertia::getShared('tempo_real')))->toBeNull();

    config(['whatsapp.centrifugo.enabled' => true, 'whatsapp.centrifugo.token_hmac_secret' => '']);
    expect(value(Inertia::getShared('tempo_real')))->toBeNull();
});

it('UC-SHELL-33 · notificação gravada no sino avisa só o canal de quem a recebeu, sem levar o texto', function () {
    $publicados = [];
    $this->mock(CentrifugoPublisher::class, function ($m) use (&$publicados) {
        $m->shouldReceive('isEnabled')->andReturn(true);
        $m->shouldReceive('publish')->andReturnUsing(function (string $canal, array $dados) use (&$publicados) {
            $publicados[] = [$canal, $dados];

            return true;
        });
    });
    $eu = ($this->entrar)([]);
    $colega = $this->usuarioComPermissoes([]);

    $colega->notify(new AvisoDaLojaNotification('Conferência com diferença', '/home', 'dia-1'));

    expect($publicados)->toBe([[($this->pessoa)($this->biz->id, $colega->id), ['type' => 'sino']]])
        ->and(DB::table('notifications')->where('notifiable_id', $colega->id)->count())->toBe(1)
        ->and(DB::table('notifications')->where('notifiable_id', $eu->id)->count())->toBe(0);
});

it('UC-SHELL-33 · se o aviso de tempo real falha, a notificação é gravada do mesmo jeito', function () {
    $this->mock(CentrifugoPublisher::class, function ($m) {
        $m->shouldReceive('isEnabled')->andReturn(true);
        $m->shouldReceive('publish')->andThrow(new RuntimeException('tempo real fora do ar'));
    });
    $eu = ($this->entrar)([]);

    $eu->notify(new AvisoDaLojaNotification('Chegou mesmo assim', '/home', 'dia-2'));

    expect(DB::table('notifications')->where('notifiable_id', $eu->id)->count())->toBe(1);
});
