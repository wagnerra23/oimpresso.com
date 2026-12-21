<?php
// @covers-us US-WA-332

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Jobs\ProcessIncomingWebhookJob;
use Modules\Whatsapp\Services\Contacts\ConversationContactLinker;
use Modules\Whatsapp\Services\Contacts\VinculoClienteDaConversa;
use Tests\Support\WithSeededTenant;

/**
 * Conversa ligada ao cliente pelo telefone (DDD + 8 últimos dígitos).
 *
 * No WhatsMeow a conversa nasce identificada pelo LID e o telefone fica em `phone_e164`;
 * o vínculo antigo procurava pelo LID e nunca casava (418 de 418 conversas do business 1
 * sem contato em 2026-12-21). Os clientes do Delphi já são contatos com
 * `officeimpresso_codigo`, então o vínculo com o Delphi sai do próprio contato.
 *
 * Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13): o schema real é MySQL.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('conversations', 'phone_e164')
        || ! Schema::hasColumn('contacts', 'officeimpresso_codigo')) {
        $this->markTestSkipped('Requer MySQL com conversations.phone_e164 e contacts.officeimpresso_codigo.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }

    // Número aleatório por teste: o banco do CT 100 persiste entre execuções.
    $this->oito = (string) random_int(10000000, 99999999);
    $this->ddd = '47';

    $this->canal = fn (int $biz) => Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Suporte',
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'display_identifier' => '+55 47 3000-0000',
    ]);
    $this->contato = function (int $biz, string $celular, ?string $codigoDelphi = null): int {
        $criador = (int) DB::table('users')->where('business_id', $biz)->value('id');

        return (int) DB::table('contacts')->insertGetId([
            'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente VINC '.uniqid(), 'is_customer' => 1,
            'contact_id' => 'VINC'.random_int(10000, 99999), 'mobile' => $celular,
            'officeimpresso_codigo' => $codigoDelphi, 'created_by' => $criador, 'created_at' => now(), 'updated_at' => now(),
        ]);
    };
    // Conversa como o WhatsMeow grava: customer_external_id = LID, telefone em phone_e164.
    $this->conversaPorLid = function (int $biz, int $canalId, ?string $telefone) {
        $lid = (string) random_int(10000000000000, 99999999999999);

        return Conversation::query()->withoutGlobalScopes()->forceCreate([
            'business_id' => $biz, 'channel_id' => $canalId, 'contact_id' => null,
            'customer_external_id' => $lid.'@lid', 'lid' => $lid, 'phone_e164' => $telefone,
            'contact_name' => 'Fulano', 'status' => 'open', 'is_blocked' => false,
            'last_message_at' => now(),
        ]);
    };
});

it('chaveDdd8 tira o 55, o zero e o nono dígito, e recusa número sem DDD', function () {
    expect(ConversationContactLinker::chaveDdd8('+55 47 99999-1234'))->toBe('4799991234')
        ->and(ConversationContactLinker::chaveDdd8('(047) 9999-1234'))->toBe('4799991234')
        ->and(ConversationContactLinker::chaveDdd8('4799991234'))->toBe('4799991234')
        ->and(ConversationContactLinker::chaveDdd8('99991234'))->toBeNull()
        ->and(ConversationContactLinker::chaveDdd8('123456789012345'))->toBeNull();
});

it('UC-CXU-27 · mensagem nova pelo WhatsMeow liga a conversa ao cliente do Delphi e grava o código na memória', function () {
    $canal = ($this->canal)($this->biz->id);
    // Cadastro antigo sem o nono dígito e com máscara; o WhatsApp manda com o 9.
    $contato = ($this->contato)($this->biz->id, "({$this->ddd}) ".substr($this->oito, 0, 4).'-'.substr($this->oito, 4), 'D-4321');
    $lid = (string) random_int(10000000000000, 99999999999999);

    $payload = [
        'type' => 'Message', 'instanceName' => $canal->whatsmeowUserName(), 'provider' => 'whatsmeow',
        'event' => [
            'Info' => [
                'ID' => 'VINC-'.Str::uuid(), 'Chat' => $lid.'@lid', 'Sender' => $lid.'@lid',
                'SenderAlt' => "55{$this->ddd}9{$this->oito}@s.whatsapp.net", 'IsFromMe' => false,
                'PushName' => 'Fulano', 'Timestamp' => now()->toIso8601String(), 'Type' => 'text',
            ],
            'Message' => ['conversation' => 'bom dia, a nota não sai'],
        ],
    ];
    DB::table('customer_memory')->insert([
        'business_id' => $this->biz->id, 'customer_external_id' => $lid.'@lid',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    (new ProcessIncomingWebhookJob($this->biz->id, 'whatsmeow', $payload))->handle();

    $conversa = DB::table('conversations')->where('business_id', $this->biz->id)
        ->where('channel_id', $canal->id)->first();
    expect($conversa)->not->toBeNull()
        ->and((int) $conversa->contact_id)->toBe($contato);

    $memoria = DB::table('customer_memory')->where('business_id', $this->biz->id)
        ->where('customer_external_id', $lid.'@lid')->first();
    $fontes = json_decode((string) $memoria->external_sources, true);
    expect((int) $memoria->contact_id)->toBe($contato)
        ->and($memoria->identity_match_method)->toBe(VinculoClienteDaConversa::METODO_TELEFONE)
        ->and($fontes)->toHaveCount(1)
        ->and($fontes[0]['source'])->toBe('officeimpresso')
        ->and($fontes[0]['cliente_id'])->toBe('D-4321')
        ->and((int) $fontes[0]['contact_id'])->toBe($contato);
});

it('UC-CXU-27 · mesmo final com DDD diferente não liga', function () {
    $canal = ($this->canal)($this->biz->id);
    ($this->contato)($this->biz->id, '48 9'.$this->oito, 'D-1');
    $conversa = ($this->conversaPorLid)($this->biz->id, $canal->id, "+55{$this->ddd}9{$this->oito}");

    expect(app(ConversationContactLinker::class)->vincularPeloTelefone($conversa))->toBeNull()
        ->and($conversa->fresh()->contact_id)->toBeNull();
});

it('UC-CXU-27 · Tier 0: contato do business 99 com o mesmo telefone não liga conversa do 98', function () {
    $canal = ($this->canal)($this->biz->id);
    ($this->contato)($this->outra->id, "{$this->ddd}9{$this->oito}", 'D-99');
    $conversa = ($this->conversaPorLid)($this->biz->id, $canal->id, "+55{$this->ddd}9{$this->oito}");

    expect(app(ConversationContactLinker::class)->vincularPeloTelefone($conversa))->toBeNull()
        ->and($conversa->fresh()->contact_id)->toBeNull();
});

it('UC-CXU-27 · conversa já ligada não é trocada', function () {
    $canal = ($this->canal)($this->biz->id);
    $antigo = ($this->contato)($this->biz->id, '11 3333-0000');
    ($this->contato)($this->biz->id, "{$this->ddd}9{$this->oito}", 'D-2');
    $conversa = ($this->conversaPorLid)($this->biz->id, $canal->id, "+55{$this->ddd}9{$this->oito}");
    $conversa->forceFill(['contact_id' => $antigo])->save();

    expect(app(ConversationContactLinker::class)->vincularPeloTelefone($conversa->fresh()))->toBeNull()
        ->and((int) $conversa->fresh()->contact_id)->toBe($antigo);
});

it('UC-CXU-29 · backfill --pelo-telefone: dry-run não grava; rodar liga; rodar de novo não muda nada', function () {
    $canal = ($this->canal)($this->biz->id);
    $contato = ($this->contato)($this->biz->id, "{$this->ddd}9{$this->oito}", 'D-3');
    $conversa = ($this->conversaPorLid)($this->biz->id, $canal->id, "+55{$this->ddd}9{$this->oito}");

    Artisan::call('whatsapp:auto-link-contacts', ['--business' => $this->biz->id, '--pelo-telefone' => true, '--dry-run' => true]);
    expect($conversa->fresh()->contact_id)->toBeNull();

    Artisan::call('whatsapp:auto-link-contacts', ['--business' => $this->biz->id, '--pelo-telefone' => true]);
    expect((int) $conversa->fresh()->contact_id)->toBe($contato);
    $depois = $conversa->fresh()->updated_at;

    Artisan::call('whatsapp:auto-link-contacts', ['--business' => $this->biz->id, '--pelo-telefone' => true]);
    expect((int) $conversa->fresh()->contact_id)->toBe($contato)
        ->and((string) $conversa->fresh()->updated_at)->toBe((string) $depois);
});

it('UC-CXU-29 · o agendamento semanal (sem --pelo-telefone) não religa conversa pelo LID', function () {
    $canal = ($this->canal)($this->biz->id);
    ($this->contato)($this->biz->id, "{$this->ddd}9{$this->oito}", 'D-4');
    $conversa = ($this->conversaPorLid)($this->biz->id, $canal->id, "+55{$this->ddd}9{$this->oito}");

    Artisan::call('whatsapp:auto-link-contacts', ['--business' => $this->biz->id, '--limit' => 500]);

    expect($conversa->fresh()->contact_id)->toBeNull();
});

it('UC-CXU-28 · vínculo à mão troca o contato da memória e grava o código do Delphi', function () {
    $canal = ($this->canal)($this->biz->id);
    $automatico = ($this->contato)($this->biz->id, '11 3333-0001');
    $certo = ($this->contato)($this->biz->id, '11 3333-0002', 'D-5');
    $conversa = ($this->conversaPorLid)($this->biz->id, $canal->id, null);
    DB::table('customer_memory')->insert([
        'business_id' => $this->biz->id, 'customer_external_id' => $conversa->customer_external_id,
        'contact_id' => $automatico, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $conversa->forceFill(['contact_id' => $certo])->save();
    app(VinculoClienteDaConversa::class)->registrar($conversa->fresh(), VinculoClienteDaConversa::METODO_MANUAL);

    $memoria = DB::table('customer_memory')->where('business_id', $this->biz->id)
        ->where('customer_external_id', $conversa->customer_external_id)->first();
    expect((int) $memoria->contact_id)->toBe($certo)
        ->and($memoria->identity_match_method)->toBe('manual')
        ->and(json_decode((string) $memoria->external_sources, true)[0]['cliente_id'])->toBe('D-5');
});

it('UC-CXU-27 · mensagem do histórico (reenvio do celular) não liga a conversa', function () {
    $canal = ($this->canal)($this->biz->id);
    ($this->contato)($this->biz->id, "{$this->ddd}9{$this->oito}", 'D-6');
    $lid = (string) random_int(10000000000000, 99999999999999);
    $payload = [
        'type' => 'Message', 'instanceName' => $canal->whatsmeowUserName(), 'provider' => 'whatsmeow',
        'event' => [
            'Info' => [
                'ID' => 'VINC-H-'.Str::uuid(), 'Chat' => $lid.'@lid', 'Sender' => $lid.'@lid',
                'SenderAlt' => "55{$this->ddd}9{$this->oito}@s.whatsapp.net", 'IsFromMe' => false,
                'PushName' => 'Fulano', 'Timestamp' => now()->subMonths(3)->toIso8601String(), 'Type' => 'text',
            ],
            'Message' => ['conversation' => 'mensagem antiga'],
        ],
    ];

    (new ProcessIncomingWebhookJob($this->biz->id, 'whatsmeow', $payload, null, true))->handle();

    $conversa = DB::table('conversations')->where('business_id', $this->biz->id)->where('channel_id', $canal->id)->first();
    expect($conversa)->not->toBeNull()
        ->and($conversa->contact_id)->toBeNull();
});

it('UC-CXU-28 · o cabeçalho recebe o cliente com o código do Delphi e o telefone no lugar do LID', function () {
    $canal = ($this->canal)($this->biz->id);
    $contato = ($this->contato)($this->biz->id, "{$this->ddd}9{$this->oito}", 'D-7');
    $conversa = ($this->conversaPorLid)($this->biz->id, $canal->id, "+55{$this->ddd}9{$this->oito}");
    $semCliente = ($this->conversaPorLid)($this->biz->id, $canal->id, null);
    $conversa->forceFill(['contact_id' => $contato])->save();

    $controller = new class extends \Modules\Whatsapp\Http\Controllers\Admin\CaixaUnificadaController
    {
        public function thread(Conversation $c): array
        {
            return $this->convToThreadArray($c);
        }
    };

    $comCliente = $controller->thread($conversa->fresh());
    expect($comCliente['phone_e164'])->toBe("+55{$this->ddd}9{$this->oito}")
        ->and($comCliente['cliente']['contact_id'])->toBe($contato)
        ->and($comCliente['cliente']['codigo_delphi'])->toBe('D-7')
        ->and($comCliente['cliente']['nome'])->toStartWith('Cliente VINC ');
    expect($controller->thread($semCliente->fresh())['cliente'])->toBeNull();
});

it('UC-CXU-29 · --exceto pula as conversas listadas e liga as outras', function () {
    $canal = ($this->canal)($this->biz->id);
    $contato = ($this->contato)($this->biz->id, "{$this->ddd}9{$this->oito}", 'D-8');
    $pula = ($this->conversaPorLid)($this->biz->id, $canal->id, "+55{$this->ddd}9{$this->oito}");
    $liga = ($this->conversaPorLid)($this->biz->id, $canal->id, "+55{$this->ddd}9{$this->oito}");

    $codigo = Artisan::call('whatsapp:auto-link-contacts', ['--business' => $this->biz->id, '--pelo-telefone' => true, '--exceto' => "{$pula->id},999999999"]);

    expect($codigo)->toBe(0)
        ->and($pula->fresh()->contact_id)->toBeNull()
        ->and((int) $liga->fresh()->contact_id)->toBe($contato);
    expect(Artisan::call('whatsapp:auto-link-contacts', ['--business' => $this->biz->id, '--exceto' => (string) $pula->id]))->not->toBe(0);
});
