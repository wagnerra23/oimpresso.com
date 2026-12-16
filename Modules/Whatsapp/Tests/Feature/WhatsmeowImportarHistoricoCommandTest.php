<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Jobs\PersistWhatsmeowHistorySyncJob;
use Tests\Support\WithSeededTenant;

/**
 * whatsapp:whatsmeow-importar-historico — recupera o que ficou só no message_history do
 * WuzAPI (incidente 2026-12-10). Padrão só conta; --aplicar enfileira as novas.
 *
 * Tenant 98 (ADR 0358), adversário 99. Pula em SQLite (LC-13: leia as assertions).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('messages', 'provider_message_id')) {
        $this->markTestSkipped('Requer MySQL com channels/conversations/messages (LC-13).');
    }
    Bus::fake([PersistWhatsmeowHistorySyncJob::class]);
    $this->biz = $this->seededTenant();
    $this->canal = fn (int $biz, string $tipo = Channel::TYPE_WHATSAPP_WHATSMEOW) => Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Importar teste',
        'type' => $tipo, 'status' => 'active', 'channel_health' => 'healthy',
    ]);
    $this->sufixo = Str::random(6);
    $this->linha = fn (string $id, string $quando, string $chat = '5548999990001@s.whatsapp.net', array $msg = ['conversation' => 'oi']) => json_encode([
        'Info' => ['Chat' => $chat, 'Sender' => $chat, 'SenderAlt' => $chat, 'IsFromMe' => false,
            'ID' => $id.'-'.$this->sufixo, 'Timestamp' => $quando, 'PushName' => 'Cliente', 'Type' => 'text'],
        'Message' => $msg,
    ]);
    $this->arquivo = function (array $linhas): string {
        $p = tempnam(sys_get_temp_dir(), 'wahist');
        file_put_contents($p, implode("\n", $linhas)."\n");

        return $p;
    };
    $this->entrada = fn () => ($this->arquivo)([
        ($this->linha)('NOV-1', '2026-11-05T09:00:00-03:00'),
        ($this->linha)('NOV-2', '2026-11-20T10:00:00-03:00'),
        ($this->linha)('NOV-2', '2026-11-20T10:00:00-03:00'),              // repetida no arquivo
        ($this->linha)('DEZ-1', '2026-12-02T08:00:00-03:00'),
        ($this->linha)('OUT-1', '2026-10-15T08:00:00-03:00'),              // antes do período
        ($this->linha)('GRP-1', '2026-11-06T08:00:00-03:00', '120363000@g.us'),
        ($this->linha)('PRO-1', '2026-11-06T08:00:00-03:00', '5548999990001@s.whatsapp.net', ['protocolMessage' => ['type' => 0]]),
        ($this->linha)('JA-1', '2026-11-07T08:00:00-03:00'),               // já gravada
        'isto não é json',
    ]);
});

it('sem --aplicar só conta: nada é enfileirado e a tabela separa cada motivo', function () {
    $canal = ($this->canal)((int) $this->biz->id);

    $this->artisan('whatsapp:whatsmeow-importar-historico', ['canal' => $canal->id, '--arquivo' => ($this->entrada)(), '--de' => '2026-11-04'])
        ->expectsOutputToContain('Nada gravado')
        ->expectsOutputToContain('1 linha(s) sem ID ou sem data')
        ->assertExitCode(0);

    Bus::assertNotDispatched(PersistWhatsmeowHistorySyncJob::class);
});

it('--aplicar enfileira só as novas, dentro do período, de conversa, sem repetir nem regravar', function () {
    $canal = ($this->canal)((int) $this->biz->id);
    $conv = (int) DB::table('conversations')->insertGetId([
        'business_id' => $this->biz->id, 'channel_id' => $canal->id, 'customer_external_id' => '5548999990001@s.whatsapp.net',
        'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('messages')->insert([
        'business_id' => $this->biz->id, 'conversation_id' => $conv, 'direction' => 'inbound', 'type' => 'text',
        'body' => 'já veio', 'provider_message_id' => 'JA-1-'.$this->sufixo, 'status' => 'delivered', 'sender_kind' => 'customer',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->artisan('whatsapp:whatsmeow-importar-historico', ['canal' => $canal->id, '--arquivo' => ($this->entrada)(), '--de' => '2026-11-04', '--aplicar' => true])
        ->expectsOutputToContain('Enfileirados 3 mensagens em 1 job(s)')
        ->assertExitCode(0);

    Bus::assertDispatchedTimes(PersistWhatsmeowHistorySyncJob::class, 1);
    Bus::assertDispatched(PersistWhatsmeowHistorySyncJob::class, function ($job) use ($canal) {
        $ids = array_map(fn ($e) => $e['Info']['ID'], $job->eventos);
        sort($ids);

        return $job->businessId === (int) $this->biz->id && $job->channelId === (int) $canal->id
            && $job->instanceName === $canal->whatsmeowUserName()
            && $ids === ['DEZ-1-'.$this->sufixo, 'NOV-1-'.$this->sufixo, 'NOV-2-'.$this->sufixo];
    });
});

it('--ate corta o fim do período', function () {
    $canal = ($this->canal)((int) $this->biz->id);

    $this->artisan('whatsapp:whatsmeow-importar-historico', ['canal' => $canal->id, '--arquivo' => ($this->entrada)(), '--de' => '2026-11-04', '--ate' => '2026-11-30', '--aplicar' => true])
        ->expectsOutputToContain('Enfileirados 3 mensagens')
        ->assertExitCode(0);

    Bus::assertDispatched(PersistWhatsmeowHistorySyncJob::class,
        fn ($job) => ! in_array('DEZ-1-'.$this->sufixo, array_map(fn ($e) => $e['Info']['ID'], $job->eventos), true));
});

it('canal de outra empresa leva o business_id DELA no job (Tier 0)', function () {
    $outro = ($this->canal)((int) $this->seededSupportClientTenant()->id);

    $this->artisan('whatsapp:whatsmeow-importar-historico', ['canal' => $outro->id, '--arquivo' => ($this->entrada)(), '--aplicar' => true])
        ->assertExitCode(0);

    Bus::assertDispatched(PersistWhatsmeowHistorySyncJob::class, fn ($job) => $job->businessId === (int) $outro->business_id && $job->channelId === (int) $outro->id);
    Bus::assertNotDispatched(PersistWhatsmeowHistorySyncJob::class, fn ($job) => $job->businessId === (int) $this->biz->id);
});

it('recusa canal que não é whatsmeow', function () {
    $meta = ($this->canal)((int) $this->biz->id, Channel::TYPE_WHATSAPP_META);

    $this->artisan('whatsapp:whatsmeow-importar-historico', ['canal' => $meta->id, '--arquivo' => ($this->entrada)()])
        ->expectsOutputToContain('não é whatsmeow')
        ->assertExitCode(1);
});
