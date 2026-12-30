<?php

declare(strict_types=1);

use App\Scopes\ScopeByBusiness;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Http\Controllers\Api\WhatsmeowWebhookController;
use Modules\Whatsapp\Services\Centrifugo\CanalDeTempoReal;
use Modules\Whatsapp\Services\Centrifugo\CentrifugoPublisher;

uses(Tests\TestCase::class);

/**
 * O estado do canal (conectou, caiu, banido) é publicado no canal de tempo real que a Caixa escuta.
 *
 * A Caixa só recebe o que o token dela lista: `CanalDeTempoReal::nome()` por canal de atendimento. O webhook
 * publicava o estado só em `whatsapp:business:{id}`, escutado pela tela antiga; a tela nova tratava o evento
 * e nunca o recebia (auditoria de 2026-12-30). Mesmo defeito do incidente de 2026-05-28, em outro evento.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        test()->markTestSkipped('schema sintético manual incompatível com MySQL persistente.');
    }

    Schema::dropIfExists('channels');
    Schema::create('channels', function ($table) {
        $table->bigIncrements('id');
        $table->unsignedInteger('business_id');
        $table->uuid('channel_uuid')->unique();
        $table->string('label', 80);
        $table->string('type', 30);
        $table->string('status', 20)->default('setup');
        $table->string('display_identifier', 100)->nullable();
        $table->text('config_json')->nullable();
        $table->boolean('handles_repair_status')->default(false);
        $table->boolean('handles_billing')->default(false);
        $table->boolean('handles_jana_bot')->default(true);
        $table->boolean('handles_outbound_default')->default(false);
        $table->boolean('bot_enabled')->default(false);
        $table->string('channel_health', 20)->default('never_checked');
        $table->unsignedInteger('channel_health_consecutive_failures')->default(0);
        $table->timestamp('last_health_check_at')->nullable();
        $table->text('last_health_message')->nullable();
        $table->timestamp('lgpd_acknowledged_at')->nullable();
        $table->unsignedInteger('lgpd_acknowledged_by_user_id')->nullable();
        $table->timestamps();
    });

    $this->publicado = [];
    $publicador = Mockery::mock(CentrifugoPublisher::class);
    $publicador->shouldReceive('publish')->andReturnUsing(function (string $canal, array $dados) {
        $this->publicado[] = [$canal, $dados['event'] ?? null, $dados];

        return true;
    });
    app()->instance(CentrifugoPublisher::class, $publicador);

    $this->canal = fn (int $empresa): Channel => Channel::withoutGlobalScope(ScopeByBusiness::class)->create([
        'business_id' => $empresa,
        'channel_uuid' => sprintf('est%05d-0000-0000-0000-%012d', $empresa, random_int(1, 999999)),
        'label' => 'Estado', 'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'channel_health' => 'healthy',
    ]);
    $this->evento = function (Channel $canal, array $corpo): void {
        $req = Request::create('/api/whatsapp/webhook/whatsmeow/uuid', 'POST', $corpo);
        $req->attributes->set('whatsapp.business_id', (int) $canal->business_id);
        $req->attributes->set('whatsapp.channel', $canal);
        app(WhatsmeowWebhookController::class)->handle($req);
    };
    /** Eventos publicados num canal de tempo real. */
    $this->noCanal = fn (string $nome): array => array_values(array_map(fn ($p) => $p[1], array_filter($this->publicado, fn ($p) => $p[0] === $nome)));
});

it('queda, banimento e reconexão chegam no canal de tempo real do próprio canal de atendimento', function () {
    $canal = ($this->canal)(98);
    $daCaixa = CanalDeTempoReal::nome(98, (int) $canal->id);

    ($this->evento)($canal, ['type' => 'LoggedOut', 'Data' => ['Reason' => '401: logged out from another device']]);
    ($this->evento)($canal, ['type' => 'Connected', 'Data' => ['Jid' => '5500000000000@s.whatsapp.net']]);
    ($this->evento)($canal, ['type' => 'Disconnected', 'Data' => ['Reason' => 'banned']]);

    expect(($this->noCanal)($daCaixa))->toBe(['whatsmeow.disconnected', 'whatsmeow.paired', 'whatsmeow.ban_detected'])
        // o canal antigo segue recebendo: nada que dependia dele muda
        ->and(($this->noCanal)('whatsapp:business:98'))->toBe(['whatsmeow.disconnected', 'whatsmeow.paired', 'whatsmeow.ban_detected']);
});

it('o evento de uma empresa não sai no canal de tempo real de outra', function () {
    $nosso = ($this->canal)(98);
    $deles = ($this->canal)(99);

    ($this->evento)($deles, ['type' => 'LoggedOut', 'Data' => ['Reason' => 'logged out']]);

    expect(($this->noCanal)(CanalDeTempoReal::nome(99, (int) $deles->id)))->toBe(['whatsmeow.disconnected'])
        ->and(($this->noCanal)(CanalDeTempoReal::nome(98, (int) $nosso->id)))->toBe([])
        ->and(($this->noCanal)(CanalDeTempoReal::nome(98, (int) $deles->id)))->toBe([])
        ->and(array_filter($this->publicado, fn ($p) => str_contains($p[0], ':business:98')))->toBe([]);
});

it('o QR de pareamento não vai para o canal que todo atendente escuta', function () {
    $canal = ($this->canal)(98);

    ($this->evento)($canal, ['type' => 'QR', 'Data' => ['QRCode' => 'qr-de-teste']]);

    expect(($this->noCanal)(CanalDeTempoReal::nome(98, (int) $canal->id)))->toBe([]);
});
