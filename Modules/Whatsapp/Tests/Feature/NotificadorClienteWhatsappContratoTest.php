<?php
// @covers-us US-WA-319

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Jobs\DespacharMensagemDoSistemaJob;
use Modules\Whatsapp\Services\Inbox\EnvioDeTextoNoCanal;
use Modules\Whatsapp\Services\Notify\NotificadorClienteWhatsapp;
use Modules\Whatsapp\Services\Notify\ResultadoNotificacao;
use Tests\Support\WithSeededTenant;

/**
 * Notificador reutilizável de aviso automático por WhatsApp (US-WA-319).
 *
 * Âncora: SPEC US-WA-319 (critérios 1-6) e a regra LGPD do sistema —
 * `Contact::canReceiveWhatsappNotification()`: opt-out explícito bloqueia, null permite.
 * Envia pelo schema omnichannel (`channels`), o vivo em produção. Daemon falso.
 *
 * Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

const NOTIF_DAEMON = 'https://daemon-falso-notificador.test';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite'
        || ! Schema::hasColumn('contacts', 'whatsapp_consent')
        || ! Schema::hasColumn('channels', 'handles_billing')) {
        $this->markTestSkipped('Requer MySQL com consentimento em contacts e channels.handles_*.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    Bus::fake([DespacharMensagemDoSistemaJob::class]);
    $this->criador = \App\User::factory()->create(['business_id' => $this->biz->id]);
    $this->notificador = app(NotificadorClienteWhatsapp::class);
});

function notifCanal(int $biz, array $flags = []): int
{
    return (int) Channel::query()->withoutGlobalScopes()->forceCreate(array_merge([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Notif teste',
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'channel_health' => 'healthy',
        'config_json' => ['whatsmeow_user_token' => 'token-falso'],
        'display_identifier' => '+55 47 3'.random_int(100, 999).'-'.random_int(1000, 9999),
    ], $flags))->id;
}

/** "Sem celular" é string vazia: `contacts.mobile` é NOT NULL no schema. */
function notifContato(int $biz, int $criadoPor, string $mobile, ?bool $consente): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente Notif', 'mobile' => $mobile,
        'whatsapp_consent' => $consente, 'contact_status' => 'active', 'created_by' => $criadoPor,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function notifMensagens(int $biz): \Illuminate\Support\Collection
{
    return DB::table('messages')->where('business_id', $biz)->where('direction', 'outbound')->where('sender_kind', 'system')->orderBy('id')->get();
}

it('US-WA-319 · enfileira a mensagem na conversa do cliente, com os anexos como link, pelo canal de saída', function () {
    $canal = notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    notifCanal($this->outra->id, ['handles_outbound_default' => true]);
    $cliente = notifContato($this->biz->id, $this->criador->id, '(48) 98888-7777', null);

    $r = $this->notificador->notificar($this->biz->id, $cliente, 'outbound_default', 'Sua compra foi registrada.', [
        ['url' => 'https://exemplo.test/fatura.pdf', 'type' => 'document', 'caption' => 'Fatura'],
    ]);

    expect($r)->toBe(ResultadoNotificacao::Enviado);
    $msgs = notifMensagens($this->biz->id);
    expect($msgs)->toHaveCount(1)
        ->and($msgs[0]->body)->toBe("Sua compra foi registrada.\n\nFatura: https://exemplo.test/fatura.pdf")
        ->and($msgs[0]->status)->toBe('queued');
    $conversa = DB::table('conversations')->where('id', $msgs[0]->conversation_id)->first();
    expect((int) $conversa->business_id)->toBe($this->biz->id)
        ->and((int) $conversa->channel_id)->toBe($canal)
        ->and((int) $conversa->contact_id)->toBe($cliente)
        ->and($conversa->customer_external_id)->toBe('+5548988887777');
    Bus::assertDispatched(DespacharMensagemDoSistemaJob::class, fn ($j) => $j->businessId === $this->biz->id && $j->messageId === (int) $msgs[0]->id);

    // 2º aviso reaproveita a mesma conversa.
    $this->notificador->notificar($this->biz->id, $cliente, 'outbound_default', 'De novo.');
    expect(notifMensagens($this->biz->id)->pluck('conversation_id')->unique()->count())->toBe(1);
});

it('US-WA-319 · cobrança prefere o canal marcado para cobrança', function () {
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $financeiro = notifCanal($this->biz->id, ['handles_billing' => true]);
    $cliente = notifContato($this->biz->id, $this->criador->id, '48988887777', true);

    expect($this->notificador->notificar($this->biz->id, $cliente, 'billing', 'Seu boleto vence amanhã.'))->toBe(ResultadoNotificacao::Enviado);
    $conv = notifMensagens($this->biz->id)->first()->conversation_id;
    expect((int) DB::table('conversations')->where('id', $conv)->value('channel_id'))->toBe($financeiro);
});

it('US-WA-319 · contato de outra empresa, recusa LGPD, sem celular, canal caído ou de outra empresa: não envia e diz o motivo', function () {
    notifCanal($this->outra->id, ['handles_outbound_default' => true, 'handles_billing' => true]);
    $ok = notifContato($this->biz->id, $this->criador->id, '48933334444', null);
    expect($this->notificador->notificar($this->biz->id, $ok, 'billing', 'x'))->toBe(ResultadoNotificacao::SemNumeroConfigurado);

    $canal = notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $daOutra = notifContato($this->outra->id, $this->criador->id, '48911110000', true);
    $recusou = notifContato($this->biz->id, $this->criador->id, '48911112222', false);
    $semCelular = notifContato($this->biz->id, $this->criador->id, '', true);

    expect($this->notificador->notificar($this->biz->id, $daOutra, 'outbound_default', 'x'))->toBe(ResultadoNotificacao::ContatoNaoEncontrado)
        ->and($this->notificador->notificar($this->biz->id, $recusou, 'outbound_default', 'x'))->toBe(ResultadoNotificacao::RecusouWhatsapp)
        ->and($this->notificador->notificar($this->biz->id, $semCelular, 'outbound_default', 'x'))->toBe(ResultadoNotificacao::SemCelular);

    DB::table('channels')->where('id', $canal)->update(['channel_health' => 'disconnected']);
    expect($this->notificador->notificar($this->biz->id, $ok, 'outbound_default', 'x'))->toBe(ResultadoNotificacao::SemNumeroConfigurado);
    expect(notifMensagens($this->biz->id))->toHaveCount(0);

    // Controle: o mesmo cliente, com o canal de volta, recebe.
    DB::table('channels')->where('id', $canal)->update(['channel_health' => 'healthy']);
    expect($this->notificador->notificar($this->biz->id, $ok, 'outbound_default', 'x'))->toBe(ResultadoNotificacao::Enviado);
    expect(notifMensagens($this->biz->id))->toHaveCount(1);
});

it('US-WA-319 · o job envia ao daemon uma vez só', function () {
    config(['whatsapp.whatsmeow.daemon_url' => NOTIF_DAEMON]);
    Http::fake([NOTIF_DAEMON.'/*' => Http::response(['Details' => 'Sent', 'Id' => 'WAM'.Str::upper(Str::random(8))])]);
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $cliente = notifContato($this->biz->id, $this->criador->id, '48988887777', true);
    $this->notificador->notificar($this->biz->id, $cliente, 'outbound_default', 'Pedido pronto.');
    $id = (int) notifMensagens($this->biz->id)->first()->id;

    (new DespacharMensagemDoSistemaJob($this->biz->id, $id))->handle(app(EnvioDeTextoNoCanal::class));
    (new DespacharMensagemDoSistemaJob($this->biz->id, $id))->handle(app(EnvioDeTextoNoCanal::class));
    (new DespacharMensagemDoSistemaJob($this->outra->id, $id))->handle(app(EnvioDeTextoNoCanal::class));

    expect(count(Http::recorded()))->toBe(1)
        ->and(DB::table('messages')->where('id', $id)->value('status'))->toBe('sent');
    expect(Http::recorded()[0][0]->data()['Phone'])->toBe('5548988887777');
});

it('nono dígito · "no LID found" no celular com o 9: tenta uma vez sem o 9 e a mensagem sai', function () {
    config(['whatsapp.whatsmeow.daemon_url' => NOTIF_DAEMON]);
    Http::fake([NOTIF_DAEMON.'/*' => Http::sequence()
        ->push(['code' => 500, 'error' => 'error sending message: no LID found for 5548988887777@s.whatsapp.net from server', 'success' => false], 500)
        ->push(['Details' => 'Sent', 'Id' => 'WAM'.Str::upper(Str::random(8))])]);
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $cliente = notifContato($this->biz->id, $this->criador->id, '48988887777', true);
    $this->notificador->notificar($this->biz->id, $cliente, 'outbound_default', 'Pedido pronto.');
    $id = (int) notifMensagens($this->biz->id)->first()->id;

    (new DespacharMensagemDoSistemaJob($this->biz->id, $id))->handle(app(EnvioDeTextoNoCanal::class));

    $enviados = Http::recorded()->map(fn ($r) => $r[0]->data()['Phone'])->values()->all();
    expect($enviados)->toBe(['5548988887777', '554888887777'])
        ->and(DB::table('messages')->where('id', $id)->value('status'))->toBe('sent');
});

it('nono dígito · outro erro do daemon, ou número sem o 9, não ganha segunda tentativa', function () {
    config(['whatsapp.whatsmeow.daemon_url' => NOTIF_DAEMON]);
    Http::fake([NOTIF_DAEMON.'/*' => Http::response(['code' => 500, 'error' => 'not connected', 'success' => false], 500)]);
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $cliente = notifContato($this->biz->id, $this->criador->id, '48988887777', true);
    $this->notificador->notificar($this->biz->id, $cliente, 'outbound_default', 'Pedido pronto.');
    $id = (int) notifMensagens($this->biz->id)->first()->id;

    (new DespacharMensagemDoSistemaJob($this->biz->id, $id))->handle(app(EnvioDeTextoNoCanal::class));

    expect(count(Http::recorded()))->toBe(1)
        ->and(DB::table('messages')->where('id', $id)->value('status'))->toBe('failed');
    expect(EnvioDeTextoNoCanal::semNonoDigito('5548988887777'))->toBe('554888887777')
        ->and(EnvioDeTextoNoCanal::semNonoDigito('554888887777'))->toBeNull()
        ->and(EnvioDeTextoNoCanal::semNonoDigito('554833334444'))->toBeNull()
        ->and(EnvioDeTextoNoCanal::semNonoDigito('14155550123'))->toBeNull();
});

it('US-WA-319 · anexo sem URL absoluta, de tipo desconhecido ou evento inventado é erro de quem chamou', function () {
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $cliente = notifContato($this->biz->id, $this->criador->id, '48988887777', true);

    expect(fn () => $this->notificador->notificar($this->biz->id, $cliente, 'outbound_default', 'x', [['url' => '/storage/a.pdf']]))
        ->toThrow(\InvalidArgumentException::class);
    expect(fn () => $this->notificador->notificar($this->biz->id, $cliente, 'outbound_default', 'x', [['url' => 'https://a.test/a.mp3', 'type' => 'audio']]))
        ->toThrow(\InvalidArgumentException::class);
    expect(fn () => $this->notificador->notificar($this->biz->id, $cliente, 'evento_inventado', 'x'))
        ->toThrow(\InvalidArgumentException::class);
    expect(notifMensagens($this->biz->id))->toHaveCount(0);
});

// ── O contrato do núcleo AvisaClienteWhatsapp está ligado ao notificador (consumidores: oficina, prova da arte) ──

it('US-WA-319 · o contrato AvisaClienteWhatsapp está ligado e enfileira pelo canal de saída', function () {
    expect(app()->bound(\App\Contracts\Atendimento\AvisaClienteWhatsapp::class))->toBeTrue();
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $cliente = notifContato($this->biz->id, $this->criador->id, '(48) 98888-7777', null);

    $r = app(\App\Contracts\Atendimento\AvisaClienteWhatsapp::class)->avisar($this->biz->id, $cliente, 'A prova da arte está pronta.');

    expect($r)->toBe(['enviado' => true, 'motivo' => null, 'mensagem_id' => (int) notifMensagens($this->biz->id)->last()->id]);
    expect(notifMensagens($this->biz->id)->pluck('body')->all())->toContain('A prova da arte está pronta.');
});

it('US-WA-319 · pelo contrato, cliente de outra empresa não recebe e o motivo é o documentado', function () {
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $alheio = notifContato($this->outra->id, $this->criador->id, '(48) 98888-7777', null);
    $avisa = app(\App\Contracts\Atendimento\AvisaClienteWhatsapp::class);

    expect($avisa->avisar($this->biz->id, $alheio, 'x'))->toBe(['enviado' => false, 'motivo' => 'contato_de_outra_empresa'])
        ->and(notifMensagens($this->biz->id))->toHaveCount(0);
    $semConsentimento = notifContato($this->biz->id, $this->criador->id, '(48) 98888-6666', false);
    expect($avisa->avisar($this->biz->id, $semConsentimento, 'x'))->toBe(['enviado' => false, 'motivo' => 'sem_consentimento']);
});

it('E1 · ADR 0478 · aviso com PIN: a conversa grava o corpo mascarado e só o job cifrado leva o PIN', function () {
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $cliente = notifContato($this->biz->id, $this->criador->id, '(48) 98888-7001', null);
    Bus::fake([DespacharMensagemDoSistemaJob::class, \Modules\Whatsapp\Jobs\DespacharMensagemSigilosaJob::class]);

    $r = $this->notificador->notificarSigiloso($this->biz->id, $cliente, 'outbound_default',
        'Acesso fictício: https://exemplo.test/m/abc · PIN 4821.', 'Acesso fictício: https://exemplo.test/m/abc · PIN ••••.');

    expect($r)->toBe(ResultadoNotificacao::Enviado);
    $msgs = notifMensagens($this->biz->id);
    expect($msgs)->toHaveCount(1)
        ->and($msgs[0]->body)->toContain('PIN ••••')->not->toContain('4821');
    Bus::assertDispatched(\Modules\Whatsapp\Jobs\DespacharMensagemSigilosaJob::class, fn ($j) => str_contains($j->texto, 'PIN 4821') && $j->messageId === (int) $msgs[0]->id);
    Bus::assertNotDispatched(DespacharMensagemDoSistemaJob::class);
    expect(new \Modules\Whatsapp\Jobs\DespacharMensagemSigilosaJob(1, 1, 'x'))->toBeInstanceOf(\Illuminate\Contracts\Queue\ShouldBeEncrypted::class);
});

it('E1 · ADR 0478 · número novo do cadastro pelo link: a conversa não leva o nome digitado nem o número em claro no rótulo', function () {
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    Bus::fake([DespacharMensagemDoSistemaJob::class, \Modules\Whatsapp\Jobs\DespacharMensagemSigilosaJob::class]);

    $r = $this->notificador->notificarNumero($this->biz->id, '48998767001', 'Joana Fictícia',
        'Confirme em https://exemplo.test/c/abc com o PIN 5512.', 'Confirme em https://exemplo.test/c/abc com o PIN ••••.');

    expect($r)->toBe(ResultadoNotificacao::Enviado);
    $conversa = DB::table('conversations')->where('business_id', $this->biz->id)->where('customer_external_id', '+5548998767001')->first();
    expect($conversa)->not->toBeNull()
        ->and($conversa->contact_id)->toBeNull()
        ->and($conversa->contact_name)->toBe('Cadastro pendente · ••••7001')
        ->and($conversa->contact_name)->not->toContain('Joana')->not->toContain('99876')
        ->and(notifMensagens($this->biz->id)[0]->body)->toContain('PIN ••••')->not->toContain('5512');
    // Convite comum (sem segredo, ADR 0474 D2) continua com o nome de quem foi convidado.
    $this->notificador->notificarNumero($this->biz->id, '48998767002', 'Profissional Fictício', 'Convite fictício.');
    expect(DB::table('conversations')->where('business_id', $this->biz->id)->where('customer_external_id', '+5548998767002')->value('contact_name'))->toBe('Profissional Fictício');
});

it('E1 · ADR 0478 · eco "enviado por mim" de mensagem sigilosa: o job marca antes do envio e o webhook recebe o corpo mascarado', function () {
    $real = 'Acesso fictício: https://exemplo.test/m/xyz · PIN 7319.';
    $gravado = 'Acesso fictício: https://exemplo.test/m/xyz · PIN ••••.';
    $msg = new \Modules\Whatsapp\Entities\Message;
    $msg->body = $gravado;
    $job = new \Modules\Whatsapp\Jobs\DespacharMensagemSigilosaJob($this->biz->id, 1, $real);
    $envio = (new ReflectionMethod($job, 'textoDoEnvio'))->invoke($job, $msg);

    expect($envio)->toBe($real)
        // O eco com o texto real vira o mascarado; de outra empresa ou outro texto, nada muda.
        ->and(\Modules\Whatsapp\Services\Notify\EcoSigiloso::mascarar($this->biz->id, $real))->toBe($gravado)
        ->and(\Modules\Whatsapp\Services\Notify\EcoSigiloso::mascarar($this->outra->id, $real))->toBeNull()
        ->and(\Modules\Whatsapp\Services\Notify\EcoSigiloso::mascarar($this->biz->id, 'Outra mensagem qualquer.'))->toBeNull();
});

it('E1 · ADR 0478 · eco fromMe de mensagem sigilosa nos webhooks (Baileys history.sync e Whatsmeow): grava o corpo mascarado, sem o payload bruto', function () {
    $canal = notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $real = 'Acesso fictício: https://exemplo.test/m/eco · PIN 5172.';
    $gravado = 'Acesso fictício: https://exemplo.test/m/eco · PIN ••••.';
    \Modules\Whatsapp\Services\Notify\EcoSigiloso::marcar($this->biz->id, $real, $gravado);

    // Baileys (MessagePersister: real-time espelhado e history.sync).
    $persister = new \Modules\Whatsapp\Services\Webhook\MessagePersister(Channel::query()->withoutGlobalScopes()->findOrFail($canal));
    $persister->persist(['key' => ['remoteJid' => '5548988887101@s.whatsapp.net', 'id' => 'ECO-BAILEYS-'.Str::random(8), 'fromMe' => true],
        'message' => ['conversation' => $real], 'timestamp' => now()->getTimestamp()], false);
    $baileys = DB::table('messages')->where('business_id', $this->biz->id)->where('provider_message_id', 'like', 'ECO-BAILEYS-%')->first();
    expect($baileys)->not->toBeNull()
        ->and($baileys->body)->toContain('PIN ••••')->not->toContain('5172')
        ->and((string) $baileys->payload)->not->toContain('5172');

    // Whatsmeow (ProcessIncomingWebhookJob).
    $id = 'ECO-WMEOW-'.Str::random(8);
    (new \Modules\Whatsapp\Jobs\ProcessIncomingWebhookJob($this->biz->id, 'whatsmeow', ['event' => [
        'Info' => ['IsFromMe' => true, 'Chat' => '5548988887102@s.whatsapp.net', 'Sender' => '5548999990000@s.whatsapp.net', 'ID' => $id, 'Type' => 'text', 'Timestamp' => now()->toIso8601String()],
        'Message' => ['conversation' => $real],
    ]]))->handle();
    $wmeow = DB::table('messages')->where('business_id', $this->biz->id)->where('provider_message_id', $id)->first();
    expect($wmeow)->not->toBeNull()
        ->and($wmeow->body)->toContain('PIN ••••')->not->toContain('5172')
        ->and((string) $wmeow->payload)->not->toContain('5172');
});

// Trava do envio automático a cliente (config/envio_cliente.php · [W] 2026-12-23).
it('trava ligada · aviso automático a número de fora não grava mensagem, não abre conversa e não enfileira', function () {
    config(['envio_cliente.trava_ligada' => true, 'envio_cliente.destinos_permitidos' => []]);
    notifCanal($this->biz->id, ['handles_outbound_default' => true, 'handles_billing' => true, 'handles_repair_status' => true]);
    $cliente = notifContato($this->biz->id, $this->criador->id, '48988887777', true);

    foreach (NotificadorClienteWhatsapp::EVENTOS as $evento) {
        expect($this->notificador->notificar($this->biz->id, $cliente, $evento, 'x'))->toBe(ResultadoNotificacao::BarradoPelaTrava);
    }
    expect(app(\App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp::class)->avisarCobranca($this->biz->id, $cliente, 'x'))
        ->toBe(['enviado' => false, 'motivo' => 'trava_de_envio']);
    expect(notifMensagens($this->biz->id))->toHaveCount(0)
        ->and(DB::table('conversations')->where('business_id', $this->biz->id)->where('contact_id', $cliente)->count())->toBe(0);
    Bus::assertNotDispatched(DespacharMensagemDoSistemaJob::class);

    // Desligar a trava não solta o que foi barrado: não ficou nada na fila nem na conversa.
    config(['envio_cliente.trava_ligada' => false]);
    expect(notifMensagens($this->biz->id))->toHaveCount(0);
    Bus::assertNotDispatched(DespacharMensagemDoSistemaJob::class);
});

it('trava ligada · só o número da lista recebe', function () {
    config(['envio_cliente.trava_ligada' => true, 'envio_cliente.destinos_permitidos' => ['5548988887777']]);
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $nosso = notifContato($this->biz->id, $this->criador->id, '(48) 98888-7777', true);
    $deFora = notifContato($this->biz->id, $this->criador->id, '(48) 98888-7778', true);

    expect($this->notificador->notificar($this->biz->id, $deFora, 'outbound_default', 'x'))->toBe(ResultadoNotificacao::BarradoPelaTrava)
        ->and($this->notificador->notificar($this->biz->id, $nosso, 'outbound_default', 'x'))->toBe(ResultadoNotificacao::Enviado);
    Bus::assertDispatchedTimes(DespacharMensagemDoSistemaJob::class, 1);
});

it('trava ligada · código de acesso, aviso a dono ou funcionário e as exceções do [W] seguem saindo', function () {
    config(['envio_cliente.trava_ligada' => true, 'envio_cliente.destinos_permitidos' => []]);
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $cliente = notifContato($this->biz->id, $this->criador->id, '(48) 98888-7003', null);
    Bus::fake([DespacharMensagemDoSistemaJob::class, \Modules\Whatsapp\Jobs\DespacharMensagemSigilosaJob::class]);

    expect($this->notificador->notificarSigiloso($this->biz->id, $cliente, 'outbound_default', 'PIN 4821', 'PIN ••••'))->toBe(ResultadoNotificacao::Enviado)
        ->and($this->notificador->notificarNumero($this->biz->id, '48998767003', 'Dono Fictício', 'Aviso ao dono.'))->toBe(ResultadoNotificacao::Enviado);
    // Lembrete de saúde, perícia e prazo: chega pelo contrato, dentro de foraDaTrava().
    $r = app(\App\Services\Envio\TravaDeEnvioAoCliente::class)->foraDaTrava(
        fn () => app(\App\Contracts\Atendimento\AvisaClienteWhatsapp::class)->avisar($this->biz->id, $cliente, 'Sua perícia é amanhã.'));
    expect($r)->toBe(['enviado' => true, 'motivo' => null, 'mensagem_id' => (int) notifMensagens($this->biz->id)->last()->id]);
});

// ── Depois da fila: conferir de novo, enviar uma vez, contar o desfecho (auditoria 2026-12-29, JS-01 e JS-02) ──

/** @return array{0: int, 1: DespacharMensagemDoSistemaJob} o id da mensagem e o job que ficou na fila */
function notifNaFila(object $t, int $cliente, string $evento = 'outbound_default'): array
{
    expect($t->notificador->notificar($t->biz->id, $cliente, $evento, 'Seu título vence amanhã.'))->toBe(ResultadoNotificacao::Enviado);
    $id = (int) $t->notificador->ultimaMensagemId;

    return [$id, Bus::dispatched(DespacharMensagemDoSistemaJob::class, fn ($j) => $j->messageId === $id)->first()];
}

it('US-WA-319 · quem pediu para parar depois que a mensagem entrou na fila não recebe', function () {
    config(['whatsapp.whatsmeow.daemon_url' => NOTIF_DAEMON]);
    Http::fake([NOTIF_DAEMON.'/*' => Http::response(['Details' => 'Sent'])]);
    Event::fake([\App\Events\MensagemDoSistemaResolvida::class]);
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $cliente = notifContato($this->biz->id, $this->criador->id, '48988887101', true);
    [$id, $job] = notifNaFila($this, $cliente);

    DB::table('contacts')->where('id', $cliente)->update(['whatsapp_consent' => false]);
    unserialize(serialize($job))->handle(app(EnvioDeTextoNoCanal::class));

    expect(Http::recorded())->toHaveCount(0)
        ->and(DB::table('messages')->where('id', $id)->value('status'))->toBe('failed')
        ->and(DB::table('messages')->where('id', $id)->value('failed_reason'))->toBe('O cliente pediu para não receber mensagens.');
    Event::assertDispatched(\App\Events\MensagemDoSistemaResolvida::class, fn ($e) => $e->messageId === $id && $e->businessId === $this->biz->id && ! $e->saiu && $e->motivo === 'sem_consentimento');
});

it('US-WA-319 · trava ligada com a mensagem na fila barra o aviso, e não barra o lembrete que é exceção', function () {
    config(['whatsapp.whatsmeow.daemon_url' => NOTIF_DAEMON]);
    Http::fake([NOTIF_DAEMON.'/*' => Http::response(['Details' => 'Sent'])]);
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $cliente = notifContato($this->biz->id, $this->criador->id, '48988887102', true);
    [$barrada, $job] = notifNaFila($this, $cliente);
    [$livre, $excecao] = app(\App\Services\Envio\TravaDeEnvioAoCliente::class)->foraDaTrava(fn () => notifNaFila($this, $cliente));

    config(['envio_cliente.trava_ligada' => true, 'envio_cliente.destinos_permitidos' => []]);
    $job->handle(app(EnvioDeTextoNoCanal::class));
    $excecao->handle(app(EnvioDeTextoNoCanal::class));

    expect(DB::table('messages')->where('id', $barrada)->value('status'))->toBe('failed')
        ->and(DB::table('messages')->where('id', $livre)->value('status'))->toBe('sent')
        ->and(Http::recorded())->toHaveCount(1);
});

it('US-WA-319 · dois trabalhadores com a mesma mensagem: um envio, com id fixo no provedor', function () {
    config(['whatsapp.whatsmeow.daemon_url' => NOTIF_DAEMON]);
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $cliente = notifContato($this->biz->id, $this->criador->id, '48988887103', true);
    [$id, $job] = notifNaFila($this, $cliente);
    $ids = [];
    // O segundo trabalhador entra enquanto o primeiro ainda espera a resposta do WhatsApp.
    Http::fake(function ($pedido) use (&$ids, $id) {
        $ids[] = $pedido->data()['Id'];
        if (count($ids) < 3) {
            (new DespacharMensagemDoSistemaJob($this->biz->id, $id))->handle(app(EnvioDeTextoNoCanal::class));
        }

        return Http::response(['Details' => 'Sent']);
    });
    $job->handle(app(EnvioDeTextoNoCanal::class));

    expect($ids)->toHaveCount(1)
        ->and(DB::table('messages')->where('id', $id)->value('provider_message_id'))->toBe($ids[0])
        ->and(DB::table('messages')->where('id', $id)->value('status'))->toBe('sent');
});

it('US-WA-319 · o código que a própria pessoa pediu sai mesmo com a trava ligada depois', function () {
    config(['whatsapp.whatsmeow.daemon_url' => NOTIF_DAEMON]);
    Http::fake([NOTIF_DAEMON.'/*' => Http::response(['Details' => 'Sent'])]);
    Bus::fake([DespacharMensagemDoSistemaJob::class, \Modules\Whatsapp\Jobs\DespacharMensagemSigilosaJob::class]);
    notifCanal($this->biz->id, ['handles_outbound_default' => true]);
    $cliente = notifContato($this->biz->id, $this->criador->id, '48988887104', true);
    $this->notificador->notificarSigiloso($this->biz->id, $cliente, 'outbound_default', 'Código 4821', 'Código ••••');
    config(['envio_cliente.trava_ligada' => true, 'envio_cliente.destinos_permitidos' => []]);

    Bus::dispatched(\Modules\Whatsapp\Jobs\DespacharMensagemSigilosaJob::class)->first()->handle(app(EnvioDeTextoNoCanal::class));
    expect(Http::recorded())->toHaveCount(1)->and(Http::recorded()[0][0]->data()['Body'])->toBe('Código 4821');
});
