<?php
// @covers-us US-WA-334

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Jobs\ProcessIncomingWebhookJob;
use Tests\Support\WithSeededTenant;

/**
 * O dia a dia do atendimento, pelas rotas que a tela usa e no canal que está em uso (WhatsMeow).
 *
 * Cada caso nasceu de um defeito visto no código em 24/12/2026: a conversa que não reabre, a
 * resposta pronta que não sai, a fila que parece vazia.
 *
 * Tenant 98 contra 99 (ADR 0358). SKIP em SQLite (LC-13): o schema real é MySQL.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

const ATD_DAEMON = 'https://daemon-falso-atendimento.test';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('sla_policies')) {
        $this->markTestSkipped('Requer MySQL com as tabelas do atendimento.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    config(['whatsapp.whatsmeow.daemon_url' => ATD_DAEMON, 'whatsapp.baileys.daemon_url' => ATD_DAEMON]);
    $this->daemonOk = true;
    Http::fake(fn () => $this->daemonOk
        ? Http::response(['Id' => 'ATD'.Str::random(20), 'Details' => 'Sent'])
        : Http::response('fora do ar', 500));

    $this->canal = fn (int $biz) => Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Suporte',
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active',
        'display_identifier' => '+55 47 3'.random_int(100, 999).'-'.random_int(1000, 9999),
        'config_json' => ['whatsmeow_user_token' => 'token-falso'],
    ]);
    $this->suporte = ($this->canal)($this->biz->id);

    $this->entrar = function (array $permissoes, ?int $canalId = null) {
        $u = $this->usuarioComPermissoes($permissoes, $this->biz);
        if ($canalId !== null) {
            DB::table('channel_user_access')->insert([
                'business_id' => $this->biz->id, 'user_id' => $u->id, 'channel_id' => $canalId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->actingAs($u);
        session(['user.business_id' => $this->biz->id, 'user.id' => $u->id]);

        return $u;
    };
    $this->conversa = fn (array $extra = []) => (int) DB::table('conversations')->insertGetId(array_merge([
        'business_id' => $this->biz->id, 'channel_id' => $this->suporte->id, 'contact_id' => null,
        'customer_external_id' => (string) random_int(10000000000000, 99999999999999).'@lid', 'contact_name' => 'Fulano',
        'status' => 'open', 'is_blocked' => false, 'last_message_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ], $extra));
    $this->ler = fn (int $id) => DB::table('conversations')->where('id', $id)->first();
    // O cliente escreve de verdade: o mesmo job que o webhook do WhatsMeow enfileira.
    $this->clienteEscreve = function (string $lid, string $texto, bool $daEquipe = false) {
        (new ProcessIncomingWebhookJob($this->biz->id, 'whatsmeow', [
            'type' => 'Message', 'instanceName' => $this->suporte->whatsmeowUserName(), 'provider' => 'whatsmeow',
            'event' => [
                'Info' => [
                    'ID' => 'ATD-'.Str::uuid(), 'Chat' => $lid, 'Sender' => $lid,
                    'SenderAlt' => '5547'.random_int(900000000, 999999999).'@s.whatsapp.net', 'IsFromMe' => $daEquipe,
                    'PushName' => 'Fulano', 'Timestamp' => now()->toIso8601String(), 'Type' => 'text',
                ],
                'Message' => ['conversation' => $texto],
            ],
        ]))->handle();
    };
    $this->props = function (array $query, array $only) {
        return $this->withHeaders([
            'X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'Atendimento/CaixaUnificada/Index',
            'X-Inertia-Partial-Data' => implode(',', $only),
        ])->get(route('atendimento.caixa-unificada.index', $query))->assertOk()->json('props');
    };
});

const ATD_TUDO = ['whatsapp.access', 'whatsapp.send', 'whatsapp.view-all-phones', 'whatsapp.settings.manage'];

it('UC-CXU-31 · cliente que volta a escrever reabre a conversa resolvida ou arquivada', function (string $antes) {
    $c = ($this->conversa)(['status' => $antes]);

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'voltou a dar erro');

    expect(($this->ler)($c)->status)->toBe('open')->and((int) ($this->ler)($c)->unread_count)->toBe(1);
})->with(['resolved', 'archived']);

it('UC-CXU-31 · resposta da equipe pelo celular não reabre', function () {
    $c = ($this->conversa)(['status' => 'resolved']);

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'qualquer coisa chame', daEquipe: true);

    expect(($this->ler)($c)->status)->toBe('resolved');
});

it('UC-CXU-34 · a fila mostra as conversas dela mesmo quando há 50 mais novas em outra fila', function () {
    ($this->entrar)(ATD_TUDO);
    DB::table('whatsapp_queues')->where('business_id', $this->biz->id)->delete();
    foreach (['comercial', 'fiscal'] as $i => $f) {
        DB::table('whatsapp_queues')->insert(['business_id' => $this->biz->id, 'slug' => $f, 'label' => ucfirst($f), 'trigger_tags' => '[]', 'members' => '[]', 'sort_order' => $i, 'created_at' => now(), 'updated_at' => now()]);
    }
    $antiga = ($this->conversa)(['queue_override' => 'fiscal', 'last_message_at' => now()->subDays(2)]);
    foreach (range(1, 55) as $i) {
        ($this->conversa)(['queue_override' => 'comercial']);
    }

    $lista = ($this->props)(['queue' => 'fiscal', 'account_id' => $this->suporte->id], ['conversations'])['conversations'];

    expect(collect($lista['data'])->pluck('id')->all())->toBe([$antiga])->and($lista['total'])->toBe(1);
});

it('UC-CXU-35 · resposta pronta sai pelo WhatsMeow e resolve a conversa', function () {
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    $m = (int) DB::table('macros')->insertGetId(['business_id' => $this->biz->id, 'label' => 'Fechar', 'body' => 'Tudo certo por aqui!',
        'actions_json' => json_encode([['type' => 'set_status', 'status' => 'resolved']]), 'created_at' => now(), 'updated_at' => now()]);

    $this->post(route('atendimento.inbox.apply_macro', [$c, $m]))->assertSessionHas('success');

    expect(DB::table('messages')->where('conversation_id', $c)->value('status'))->toBe('sent')
        ->and(($this->ler)($c)->status)->toBe('resolved');
});

it('UC-CXU-35 · resposta pronta que não saiu não fecha a conversa', function () {
    ($this->entrar)(ATD_TUDO);
    $this->daemonOk = false;
    $c = ($this->conversa)();
    $m = (int) DB::table('macros')->insertGetId(['business_id' => $this->biz->id, 'label' => 'Fechar', 'body' => 'Tudo certo por aqui!',
        'actions_json' => json_encode([['type' => 'set_status', 'status' => 'resolved']]), 'created_at' => now(), 'updated_at' => now()]);

    $this->post(route('atendimento.inbox.apply_macro', [$c, $m]));

    expect(($this->ler)($c)->status)->toBe('open');
});

it('UC-CXU-31 · joinha do cliente não reabre a conversa resolvida', function () {
    expect(\Modules\Whatsapp\Entities\Conversation::statusQuandoOClienteEscreve('resolved', 'reaction'))->toBe('resolved')
        ->and(\Modules\Whatsapp\Entities\Conversation::statusQuandoOClienteEscreve('awaiting_human', 'text'))->toBe('awaiting_human');
});

it('UC-CXU-34 · o filtro da fila dá o mesmo que a etiqueta de fila de cada conversa', function () {
    ($this->entrar)(ATD_TUDO);
    config(['whatsapp.default_queue' => 'comercial']);
    DB::table('whatsapp_queues')->where('business_id', $this->biz->id)->delete();
    foreach (['comercial' => ['orcamento'], 'fiscal' => ['nota', 'imposto'], 'suporte' => ['erro', 'nota'], 'arquivo' => []] as $f => $gatilhos) {
        DB::table('whatsapp_queues')->insert(['business_id' => $this->biz->id, 'slug' => $f, 'label' => ucfirst($f), 'trigger_tags' => json_encode($gatilhos), 'members' => '[]',
            'sort_order' => DB::table('whatsapp_queues')->where('business_id', $this->biz->id)->count(), 'created_at' => now(), 'updated_at' => now()]);
    }
    $etiqueta = [];
    foreach (['orcamento', 'nota', 'erro', 'vip'] as $slug) {
        DB::table('whatsapp_tags')->where('business_id', $this->biz->id)->where('slug', $slug)->delete();
        $etiqueta[$slug] = (int) DB::table('whatsapp_tags')->insertGetId(['business_id' => $this->biz->id, 'slug' => $slug, 'label' => $slug, 'color' => 'blue', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }
    // [movida à mão, etiquetas]
    foreach ([[null, []], [null, ['vip']], [null, ['nota']], [null, ['erro']], [null, ['erro', 'orcamento']], ['fiscal', ['orcamento']], ['arquivo', []], ['apagada', ['nota']], ['apagada', []]] as [$mao, $tags]) {
        $c = ($this->conversa)(['queue_override' => $mao]);
        foreach ($tags as $t) {
            DB::table('whatsapp_conversation_tags')->insert(['conversation_id' => $c, 'tag_id' => $etiqueta[$t], 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    $todas = collect(($this->props)(['account_id' => $this->suporte->id], ['conversations'])['conversations']['data']);
    expect($todas)->toHaveCount(9);
    foreach (['comercial' => 4, 'fiscal' => 3, 'suporte' => 1, 'arquivo' => 1] as $f => $quantas) {
        $lista = ($this->props)(['queue' => $f, 'account_id' => $this->suporte->id], ['conversations'])['conversations'];
        expect($lista['total'])->toBe($quantas)
            ->and(collect($lista['data'])->pluck('id')->sort()->values()->all())->toBe($todas->where('queue.slug', $f)->pluck('id')->sort()->values()->all());
    }
});
