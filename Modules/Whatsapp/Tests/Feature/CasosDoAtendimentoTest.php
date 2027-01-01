<?php
// @covers-us US-WA-334
// @covers-us US-WA-335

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
 * resposta pronta que não sai, a nota interna que para o relógio do prazo.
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
    $this->withoutVite(); // a tela é conferida sem o pacote do front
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
    $this->recursos = app(\Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento::class);
    $this->ligar = fn (string ...$r) => $this->recursos->definir($this->biz->id, $r);
    ($this->ligar)(); // toda empresa começa sem nada ligado
    $this->fila = function (string $slug, array $extra = []) {
        DB::table('whatsapp_queues')->where('business_id', $this->biz->id)->where('slug', $slug)->delete();
        DB::table('whatsapp_queues')->insert(array_merge(['business_id' => $this->biz->id, 'slug' => $slug, 'label' => ucfirst($slug), 'trigger_tags' => '[]',
            'members' => '[]', 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()], $extra));
        app(\Modules\Whatsapp\Services\Atendimento\Filas::class)->esquecer();
    };
    $this->atendimento = fn (int $c) => DB::table('whatsapp_atendimentos')->where('conversation_id', $c)->orderByDesc('id')->first();
    $this->saidas = fn (int $c) => DB::table('messages')->where('conversation_id', $c)->where('direction', 'outbound')->pluck('body')->all();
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

const ATD_TUDO = ['whatsapp.access', 'whatsapp.send', 'whatsapp.assign', 'whatsapp.view-all-phones', 'whatsapp.settings.manage'];

it('UC-CXU-30 · conversa comprida abre nas mensagens mais novas', function () {
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    $linhas = [];
    for ($i = 1; $i <= 230; $i++) {
        $linhas[] = ['business_id' => $this->biz->id, 'conversation_id' => $c, 'direction' => 'inbound', 'provider' => 'whatsmeow',
            'type' => 'text', 'body' => "mensagem {$i}", 'status' => 'received', 'created_at' => now()->subMinutes(300 - $i), 'updated_at' => now()];
    }
    DB::table('messages')->insert($linhas);

    $corpos = collect(($this->props)(['thread' => $c], ['messages'])['messages'])->pluck('body');

    expect($corpos->last())->toBe('mensagem 230')->and($corpos->count())->toBe(200)
        ->and($corpos->first())->toBe('mensagem 31');
});

it('UC-CXU-31 · cliente que volta a escrever reabre a conversa resolvida ou arquivada', function (string $antes) {
    $c = ($this->conversa)(['status' => $antes]);

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'deu erro');
    expect(($this->ler)($c)->status)->toBe($antes); // quem não ligou segue como estava

    ($this->ligar)('reabrir_conversa');
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'voltou a dar erro');

    expect(($this->ler)($c)->status)->toBe('open')->and((int) ($this->ler)($c)->unread_count)->toBe(2);
})->with(['resolved', 'archived']);

it('UC-CXU-31 · resposta da equipe pelo celular não reabre', function () {
    $c = ($this->conversa)(['status' => 'resolved']);

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'qualquer coisa chame', daEquipe: true);

    expect(($this->ler)($c)->status)->toBe('resolved');
});

it('UC-CXU-32 · nota interna não conta como resposta ao cliente', function () {
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)(['last_inbound_at' => now()->subHours(3), 'last_outbound_at' => null, 'last_message_preview' => 'a nota não sai', 'last_message_direction' => 'inbound']);

    $this->post(route('atendimento.inbox.send', $c), ['kind' => 'freeform', 'body' => 'cliente bravo, ver com o fiscal', 'is_internal_note' => true])->assertSessionHasNoErrors();

    $l = ($this->ler)($c);
    expect($l->last_outbound_at)->toBeNull()
        ->and($l->last_message_direction)->toBe('inbound')
        ->and($l->last_message_preview)->toBe('a nota não sai');
});

it('UC-CXU-33 · mensagem que não saiu não conta como resposta', function () {
    ($this->entrar)(ATD_TUDO);
    $this->daemonOk = false;
    $c = ($this->conversa)(['last_inbound_at' => now()->subHours(3), 'last_outbound_at' => null]);

    $this->post(route('atendimento.inbox.send', $c), ['kind' => 'freeform', 'body' => 'já resolvo'])->assertSessionHasErrors('send');

    expect(($this->ler)($c)->last_outbound_at)->toBeNull();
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

it('UC-CXU-36 · o menu responde a quem escreve pelo WhatsMeow, na empresa que ligou', function () {
    ($this->ligar)('respostas_automaticas');
    config(['whatsapp.bot_menu.enabled' => true, 'envio_cliente.trava_ligada' => false]);
    DB::table('whatsapp_bot_menus')->insert(['business_id' => $this->biz->id, 'channel_id' => $this->suporte->id, 'ativo' => true, 'saudacao' => 'Olá!',
        'opcoes' => json_encode([['tecla' => '1', 'rotulo' => 'Fiscal', 'fila' => '', 'resposta' => null]]), 'pergunta_nome' => false, 'created_at' => now(), 'updated_at' => now()]);
    $lid = random_int(10000000000000, 99999999999999).'@lid';

    ($this->clienteEscreve)($lid, 'oi');

    $c = DB::table('conversations')->where('customer_external_id', $lid)->value('id');
    expect(DB::table('messages')->where('conversation_id', $c)->where('direction', 'outbound')->value('body'))->toContain('1 - Fiscal');
});

it('UC-CXU-37 · contato bloqueado não entra na caixa pelo WhatsMeow', function () {
    $c = ($this->conversa)(['is_blocked' => true]);

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'spam');

    expect(DB::table('messages')->where('conversation_id', $c)->count())->toBe(0)->and((int) ($this->ler)($c)->unread_count)->toBe(0);
});

it('UC-CXU-38 · sem acesso ao canal não manda arquivo nem resposta pronta', function () {
    Storage::fake('public');
    ($this->entrar)(['whatsapp.access', 'whatsapp.send']);
    $c = ($this->conversa)();
    $m = (int) DB::table('macros')->insertGetId(['business_id' => $this->biz->id, 'label' => 'Oi', 'body' => 'Oi', 'actions_json' => '[]', 'created_at' => now(), 'updated_at' => now()]);

    $this->post(route('atendimento.inbox.send_media', $c), ['file' => UploadedFile::fake()->image('tela.png')])->assertForbidden();
    $this->post(route('atendimento.inbox.apply_macro', [$c, $m]))->assertForbidden();

    expect(DB::table('messages')->where('conversation_id', $c)->count())->toBe(0);
});

it('UC-CXU-39 · na empresa que ligou, só dá para atribuir a quem enxerga o canal; nas outras, como antes', function () {
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    $semCanal = $this->usuarioComPermissoes(['whatsapp.access'], $this->biz);

    $this->patch(route('atendimento.inbox.assign', $c), ['assigned_user_id' => $semCanal->id])->assertSessionHasNoErrors();
    expect((int) ($this->ler)($c)->assigned_user_id)->toBe((int) $semCanal->id);
    $this->patch(route('atendimento.inbox.assign', $c), ['assigned_user_id' => null])->assertSessionHasNoErrors();

    ($this->ligar)('so_quem_tem_canal');
    $this->patch(route('atendimento.inbox.assign', $c), ['assigned_user_id' => $semCanal->id])->assertSessionHasErrors('assigned_user_id');
    expect(($this->ler)($c)->assigned_user_id)->toBeNull();
});

it('UC-CXU-40 · ao resolver, a pesquisa sai pelo WhatsMeow e a nota do cliente é gravada', function () {
    config(['envio_cliente.trava_ligada' => false, 'whatsapp.csat.enabled' => true]);
    ($this->ligar)('pesquisa');
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();

    $this->patch(route('atendimento.inbox.update_status', $c), ['status' => 'resolved']);
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, '5');

    expect((int) DB::table('whatsapp_csat_responses')->where('conversation_id', $c)->value('score'))->toBe(5)
        ->and(($this->ler)($c)->status)->toBe('resolved'); // a nota não é pedido novo
});

it('UC-CXU-40 · número no meio de um pedido novo não vira nota', function () {
    $c = ($this->conversa)(['status' => 'resolved']);
    DB::table('whatsapp_csat_responses')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'asked_at' => now()->subHour(), 'created_at' => now(), 'updated_at' => now()]);

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'tenho 2 notas com erro na sefaz');

    expect(app(\Modules\Whatsapp\Services\Csat\CsatResponseParser::class)->tryParse('tenho 2 notas com erro na sefaz'))->toBeNull()
        ->and(DB::table('whatsapp_csat_responses')->where('conversation_id', $c)->value('score'))->toBeNull();
});

it('UC-CXU-41 · conversa resolvida conta uma vez, no dia em que foi resolvida', function () {
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)(['created_at' => now()->subDays(3)]);
    $this->travelTo(now()->subDay()->setTime(10, 0));
    $this->patch(route('atendimento.inbox.update_status', $c), ['status' => 'resolved']);
    $this->travelBack();
    $this->patch(route('atendimento.inbox.update_tags', $c), ['tag_ids' => []]);
    DB::table('conversations')->where('id', $c)->update(['updated_at' => now()]); // abrir para ler já bastava

    $ag = app(\Modules\Whatsapp\Services\Metrics\MetricsAggregator::class);
    $dias = [];
    foreach ([now()->subDay(), now()] as $d) {
        $ag->aggregateForDate($this->biz->id, \Carbon\Carbon::parse($d), $this->suporte->id);
        $dias[] = (int) DB::table('whatsapp_conversation_metricas')->where('business_id', $this->biz->id)->where('channel_id', $this->suporte->id)
            ->where('metric_date', $d->toDateString())->value('conversations_resolved');
    }
    expect($dias)->toBe([1, 0]);
});


// ---- O conserto não pode fazer ninguém falar sozinho ----

it('UC-CXU-36 · nada responde sozinho enquanto a empresa não ligar, mesmo com menu e trava abertos', function () {
    config(['whatsapp.bot_menu.enabled' => true, 'envio_cliente.trava_ligada' => false, 'whatsapp.csat.enabled' => true]);
    DB::table('whatsapp_bot_menus')->insert(['business_id' => $this->biz->id, 'channel_id' => $this->suporte->id, 'ativo' => true, 'saudacao' => 'Olá!',
        'opcoes' => json_encode([['tecla' => '1', 'rotulo' => 'Fiscal', 'fila' => '', 'resposta' => null]]), 'pergunta_nome' => false, 'created_at' => now(), 'updated_at' => now()]);
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    $ouviu = [];
    \Illuminate\Support\Facades\Event::listen(\Modules\Whatsapp\Events\OmnichannelMessageReceived::class, function () use (&$ouviu) {
        $ouviu[] = 1;
    });

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'oi');
    $this->patch(route('atendimento.inbox.update_status', $c), ['status' => 'resolved']);
    $this->artisan('whatsapp:atendimento-rotina')->assertSuccessful();

    expect(($this->saidas)($c))->toBe([])->and($ouviu)->toBe([]);
    Http::assertNothingSent();
});

it('UC-CXU-36 · com tudo ligado, a trava de envio a cliente ainda segura', function () {
    config(['whatsapp.bot_menu.enabled' => true, 'envio_cliente.trava_ligada' => true, 'envio_cliente.liberados' => [], 'whatsapp.csat.enabled' => true]);
    ($this->ligar)(...\Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento::MANDAM_MENSAGEM);
    $this->recursos->ajustar($this->biz->id, ['horario' => ['0' => []]]);
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'oi');
    $this->patch(route('atendimento.inbox.update_status', $c), ['status' => 'resolved']);

    expect(($this->saidas)($c))->toBe([])->and(DB::table('whatsapp_csat_responses')->where('conversation_id', $c)->count())->toBe(0);
    Http::assertNothingSent();
});

// ---- Uma conversa por número ----

it('UC-CXU-43 · conversa que a equipe começou pelo número continua a mesma quando o cliente responde', function () {
    $c = ($this->conversa)(['customer_external_id' => '+5547988887766', 'phone_e164' => '+5547988887766', 'contact_name' => 'Fulana da Padaria']);
    $lid = random_int(10000000000000, 99999999999999).'@lid';

    (new ProcessIncomingWebhookJob($this->biz->id, 'whatsmeow', ['type' => 'Message', 'instanceName' => $this->suporte->whatsmeowUserName(), 'provider' => 'whatsmeow', 'event' => [
        'Info' => ['ID' => 'ATD-'.Str::uuid(), 'Chat' => $lid, 'Sender' => $lid, 'SenderAlt' => '5547988887766@s.whatsapp.net', 'IsFromMe' => false, 'PushName' => 'Fu', 'Timestamp' => now()->toIso8601String(), 'Type' => 'text'],
        'Message' => ['conversation' => 'oi, pode falar'],
    ]]))->handle();

    expect(DB::table('conversations')->where('channel_id', $this->suporte->id)->count())->toBe(1)
        ->and(($this->ler)($c)->customer_external_id)->toBe($lid)
        ->and(($this->ler)($c)->contact_name)->toBe('Fulana da Padaria');
});

// ---- Atendimento: cada vez que o cliente volta ----

it('UC-CXU-41 · quem volta depois de resolvido abre outro atendimento, com o próprio tempo', function () {
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    $lid = ($this->ler)($c)->customer_external_id;
    ($this->clienteEscreve)($lid, 'primeiro pedido');
    $this->post(route('atendimento.inbox.send', $c), ['kind' => 'freeform', 'body' => 'resolvido!'])->assertSessionHasNoErrors();
    $this->patch(route('atendimento.inbox.update_status', $c), ['status' => 'resolved']);
    ($this->clienteEscreve)($lid, 'segundo pedido');

    $a = DB::table('whatsapp_atendimentos')->where('conversation_id', $c)->orderBy('id')->get();
    expect($a)->toHaveCount(2)
        ->and($a[0]->primeira_resposta_em)->not->toBeNull()->and($a[0]->resolvido_em)->not->toBeNull()
        ->and($a[1]->primeira_resposta_em)->toBeNull()->and($a[1]->resolvido_em)->toBeNull();
});

it('UC-CXU-45 · o prazo da fila corre só no horário de trabalho, avisa antes e avisa o supervisor uma vez', function () {
    ($this->ligar)('prazos');
    $chefe = $this->usuarioComPermissoes(ATD_TUDO, $this->biz);
    $this->recursos->ajustar($this->biz->id, ['horario' => ['1' => [['08:00', '12:00'], ['13:00', '18:00']], '2' => [['08:00', '18:00']]], 'supervisor_id' => $chefe->id, 'minutos_de_aviso' => 15]);
    ($this->fila)('comercial', ['sla_minutes' => 60]);
    $c = ($this->conversa)();
    $rotina = fn () => app(\Modules\Whatsapp\Services\Atendimento\RotinaDoAtendimento::class)->prazos($this->biz->id);

    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-02-01 17:30', 'America/Sao_Paulo')); // segunda
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'sistema parado');
    expect(substr((string) ($this->atendimento)($c)->responder_ate, 0, 16))->toBe('2027-02-02 08:30');

    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-02-02 08:20', 'America/Sao_Paulo'));
    expect($rotina())->toBe(['avisados' => 1, 'estourados' => 0])->and($rotina())->toBe(['avisados' => 0, 'estourados' => 0]);

    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-02-02 08:31', 'America/Sao_Paulo'));
    expect($rotina())->toBe(['avisados' => 0, 'estourados' => 1])->and($rotina())->toBe(['avisados' => 0, 'estourados' => 0])
        ->and((int) ($this->ler)($c)->assigned_user_id)->toBe((int) $chefe->id)
        ->and(DB::table('whatsapp_avisos')->where('user_id', $chefe->id)->where('tipo', 'prazo_estourado')->count())->toBe(1);
});

it('UC-CXU-46 · esperando o cliente, o relógio para e o tempo dele não entra na conta', function () {
    ($this->ligar)('prazos');
    ($this->fila)('comercial', ['sla_minutes' => 60]);
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    $this->travelTo(now()->setTime(9, 0));
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'não abre');
    app(\Modules\Whatsapp\Services\Atendimento\RegistroDeAtendimento::class)->esperarCliente($this->biz->id, $c, true);
    expect(($this->atendimento)($c)->responder_ate)->toBeNull();

    $this->travel(2)->hours();
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'segue a foto');

    $a = ($this->atendimento)($c);
    expect((int) $a->segundos_esperando_cliente)->toBe(7200)->and($a->esperando_cliente_desde)->toBeNull()->and($a->responder_ate)->not->toBeNull();
});

it('UC-CXU-47 · conversa nova vai para quem está na fila, enxerga o canal, está presente e tem vaga', function () {
    ($this->ligar)('distribuicao');
    $ana = ($this->entrar)(['whatsapp.access', 'whatsapp.send'], $this->suporte->id);
    $bia = ($this->entrar)(['whatsapp.access', 'whatsapp.send'], $this->suporte->id);
    $semCanal = $this->usuarioComPermissoes(['whatsapp.access'], $this->biz);
    $ausente = ($this->entrar)(['whatsapp.access'], $this->suporte->id);
    auth()->logout();
    DB::table('whatsapp_presencas')->insert(['business_id' => $this->biz->id, 'user_id' => $ausente->id, 'ausente' => true, 'motivo' => 'Férias']);
    ($this->fila)('comercial', ['dist' => 'round_robin', 'members' => json_encode([$semCanal->id, $ausente->id, $ana->id, $bia->id]), 'regras' => json_encode(['limite' => 2])]);

    $donos = [];
    foreach (range(1, 5) as $i) {
        $c = ($this->conversa)();
        ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, "pedido {$i}");
        $donos[] = ($this->ler)($c)->assigned_user_id;
    }

    expect($donos)->toEqual([$ana->id, $bia->id, $ana->id, $bia->id, null]) // a quinta espera na fila: as duas estão cheias
        ->and(DB::table('whatsapp_avisos')->where('user_id', $ana->id)->where('tipo', 'atribuida')->count())->toBe(2);
});

it('UC-CXU-48 · fora do horário o cliente sabe quando volta, uma vez por atendimento', function () {
    config(['envio_cliente.trava_ligada' => false]);
    ($this->ligar)('fora_do_horario');
    $this->recursos->ajustar($this->biz->id, ['horario' => ['1' => [['08:00', '18:00']], '2' => [['08:00', '18:00']]]]);
    $c = ($this->conversa)();
    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-02-01 20:00', 'America/Sao_Paulo'));

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'alguém aí?');
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'oi?');

    expect(($this->saidas)($c))->toHaveCount(1)->and(($this->saidas)($c)[0])->toContain('amanhã às 08:00')
        ->and(($this->atendimento)($c)->primeira_resposta_em)->toBeNull(); // robô não conta como resposta
});

it('UC-CXU-49 · conversa parada recebe aviso e só depois é encerrada', function () {
    config(['envio_cliente.trava_ligada' => false]);
    ($this->ligar)('encerrar_parada');
    $this->recursos->ajustar($this->biz->id, ['horario' => array_fill(0, 7, [['00:00', '23:59']])]);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-02-01 10:00', 'America/Sao_Paulo')); // dias úteis, longe de feriado
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'como emito?');
    $this->travel(5)->minutes();
    $this->post(route('atendimento.inbox.send', $c), ['kind' => 'freeform', 'body' => 'por aqui, veja se deu'])->assertSessionHasNoErrors();
    $rotina = fn () => app(\Modules\Whatsapp\Services\Atendimento\RotinaDoAtendimento::class)->paradas($this->biz->id)['paradas'];

    $this->travel(23)->hours();
    expect($rotina())->toBe(0);
    $this->travel(2)->hours();
    expect($rotina())->toBe(1)->and($rotina())->toBe(0)->and(($this->ler)($c)->status)->toBe('open');
    $this->travel(25)->hours();
    expect($rotina())->toBe(1)->and(($this->ler)($c)->status)->toBe('resolved')->and(($this->saidas)($c))->toHaveCount(2);
});

it('UC-CXU-50 · mensagem agendada sai na hora, uma vez, e avisa quem agendou se não sair', function () {
    ($this->ligar)('agendar');
    $u = ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    $por = fn (string $texto, $quando) => DB::table('whatsapp_mensagens_agendadas')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'user_id' => $u->id, 'texto' => $texto, 'enviar_em' => $quando, 'created_at' => now(), 'updated_at' => now()]);
    $por('já é hora', now()->subMinute());
    $por('amanhã', now()->addDay());

    $this->artisan('whatsapp:atendimento-rotina')->assertSuccessful();
    $this->artisan('whatsapp:atendimento-rotina')->assertSuccessful();
    expect(($this->saidas)($c))->toBe(['já é hora']);

    $this->daemonOk = false;
    $por('não vai sair', now()->subMinute());
    $this->artisan('whatsapp:atendimento-rotina')->assertSuccessful();
    expect(DB::table('whatsapp_mensagens_agendadas')->where('texto', 'não vai sair')->value('situacao'))->toBe('falhou')
        ->and(DB::table('whatsapp_avisos')->where('user_id', $u->id)->count())->toBe(1);
});

it('UC-CXU-52 · os números contam por atendimento e nunca os da outra empresa', function () {
    // Relógio parado: cada `now()` abaixo é uma leitura; quando o segundo virava entre duas delas,
    // os 10 minutos saíam com 601 s e o teste falhava por acaso (visto no CI em 2026-12-30).
    $this->travelTo(now()->startOfSecond());
    $base = ['aberto_em' => now()->subHours(3), 'fila' => 'fiscal', 'created_at' => now(), 'updated_at' => now()];
    $c = ($this->conversa)();
    DB::table('whatsapp_atendimentos')->insert([
        $base + ['business_id' => $this->biz->id, 'conversation_id' => $c, 'primeira_resposta_em' => now()->subHours(3)->addMinutes(10), 'resolvido_em' => now()->subHour(), 'segundos_esperando_cliente' => 3600, 'cumpriu_prazo' => 1],
        $base + ['business_id' => $this->biz->id, 'conversation_id' => $c, 'primeira_resposta_em' => null, 'resolvido_em' => null, 'segundos_esperando_cliente' => 0, 'cumpriu_prazo' => 0],
        $base + ['business_id' => $this->outra->id, 'conversation_id' => $c, 'primeira_resposta_em' => null, 'resolvido_em' => null, 'segundos_esperando_cliente' => 0, 'cumpriu_prazo' => 0],
    ]);
    $n = app(\Modules\Whatsapp\Services\Atendimento\NumerosDoAtendimento::class);

    $r = $n->resumo($this->biz->id, now()->subDay(), now());

    expect($r['abertos'])->toBe(2)->and($r['resolvidos'])->toBe(1)->and($r['sem_resposta'])->toBe(1)->and($r['primeira_resposta_s'])->toBe(600)
        ->and($r['resolver_s'])->toBe(3600)->and($r['prazo_cumprido_pct'])->toBe(50.0)
        ->and($n->por($this->biz->id, 'fila', now()->subDay(), now())[0]['abertos'])->toBe(2);
});

it('UC-CXU-98 · mensagem de antes da abertura, que chegou atrasada, não conta como resposta nem para o prazo', function () {
    ($this->ligar)('prazos');
    ($this->fila)('comercial', ['sla_minutes' => 60]);
    $c = ($this->conversa)();
    $registro = app(\Modules\Whatsapp\Services\Atendimento\RegistroDeAtendimento::class);
    $abriu = \Illuminate\Support\Carbon::parse('2027-02-01 09:33:50', 'America/Sao_Paulo');
    $registro->clienteEscreveu($this->biz->id, $c, $abriu);
    $prazo = ($this->atendimento)($c)->responder_ate;

    $registro->equipeRespondeu($this->biz->id, $c, null, $abriu->copy()->subSeconds(407));
    $a = ($this->atendimento)($c);
    expect($prazo)->not->toBeNull()->and($a->primeira_resposta_em)->toBeNull()->and($a->responder_ate)->toBe($prazo)->and($a->cumpriu_prazo)->toBeNull();

    $registro->equipeRespondeu($this->biz->id, $c, null, $abriu->copy()->addMinutes(5)); // a resposta de verdade
    $a = ($this->atendimento)($c);
    expect($a->primeira_resposta_em)->toBe('2027-02-01 09:38:50')->and($a->responder_ate)->toBeNull()->and((int) $a->cumpriu_prazo)->toBe(1);
});

it('UC-CXU-98 · abertura e resposta usam o relógio da empresa, venha a hora em que fuso vier', function () {
    DB::table('business')->where('id', $this->biz->id)->update(['time_zone' => 'America/Manaus']);
    $c = ($this->conversa)();
    $registro = app()->make(\Modules\Whatsapp\Services\Atendimento\RegistroDeAtendimento::class);

    $registro->clienteEscreveu($this->biz->id, $c, \Illuminate\Support\Carbon::parse('2027-02-01 10:00', 'America/Sao_Paulo'));
    $registro->equipeRespondeu($this->biz->id, $c, null, \Illuminate\Support\Carbon::parse('2027-02-01 09:05', 'America/Manaus'));

    expect(($this->atendimento)($c)->aberto_em)->toBe('2027-02-01 09:00:00')
        ->and(($this->atendimento)($c)->primeira_resposta_em)->toBe('2027-02-01 09:05:00');
});

it('UC-CXU-98 · registro antigo com resposta antes da abertura fica fora do tempo de resposta', function () {
    $this->travelTo(now()->startOfSecond());
    $c = ($this->conversa)();
    $abriu = now()->subHours(3);
    // Os tempos vistos em produção em 2026-12-30: a média saía -288 s e a tela mostrava "-5 min".
    foreach ([315, 2201, -407, 43, -3966, 88, null] as $s) {
        DB::table('whatsapp_atendimentos')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'fila' => 'fiscal', 'aberto_em' => $abriu,
            'primeira_resposta_em' => $s === null ? null : $abriu->copy()->addSeconds($s), 'created_at' => now(), 'updated_at' => now()]);
    }
    $n = app(\Modules\Whatsapp\Services\Atendimento\NumerosDoAtendimento::class);
    $linha = $n->por($this->biz->id, 'fila', now()->subDay(), now())[0];

    // (315 + 2201 + 43 + 88) / 4 = 661,75 · mediana de 43, 88, 315, 2201 = 201,5
    expect($linha['abertos'])->toBe(7)->and($linha['resposta_s'])->toBe(661)
        ->and($n->resumo($this->biz->id, now()->subDay(), now())['primeira_resposta_s'])->toBe(202);
});


// ---- O que se faz na conversa além de responder (US-WA-335) ----

it('UC-CXU-54 · acha a conversa por uma palavra de qualquer mensagem e chega além das 50 mais novas', function () {
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)(['last_message_at' => now()->subYear(), 'last_message_preview' => 'obrigado']);
    DB::table('messages')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'direction' => 'inbound', 'provider' => 'whatsmeow', 'type' => 'text', 'body' => 'erro rejeicao zebrada 539', 'status' => 'received', 'created_at' => now()->subYear()]);
    foreach (range(1, 60) as $i) {
        ($this->conversa)();
    }

    $achou = ($this->props)(['q' => 'zebrada', 'account_id' => $this->suporte->id], ['conversations'])['conversations'];
    $primeiras = ($this->props)(['account_id' => $this->suporte->id], ['conversations'])['conversations'];
    $mais = ($this->props)(['account_id' => $this->suporte->id, 'mais' => 2], ['conversations'])['conversations'];

    expect(collect($achou['data'])->pluck('id')->all())->toBe([$c])
        ->and($primeiras['data'])->toHaveCount(50)->and($primeiras['last_page'])->toBe(2)
        ->and($mais['data'])->toHaveCount(61)->and(collect($mais['data'])->last()['id'])->toBe($c);
});

it('UC-CXU-101 · a caixa com mais de 500 conversas abre até a última', function () {
    ($this->entrar)(ATD_TUDO);
    $antiga = ($this->conversa)(['last_message_at' => now()->subYear()]);
    $linhas = [];
    foreach (range(1, 549) as $i) {
        $linhas[] = ['business_id' => $this->biz->id, 'channel_id' => $this->suporte->id, 'customer_external_id' => "9800000000{$i}@lid",
            'contact_name' => 'Fulano', 'status' => 'open', 'is_blocked' => false, 'last_message_at' => now(), 'created_at' => now(), 'updated_at' => now()];
    }
    DB::table('conversations')->insert($linhas);

    $lista = ($this->props)(['account_id' => $this->suporte->id, 'mais' => 16], ['conversations'])['conversations'];

    expect($lista['total'])->toBe(550)->and($lista['data'])->toHaveCount(550)
        ->and(collect($lista['data'])->last()['id'])->toBe($antiga)->and($lista['limite'])->toBe(2000);
});

it('UC-CXU-100 · a lista filtrada volta com os filtros que valeram', function () {
    ($this->entrar)(ATD_TUDO);
    $semCliente = ($this->conversa)(['last_inbound_at' => now()->subHour()]);
    ($this->conversa)(['last_inbound_at' => now()->subDays(3)]);

    $p = ($this->props)(['tab' => 'all', 'account_id' => $this->suporte->id, 'unlinked' => '1', 'within24h' => '1'],
        ['conversations', 'statusFilter', 'accountFilter', 'unlinked', 'within24h']);

    expect(collect($p['conversations']['data'])->pluck('id')->all())->toBe([$semCliente])
        ->and($p['unlinked'])->toBeTrue()->and($p['within24h'])->toBeTrue()
        ->and($p['accountFilter'])->toBe($this->suporte->id)->and($p['statusFilter'])->toBe('all');
});

it('UC-CXU-102 · o número do menu é o mesmo da Caixa: sem o celular do dono e só os canais da pessoa', function (array $permissoes, int $esperado) {
    $u = ($this->entrar)($permissoes, $this->suporte->id);
    $outroCanal = ($this->canal)($this->biz->id);
    $numero = '+5547988'.random_int(100000, 999999);
    \Modules\Whatsapp\Services\Notify\NumerosInternos::reservar($this->biz->id, $u->id, $numero);
    DB::table('conversations')->where('business_id', $this->biz->id)->update(['unread_count' => 0]);
    ($this->conversa)(['unread_count' => 2]);
    ($this->conversa)(['unread_count' => 4, 'phone_e164' => $numero]); // avisos do motor: a Caixa não mostra
    ($this->conversa)(['unread_count' => 8, 'channel_id' => $outroCanal->id]);
    ($this->conversa)(['unread_count' => 16, 'business_id' => $this->outra->id, 'channel_id' => ($this->canal)($this->outra->id)->id]);

    $p = ($this->props)(['tab' => 'unread'], ['conversations', 'stats', 'shell.sidebar_counts']);

    expect($p['shell']['sidebar_counts']['atendimento'])->toBe($esperado)
        ->and((int) $p['stats']['unread'])->toBe($esperado)
        ->and((int) collect($p['conversations']['data'])->sum('unread_count'))->toBe($esperado)
        ->and(app(\App\Http\Middleware\HandleInertiaRequests::class)->numerosDoMenu(request(), $this->biz->id)['atendimento'])->toBe($esperado);
})->with([
    'vê todos os canais' => [ATD_TUDO, 10],
    'só o canal dele' => [['whatsapp.access'], 2],
]);

it('UC-CXU-55 · por espera: quem escreveu há mais tempo e não teve resposta vem primeiro', function () {
    ($this->entrar)(ATD_TUDO);
    $nova = ($this->conversa)(['last_inbound_at' => now()->subHour()]);
    $velha = ($this->conversa)(['last_inbound_at' => now()->subHours(5)]);
    ($this->conversa)(['last_inbound_at' => now()->subHours(9), 'last_outbound_at' => now()->subHours(8)]); // já respondida
    ($this->conversa)(['last_inbound_at' => now()->subDays(2), 'status' => 'resolved']);

    $lista = ($this->props)(['order_by' => 'espera', 'account_id' => $this->suporte->id], ['conversations'])['conversations'];

    expect(collect($lista['data'])->pluck('id')->all())->toBe([$velha, $nova]);
});

it('UC-CXU-53 · mensagem que falhou pode ser mandada de novo, uma vez só', function () {
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    $this->daemonOk = false;
    $this->post(route('atendimento.inbox.send', $c), ['kind' => 'freeform', 'body' => 'segue o passo a passo'])->assertSessionHasErrors('send');
    $m = DB::table('messages')->where('conversation_id', $c)->first();
    expect($m->status)->toBe('failed');

    $this->daemonOk = true;
    $this->postJson(route('atendimento.conversa.reenviar', [$c, $m->id]))->assertOk();
    $this->postJson(route('atendimento.conversa.reenviar', [$c, $m->id]))->assertStatus(409);

    expect(DB::table('messages')->where('id', $m->id)->value('status'))->toBe('sent')
        ->and(($this->ler)($c)->last_outbound_at)->not->toBeNull();
});

it('UC-CXU-56 · encerrar guarda assunto e solução, e cobra os campos do formulário', function () {
    ($this->entrar)(ATD_TUDO);
    $this->recursos->ajustar($this->biz->id, ['assuntos' => ['Nota fiscal', 'Impressora'], 'formularios' => ['Nota fiscal' => ['Número da rejeição']]]);
    $c = ($this->conversa)();
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'nota não sai');

    $this->postJson(route('atendimento.conversa.encerrar', $c), ['assunto' => 'Outro'])->assertJsonValidationErrors('assunto');
    $this->postJson(route('atendimento.conversa.encerrar', $c), ['assunto' => 'Nota fiscal'])->assertJsonValidationErrors('respostas');
    expect(($this->ler)($c)->status)->toBe('open');
    $this->postJson(route('atendimento.conversa.encerrar', $c), ['assunto' => 'Nota fiscal', 'solucao' => 'Corrigido o CFOP', 'respostas' => ['Número da rejeição' => '539']])->assertOk();

    $a = ($this->atendimento)($c);
    expect(($this->ler)($c)->status)->toBe('resolved')->and($a->assunto)->toBe('Nota fiscal')->and($a->solucao)->toBe('Corrigido o CFOP')
        ->and(json_decode($a->respostas_do_formulario, true))->toBe(['Número da rejeição' => '539'])->and($a->resolvido_em)->not->toBeNull();
});

it('UC-CXU-57 · a conversa vira chamado com número, e o cliente só é avisado do fim se a empresa ligou', function () {
    config(['envio_cliente.trava_ligada' => false]);
    $dono = ($this->entrar)([...ATD_TUDO, 'superadmin']);
    $c = ($this->conversa)();
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'relatório trava');
    $r = $this->postJson(route('atendimento.conversa.chamado', $c), ['texto' => 'Relatório de vendas trava ao filtrar '.Str::random(6), 'gravidade' => 3])->assertOk()->json();
    $outra = ($this->conversa)();
    $r2 = $this->postJson(route('atendimento.conversa.chamado', $outra), ['texto' => 'Boleto sem logo '.Str::random(6)])->assertOk()->json();

    expect($r['numero'])->toBe('CHAM-'.$r['id'])->and($this->getJson(route('atendimento.conversa.lado', $c))->json('chamado.situacao'))->toBe('Recebido');

    app(\Modules\VozDoCliente\Services\TriarChamado::class)->fechar($r['id'], 'resolvido', 'Já está corrigido.', $dono);
    expect(($this->saidas)($c))->toBe([]);

    ($this->ligar)('aviso_do_chamado');
    app(\Modules\VozDoCliente\Services\TriarChamado::class)->fechar($r2['id'], 'resolvido', 'O logo voltou.', $dono);
    expect(($this->saidas)($outra))->toBe(['O chamado '.$r2['numero'].' foi concluído. O logo voltou.']);
});

it('UC-VOZ-43 · a pergunta sobre o chamado sai na conversa, e a resposta do cliente volta para ele', function () {
    config(['envio_cliente.trava_ligada' => false]);
    $dono = ($this->entrar)([...ATD_TUDO, 'superadmin']);
    $triagem = app(\Modules\VozDoCliente\Services\TriarChamado::class);
    $c = ($this->conversa)();
    $lid = ($this->ler)($c)->customer_external_id;
    ($this->clienteEscreve)($lid, 'relatório trava');
    $id = $this->postJson(route('atendimento.conversa.chamado', $c), ['texto' => 'Relatório trava '.Str::random(6)])->assertOk()->json('id');
    // Outro cliente com o mesmo chamado: não é perguntado, e o que ele escreve não vira resposta.
    $outra = ($this->conversa)();
    ($this->clienteEscreve)(($this->ler)($outra)->customer_external_id, 'aqui também');
    DB::table('whatsapp_atendimentos')->where('conversation_id', $outra)->update(['chamado_id' => $id]);
    $vez = fn () => DB::table('voz_sinais')->where('id', $id)->value('vez');
    $respostas = fn () => DB::table('voz_sinal_movimentos')->where('sinal_id', $id)->where('acao', 'respondeu')->orderBy('id')->pluck('motivo')->all();

    // Empresa que não ligou o aviso, ou canal que não entrega: nada sai e nada fica marcado.
    expect(fn () => $triagem->perguntar($id, 'Em qual relatório?', $dono))->toThrow(DomainException::class);
    ($this->ligar)('aviso_do_chamado');
    $this->daemonOk = false;
    expect(fn () => $triagem->perguntar($id, 'Em qual relatório?', $dono))->toThrow(DomainException::class)->and($vez())->toBeNull();
    $this->daemonOk = true;
    ($this->clienteEscreve)($lid, 'alguém aí?');
    expect($respostas())->toBe([]); // ninguém perguntou ainda

    $triagem->perguntar($id, 'Em qual relatório?', $dono);
    expect(($this->saidas)($c))->toBe(["Sobre o chamado CHAM-{$id}: Em qual relatório?"])->and(($this->saidas)($outra))->toBe([])->and($vez())->toBe('pessoa');
    expect(fn () => $triagem->perguntar($id, 'De novo?', $dono))->toThrow(DomainException::class);

    ($this->clienteEscreve)(($this->ler)($outra)->customer_external_id, 'oi');
    expect($vez())->toBe('pessoa');
    ($this->clienteEscreve)($lid, 'no de vendas');
    ($this->clienteEscreve)($lid, 'por vendedor');
    expect($vez())->toBe('equipe')->and($respostas())->toBe(['no de vendas', 'por vendedor']);
    $this->travel(11)->minutes();
    ($this->clienteEscreve)($lid, 'e o boleto de hoje?');
    expect($respostas())->toHaveCount(2);

    // [T0] outra empresa não responde por este chamado; e quem pede para ser esquecido some da resposta também.
    $chamados = app(\App\Contracts\Chamados\ChamadoDoAtendimento::class);
    expect($chamados->responder($this->outra->id, $id, 'invasor'))->toBeFalse();
    $chamados->esquecerPessoa($this->biz->id, [$id]);
    expect(array_unique($respostas()))->toBe(['Texto removido a pedido da pessoa.']);
});

it('UC-CXU-58 · quem está em treinamento não manda nada ao cliente sem o supervisor', function () {
    Storage::fake('public');
    ($this->ligar)('aprovacao', 'agendar');
    $chefe = $this->usuarioComPermissoes(ATD_TUDO, $this->biz);
    $novato = ($this->entrar)(['whatsapp.access', 'whatsapp.send'], $this->suporte->id);
    $this->recursos->ajustar($this->biz->id, ['supervisor_id' => $chefe->id, 'em_treinamento' => [$novato->id]]);
    $c = ($this->conversa)();

    $this->post(route('atendimento.inbox.send', $c), ['kind' => 'freeform', 'body' => 'acho que é isso'])->assertSessionHasNoErrors();
    $this->post(route('atendimento.inbox.send_media', $c), ['file' => UploadedFile::fake()->image('tela.png')])->assertSessionHasErrors('send_media');
    $this->postJson(route('atendimento.conversa.agendar', $c), ['texto' => 'por fora', 'quando' => now()->addDay()->toDateTimeString()])->assertForbidden();
    $m = DB::table('whatsapp_mensagens_agendadas')->where('conversation_id', $c)->sole();
    $this->postJson(route('atendimento.conversa.aprovar', [$c, $m->id]))->assertForbidden();
    $this->artisan('whatsapp:atendimento-rotina')->assertSuccessful();
    expect(($this->saidas)($c))->toBe([])->and(DB::table('whatsapp_avisos')->where('user_id', $chefe->id)->where('tipo', 'aprovar')->count())->toBe(1);

    $this->actingAs($chefe);
    session(['user.id' => $chefe->id]);
    $this->postJson(route('atendimento.conversa.aprovar', [$c, $m->id]), ['texto' => 'É isso mesmo!'])->assertOk();
    $this->postJson(route('atendimento.conversa.aprovar', [$c, $m->id]))->assertStatus(409);
    expect(($this->saidas)($c))->toBe(['É isso mesmo!'])->and((int) DB::table('messages')->where('conversation_id', $c)->value('sender_user_id'))->toBe((int) $novato->id);
});

it('UC-CXU-59 · contrato de suporte dá o prazo do cliente e desconta as horas do mês', function () {
    ($this->ligar)('contratos', 'prazos');
    ($this->entrar)(ATD_TUDO);
    ($this->fila)('comercial', ['sla_minutes' => 240]);
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz->id, 'type' => 'customer', 'name' => 'Gráfica Teste', 'created_by' => auth()->id(), 'mobile' => '', 'created_at' => now(), 'updated_at' => now()]);
    $alheio = (int) DB::table('contacts')->insertGetId(['business_id' => $this->outra->id, 'type' => 'customer', 'name' => 'De outra', 'created_by' => auth()->id(), 'mobile' => '', 'created_at' => now(), 'updated_at' => now()]);
    $dados = ['nome' => 'Ouro', 'horas_por_mes' => 2, 'prazo_minutos' => 30, 'inicio' => now()->subMonth()->toDateString()];
    $this->post(route('atendimento.painel.guardar_contrato'), ['contact_id' => $alheio] + $dados)->assertSessionHasErrors('contact_id');
    $this->post(route('atendimento.painel.guardar_contrato'), ['contact_id' => $cliente] + $dados)->assertSessionHasNoErrors();
    $c = ($this->conversa)(['contact_id' => $cliente]);

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'urgente');
    expect((int) ($this->atendimento)($c)->prazo_minutos)->toBe(30);
    $this->postJson(route('atendimento.conversa.apontar', $c), ['minutos' => 45])->assertOk();
    $r = $this->postJson(route('atendimento.conversa.apontar', $c), ['minutos' => 60, 'a_parte' => true, 'descricao' => 'Treinamento extra'])->assertOk()->json('contrato');

    expect($r['usados'])->toBe(45)->and($r['a_parte'])->toBe(60)->and($r['saldo'])->toBe(75);
    $mes = $this->getJson(route('atendimento.painel.do_cliente', $cliente))->assertOk()->json();
    expect($mes['numeros']['abertos'])->toBe(1)->and($mes['horas'])->toHaveCount(2);
    $this->getJson(route('atendimento.painel.do_cliente', $alheio))->assertNotFound();
});

it('UC-CXU-60 · passar de nível leva o motivo e só vai para quem enxerga o canal', function () {
    $especialista = ($this->entrar)(['whatsapp.access'], $this->suporte->id);
    $cego = $this->usuarioComPermissoes(['whatsapp.access'], $this->biz);
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'banco corrompido');

    $this->postJson(route('atendimento.conversa.nivel', $c), ['nivel' => 2, 'motivo' => 'Precisa do banco', 'responsavel_id' => $cego->id])->assertJsonValidationErrors('responsavel_id');
    $this->postJson(route('atendimento.conversa.nivel', $c), ['nivel' => 2, 'motivo' => 'Precisa do banco', 'responsavel_id' => $especialista->id])->assertOk();

    $nota = DB::table('messages')->where('conversation_id', $c)->where('is_internal_note', true)->sole();
    expect($nota->body)->toContain('Precisa do banco')->and((int) ($this->ler)($c)->assigned_user_id)->toBe((int) $especialista->id)->and((int) ($this->atendimento)($c)->nivel)->toBe(2)
        ->and(($this->saidas)($c))->toHaveCount(1); // só a nota: nada foi ao cliente
    Http::assertNothingSent();
});

it('UC-CXU-60 · sem permissão de atribuir, passa de nível deixando na fila, mas não escolhe quem recebe', function () {
    $especialista = ($this->entrar)(['whatsapp.access'], $this->suporte->id);
    ($this->entrar)(['whatsapp.access', 'whatsapp.send'], $this->suporte->id);
    $c = ($this->conversa)();
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'banco corrompido');

    $this->postJson(route('atendimento.conversa.nivel', $c), ['nivel' => 2, 'motivo' => 'Precisa do banco', 'responsavel_id' => $especialista->id])->assertForbidden();
    expect((int) ($this->atendimento)($c)->nivel)->toBe(1)->and(($this->ler)($c)->assigned_user_id)->toBeNull();

    $this->postJson(route('atendimento.conversa.nivel', $c), ['nivel' => 2, 'motivo' => 'Precisa do banco'])->assertOk();
    expect((int) ($this->atendimento)($c)->nivel)->toBe(2)->and(($this->ler)($c)->assigned_user_id)->toBeNull();
});

it('UC-CXU-61 · cartão e senha aparecem escondidos, e número de pedido não', function () {
    $e = fn (string $t) => \Modules\Whatsapp\Services\Privacidade\DadosSensiveis::esconder($t);
    expect($e('meu cartão é 4111 1111 1111 1111 cvv 123'))->toBe('meu cartão é •••• •••• •••• 1111 cvv •••')
        ->and($e('a senha é Abc123!'))->toBe('a senha é ••••••')->and($e('senha abc123'))->toBe('senha ••••••')
        ->and($e('esqueci a senha do sistema'))->toBe('esqueci a senha do sistema')
        ->and($e('login admin senha admin'))->toBe('login admin senha ••••••')->and($e('usuário: joana, senha: segredo'))->toBe('usuário: joana, senha: ••••••')
        ->and($e('usuário com senha errada não entra'))->toBe('usuário com senha errada não entra')
        ->and($e('pedido 1234567890123 e fone 47988887777'))->toBe('pedido 1234567890123 e fone 47988887777');

    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    DB::table('messages')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'direction' => 'inbound', 'provider' => 'whatsmeow', 'type' => 'text', 'body' => 'senha: x9y8z7', 'status' => 'received', 'created_at' => now()]);
    expect(($this->props)(['thread' => $c], ['messages'])['messages'][0]['body'])->toBe('senha: x9y8z7');
    ($this->ligar)('esconder_dados');
    expect(($this->props)(['thread' => $c], ['messages'])['messages'][0]['body'])->toBe('senha: ••••••')
        ->and(DB::table('messages')->where('conversation_id', $c)->value('body'))->toBe('senha: x9y8z7');
});

it('UC-CXU-62 · a pedido da pessoa, some o que identifica e o que ela escreveu, e os números ficam', function () {
    Storage::fake('public');
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)(['phone_e164' => '+5547999990000']);
    $vizinha = ($this->conversa)();
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'meu CPF é tal');
    $arquivo = "whatsapp/{$this->biz->id}/2026-12/".Str::uuid().'.png';
    Storage::disk('public')->put($arquivo, 'x');
    DB::table('messages')->where('conversation_id', $c)->update(['media_url' => $arquivo]);

    $this->postJson(route('atendimento.conversa.apagar_pessoa', $c), ['confirmo' => 'sim'])->assertJsonValidationErrors('confirmo');
    $this->postJson(route('atendimento.conversa.apagar_pessoa', $c), ['confirmo' => 'APAGAR'])->assertOk()->assertJson(['mensagens' => 1, 'arquivos' => 1]);

    $l = ($this->ler)($c);
    expect($l->contact_name)->toBe('Pessoa removida')->and($l->phone_e164)->toBeNull()->and($l->customer_external_id)->toBe('removido-'.$c)
        ->and(DB::table('messages')->where('conversation_id', $c)->value('body'))->toBeNull()->and(Storage::disk('public')->exists($arquivo))->toBeFalse()
        ->and(DB::table('whatsapp_atendimentos')->where('conversation_id', $c)->count())->toBe(1)
        ->and(($this->ler)($vizinha)->contact_name)->toBe('Fulano');
});

it('UC-CXU-63 · nada disso funciona na conversa de outra empresa nem sem o canal', function () {
    ($this->entrar)(['whatsapp.access', 'whatsapp.send']);
    $minha = ($this->conversa)();
    $canal = ($this->canal)($this->outra->id);
    $alheia = ($this->conversa)(['business_id' => $this->outra->id, 'channel_id' => $canal->id]);

    foreach ([$minha => 403, $alheia => 404] as $id => $codigo) {
        $this->getJson(route('atendimento.conversa.lado', $id))->assertStatus($codigo);
        foreach (['esperar' => [], 'encerrar' => [], 'chamado' => ['texto' => 'texto longo'], 'agendar' => [], 'digitando' => [], 'guardar_dado' => [], 'apontar' => [], 'nivel' => [], 'classificar' => [], 'rascunhar_artigo' => []] as $rota => $dados) {
            $this->postJson(route('atendimento.conversa.'.$rota, $id), $dados)->assertStatus($codigo);
        }
        $this->postJson(route('atendimento.conversa.apagar_pessoa', $id), ['confirmo' => 'APAGAR'])->assertForbidden();
    }
    $this->get(route('atendimento.painel.index'))->assertForbidden();
});

it('UC-CXU-64 · resposta pronta sai com o nome do cliente e de quem atende, e nunca com a marca crua', function () {
    $u = ($this->entrar)(ATD_TUDO);
    $m = (int) DB::table('macros')->insertGetId(['business_id' => $this->biz->id, 'label' => 'Oi', 'body' => 'Olá {{primeiro_nome}}, aqui é {{ atendente }}. {{campo_errado}}', 'actions_json' => '[]', 'created_at' => now(), 'updated_at' => now()]);
    $com = ($this->conversa)(['contact_name' => 'Joana Prado']);
    $sem = ($this->conversa)(['contact_name' => '5547999990000']);

    $this->post(route('atendimento.inbox.apply_macro', [$com, $m]));
    $this->post(route('atendimento.inbox.apply_macro', [$sem, $m]));

    expect(($this->saidas)($com))->toBe(["Olá Joana, aqui é {$u->first_name}."])->and(($this->saidas)($sem))->toBe(["Olá, aqui é {$u->first_name}."]);
});

it('UC-CXU-65 · colega vê quem está escrevendo, e o telefone extra do cliente não guarda senha', function () {
    $ana = ($this->entrar)(ATD_TUDO);
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz->id, 'type' => 'customer', 'name' => 'Loja', 'created_by' => $ana->id, 'mobile' => '', 'created_at' => now(), 'updated_at' => now()]);
    $c = ($this->conversa)(['contact_id' => $cliente]);
    $this->postJson(route('atendimento.conversa.digitando', $c))->assertExactJson(['outros' => []]);
    ($this->entrar)(ATD_TUDO);
    $this->postJson(route('atendimento.conversa.digitando', $c))->assertExactJson(['outros' => [$ana->first_name]]);
    expect(($this->props)(['thread' => $c], ['digitando'])['digitando'])->toBe([$ana->first_name]);

    $this->postJson(route('atendimento.conversa.guardar_dado', $c), ['tipo' => 'acesso_remoto', 'valor' => '123 456 789'])->assertOk();
    $this->postJson(route('atendimento.conversa.guardar_dado', $c), ['tipo' => 'acesso_remoto', 'valor' => '123456789 senha abc'])->assertJsonValidationErrors('valor');
    expect($this->getJson(route('atendimento.conversa.lado', $c))->json('dados'))->toHaveCount(1);
});

// ---- Supervisão ----

it('UC-CXU-66 · as conversas de quem saiu passam para quem enxerga o canal ou voltam para a fila', function () {
    $saiu = $this->usuarioComPermissoes(['whatsapp.access'], $this->biz);
    $novo = ($this->entrar)(['whatsapp.access'], $this->suporte->id);
    ($this->entrar)(ATD_TUDO);
    $semAcesso = ($this->canal)($this->biz->id);
    $a = ($this->conversa)(['assigned_user_id' => $saiu->id]);
    $b = ($this->conversa)(['assigned_user_id' => $saiu->id, 'channel_id' => $semAcesso->id]);
    $fechada = ($this->conversa)(['assigned_user_id' => $saiu->id, 'status' => 'resolved']);

    $this->post(route('atendimento.painel.transferir'), ['de' => $saiu->id, 'para' => $novo->id])->assertSessionHas('success');

    expect((int) ($this->ler)($a)->assigned_user_id)->toBe((int) $novo->id)->and(($this->ler)($b)->assigned_user_id)->toBeNull()
        ->and((int) ($this->ler)($fechada)->assigned_user_id)->toBe((int) $novo->id); // se o cliente voltar, não cai em quem saiu
});

it('UC-CXU-67 · o painel mostra o agora, o período anterior, o risco e a planilha sem fórmula', function () {
    ($this->entrar)(ATD_TUDO);
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz->id, 'type' => 'customer', 'name' => 'Cliente bravo', 'created_by' => auth()->id(), 'mobile' => '', 'created_at' => now(), 'updated_at' => now()]);
    $c = ($this->conversa)(['contact_id' => $cliente, 'contact_name' => '=HYPERLINK("x")']);
    foreach (range(1, 5) as $i) {
        DB::table('whatsapp_atendimentos')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'contact_id' => $cliente, 'fila' => 'fiscal', 'aberto_em' => now()->subDays($i), 'resolvido_em' => $i === 5 ? null : now()->subDays($i)->addHour(), 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('whatsapp_atendimentos')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'fila' => 'fiscal', 'aberto_em' => now()->subDays(40), 'created_at' => now(), 'updated_at' => now()]);
    $n = app(\Modules\Whatsapp\Services\Atendimento\NumerosDoAtendimento::class);

    $this->get(route('atendimento.painel.index'))->assertOk();
    $r = $n->comparado($this->biz->id, now()->subDays(29)->startOfDay(), now()->endOfDay());
    expect($r['agora']['abertos'])->toBe(5)->and($r['antes']['abertos'])->toBe(1);
    $risco = collect($n->emRisco($this->biz->id, 60))->firstWhere('contact_id', $cliente);
    expect($risco['motivos'][0])->toBe('5 atendimentos em 30 dias');
    expect(collect($n->aoVivo($this->biz->id)['filas'])->firstWhere('fila', 'fiscal')['esperando'])->toBe(2);
    $csv = $this->get(route('atendimento.painel.exportar'))->assertOk()->streamedContent();
    expect($csv)->toContain("'=HYPERLINK")->and(substr_count($csv, "\n"))->toBe(6);
});

it('UC-CXU-68 · problema geral só prepara o aviso, para quem autorizou, e não manda', function () {
    ($this->entrar)(ATD_TUDO);
    $contato = fn ($quando) => (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz->id, 'type' => 'customer', 'name' => 'C', 'created_by' => auth()->id(), 'mobile' => '', 'whatsapp_opt_in_at' => $quando, 'created_at' => now(), 'updated_at' => now()]);
    foreach ([now(), null] as $autorizou) {
        $c = ($this->conversa)(['contact_id' => $contato($autorizou)]);
        DB::table('whatsapp_atendimentos')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'assunto' => 'SEFAZ fora', 'aberto_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    $this->postJson(route('atendimento.painel.problema_geral'), ['assunto' => 'SEFAZ fora', 'texto' => 'A SEFAZ está fora do ar, avisamos quando voltar.'])->assertOk()->assertExactJson(['afetados' => 2, 'podem_receber' => 1, 'rascunhos' => 1]);

    expect(DB::table('whatsapp_broadcasts')->where('business_id', $this->biz->id)->orderByDesc('id')->value('status'))->toBe('draft');
    Http::assertNothingSent();
});

it('UC-CXU-69 · quem atendeu não dá nota para o próprio atendimento, e função desconhecida não liga', function () {
    $u = ($this->entrar)(ATD_TUDO);
    $outro = $this->usuarioComPermissoes(['whatsapp.access'], $this->biz);
    $c = ($this->conversa)();
    $id = fn (int $dono) => (int) DB::table('whatsapp_atendimentos')->insertGetId(['business_id' => $this->biz->id, 'conversation_id' => $c, 'responsavel_id' => $dono, 'aberto_em' => now(), 'resolvido_em' => now(), 'created_at' => now(), 'updated_at' => now()]);

    $this->postJson(route('atendimento.painel.revisar', $id($u->id)), ['nota' => 5])->assertForbidden();
    $this->postJson(route('atendimento.painel.revisar', $id($outro->id)), ['nota' => 4, 'comentario' => 'Bom'])->assertOk();
    $this->post(route('atendimento.painel.configurar'), ['funcoes' => ['prazos', 'inventada']])->assertSessionHasErrors();
    expect($this->recursos->ligados($this->biz->id))->toBe([]);
    $this->post(route('atendimento.painel.configurar'), ['funcoes' => ['prazos']])->assertSessionHasNoErrors();
    app(\Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento::class);
    expect((new \Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento)->ligados($this->biz->id))->toBe(['prazos'])
        ->and((new \Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento)->ligados($this->outra->id))->toBe([]);
});

// ---- Artigos e IA ----

it('UC-CXU-70 · o cliente lê só o artigo liberado, e só na empresa que ligou', function () {
    $novo = fn (int $biz, string $titulo, string $status, array $tags) => (int) DB::table('kb_nodes')->insertGetId(['business_id' => $biz, 'type' => 'article', 'slug' => Str::random(12), 'title' => $titulo, 'excerpt' => 'Resumo', 'is_editable' => true, 'status' => $status,
        'body_blocks' => json_encode([['kind' => 'para', 'text' => 'Abra Configurações <b>e</b> salve.']]), 'tags' => json_encode($tags), 'created_at' => now(), 'updated_at' => now()]);
    $livre = $novo($this->biz->id, 'Como emitir a nota', 'ok', ['publico']);
    $interno = $novo($this->biz->id, 'Senha do servidor', 'ok', []);
    $rascunho = $novo($this->biz->id, 'Rascunho público', 'draft', ['publico']);
    $alheio = $novo($this->outra->id, 'De outra empresa', 'ok', ['publico']);
    $codigo = bin2hex(random_bytes(12));
    $this->recursos->ajustar($this->biz->id, ['artigos_codigo' => $codigo]);

    $this->get(route('atendimento.ajuda.index', $codigo))->assertNotFound();
    ($this->ligar)('artigos_publicos');
    $this->get(route('atendimento.ajuda.index', $codigo))->assertOk()->assertSee('Como emitir a nota')->assertDontSee('Senha do servidor')->assertDontSee('Rascunho público')->assertDontSee('De outra empresa');
    $this->get(route('atendimento.ajuda.artigo', [$codigo, $livre]))->assertOk()->assertSee('Abra Configurações <b>e</b> salve.'); // o texto é escapado, não vira HTML
    foreach ([$interno, $rascunho, $alheio] as $id) {
        $this->get(route('atendimento.ajuda.artigo', [$codigo, $id]))->assertNotFound();
    }
    $this->get(route('atendimento.ajuda.index', str_repeat('a', 24)))->assertNotFound();
});

it('UC-CXU-71 · a IA passa pelo limite da empresa, não leva dado pessoal e só usa artigo aprovado', function () {
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)(['contact_name' => 'Joana Prado']);
    $diz = fn (string $t) => DB::table('messages')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'direction' => 'inbound', 'provider' => 'whatsmeow', 'type' => 'text', 'body' => $t, 'status' => 'received', 'created_at' => now()]);
    $diz('Sou Joana Prado, CPF 529.982.247-25, joana@exemplo.com, fone (47) 98888-7777, senha: abc123'); // pii-allowlist (número fictício de teste)
    $diz('como configuro o certificado digital para emitir nota?');
    foreach ([['Certificado digital: como configurar', 'ok', 'Abra Fiscal e envie o arquivo do certificado.'], ['Certificado: truque não aprovado', 'draft', 'Desligue o antivírus.']] as [$t, $s, $x]) {
        DB::table('kb_nodes')->insert(['business_id' => $this->biz->id, 'type' => 'article', 'slug' => Str::random(12), 'title' => $t, 'excerpt' => '', 'is_editable' => true, 'status' => $s, 'body_blocks' => json_encode([['kind' => 'para', 'text' => $x]]), 'tags' => '[]', 'created_at' => now(), 'updated_at' => now()]);
    }
    $limite = new class implements \App\Contracts\Ia\LimiteDeIa
    {
        public array $usos = [];

        public bool $acabou = false;

        public function estado(int $businessId): array
        {
            return ['respostas' => 0, 'franquia' => 100, 'parada' => $this->acabou, 'conversa_parada' => false, 'volta_em' => '2027-01-01'];
        }

        public function usar(int $businessId, string $funcao, callable $chamada, ?int $userId = null): mixed
        {
            if ($this->acabou) {
                throw new \App\Exceptions\LimiteDeIaAtingido($this->estado($businessId));
            }
            $this->usos[] = [$businessId, $funcao];

            return $chamada();
        }
    };
    app()->instance(\App\Contracts\Ia\LimiteDeIa::class, $limite);
    $pedidos = [];
    \Modules\Whatsapp\Ai\Agents\InboxAssistAgent::fake(function ($p) use (&$pedidos) {
        $pedidos[] = $p = (string) $p;

        return str_contains($p, '"assunto"') ? 'Claro: {"assunto": "Certificado", "urgente": true}' : 'Abra Fiscal e envie o arquivo.';
    });
    config(['copiloto.dry_run' => false]);

    $this->postJson(route('atendimento.conversa.classificar', $c))->assertForbidden(); // desligada
    ($this->ligar)('ia');
    $this->recursos->ajustar($this->biz->id, ['assuntos' => ['Certificado']]);
    $r = $this->postJson(route('atendimento.inbox.ai.suggest_reply', $c))->assertOk()->json();
    $this->postJson(route('atendimento.conversa.classificar', $c))->assertExactJson(['assunto' => 'Certificado', 'urgente' => true]);

    expect($r['fontes'])->toHaveCount(1)->and($r['fontes'][0]['titulo'])->toBe('Certificado digital: como configurar')
        ->and($pedidos[0])->toContain('envie o arquivo do certificado')->not->toContain('antivírus')
        ->and($limite->usos)->toBe([[$this->biz->id, 'atendimento.sugestao'], [$this->biz->id, 'atendimento.classificar']]);
    foreach (['Joana', '529.982', 'joana@exemplo', '98888', 'abc123'] as $dado) {
        expect(implode("\n", $pedidos))->not->toContain($dado);
    }
    $limite->acabou = true;
    $this->postJson(route('atendimento.inbox.ai.summarize', $c))->assertStatus(429);
    expect($pedidos)->toHaveCount(2);
});

it('UC-CXU-72 · outro sistema é avisado da mudança sem receber nome, telefone nem texto', function () {
    \Illuminate\Support\Facades\Queue::fake([\Modules\Connector\Jobs\EnviarWebhookSaidaJob::class]);
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)(['contact_name' => 'Nome Secreto', 'phone_e164' => '+5547911112222']);
    \Modules\Connector\Entities\WebhookDestino::withoutGlobalScopes()->forceCreate(['business_id' => $this->biz->id, 'url' => 'https://exemplo.com.br/hook', 'eventos' => ['conversa.situacao'], 'ativo' => true, 'segredo' => 'x', 'created_by' => auth()->id()]);

    $this->patch(route('atendimento.inbox.update_status', $c), ['status' => 'resolved']);

    $p = json_encode(\Modules\Connector\Entities\WebhookEntrega::withoutGlobalScopes()->where('business_id', $this->biz->id)->sole()->payload);
    expect($p)->toContain('"situacao":"resolved"')->not->toContain('Secreto')->not->toContain('1111');
});

it('UC-CXU-73 · Instagram responde dentro de 24 horas e e-mail volta no mesmo assunto', function () {
    \Illuminate\Support\Facades\Mail::fake();
    ($this->entrar)(ATD_TUDO);
    $canal = fn (string $tipo, string $id, array $cfg) => Channel::query()->withoutGlobalScopes()->forceCreate(['business_id' => $this->biz->id, 'channel_uuid' => (string) Str::uuid(), 'label' => $tipo, 'type' => $tipo, 'status' => 'active', 'display_identifier' => $id, 'config_json' => $cfg]);
    $insta = $canal('instagram', '@loja', ['page_access_token' => 'tok']);
    $dentro = ($this->conversa)(['channel_id' => $insta->id, 'customer_external_id' => '177', 'last_inbound_at' => now()->subHour()]);
    $fora = ($this->conversa)(['channel_id' => $insta->id, 'customer_external_id' => '178', 'last_inbound_at' => now()->subHours(30)]);

    $this->post(route('atendimento.inbox.send', $dentro), ['kind' => 'freeform', 'body' => 'oi'])->assertSessionHasNoErrors();
    $this->post(route('atendimento.inbox.send', $fora), ['kind' => 'freeform', 'body' => 'oi'])->assertSessionHasErrors('send');
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_contains($r->url(), '/me/messages') && $r['recipient']['id'] === '177');

    $email = $canal('email_imap', 'suporte@exemplo.com.br', []);
    $c = ($this->conversa)(['channel_id' => $email->id, 'customer_external_id' => 'cliente@exemplo.com']);
    DB::table('messages')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'direction' => 'inbound', 'provider' => 'email_imap', 'type' => 'email', 'subject' => 'Re: Boleto', 'body' => 'x', 'status' => 'received', 'created_at' => now()]);
    $this->post(route('atendimento.inbox.send', $c), ['kind' => 'freeform', 'body' => 'Segue.'])->assertSessionHasNoErrors();
    expect(DB::table('messages')->where('conversation_id', $c)->where('direction', 'outbound')->value('subject'))->toBe('Re: Boleto');
});

it('UC-CXU-42 · foto do cliente é baixada na hora em que chega, não na rotina de hora em hora', function () {
    Illuminate\Support\Facades\Bus::fake([\Modules\Whatsapp\Jobs\DownloadMediaJob::class]);
    (new ProcessIncomingWebhookJob($this->biz->id, 'whatsmeow', [
        'type' => 'Message', 'instanceName' => $this->suporte->whatsmeowUserName(), 'provider' => 'whatsmeow',
        'event' => [
            'Info' => ['ID' => 'ATD-'.Str::uuid(), 'Chat' => '77000000000001@lid', 'Sender' => '77000000000001@lid', 'SenderAlt' => '5547988887777@s.whatsapp.net',
                'IsFromMe' => false, 'PushName' => 'Fulano', 'Timestamp' => now()->toIso8601String(), 'Type' => 'media', 'MediaType' => 'image'],
            'Message' => ['imageMessage' => ['URL' => 'https://mmg.whatsapp.net/x', 'mimetype' => 'image/jpeg', 'mediaKey' => 'AAAA', 'directPath' => '/x', 'fileLength' => 100]],
        ],
    ]))->handle();

    $m = DB::table('messages')->where('business_id', $this->biz->id)->where('type', 'image')->orderByDesc('id')->first();
    expect($m)->not->toBeNull()->and($m->media_mime)->toBe('image/jpeg');
    Illuminate\Support\Facades\Bus::assertDispatched(\Modules\Whatsapp\Jobs\DownloadMediaJob::class);
});

it('UC-CXU-44 · lembrete aparece na hora para quem marcou, uma vez, e some quando a pessoa lê', function () {
    $eu = ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    DB::table('whatsapp_reminders')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'atendente_user_id' => $eu->id, 'body' => 'Ligar de volta',
        'due_at' => now()->subMinute(), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
    foreach ([1, 2] as $_) {
        app()->call([new \Modules\Whatsapp\Jobs\ProcessRemindersJob, 'handle']);
    }

    $avisos = ($this->props)([], ['avisos'])['avisos'];
    expect(array_column($avisos, 'texto'))->toBe(['Lembrete: Ligar de volta'])->and($avisos[0]['conversation_id'])->toBe($c);

    $this->postJson(route('atendimento.painel.ler_avisos'), ['id' => $avisos[0]['id']])->assertOk();
    expect(($this->props)([], ['avisos'])['avisos'])->toBe([]);
});

it('UC-CXU-74 · chamar o colega pelo nome na nota interna avisa ele, e só quem enxerga o canal', function () {
    $ana = ($this->entrar)(['whatsapp.access'], $this->suporte->id);
    $bia = ($this->entrar)(['whatsapp.access']); // sem o canal
    DB::table('users')->where('id', $ana->id)->update(['first_name' => 'Anacleta', 'status' => 'active']);
    DB::table('users')->where('id', $bia->id)->update(['first_name' => 'Biancardi', 'status' => 'active']);
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    $this->post(route('atendimento.inbox.send', $c), ['body' => '@Anacleta e @Biancardi, vejam a nota deste cliente', 'kind' => 'freeform', 'is_internal_note' => true])->assertSessionHasNoErrors();

    $avisados = DB::table('whatsapp_avisos')->where('conversation_id', $c)->pluck('user_id')->map(fn ($u) => (int) $u)->all();
    expect($avisados)->toBe([$ana->id])
        ->and(Http::recorded(fn ($r) => str_contains($r->body(), 'Anacleta')))->toHaveCount(0); // a nota não sai para o cliente
});

it('UC-CXU-75 · nota baixa avisa na hora quem atendeu e o supervisor; nota boa não', function () {
    config(['envio_cliente.trava_ligada' => false, 'whatsapp.csat.enabled' => true]);
    ($this->ligar)('pesquisa');
    $chefe = ($this->entrar)(ATD_TUDO);
    $this->recursos->ajustar($this->biz->id, ['supervisor_id' => $chefe->id]);
    $eu = ($this->entrar)(ATD_TUDO);
    foreach (['1' => true, '5' => false] as $nota => $avisa) {
        $c = ($this->conversa)(['assigned_user_id' => $eu->id]);
        ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'preciso de ajuda');
        $this->patch(route('atendimento.inbox.update_status', $c), ['status' => 'resolved'])->assertSessionHasNoErrors();
        ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, (string) $nota);
        $quem = DB::table('whatsapp_avisos')->where('conversation_id', $c)->where('tipo', 'nota_baixa')->pluck('user_id')->map(fn ($u) => (int) $u)->sort()->values()->all();
        expect($quem)->toBe($avisa ? [$chefe->id, $eu->id] : []);
    }
});

it('UC-CXU-76 · com milhares de conversas a caixa faz as mesmas consultas de quando tem poucas', function () {
    ($this->entrar)(ATD_TUDO);
    $medir = function (): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $p = ($this->props)([], ['conversations']);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$n, count($p['conversations']['data']), $p['conversations']['total']];
    };
    $linhas = fn (int $quantas) => collect(range(1, $quantas))->map(fn (int $i) => [
        'business_id' => $this->biz->id, 'channel_id' => $this->suporte->id, 'customer_external_id' => (string) random_int(10 ** 13, 10 ** 14).$i.'@lid', 'contact_name' => 'Cliente '.$i,
        'status' => 'open', 'is_blocked' => false, 'last_message_at' => now()->subSeconds($i), 'last_inbound_at' => now()->subSeconds($i), 'created_at' => now(), 'updated_at' => now(),
    ])->chunk(500)->each(fn ($parte) => DB::table('conversations')->insert($parte->values()->all()));
    $linhas(60);
    $medir(); // aquece as leituras que ficam guardadas
    [$poucas] = $medir();
    $linhas(3000);
    [$muitas, $naTela, $total] = $medir();

    expect($naTela)->toBe(50)->and($total)->toBeGreaterThanOrEqual(3060)->and($muitas)->toBeLessThanOrEqual($poucas);
});

it('UC-CXU-78 · mensagem do Instagram entra na caixa só com a assinatura do canal e da conta certa', function () {
    $canal = Channel::query()->withoutGlobalScopes()->forceCreate(['business_id' => $this->biz->id, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Instagram', 'type' => 'instagram', 'status' => 'active',
        'display_identifier' => '@loja', 'config_json' => ['app_secret' => 'segredo-falso', 'verify_token' => 'confere', 'conta_id' => '178']]);
    $evento = fn (string $conta, string $mid) => ['object' => 'instagram', 'entry' => [['id' => $conta, 'messaging' => [['sender' => ['id' => '555'], 'recipient' => ['id' => $conta], 'timestamp' => now()->getTimestampMs(), 'message' => ['mid' => $mid, 'text' => 'tem camiseta G?']]]]]];
    $manda = function (array $corpo, string $segredo) use ($canal) {
        $json = json_encode($corpo);

        return $this->call('POST', route('whatsapp.webhook.social.receber', $canal->channel_uuid), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $json, $segredo)], $json);
    };
    $mid = 'm-'.Str::random(12);

    $this->get(route('whatsapp.webhook.social.verificar', $canal->channel_uuid).'?hub.mode=subscribe&hub.verify_token=confere&hub.challenge=42')->assertOk()->assertSee('42');
    $this->get(route('whatsapp.webhook.social.verificar', $canal->channel_uuid).'?hub.mode=subscribe&hub.verify_token=outro&hub.challenge=42')->assertForbidden();
    $manda($evento('178', $mid), 'errado')->assertUnauthorized();
    $manda($evento('178', $mid), '')->assertUnauthorized();
    $manda($evento('999', $mid), 'segredo-falso')->assertJson(['gravadas' => 0]); // conta de outro dono
    expect(DB::table('conversations')->where('channel_id', $canal->id)->count())->toBe(0);

    $manda($evento('178', $mid), 'segredo-falso')->assertJson(['gravadas' => 1]);
    $manda($evento('178', $mid), 'segredo-falso')->assertJson(['gravadas' => 0]); // o Meta entrega de novo
    $c = DB::table('conversations')->where('channel_id', $canal->id)->sole();
    expect((int) $c->business_id)->toBe($this->biz->id)->and($c->last_message_preview)->toBe('tem camiseta G?')
        ->and(DB::table('whatsapp_atendimentos')->where('conversation_id', $c->id)->count())->toBe(1);
});

it('UC-CXU-79 · a fila entrega a quem tem menos conversas ou a quem conhece o assunto', function () {
    ($this->ligar)('distribuicao');
    $ana = ($this->entrar)(['whatsapp.access'], $this->suporte->id);
    $bia = ($this->entrar)(['whatsapp.access'], $this->suporte->id);
    auth()->logout();
    ($this->conversa)(['assigned_user_id' => $ana->id]);
    ($this->conversa)(['assigned_user_id' => $ana->id]);
    $chega = function (?string $etiqueta = null): ?int {
        $c = ($this->conversa)();
        if ($etiqueta !== null) {
            $tag = DB::table('whatsapp_tags')->where('business_id', $this->biz->id)->where('slug', $etiqueta)->value('id')
                ?? DB::table('whatsapp_tags')->insertGetId(['business_id' => $this->biz->id, 'slug' => $etiqueta, 'label' => $etiqueta, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('whatsapp_conversation_tags')->insert(['conversation_id' => $c, 'tag_id' => $tag]);
        }
        ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'oi');

        return ($this->ler)($c)->assigned_user_id;
    };

    ($this->fila)('comercial', ['dist' => 'menor_carga', 'members' => json_encode([$ana->id, $bia->id])]);
    expect($chega())->toEqual($bia->id);

    ($this->fila)('comercial', ['dist' => 'conhecimento', 'members' => json_encode([$ana->id, $bia->id]), 'regras' => json_encode(['conhecimento' => [$ana->id => ['nota-fiscal']]])]);
    expect($chega('nota-fiscal'))->toEqual($ana->id)->and($chega())->toEqual($bia->id); // sem o assunto, vai para quem tem menos
});

it('UC-CXU-80 · fila de plantão conta dia e noite, e a fila com horário próprio usa o dela', function () {
    $h = app(\Modules\Whatsapp\Services\Atendimento\HorarioDeTrabalho::class);
    $this->recursos->ajustar($this->biz->id, ['horario' => ['1' => [['08:00', '18:00']], '2' => [['08:00', '18:00']]]]);
    $segunda19h = Illuminate\Support\Carbon::parse('2027-02-01 19:00:00');

    expect($h->somar($this->biz->id, $segunda19h, 30)->format('d H:i'))->toBe('02 08:30')
        ->and($h->somar($this->biz->id, $segunda19h, 30, ['plantao' => true])->format('d H:i'))->toBe('01 19:30')
        ->and($h->somar($this->biz->id, $segunda19h, 30, ['horario' => ['1' => [['08:00', '22:00']]]])->format('d H:i'))->toBe('01 19:30');
});

it('UC-CXU-81 · ao lado da conversa aparece quem mudou a situação, a fila e o responsável', function () {
    $eu = ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    $this->patch(route('atendimento.inbox.assign', $c), ['assigned_user_id' => $eu->id])->assertSessionHasNoErrors();
    $this->patch(route('atendimento.inbox.update_status', $c), ['status' => 'resolved'])->assertSessionHasNoErrors();

    $h = $this->getJson(route('atendimento.conversa.lado', $c))->assertOk()->json('historico');
    expect(array_column($h, 'o_que'))->toBe(['Situação: Resolvida', 'Passou para '.$eu->first_name])->and(array_unique(array_column($h, 'quem')))->toBe([$eu->first_name]);
});

it('UC-CXU-82 · quem dá suporte vê a versão do sistema e o certificado do cliente; outra empresa não vê', function () {
    ($this->entrar)(ATD_TUDO);
    $cnpj = '11222333000181';
    DB::table('business')->where('id', $this->outra->id)->update(['cnpj' => $cnpj]);
    $contato = DB::table('contacts')->insertGetId(['business_id' => $this->biz->id, 'type' => 'customer', 'name' => 'Cliente do sistema', 'cpf_cnpj' => $cnpj, 'mobile' => '0', 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('licenca_computador')->insert(['business_id' => $this->outra->id, 'versao_exe' => '9.9.1', 'dt_ultimo_acesso' => now()->addYear()]);
    DB::table('nfe_certificados')->where('business_id', $this->outra->id)->delete();
    $vence = now()->addDays(10)->startOfDay();
    \Modules\NfeBrasil\Models\NfeCertificado::withoutGlobalScopes()->forceCreate(['business_id' => $this->outra->id, 'cnpj_titular' => $cnpj, 'valido_ate' => $vence, 'ativo' => true]);
    $c = ($this->conversa)(['contact_id' => $contato]);

    config(['constants.operator_business_id' => 1]);
    expect($this->getJson(route('atendimento.conversa.lado', $c))->assertOk()->json('sistema'))->toBeNull();
    config(['constants.operator_business_id' => $this->biz->id]);
    $sistema = $this->getJson(route('atendimento.conversa.lado', $c))->assertOk()->json('sistema');
    expect($sistema['versao'])->toBe('9.9.1')->and(substr((string) $sistema['certificado_ate'], 0, 10))->toBe($vence->toDateString())->and($sistema['certificado_vencendo'])->toBeTrue();
});

it('UC-CXU-83 · conversa resolvida vira rascunho de artigo, que só sai depois de aprovado', function () {
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)(['status' => 'resolved']);
    DB::table('messages')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'direction' => 'outbound', 'provider' => 'whatsmeow', 'type' => 'text', 'body' => 'Reinicie o serviço de impressão.', 'status' => 'sent', 'created_at' => now()]);
    app()->instance(\App\Contracts\Ia\LimiteDeIa::class, new class implements \App\Contracts\Ia\LimiteDeIa
    {
        public function estado(int $businessId): array
        {
            return ['respostas' => 0, 'franquia' => 100, 'parada' => false, 'conversa_parada' => false, 'volta_em' => null];
        }

        public function usar(int $businessId, string $funcao, callable $chamada, ?int $userId = null): mixed
        {
            return $chamada();
        }
    });
    \Modules\Whatsapp\Ai\Agents\InboxAssistAgent::fake(fn () => '{"titulo": "Impressora parada '.$c.'", "texto": "Reinicie o serviço."}');
    config(['copiloto.dry_run' => false]);
    ($this->ligar)('ia');

    $id = $this->postJson(route('atendimento.conversa.rascunhar_artigo', $c))->assertOk()->json('artigo_id');
    expect(DB::table('kb_nodes')->where('id', $id)->where('business_id', $this->biz->id)->value('status'))->toBe('draft')
        ->and($this->getJson(route('atendimento.conversa.artigos', $c).'?q=Impressora+parada')->assertOk()->json('artigos'))->toBe([]);
});

it('UC-CXU-84 · conversa sem nome mostra o telefone, nunca o código interno do WhatsApp', function () {
    ($this->entrar)(ATD_TUDO);
    $com = ($this->conversa)(['contact_name' => null, 'phone_e164' => '+5547999990001']);
    $sem = ($this->conversa)(['contact_name' => null]);
    $nomes = array_column(($this->props)([], ['conversations'])['conversations']['data'], 'contact_name', 'id');

    expect($nomes[$com])->toBe('+5547999990001')->and($nomes[$sem])->toBe('');
});

// ---- O que a avaliação de 24/12/2026 achou ----

it('UC-CXU-40 · pedido que começa com número não vira nota e volta para a fila', function (string $texto) {
    ($this->ligar)('reabrir_conversa');
    $c = ($this->conversa)(['status' => 'resolved']);
    DB::table('whatsapp_csat_responses')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'resolved_message_id' => 0, 'asked_at' => now()->subHour(), 'created_at' => now(), 'updated_at' => now()]);

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, $texto);

    expect(DB::table('whatsapp_csat_responses')->where('conversation_id', $c)->value('score'))->toBeNull()
        ->and(($this->ler)($c)->status)->toBe('open')->and(($this->atendimento)($c)?->resolvido_em)->toBeNull();
})->with(['1 atendente por favor', '2 bom dia, a nota não sai', '5 muito urgente: sistema parado', '4 obrigado, mas ainda não resolveu', '1 suporte', '3 47 98888-7777', '4 não foi resolvido', '5 ainda não resolveu']);

it('UC-CXU-40 · nota com elogio encerra; nota com pedido junto grava a nota e reabre', function (string $texto, int $nota, string $situacao) {
    ($this->ligar)('reabrir_conversa');
    $c = ($this->conversa)(['status' => 'resolved']);
    DB::table('whatsapp_csat_responses')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'resolved_message_id' => 0, 'asked_at' => now()->subHour(), 'created_at' => now(), 'updated_at' => now()]);

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, $texto);

    expect((int) DB::table('whatsapp_csat_responses')->where('conversation_id', $c)->value('score'))->toBe($nota)->and(($this->ler)($c)->status)->toBe($situacao);
})->with([['5 obrigado pelo atendimento!', 5, 'resolved'], ['2 não gostei, demorou muito', 2, 'resolved'], ['avalio 2, a nota ainda não sai', 2, 'open'],
    ['5 estrelas', 5, 'resolved'], ['4 estrelas, muito bom', 4, 'resolved'], ['avalio 4, mas não foi resolvido', 4, 'open']]);

it('UC-CXU-36 · menu e pesquisa seguem como estavam no canal antigo e, nos outros, só saem na empresa que ligou; a nota não recebe menu', function (string $tipo, array $cfg, int $semLigar) {
    config(['whatsapp.bot_menu.enabled' => true, 'envio_cliente.trava_ligada' => false, 'whatsapp.csat.enabled' => true, 'whatsapp.baileys.api_key' => 'chave-falsa']);
    ($this->entrar)(ATD_TUDO);
    $canal = Channel::query()->withoutGlobalScopes()->forceCreate(['business_id' => $this->biz->id, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Outro', 'type' => $tipo, 'status' => 'active', 'display_identifier' => 'x'.random_int(1000, 9999), 'config_json' => $cfg]);
    DB::table('whatsapp_bot_menus')->insert(['business_id' => $this->biz->id, 'channel_id' => $canal->id, 'ativo' => true, 'saudacao' => 'Olá!',
        'opcoes' => json_encode([['tecla' => '1', 'rotulo' => 'Fiscal', 'fila' => '', 'resposta' => null]]), 'pergunta_nome' => false, 'created_at' => now(), 'updated_at' => now()]);
    $escreve = function (int $c, string $texto) use ($canal) {
        \Modules\Whatsapp\Entities\Message::query()->create(['business_id' => $this->biz->id, 'conversation_id' => $c, 'direction' => 'inbound', 'provider' => $canal->type, 'provider_message_id' => (string) Str::uuid(), 'type' => 'text', 'body' => $texto, 'status' => 'received']);
    };
    $nova = fn () => ($this->conversa)(['channel_id' => $canal->id, 'customer_external_id' => (string) random_int(5547900000000, 5547999999999), 'last_inbound_at' => now()]);

    $c = $nova();
    $escreve($c, 'oi');
    $this->patch(route('atendimento.inbox.update_status', $c), ['status' => 'resolved']);
    expect(($this->saidas)($c))->toHaveCount($semLigar);
    Http::assertSentCount($semLigar);

    ($this->ligar)('respostas_automaticas', 'pesquisa');
    $c = $nova();
    $escreve($c, 'oi');
    $this->patch(route('atendimento.inbox.update_status', $c), ['status' => 'resolved']);
    $escreve($c, '5');
    expect(($this->saidas)($c))->toHaveCount(2)->and((int) DB::table('whatsapp_csat_responses')->where('conversation_id', $c)->value('score'))->toBe(5);
})->with([['whatsapp_baileys', [], 2], ['instagram', ['page_access_token' => 'tok'], 0]]);

it('UC-CXU-50 · mensagem agendada respeita a trava de envio, e a que passou da hora não sai atrasada', function () {
    config(['envio_cliente.trava_ligada' => true, 'envio_cliente.liberados' => []]);
    ($this->ligar)('agendar');
    $u = ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    $por = fn (string $texto, $quando) => DB::table('whatsapp_mensagens_agendadas')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'user_id' => $u->id, 'texto' => $texto, 'enviar_em' => $quando, 'created_at' => now(), 'updated_at' => now()]);

    $por('travada', now()->subMinute());
    $this->artisan('whatsapp:atendimento-rotina')->assertSuccessful();
    config(['envio_cliente.trava_ligada' => false]);
    $por('de vinte dias atrás', now()->subDays(20));
    $this->artisan('whatsapp:atendimento-rotina')->assertSuccessful();

    expect(($this->saidas)($c))->toBe([])->and(DB::table('whatsapp_mensagens_agendadas')->where('conversation_id', $c)->pluck('situacao')->all())->toBe(['falhou', 'falhou'])
        ->and(DB::table('whatsapp_avisos')->where('user_id', $u->id)->count())->toBe(2);
    Http::assertNothingSent();
});

it('UC-CXU-85 · dois trabalhos ao mesmo tempo mandam um aviso de parada e uma pesquisa só', function () {
    config(['envio_cliente.trava_ligada' => false, 'whatsapp.csat.enabled' => true]);
    ($this->ligar)('encerrar_parada', 'pesquisa');
    $this->recursos->ajustar($this->biz->id, ['horario' => array_fill(0, 7, [['00:00', '23:59']])]);
    $c = ($this->conversa)(['last_inbound_at' => now()->subHours(40), 'last_outbound_at' => now()->subHours(30)]);
    DB::table('whatsapp_atendimentos')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'channel_id' => $this->suporte->id, 'aberto_em' => now()->subHours(40), 'created_at' => now(), 'updated_at' => now()]);
    // O segundo trabalho roda enquanto o primeiro ainda está mandando.
    $enviadas = 0;
    $outro = fn () => null;
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(function () use (&$enviadas, &$outro) {
        if (++$enviadas === 1) {
            $outro();
        }

        return Http::response(['Id' => 'ATD'.Str::random(20), 'Details' => 'Sent']);
    });

    $outro = fn () => app(\Modules\Whatsapp\Services\Atendimento\RotinaDoAtendimento::class)->paradas($this->biz->id);
    $outro();
    expect($enviadas)->toBe(1);

    $enviadas = 0;
    $outro = fn () => app(\Modules\Whatsapp\Services\Csat\CsatDispatcher::class)->dispatchOnResolve(\Modules\Whatsapp\Entities\Conversation::query()->withoutGlobalScopes()->findOrFail($c), 1);
    $outro();
    expect($enviadas)->toBe(1)->and(DB::table('whatsapp_csat_responses')->where('conversation_id', $c)->count())->toBe(1);
});

it('UC-CXU-85 · abrir o atendimento e distribuir travam antes de contar', function () {
    ($this->ligar)('distribuicao');
    ($this->fila)('comercial', ['dist' => 'round_robin', 'members' => '[]']);
    $c = ($this->conversa)();
    $consultas = [];
    DB::listen(function ($q) use (&$consultas) {
        if (! str_contains($q->sql, 'common_settings')) { // a chave da função é lida antes da transação
            $consultas[] = $q->sql;
        }
    });

    app(\Modules\Whatsapp\Services\Atendimento\RegistroDeAtendimento::class)->clienteEscreveu($this->biz->id, $c, now());
    $abrir = $consultas;
    $consultas = [];
    app(\Modules\Whatsapp\Services\Atendimento\Distribuicao::class)->distribuir($this->biz->id, $c);

    // Com a leitura antes da trava, dois processos contavam a mesma coisa (visto com dois processos de verdade).
    expect($abrir[0])->toContain('`conversations`')->toContain('for update')
        ->and($consultas[0])->toContain('`whatsapp_queues`')->toContain('for update');

    $consultas = [];
    app(\Modules\Whatsapp\Services\Atendimento\RegistroDeAtendimento::class)->encerrar($this->biz->id, $c, null);
    expect($consultas[0])->toContain('`conversations`')->toContain('for update'); // dois cliques em Encerrar contam um
});

it('UC-CXU-86 · cliente que volta não fica com quem saiu, nem esperando quem está ausente', function (string $caso) {
    $vai = ($this->entrar)(['whatsapp.access'], $this->suporte->id);
    $fica = ($this->entrar)(['whatsapp.access'], $this->suporte->id);
    $chefe = ($this->entrar)(ATD_TUDO);
    auth()->logout();
    $this->recursos->ajustar($this->biz->id, ['supervisor_id' => $chefe->id]);
    ($this->ligar)(...match ($caso) { 'ausente, com distribuição' => ['distribuicao'], 'saiu' => ['reabrir_conversa'], default => [] });
    ($this->fila)('comercial', ['dist' => 'round_robin', 'members' => json_encode([$vai->id, $fica->id])]);
    str_starts_with($caso, 'ausente')
        ? DB::table('whatsapp_presencas')->insert(['business_id' => $this->biz->id, 'user_id' => $vai->id, 'ausente' => true])
        : DB::table('users')->where('id', $vai->id)->update(['status' => 'inactive']);
    $c = ($this->conversa)(['status' => 'resolved', 'assigned_user_id' => $vai->id]);

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'voltei');

    $dono = ($this->ler)($c)->assigned_user_id;
    $avisados = DB::table('whatsapp_avisos')->where('conversation_id', $c)->where('tipo', 'sem_quem_atenda')->pluck('user_id')->map(fn ($i) => (int) $i)->all();
    match ($caso) {
        'ausente, com distribuição' => expect((int) $dono)->toBe((int) $fica->id),
        'ausente, sem distribuição' => expect((int) $dono)->toBe((int) $vai->id)->and($avisados)->toContain((int) $chefe->id, (int) $fica->id),
        'saiu' => expect($dono)->toBeNull()->and($avisados)->toContain((int) $chefe->id),
        'saiu, sem ligar nada' => expect((int) $dono)->toBe((int) $vai->id)->and($avisados)->toContain((int) $chefe->id),
    };
    if ($caso === 'saiu, sem ligar nada') {
        ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'alguém aí?');
        expect(DB::table('whatsapp_avisos')->where('conversation_id', $c)->where('user_id', $chefe->id)->count())->toBe(1); // um aviso por atendimento, não por mensagem
    }
})->with(['ausente, com distribuição', 'ausente, sem distribuição', 'saiu', 'saiu, sem ligar nada']);

it('UC-CXU-49 · conversa que voltou a andar e parou de novo recebe outro aviso antes de encerrar', function () {
    config(['envio_cliente.trava_ligada' => false]);
    ($this->ligar)('encerrar_parada');
    $this->recursos->ajustar($this->biz->id, ['horario' => array_fill(0, 7, [['00:00', '23:59']])]);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-02-01 10:00', 'America/Sao_Paulo'));
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    $rotina = fn () => app(\Modules\Whatsapp\Services\Atendimento\RotinaDoAtendimento::class)->paradas($this->biz->id)['paradas'];
    $troca = function () use ($c) {
        ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'e agora?');
        $this->travel(5)->minutes();
        $this->post(route('atendimento.inbox.send', $c), ['kind' => 'freeform', 'body' => 'veja se deu'])->assertSessionHasNoErrors();
    };

    $troca();
    $this->travel(25)->hours();
    $rotina(); // primeiro aviso
    $this->travel(1)->hours();
    $troca();
    $this->travel(25)->hours();
    $rotina();

    expect(($this->ler)($c)->status)->toBe('open')->and(collect(($this->saidas)($c))->filter(fn ($t) => str_contains($t, 'Ainda precisa'))->count())->toBe(2);
});

it('UC-CXU-46 · voltar a contar devolve o prazo de quem ainda não foi respondido', function () {
    ($this->ligar)('prazos');
    ($this->entrar)(ATD_TUDO);
    $this->recursos->ajustar($this->biz->id, ['horario' => array_fill(0, 7, [['00:00', '23:59']])]);
    ($this->fila)('comercial', ['sla_minutes' => 60]);
    $c = ($this->conversa)();
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'ajuda');

    $this->postJson(route('atendimento.conversa.esperar', $c), ['espera' => true])->assertOk();
    expect(($this->atendimento)($c)->responder_ate)->toBeNull();
    $this->postJson(route('atendimento.conversa.esperar', $c), ['espera' => false])->assertOk();

    expect(($this->atendimento)($c)->responder_ate)->not->toBeNull();
});

it('UC-CXU-87 · quem escreve do segundo telefone guardado é ligado ao cliente, e só ao da própria empresa', function () {
    $cliente = fn (int $biz) => (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => 'Oficina do Zé', 'mobile' => '4733330000', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $meu = $cliente($this->biz->id);
    $alheio = $cliente($this->outra->id);
    $guardar = fn (int $biz, int $contato, string $n) => DB::table('whatsapp_dados_do_cliente')->insert(['business_id' => $biz, 'contact_id' => $contato, 'tipo' => 'telefone', 'valor' => $n, 'criado_por' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $guardar($this->biz->id, $meu, '47988112233');
    $guardar($this->outra->id, $alheio, '47988445566');
    $ligar = function (string $telefone) {
        $c = \Modules\Whatsapp\Entities\Conversation::query()->withoutGlobalScopes()->findOrFail(($this->conversa)(['phone_e164' => $telefone]));

        return app(\Modules\Whatsapp\Services\Contacts\ConversationContactLinker::class)->vincularPeloTelefone($c)?->id;
    };

    expect($ligar('+554788112233'))->toBe($meu)->and($ligar('+5547988445566'))->toBeNull();
});

it('UC-CXU-58 · resposta pronta de quem está em treinamento também espera o supervisor', function () {
    ($this->ligar)('aprovacao');
    $chefe = $this->usuarioComPermissoes(ATD_TUDO, $this->biz);
    $novato = ($this->entrar)(['whatsapp.access', 'whatsapp.send'], $this->suporte->id);
    $this->recursos->ajustar($this->biz->id, ['supervisor_id' => $chefe->id, 'em_treinamento' => [$novato->id]]);
    $c = ($this->conversa)(['contact_name' => 'Ana']);
    $m = (int) DB::table('macros')->insertGetId(['business_id' => $this->biz->id, 'label' => 'Oi', 'body' => 'Oi, {{nome}}', 'actions_json' => json_encode([['type' => 'change_status', 'status' => 'resolved']]), 'created_at' => now(), 'updated_at' => now()]);

    $this->post(route('atendimento.inbox.apply_macro', [$c, $m]))->assertSessionHasNoErrors();

    expect(($this->saidas)($c))->toBe([])->and(($this->ler)($c)->status)->toBe('open')
        ->and(DB::table('whatsapp_mensagens_agendadas')->where('conversation_id', $c)->where('situacao', 'aprovar')->value('texto'))->toBe('Oi, Ana');
    Http::assertNothingSent();
});

it('UC-CXU-61 · a senha também some da lista, da transcrição e das frases do dia a dia', function () {
    $e = fn (string $t) => \Modules\Whatsapp\Services\Privacidade\DadosSensiveis::esconder($t);
    foreach (['minha senha e Joao2020' => 'Joao2020', 'senha do wifi: abc12345' => 'abc12345', 'a senha nova ficou Abcd1234' => 'Abcd1234', 'Joao2020 é a minha senha' => 'Joao2020'] as $frase => $senha) {
        expect($e($frase))->not->toContain($senha);
    }
    foreach (['esqueci a senha do pedido 12345', 'a senha não funciona, a nota 4512 não sai', 'senha errada desde 14:30', 'troquei a senha dia 12/12'] as $frase) {
        expect($e($frase))->toBe($frase);
    }

    ($this->entrar)(ATD_TUDO);
    ($this->ligar)('esconder_dados');
    $c = ($this->conversa)(['last_message_preview' => '4111 1111 1111 1111 cvv 123 senha: x9y8z7']);
    DB::table('messages')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'direction' => 'inbound', 'provider' => 'whatsmeow', 'type' => 'audio', 'media_transcription' => 'a senha é x9y8z7', 'status' => 'received', 'created_at' => now()]);
    $p = ($this->props)(['thread' => $c], ['messages', 'conversations']);

    expect(json_encode($p))->not->toContain('x9y8z7')->not->toContain('1111 1111 1111');
});

it('UC-CXU-88 · endereço estranho não derruba a caixa, a busca nem a ajuda', function () {
    ($this->ligar)('artigos_publicos');
    $codigo = bin2hex(random_bytes(12));
    $this->recursos->ajustar($this->biz->id, ['artigos_codigo' => $codigo]);
    ($this->entrar)(ATD_TUDO);

    $this->get('/ajuda/'.$codigo.'?q[]=x')->assertOk();
    $this->get('/ajuda/'.$codigo.'/99999999999999999999999')->assertNotFound();
    ($this->props)(['q' => ['x'], 'queue' => ['x'], 'channel' => ['x'], 'tab' => ['x']], ['conversations']);
    $this->getJson(route('atendimento.inbox.contacts.search').'?q[]=x')->assertOk();
    $this->getJson(route('atendimento.conversa.artigos', ($this->conversa)()).'?q[]=x')->assertOk();
});

it('UC-CXU-89 · o painel diz quando o envio automático está travado', function (bool $trava) {
    config(['envio_cliente.trava_ligada' => $trava]);
    ($this->entrar)(ATD_TUDO);

    $this->get(route('atendimento.painel.index'))->assertOk()->assertInertia(fn ($p) => $p->where('envioTravado', $trava));
})->with([true, false]);

// ---- Segunda leva da avaliação ----

/** Limite de IA que só anota o que foi gasto. */
function atdLimite(): object
{
    $l = new class implements \App\Contracts\Ia\LimiteDeIa
    {
        public array $usos = [];

        public function estado(int $businessId): array
        {
            return ['respostas' => 0, 'franquia' => 100, 'parada' => false, 'conversa_parada' => false, 'volta_em' => null];
        }

        public function usar(int $businessId, string $funcao, callable $chamada, ?int $userId = null): mixed
        {
            $this->usos[] = $funcao;

            return $chamada();
        }
    };
    app()->instance(\App\Contracts\Ia\LimiteDeIa::class, $l);

    return $l;
}

function atdArtigo(int $biz, string $titulo, string $texto, array $extra = []): int
{
    return (int) DB::table('kb_nodes')->insertGetId($extra + ['business_id' => $biz, 'type' => 'article', 'slug' => Str::random(12), 'title' => $titulo, 'excerpt' => '', 'is_editable' => true, 'status' => 'ok',
        'body_blocks' => json_encode([['kind' => 'para', 'text' => $texto]]), 'tags' => '["publico"]', 'created_at' => now(), 'updated_at' => now()]);
}

it('UC-CXU-90 · o assistente responde só com artigo liberado, diz de onde tirou e passa o resumo para a pessoa', function () {
    config(['robo_whatsapp.enabled' => true, 'robo_whatsapp.espera_segundos' => 0, 'envio_cliente.trava_ligada' => false, 'copiloto.dry_run' => false]);
    $limite = atdLimite();
    atdArtigo($this->biz->id, 'Certificado digital: como configurar', 'Abra Fiscal e envie o arquivo do certificado.');
    atdArtigo($this->biz->id, 'Certificado: senha do servidor', 'Segredo interno.', ['tags' => '[]']);
    atdArtigo($this->outra->id, 'Certificado digital de outra empresa', 'Alheio.');
    $pedidos = [];
    $diz = 'ARTIGO 1: Abra Fiscal e envie o arquivo.';
    \Modules\Whatsapp\Ai\Agents\InboxAssistAgent::fake(function ($p) use (&$pedidos, &$diz) {
        $pedidos[] = (string) $p;

        return $diz;
    });
    $lid = random_int(10000000000000, 99999999999999).'@lid';
    $c = fn () => (int) DB::table('conversations')->where('customer_external_id', $lid)->value('id');

    ($this->clienteEscreve)($lid, 'como configuro o certificado digital?');
    expect(($this->saidas)($c()))->toBe([]); // desligado
    ($this->ligar)('robo_de_ajuda');
    ($this->clienteEscreve)($lid, 'como configuro o certificado digital?');
    expect(($this->saidas)($c()))->toBe([]); // ligado, sem canal escolhido
    $this->recursos->ajustar($this->biz->id, ['robo_canais' => [$this->suporte->id]]);

    ($this->clienteEscreve)($lid, 'como configuro o certificado digital? meu fone é 47 98888 7777');
    $r = ($this->saidas)($c());
    expect($r)->toHaveCount(1)->and($r[0])->toContain('assistente virtual')->toContain('Abra Fiscal e envie o arquivo.')->toContain('Fonte: Certificado digital: como configurar')
        ->and($pedidos)->toHaveCount(1)->and($pedidos[0])->not->toContain('Segredo interno')->not->toContain('Alheio')->not->toContain('98888')->and($limite->usos)->toBe(['atendimento.robo']);

    $diz = 'NAO SEI';
    ($this->clienteEscreve)($lid, 'o certificado digital muda o preço?');
    $l = ($this->ler)($c());
    $nota = (string) DB::table('messages')->where('conversation_id', $c())->where('is_internal_note', true)->value('body');
    expect($l->status)->toBe('awaiting_human')->and($nota)->toContain('não achei a resposta')->toContain('o certificado digital muda o preço?')->toContain('Certificado digital: como configurar');

    ($this->clienteEscreve)($lid, 'alguém?');
    expect(DB::table('messages')->where('conversation_id', $c())->where('sender_kind', 'bot')->count())->toBe(2); // com a pessoa, ele se cala
});

it('UC-CXU-90 · assunto sem artigo não gasta IA e chama uma pessoa; a trava segura o assistente', function () {
    config(['robo_whatsapp.enabled' => true, 'robo_whatsapp.espera_segundos' => 0, 'envio_cliente.trava_ligada' => true, 'envio_cliente.liberados' => []]);
    $limite = atdLimite();
    ($this->ligar)('robo_de_ajuda');
    $this->recursos->ajustar($this->biz->id, ['robo_canais' => [$this->suporte->id]]);
    $c = ($this->conversa)();

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'impressora fiscal soltando fumaça');
    expect(($this->saidas)($c))->toBe([]);
    config(['envio_cliente.trava_ligada' => false]);
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'impressora fiscal soltando fumaça');

    expect(($this->ler)($c)->status)->toBe('awaiting_human')->and($limite->usos)->toBe([]);
});

it('UC-CXU-91 · dois robôs conversando não viram laço: depois de dez mensagens na hora o sistema se cala', function () {
    config(['envio_cliente.trava_ligada' => false]);
    $c = \Modules\Whatsapp\Entities\Conversation::query()->withoutGlobalScopes()->findOrFail(($this->conversa)());
    $envio = app(\Modules\Whatsapp\Services\Atendimento\EnvioAutomatico::class);
    $saiu = 0;
    foreach (range(1, 14) as $i) {
        $saiu += $envio->enviar($c, "aviso {$i}", 'teste') !== null ? 1 : 0;
    }
    expect($saiu)->toBe(10);
    $this->travel(61)->minutes();
    expect($envio->enviar($c, 'mais tarde', 'teste'))->not->toBeNull();
});

it('UC-CXU-92 · artigo que ninguém confere há meses volta para quem escreveu, uma vez, até alguém conferir', function () {
    $autor = ($this->entrar)(ATD_TUDO);
    ($this->ligar)('rever_artigos');
    $velho = atdArtigo($this->biz->id, 'Como emitir a nota', 'x', ['created_at' => now()->subMonths(8), 'author_user_id' => $autor->id]);
    atdArtigo($this->biz->id, 'Artigo antigo, conferido há pouco', 'x', ['created_at' => now()->subMonths(8), 'last_verified_at' => now()->subMonth()]);
    atdArtigo($this->outra->id, 'De outra empresa', 'x', ['created_at' => now()->subMonths(8)]);
    $lista = fn () => array_column(app(\App\Contracts\Artigos\ArtigosDaBase::class)->paraRever($this->biz->id, 6), 'titulo');
    $avisos = fn () => DB::table('whatsapp_avisos')->where('user_id', $autor->id)->where('tipo', 'rever_artigo')->pluck('texto')->all();
    expect($lista())->toBe(['Como emitir a nota']);

    $this->travelTo(\Illuminate\Support\Carbon::now('America/Sao_Paulo')->addDay()->setTime(9, 5));
    $this->artisan('whatsapp:atendimento-rotina')->assertSuccessful();
    $this->artisan('whatsapp:atendimento-rotina')->assertSuccessful();
    expect($avisos())->toBe(['Artigo para rever: Como emitir a nota']);

    $alheio = (int) DB::table('kb_nodes')->where('business_id', $this->outra->id)->where('title', 'De outra empresa')->value('id');
    $this->postJson(route('atendimento.painel.conferir_artigo', $alheio))->assertNotFound();
    $this->postJson(route('atendimento.painel.conferir_artigo', $velho))->assertOk();
    expect($lista())->toBe([]);
});

it('UC-CXU-59 · o serviço à parte leva tempo e descrição para o orçamento, e o orçamento aparece no atendimento', function () {
    ($this->ligar)('contratos');
    ($this->entrar)([...ATD_TUDO, 'sell.create', 'direct_sell.access']);
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz->id, 'type' => 'customer', 'name' => 'Gráfica Teste', 'created_by' => auth()->id(), 'mobile' => '', 'created_at' => now(), 'updated_at' => now()]);
    $c = ($this->conversa)(['contact_id' => $cliente]);
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'preciso de treinamento');
    $this->postJson(route('atendimento.conversa.apontar', $c), ['minutos' => 90, 'a_parte' => true, 'descricao' => 'Treinamento extra'])->assertOk();

    $o = $this->getJson(route('atendimento.conversa.lado', $c))->assertOk()->json('orcamento');
    expect($o['origem'])->toBe('atendimento:'.($this->atendimento)($c)->id)->and($o['nota'])->toContain('Treinamento extra (1 h 30)')->and($o['feitos'])->toBe([]);
    $prefill = app(\App\Services\Sells\VendaPreenchida::class)->paraTela($this->biz->id, ['contact_id' => (string) $cliente, 'origem' => $o['origem'], 'nota' => $o['nota']], null, null);
    expect($prefill['nota'])->toBe($o['nota'])->and($prefill['origem'])->toBe($o['origem'])->and($prefill['cliente']['id'])->toBe($cliente);

    $venda = fn (int $biz, string $situacao, string $numero) => DB::table('transactions')->insert(['business_id' => $biz, 'location_id' => DB::table('business_locations')->where('business_id', $biz)->value('id'), 'type' => 'sell', 'status' => $situacao, 'sub_status' => $situacao === 'draft' ? 'quotation' : null,
        'payment_status' => 'due', 'is_direct_sale' => 1, 'contact_id' => $cliente, 'invoice_no' => $numero, 'transaction_date' => now(), 'created_by' => auth()->id(), 'origem' => $o['origem'], 'created_at' => now(), 'updated_at' => now()]);
    $venda($this->biz->id, 'draft', 'ORC-1');
    $venda($this->outra->id, 'draft', 'ALHEIO');
    expect(array_column($this->getJson(route('atendimento.conversa.lado', $c))->json('orcamento.feitos'), 'situacao', 'numero'))->toBe(['ORC-1' => 'esperando aprovação']);

    // O cliente aprovou: o orçamento vira venda e a conversa mostra.
    DB::table('invoice_schemes')->insert(['business_id' => $this->biz->id, 'name' => 'P', 'scheme_type' => 'blank', 'prefix' => '', 'start_number' => 1, 'invoice_count' => 0, 'total_digits' => 4, 'is_default' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->withSession(['business.date_format' => 'd/m/Y', 'business.time_format' => 24]);
    $this->get('/sells/convert-to-draft/'.DB::table('transactions')->where('business_id', $this->biz->id)->where('origem', $o['origem'])->value('id'));
    expect(array_column($this->getJson(route('atendimento.conversa.lado', $c))->json('orcamento.feitos'), 'situacao'))->toBe(['aprovado, virou venda']);
});

it('UC-CXU-57 · quando a versão sai, quem pediu pelo WhatsApp é avisado, e só então', function () {
    require_once base_path('Modules/Forja/Tests/Support/desenvolvimento.php');
    config(['envio_cliente.trava_ligada' => false]);
    dvPreparar('versoes');
    ($this->ligar)('aviso_do_chamado');
    $dono = dvUser([...ATD_TUDO, 'superadmin', 'jana.mcp.usage.all'], $this->biz);
    $this->actingAs($dono);
    session(['user.business_id' => $this->biz->id, 'user.id' => $dono->id]);
    $c = ($this->conversa)();
    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'relatório trava');
    $r = $this->postJson(route('atendimento.conversa.chamado', $c), ['texto' => 'Relatório trava ao filtrar '.Str::random(6)])->assertOk()->json();
    $tarefa = 'CHAM-'.$r['id'];
    app(\Modules\VozDoCliente\Services\TriarChamado::class)->aceitar($r['id'], 'Corrigir o relatório', $dono);
    \Modules\Jana\Entities\Mcp\McpTask::where('task_id', $tarefa)->update(['status' => 'review']);
    $versoes = app(\Modules\Forja\Services\Desenvolvimento\Versoes::class);
    $v = $versoes->planejar(['produto' => 'online', 'numero' => '8.'.random_int(1000, 9999), 'urgente' => true], $dono);
    $versoes->incluir($v, [$tarefa], $dono);
    expect(($this->saidas)($c))->toBe([]); // pronto, mas ainda não está no ar

    expect($versoes->publicar($v, $dono))->toBe([]);

    expect(($this->saidas)($c))->toHaveCount(1)->and(($this->saidas)($c)[0])->toContain('O chamado '.$r['numero'].' foi concluído. Ficou pronto');
});

it('UC-CXU-72 · conversa nova, volta do cliente e troca de responsável também avisam o outro sistema', function (string $por) {
    ($this->entrar)(ATD_TUDO);
    $outro = $this->usuarioComPermissoes(ATD_TUDO, $this->biz);
    $viu = [];
    \Illuminate\Support\Facades\Event::listen(\App\Events\ConversaMudouDeSituacao::class, function ($e) use (&$viu) {
        $viu[] = $e->dados['o_que'];
    });
    $canal = $por === 'whatsmeow' ? $this->suporte : Channel::query()->withoutGlobalScopes()->forceCreate(['business_id' => $this->biz->id, 'channel_uuid' => (string) Str::uuid(), 'label' => 'I', 'type' => 'instagram', 'status' => 'active', 'display_identifier' => '@x', 'config_json' => []]);
    $c = ($this->conversa)(['channel_id' => $canal->id, 'customer_external_id' => $por === 'whatsmeow' ? random_int(10000000000000, 99999999999999).'@lid' : (string) random_int(100000, 999999)]);
    $escreve = fn (string $t) => $por === 'whatsmeow' ? ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, $t)
        : app(\Modules\Whatsapp\Services\Canais\RecebimentoNoCanal::class)->receber($canal, new \Modules\Whatsapp\Services\Canais\MensagemRecebida(remetenteExterno: ($this->ler)($c)->customer_external_id, idNoProvedor: (string) Str::uuid(), texto: $t));
    $semSessao = function (callable $f) {
        $u = auth()->user();
        auth()->logout();
        $f();
        $this->actingAs($u);
    };

    $semSessao(fn () => $escreve('oi'));
    $this->patch(route('atendimento.inbox.assign', $c), ['assigned_user_id' => $outro->id])->assertSessionHasNoErrors();
    $this->patch(route('atendimento.inbox.update_status', $c), ['status' => 'resolved'])->assertSessionHasNoErrors();
    $semSessao(fn () => $escreve('voltou a dar erro'));

    expect($viu)->toBe(['nova', 'responsavel', 'situacao', 'cliente_voltou'])
        ->and(DB::table('whatsapp_atendimentos')->where('conversation_id', $c)->count())->toBe(2)
        ->and(collect($this->getJson(route('atendimento.conversa.lado', $c))->json('historico'))->firstWhere('quem', 'Cliente')['o_que'] ?? null)->toBe('Voltou a escrever');
})->with(['whatsmeow', 'instagram']);

it('UC-CXU-62 · apagar a pessoa alcança a memória do contato, o telefone extra e o relato no chamado', function () {
    ($this->entrar)([...ATD_TUDO, 'superadmin']);
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz->id, 'type' => 'customer', 'name' => 'Joana', 'created_by' => auth()->id(), 'mobile' => '', 'created_at' => now(), 'updated_at' => now()]);
    $c = ($this->conversa)(['phone_e164' => '+5547999990011', 'contact_id' => $cliente, 'contact_name' => 'Joana Prado']);
    $outra = ($this->conversa)(['contact_name' => 'Outro']);
    $lid = ($this->ler)($c)->customer_external_id;
    foreach ([$c, $outra] as $i) {
        ($this->clienteEscreve)(($this->ler)($i)->customer_external_id, 'erro');
    }
    $so = $this->postJson(route('atendimento.conversa.chamado', $c), ['texto' => 'Joana disse que o boleto sai errado '.Str::random(5)])->json('id');
    $comum = $this->postJson(route('atendimento.conversa.chamado', $outra), ['texto' => 'Relatório trava '.Str::random(5)])->json('id');
    DB::table('whatsapp_atendimentos')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'chamado_id' => $comum, 'aberto_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('whatsapp_dados_do_cliente')->insert(['business_id' => $this->biz->id, 'contact_id' => $cliente, 'tipo' => 'telefone', 'rotulo' => 'mãe da Joana', 'valor' => '47988112233', 'criado_por' => 1, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('customer_memory')->insertOrIgnore(['business_id' => $this->biz->id, 'customer_external_id' => $lid, 'display_name' => 'Joana Prado', 'created_at' => now(), 'updated_at' => now()]);

    $this->postJson(route('atendimento.conversa.apagar_pessoa', $c), ['confirmo' => 'APAGAR'])->assertOk();

    expect(DB::table('whatsapp_dados_do_cliente')->where('contact_id', $cliente)->count())->toBe(0)->and(DB::table('customer_memory')->where('customer_external_id', $lid)->count())->toBe(0)
        ->and((array) DB::table('voz_sinais')->where('id', $so)->first(['autor_nome', 'texto']))->toBe(['autor_nome' => null, 'texto' => 'Texto removido a pedido da pessoa.'])
        ->and(DB::table('voz_sinais')->where('id', $comum)->value('texto'))->toStartWith('Relatório trava'); // o relato é de outra pessoa também
});

it('UC-CXU-93 · o cliente recebe o nome de quem respondeu só na empresa que ligou', function () {
    $u = ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    $recebeu = function () {
        $corpos = [];
        Http::assertSent(function ($r) use (&$corpos) {
            $corpos[] = $r['Body'] ?? null;

            return true;
        });

        return end($corpos);
    };
    $this->post(route('atendimento.inbox.send', $c), ['kind' => 'freeform', 'body' => 'já vejo'])->assertSessionHasNoErrors();
    expect($recebeu())->toBe('já vejo');
    ($this->ligar)('mostrar_nome');
    $this->post(route('atendimento.inbox.send', $c), ['kind' => 'freeform', 'body' => 'pronto'])->assertSessionHasNoErrors();
    expect($recebeu())->toContain($u->first_name)->toContain('pronto');
});

it('UC-CXU-71 · o resumo da conversa vem da IA, sem dado pessoal e contado no limite', function () {
    ($this->entrar)(ATD_TUDO);
    config(['copiloto.dry_run' => false]);
    $limite = atdLimite();
    $c = ($this->conversa)(['contact_name' => 'Joana Prado']);
    DB::table('messages')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'direction' => 'inbound', 'provider' => 'whatsmeow', 'type' => 'text', 'body' => 'Joana Prado aqui, 47 98888 7777, a nota não sai', 'status' => 'received', 'created_at' => now()]);
    $pedido = '';
    \Modules\Whatsapp\Ai\Agents\InboxAssistAgent::fake(function ($p) use (&$pedido) {
        $pedido = (string) $p;

        return 'O cliente não consegue emitir a nota.';
    });

    $r = $this->postJson(route('atendimento.inbox.ai.summarize', $c))->assertOk();

    expect($r->getContent())->toContain('emitir a nota')->and($pedido)->toContain('a nota não sai')->not->toContain('Joana')->not->toContain('98888')->and($limite->usos)->toBe(['atendimento.resumo']);
});

it('UC-CXU-45 · o prazo pula o feriado do calendário da empresa', function () {
    ($this->ligar)('prazos');
    $this->recursos->ajustar($this->biz->id, ['horario' => array_fill(1, 5, [['08:00', '18:00']])]);
    ($this->fila)('comercial', ['sla_minutes' => 60]);
    DB::table('essentials_holidays')->insert(['business_id' => $this->biz->id, 'name' => 'Aniversário da cidade', 'start_date' => '2027-02-02', 'end_date' => '2027-02-02', 'created_at' => now(), 'updated_at' => now()]);
    $c = ($this->conversa)();
    $this->travelTo(\Illuminate\Support\Carbon::parse('2027-02-01 17:30', 'America/Sao_Paulo')); // segunda; terça é feriado

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'sistema parado');

    expect(substr((string) ($this->atendimento)($c)->responder_ate, 0, 16))->toBe('2027-02-03 08:30');
});

it('UC-CXU-52 · prazo cumprido sai certo por fila, atendente e cliente', function () {
    $ana = $this->usuarioComPermissoes(['whatsapp.access'], $this->biz);
    $bia = $this->usuarioComPermissoes(['whatsapp.access'], $this->biz);
    $cli = fn (string $n) => (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz->id, 'type' => 'customer', 'name' => $n, 'created_by' => $ana->id, 'mobile' => '', 'created_at' => now(), 'updated_at' => now()]);
    [$x, $y] = [$cli('X'), $cli('Y')];
    $c = ($this->conversa)();
    foreach ([['fiscal', $ana->id, $x, 1], ['fiscal', $ana->id, $x, 1], ['fiscal', $bia->id, $y, 0], ['comercial', $bia->id, $y, 1], ['comercial', $bia->id, $x, null]] as [$fila, $quem, $de, $ok]) {
        DB::table('whatsapp_atendimentos')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'fila' => $fila, 'responsavel_id' => $quem, 'contact_id' => $de, 'cumpriu_prazo' => $ok, 'aberto_em' => now()->subHour(), 'created_at' => now(), 'updated_at' => now()]);
    }
    $pct = fn (string $por) => collect(app(\Modules\Whatsapp\Services\Atendimento\NumerosDoAtendimento::class)->por($this->biz->id, $por, now()->subDay(), now()))->pluck('prazo_cumprido_pct', 'chave')->map(fn ($p) => round((float) $p, 1))->all();

    expect($pct('fila'))->toEqual(['fiscal' => 66.7, 'comercial' => 100.0])
        ->and($pct('responsavel_id'))->toEqual([$ana->id => 100.0, $bia->id => 50.0])
        ->and($pct('contact_id'))->toEqual([$x => 100.0, $y => 50.0]); // o sem prazo não conta
});

it('UC-CXU-69 · a amostra traz até dez resolvidos do período, sem os já avaliados e sem os de outra empresa', function () {
    $eu = ($this->entrar)(ATD_TUDO);
    $quem = $this->usuarioComPermissoes(['whatsapp.access'], $this->biz);
    $c = ($this->conversa)();
    $novo = fn (int $biz, $resolvido, ?int $dono) => (int) DB::table('whatsapp_atendimentos')->insertGetId(['business_id' => $biz, 'conversation_id' => $c, 'responsavel_id' => $dono, 'aberto_em' => now()->subDay(), 'resolvido_em' => $resolvido, 'created_at' => now(), 'updated_at' => now()]);
    $bons = array_map(fn () => $novo($this->biz->id, now()->subHour(), $quem->id), range(1, 13));
    $fora = [$novo($this->biz->id, null, $quem->id), $novo($this->biz->id, now()->subDays(60), $quem->id), $novo($this->biz->id, now()->subHour(), null), $novo($this->outra->id, now()->subHour(), $quem->id)];
    $amostra = fn () => array_column($this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()), 'X-Inertia-Partial-Component' => 'Atendimento/Painel/Index', 'X-Inertia-Partial-Data' => 'amostra'])
        ->get(route('atendimento.painel.index'))->assertOk()->json('props.amostra'), 'id');

    $a = $amostra();
    expect($a)->toHaveCount(10)->and(array_diff($a, $bons))->toBe([])->and(array_intersect($a, $fora))->toBe([])->and($amostra())->toBe($a); // a mesma durante o dia
    $this->postJson(route('atendimento.painel.revisar', $a[0]), ['nota' => 4])->assertOk();
    expect($amostra())->not->toContain($a[0]);
});

it('UC-CXU-67 · nota baixa e silêncio também põem o cliente em risco', function () {
    $cli = fn (string $n) => (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz->id, 'type' => 'customer', 'name' => $n, 'created_by' => 1, 'mobile' => '', 'created_at' => now(), 'updated_at' => now()]);
    [$bravo, $sumido, $bem] = [$cli('Bravo'), $cli('Sumido'), $cli('Bem')];
    foreach ([[$bravo, 1, 5], [$sumido, null, 90], [$bem, 5, 5]] as [$de, $nota, $dias]) {
        $c = ($this->conversa)(['contact_id' => $de]);
        foreach (range(1, 3) as $i) {
            DB::table('whatsapp_atendimentos')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'contact_id' => $de, 'aberto_em' => now()->subDays($dias + $i), 'resolvido_em' => now()->subDays($dias), 'created_at' => now(), 'updated_at' => now()]);
        }
        if ($nota !== null) {
            DB::table('whatsapp_csat_responses')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'resolved_message_id' => 0, 'score' => $nota, 'asked_at' => now()->subDay(), 'responded_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    $risco = collect(app(\Modules\Whatsapp\Services\Atendimento\NumerosDoAtendimento::class)->emRisco($this->biz->id, 60))->keyBy('contact_id');

    expect($risco[$bravo]['motivos'])->toBe(['nota 1 na pesquisa'])->and($risco[$sumido]['motivos'][0])->toStartWith('sem contato desde')->and($risco->has($bem))->toBeFalse();
});

it('UC-CXU-94 · o e-mail do cliente vira conversa ligada ao cadastro, com anexo, e a resposta volta no mesmo assunto', function () {
    \Illuminate\Support\Facades\Storage::fake(config('whatsapp.media.disk', 'public'));
    ($this->entrar)([...ATD_TUDO, 'whatsapp.settings.manage']);
    $novo = ['label' => 'E-mail', 'type' => 'email_imap', 'handles_outbound_default' => true, 'config' => ['email_endereco' => 'Suporte@Exemplo.com.br', 'email_chave' => 'chave-de-teste-0001']];
    $this->post(route('atendimento.channels.store'), $novo)->assertSessionHasErrors('type'); // desligada, não cria
    ($this->ligar)('canal_email');
    $this->post(route('atendimento.channels.store'), ['config' => ['email_endereco' => 'torto', 'email_chave' => '']] + $novo)->assertSessionHasErrors(['config.email_endereco', 'config.email_chave']);
    $this->post(route('atendimento.channels.store'), $novo)->assertSessionHasNoErrors();
    $this->post(route('atendimento.channels.store'), $novo)->assertSessionHasErrors('config.email_endereco');
    $canal = Channel::query()->withoutGlobalScopes()->where('business_id', $this->biz->id)->where('type', 'email_imap')->sole();
    expect($canal->status)->toBe('active')->and($canal->display_identifier)->toBe('suporte@exemplo.com.br')->and((bool) $canal->handles_outbound_default)->toBeFalse();
    $cadastro = fn (int $biz) => (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => 'Loja Exemplo', 'email' => 'joana@loja.example', 'created_by' => auth()->id(), 'mobile' => '', 'created_at' => now(), 'updated_at' => now()]);
    $cadastro($this->outra->id);
    $cliente = $cadastro($this->biz->id);

    $manda = function (array $mais = [], string $chave = 'chave-de-teste-0001', array $cab = []) use ($canal) {
        $quando = (string) ($mais['timestamp'] ?? now()->getTimestamp());
        $token = $mais['token'] ?? Str::random(50);

        return $this->post(route('whatsapp.webhook.email.receber', $canal->channel_uuid), $mais + ['timestamp' => $quando, 'token' => $token, 'signature' => hash_hmac('sha256', $quando.$token, $chave),
            'from' => 'Joana Prado <Joana@Loja.example>', 'sender' => 'bounce@x.example', 'subject' => 'Boleto errado', 'body-plain' => "O boleto saiu errado\n> citado", 'stripped-text' => 'O boleto saiu errado',
            'message-headers' => json_encode($cab ?: [['Message-Id', '<abc@loja.example>']])]);
    };
    $conversas = fn () => DB::table('conversations')->where('channel_id', $canal->id);

    $manda([], 'outra-chave')->assertStatus(401);
    ($this->ligar)();
    $manda()->assertStatus(503); // desligou depois: o serviço tenta de novo mais tarde
    ($this->ligar)('canal_email');
    $manda(['timestamp' => now()->subDay()->getTimestamp()])->assertStatus(401); // cópia velha do pedido
    $manda([], 'chave-de-teste-0001', [['Message-Id', '<f@x>'], ['Auto-Submitted', 'auto-replied']])->assertOk()->assertJson(['resultado' => 'ignorada']);
    $manda(['from' => 'suporte@exemplo.com.br'])->assertJson(['resultado' => 'ignorada']); // a própria caixa
    expect($conversas()->count())->toBe(0);

    $anexos = ['attachment-1' => \Illuminate\Http\UploadedFile::fake()->create('../../boleto.pdf', 5, 'application/pdf'), 'attachment-2' => \Illuminate\Http\UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>')];
    $anexos['attachment-1'] = \Illuminate\Http\UploadedFile::fake()->createWithContent('../../boleto.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    $manda($anexos)->assertOk()->assertJson(['resultado' => 'gravada']);
    $manda($anexos)->assertOk()->assertJson(['resultado' => 'repetida']); // o serviço tentou de novo
    $c = $conversas()->sole();
    $m = DB::table('messages')->where('conversation_id', $c->id)->orderBy('id')->get();
    expect($c->contact_id)->toBe($cliente)->and($c->contact_name)->toBe('Joana Prado')->and($c->customer_external_id)->toBe('joana@loja.example')
        ->and($m)->toHaveCount(3)->and($m[0]->body)->toBe('O boleto saiu errado')->and($m[0]->subject)->toBe('Boleto errado')
        ->and($m[1]->media_filename)->toBe('boleto.pdf')->and($m[1]->type)->toBe('document')->and($m[2]->media_url)->toBeNull()->and($m[2]->body)->toContain('x.svg');
    \Illuminate\Support\Facades\Storage::disk(config('whatsapp.media.disk', 'public'))->assertExists($m[1]->media_url);
    expect(($this->atendimento)($c->id))->not->toBeNull() // entra na fila e nos números como as outras
        ->and((int) $c->unread_count)->toBe(1); // um e-mail com dois anexos é uma não lida
    expect(($this->props)(['thread' => $c->id], ['messages'])['messages'][0]['subject'])->toBe('Boleto errado');

    $email = null;
    \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, function ($e) use (&$email) {
        $email = $e->message;
    });
    $this->post(route('atendimento.inbox.send', $c->id), ['kind' => 'freeform', 'body' => 'Já corrigimos.'])->assertSessionHasNoErrors();
    expect($email->getSubject())->toBe('Re: Boleto errado')->and($email->getTo()[0]->getAddress())->toBe('joana@loja.example')->and($email->getReplyTo()[0]->getAddress())->toBe('suporte@exemplo.com.br')
        ->and($email->getHeaders()->get('In-Reply-To')->getBodyAsString())->toBe('<abc@loja.example>');

    $manda([], 'chave-de-teste-0001', [['Message-Id', '<def@loja.example>']])->assertJson(['resultado' => 'gravada']);
    expect($conversas()->count())->toBe(1); // a resposta dela cai na mesma conversa

    // Quem copiou a assinatura de um pedido não manda outro texto com ela; o mesmo pedido de novo passa.
    $usado = ['token' => 'copiado', 'timestamp' => now()->getTimestamp()];
    $manda($usado, 'chave-de-teste-0001', [['Message-Id', '<ghi@loja.example>']])->assertJson(['resultado' => 'gravada']);
    $manda($usado, 'chave-de-teste-0001', [['Message-Id', '<ghi@loja.example>']])->assertJson(['resultado' => 'repetida']);
    $manda($usado + ['from' => 'golpe@x.example', 'stripped-text' => 'mude a conta'], 'chave-de-teste-0001', [['Message-Id', '<ghi@loja.example>']])->assertStatus(401);
    expect($conversas()->count())->toBe(1);

    // Resolvida, o e-mail novo reabre sem ligar mais nada: antes deste canal não havia outro jeito.
    DB::table('conversations')->where('id', $c->id)->update(['status' => 'resolved']);
    $manda([], 'chave-de-teste-0001', [['Message-Id', '<jkl@loja.example>']])->assertOk();
    expect(($this->ler)($c->id)->status)->toBe('open');
});

it('UC-CXU-94 · dois e-mails juntos de quem nunca escreveu entram na mesma conversa, sem erro', function () {
    $canal = Channel::query()->withoutGlobalScopes()->forceCreate(['business_id' => $this->biz->id, 'channel_uuid' => (string) Str::uuid(), 'label' => 'E-mail', 'type' => 'email_imap', 'status' => 'active', 'display_identifier' => 's'.random_int(1000, 9999).'@exemplo.com.br', 'config_json' => []]);
    $antes = true;
    \Modules\Whatsapp\Entities\Conversation::creating(function () use (&$antes, $canal) {
        if ($antes) { // o outro processo gravou entre a leitura e a gravação deste
            $antes = false;
            ($this->conversa)(['channel_id' => $canal->id, 'customer_external_id' => 'nova@loja.example', 'unread_count' => 1]);
        }
    });

    $r = app(\Modules\Whatsapp\Services\Canais\RecebimentoNoCanal::class)->receber($canal, new \Modules\Whatsapp\Services\Canais\MensagemRecebida(remetenteExterno: 'nova@loja.example', idNoProvedor: '<2@x>', texto: 'segundo', tipo: 'email', assunto: 'Dois'));

    $c = DB::table('conversations')->where('channel_id', $canal->id)->get();
    expect($r)->toBe('gravada')->and($c)->toHaveCount(1)->and((int) $c[0]->unread_count)->toBe(2)->and(DB::table('messages')->where('conversation_id', $c[0]->id)->count())->toBe(1);
});

it('UC-CXU-71 · telefone escrito sem DDD também não vai para a IA, e número que não é telefone vai', function (string $texto, bool $vai) {
    $saiu = \Modules\Whatsapp\Services\Privacidade\DadosSensiveis::paraIa($texto);

    expect($saiu === $texto)->toBe($vai);
    if (! $vai) {
        expect(preg_match('/\d{4}/', $saiu))->toBe(0);
    }
})->with([
    ['me liga no 98888-7777', false], ['é o 9 8888-7778', false], ['fixo 3333-4445', false], ['(047) 98888-7779', false], ['zap 988887777', false], ['47 3333-4445 ramal 2', false],
    ['o relatório de 2025-2026 não abre', true], ['erro 1234 na linha 5678', true], ['pedido 120345', true], ['a nota de 24/12/2026 saiu 1.250,00', true],
]);

it('UC-CXU-90 · resposta vazia da IA chama uma pessoa em vez de mandar dois pontos ao cliente', function (string $diz) {
    config(['robo_whatsapp.enabled' => true, 'robo_whatsapp.espera_segundos' => 0, 'envio_cliente.trava_ligada' => false, 'copiloto.dry_run' => false]);
    atdLimite();
    atdArtigo($this->biz->id, 'Certificado digital: como configurar', 'Abra Fiscal e envie o arquivo do certificado.');
    \Modules\Whatsapp\Ai\Agents\InboxAssistAgent::fake(fn () => $diz);
    ($this->ligar)('robo_de_ajuda');
    $this->recursos->ajustar($this->biz->id, ['robo_canais' => [$this->suporte->id]]);
    $c = ($this->conversa)();

    ($this->clienteEscreve)(($this->ler)($c)->customer_external_id, 'como configuro o certificado digital?');

    expect(($this->ler)($c)->status)->toBe('awaiting_human')->and(implode("\n", ($this->saidas)($c)))->not->toContain('Fonte:');
})->with(['ARTIGO 1:', 'ARTIGO 1: ...']);

it('UC-CXU-62 · a memória que estava na fila não é refeita depois de apagar a pessoa', function () {
    ($this->entrar)([...ATD_TUDO, 'superadmin']);
    $c = ($this->conversa)(['contact_name' => 'Joana Prado']);
    $lid = ($this->ler)($c)->customer_external_id;
    $refaz = fn () => app()->call([new \Modules\Whatsapp\Jobs\RebuildCustomerMemoryJob($this->biz->id, $lid), 'handle']);
    $memoria = fn () => DB::table('customer_memory')->where('business_id', $this->biz->id)->where('customer_external_id', $lid)->count();
    $refaz();
    expect($memoria())->toBe(1);

    $this->postJson(route('atendimento.conversa.apagar_pessoa', $c), ['confirmo' => 'APAGAR'])->assertOk();
    $refaz();

    expect($memoria())->toBe(0);
});

it('UC-CXU-88 · lista no lugar de texto ao criar canal ou contrato é recusada, sem erro 500', function () {
    ($this->entrar)([...ATD_TUDO, 'whatsapp.settings.manage']);

    $this->postJson(route('atendimento.channels.store'), ['label' => 'X', 'type' => ['email_imap'], 'config' => []])->assertStatus(422);
    $this->postJson(route('atendimento.painel.guardar_contrato'), ['contact_id' => 1, 'nome' => 'X', 'inicio' => ['2026-01-01'], 'fim' => '2026-02-01'])->assertStatus(422);
});

// O que a tela pede a cada 5 s com uma conversa aberta (Index.tsx, polling).
const ATD_POLLING = ['messages', 'thread', 'digitando', 'conversations', 'stats', 'avisos', 'minhaPresenca', 'shell.sidebar_counts'];

it('UC-CXU-99 · o polling não refaz o contexto do cliente, o token nem a saúde dos canais', function () {
    ($this->entrar)(ATD_TUDO);
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz->id, 'type' => 'customer', 'name' => 'Cliente Teste',
        'mobile' => '', 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
    $c = ($this->conversa)(['contact_id' => $cliente]);
    $tokens = 0;
    $this->mock(\Modules\Whatsapp\Services\Centrifugo\CentrifugoTokenIssuer::class, function ($m) use (&$tokens) {
        $m->shouldReceive('issue')->andReturnUsing(function () use (&$tokens) {
            $tokens++;

            return 'token-de-teste';
        });
    });
    $sqls = [];
    DB::listen(function ($q) use (&$sqls) {
        $sqls[] = $q->sql;
    });
    $medir = function (callable $pedido) use (&$sqls, &$tokens): array {
        [$sqls, $tokens] = [[], 0];
        $resposta = $pedido();
        $com = fn (string $trecho) => count(array_filter($sqls, fn (string $s) => str_contains($s, $trecho)));

        return [$resposta, ['consultas' => count($sqls), 'tokens' => $tokens, 'cliente' => $com('AS saldo_aberto'), 'saude' => $com('`channel_health` in'),
            'conversa' => $com('from `conversations` where `conversations`.`id`') + $com('and `conversations`.`id` =')]];
    };
    $abrir = fn () => $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])
        ->get(route('atendimento.caixa-unificada.index', ['thread' => $c]))->assertOk()->json('props');

    [$cheia, $naAbertura] = $medir($abrir);
    [$parcial, $noPolling] = $medir(fn () => ($this->props)(['thread' => $c], ATD_POLLING));
    [, $soAvisos] = $medir(fn () => ($this->props)(['thread' => $c], ['avisos']));

    // A abertura continua trazendo tudo, cada coisa uma vez só.
    expect($naAbertura['cliente'])->toBe(1)->and($naAbertura['saude'])->toBe(1)->and($naAbertura['tokens'])->toBeGreaterThanOrEqual(1)
        ->and($naAbertura['conversa'])->toBe(1);
    expect($cheia['thread']['id'])->toBe($c)->and($cheia['messages'])->toBe([])->and($cheia['customerContext']['linked'])->toBeTrue()
        ->and($cheia['centrifugoConfig']['token'])->toBe('token-de-teste')->and($cheia['unhealthyChannels'])->toBeArray()
        ->and($cheia['queues'])->not->toBeEmpty()->and($cheia['iaLiberada'])->toBeBool()
        ->and($cheia['canManageQueues'])->toBeTrue()->and($cheia['canAssign'])->toBeTrue();

    // O polling traz o que pediu e não paga pelo resto.
    expect($parcial['thread'])->toBe($cheia['thread'])->and($parcial)->not->toHaveKeys(['customerContext', 'centrifugoConfig', 'unhealthyChannels', 'queues']);
    expect($noPolling['cliente'])->toBe(0)->and($noPolling['saude'])->toBe(0)->and($noPolling['tokens'])->toBe(0)->and($noPolling['conversa'])->toBe(1);

    // O aviso sozinho nem procura a conversa.
    expect($soAvisos['conversa'])->toBe(0)->and($soAvisos['cliente'])->toBe(0)->and($soAvisos['tokens'])->toBe(0);
});

it('UC-CXU-99 · só quem pediu a conversa marca como lida, e a lista do mesmo pedido já sai sem o contador', function () {
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)(['unread_count' => 3, 'customer_external_id' => '5547999990001@s.whatsapp.net']);
    DB::table('messages')->insert(['business_id' => $this->biz->id, 'conversation_id' => $c, 'direction' => 'inbound', 'provider' => 'whatsmeow',
        'type' => 'text', 'body' => 'oi', 'status' => 'received', 'provider_message_id' => 'ATD-LIDA-1', 'created_at' => now(), 'updated_at' => now()]);
    $naoLidas = fn () => (int) ($this->ler)($c)->unread_count;
    $recibos = fn () => Http::recorded(fn ($r) => str_contains($r->url(), 'markread'))->count();

    // Estes pedidos carregam o `?thread=` da URL, mas ninguém abriu a conversa neles.
    foreach ([['avisos'], ['minhaPresenca'], ['conversations', 'stats'], ['unhealthyChannels', 'availableAccounts'], ['customerContext'], ['digitando']] as $only) {
        ($this->props)(['thread' => $c], $only);
        expect($naoLidas())->toBe(3, 'marcou como lida em only: '.implode(',', $only));
    }
    expect($recibos())->toBe(0);

    $p = ($this->props)(['thread' => $c], ATD_POLLING);
    expect($naoLidas())->toBe(0)->and($recibos())->toBe(1)
        ->and(collect($p['conversations']['data'])->firstWhere('id', $c)['unread_count'])->toBe(0);

    // Sem nada novo, o próximo polling não grava na conversa nem avisa o WhatsApp de novo.
    $gravacoes = 0;
    DB::listen(function ($q) use (&$gravacoes) {
        $gravacoes += (int) str_starts_with($q->sql, 'update `conversations`');
    });
    ($this->props)(['thread' => $c], ATD_POLLING);
    expect($gravacoes)->toBe(0);
});

it('UC-CXU-99 · abrir pela URL, trocar de conversa e salvar na conversa continuam marcando como lida; a de outra empresa, nunca', function () {
    ($this->entrar)(ATD_TUDO);
    $c = ($this->conversa)();
    $recebe = fn () => DB::table('conversations')->where('id', $c)->update(['unread_count' => 2]);
    $naoLidas = fn (int $id) => (int) ($this->ler)($id)->unread_count;

    $recebe();
    $this->get(route('atendimento.caixa-unificada.index', ['thread' => $c]))->assertOk();
    expect($naoLidas($c))->toBe(0);
    foreach ([['thread', 'messages', 'digitando', 'customerContext', 'shell.sidebar_counts'], ['thread', 'conversations', 'stats'], ['thread'], ['messages']] as $only) {
        $recebe();
        ($this->props)(['thread' => $c], $only);
        expect($naoLidas($c))->toBe(0, 'não marcou em only: '.implode(',', $only));
    }

    $canalDeFora = ($this->canal)($this->outra->id);
    $deFora = ($this->conversa)(['business_id' => $this->outra->id, 'channel_id' => $canalDeFora->id, 'unread_count' => 2]);
    $p = ($this->props)(['thread' => $deFora], ['thread', 'messages', 'customerContext', 'digitando']);
    expect($p['thread'])->toBeNull()->and($p['messages'])->toBeNull()->and($p['customerContext'])->toBeNull()->and($p['digitando'])->toBe([])
        ->and($naoLidas($deFora))->toBe(2);
});
