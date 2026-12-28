<?php
// @covers-us US-WA-333

declare(strict_types=1);

use App\Contracts\Motor\AtendenteDoCliente;
use App\Exceptions\LimiteDeIaAtingido;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Jobs\ResponderComoAssistenteJob;
use Modules\Whatsapp\Services\BotMenu\AssistenteVirtual;
use Tests\Support\WithSeededTenant;

/**
 * Assistente virtual no WhatsApp (US-WA-333): quando pode falar, quando se cala e o que fica registrado.
 *
 * Caminho real: criar a `Message` inbound dispara o observer → listener → job → envio. Só o provedor de WhatsApp e o
 * cérebro do ramo são falsos: nenhuma mensagem sai e nenhuma IA é chamada. Tenant 98 contra 99 (ADR 0358). SKIP em SQLite.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('whatsapp_robo_registros')) {
        $this->markTestSkipped('Requer MySQL com as tabelas do assistente virtual.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    config(['whatsapp.baileys.daemon_url' => 'https://daemon-falso-robo.test', 'whatsapp.baileys.api_key' => 'chave-falsa', 'robo_whatsapp.enabled' => true, 'whatsapp.bot_menu.enabled' => false,
        'envio_cliente.trava_ligada' => false, 'robo_whatsapp.respostas_por_dia' => 20]);
    $this->noAr = true;
    Http::fake(fn () => $this->noAr ? Http::response(['message_id' => 'ROBO-'.Str::uuid(), 'status' => 'sent']) : Http::response(['error' => 'fora'], 500));
    $this->canal = Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $this->biz->id, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Atendimento',
        'type' => Channel::TYPE_WHATSAPP_BAILEYS, 'status' => 'active', 'display_identifier' => '+55 47 3'.random_int(100, 999).'-'.random_int(1000, 9999),
    ]);
    // O cérebro do ramo, falso: diz o que recebeu e devolve o que o teste pedir.
    $this->cerebro = new class($this->biz->id, $this->canal->id) implements AtendenteDoCliente
    {
        public array $recebeu = [];

        public array $diz = ['texto' => 'Como posso ajudar?', 'desfecho' => 'conversa', 'motivo' => null, 'dados' => []];

        public ?\Throwable $falha = null;

        public function __construct(private int $biz, private int $canal) {}

        public function ativo(int $businessId, int $canalId): bool
        {
            return $businessId === $this->biz && $canalId === $this->canal;
        }

        public function responder(int $businessId, ?string $telefone, array $conversa): array
        {
            $this->recebeu[] = [$businessId, $telefone, $conversa];

            return $this->falha === null ? $this->diz : throw $this->falha;
        }

        public function apresentacao(int $businessId): string
        {
            return 'Sou o assistente virtual.';
        }
    };
    $this->app->instance(AtendenteDoCliente::class, $this->cerebro);
    $this->conversa = fn (array $x = []) => (int) DB::table('conversations')->insertGetId($x + [
        'business_id' => $this->biz->id, 'channel_id' => $this->canal->id, 'contact_id' => null, 'customer_external_id' => '+5547'.random_int(900000000, 999999999),
        'contact_name' => 'Fulano', 'status' => 'open', 'is_blocked' => false, 'last_message_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->escreve = fn (int $conv, string $texto, array $x = []) => Message::query()->withoutGlobalScopes()->create($x + [
        'business_id' => $this->biz->id, 'conversation_id' => $conv, 'direction' => 'inbound', 'provider' => Channel::TYPE_WHATSAPP_BAILEYS, 'type' => 'text', 'body' => $texto, 'payload' => [], 'status' => 'received',
    ]);
    $this->respostas = fn (int $conv) => DB::table('messages')->where('conversation_id', $conv)->where('direction', 'outbound')->where('sender_kind', 'bot')->orderBy('id')->pluck('body')->all();
    $this->registro = fn (int $conv) => DB::table('whatsapp_robo_registros')->where('conversation_id', $conv)->orderByDesc('id')->first();
});

it('US-WA-333 · nasce desligado: sem a chave do servidor, sem a função da empresa ou no canal errado ele não responde', function () {
    expect((require base_path('config/robo_whatsapp.php'))['enabled'])->toBeFalse();
    config(['robo_whatsapp.enabled' => false]);
    $c = ($this->conversa)();
    ($this->escreve)($c, 'oi');
    config(['robo_whatsapp.enabled' => true]);
    $outroCanal = Channel::query()->withoutGlobalScopes()->forceCreate(['business_id' => $this->biz->id, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Outro', 'type' => Channel::TYPE_WHATSAPP_BAILEYS, 'status' => 'active', 'display_identifier' => '+55 47 3000-'.random_int(1000, 9999)]);
    $d = ($this->conversa)(['channel_id' => $outroCanal->id]);
    ($this->escreve)($d, 'oi');
    expect(($this->respostas)($c))->toBe([])->and(($this->respostas)($d))->toBe([])->and($this->cerebro->recebeu)->toBe([]);

    ($this->escreve)($c, 'oi de novo'); // controle: com tudo ligado, responde
    expect(($this->respostas)($c))->toHaveCount(1);
});

it('US-WA-333 · com a trava de envio a cliente ligada ele nem lê a mensagem, e nada sai', function () {
    config(['envio_cliente.trava_ligada' => true, 'envio_cliente.destinos_permitidos' => []]);
    $c = ($this->conversa)();
    ($this->escreve)($c, 'quanto custa uma lona?');
    expect($this->cerebro->recebeu)->toBe([])->and(($this->respostas)($c))->toBe([])->and(($this->registro)($c))->toBeNull();
    Http::assertNothingSent();
});

it('US-WA-333 · na primeira resposta diz que é um assistente virtual; na segunda não repete, e tudo fica registrado', function () {
    $c = ($this->conversa)(['customer_external_id' => '+5547988887777']);
    ($this->escreve)($c, 'oi');
    $this->cerebro->diz = ['texto' => 'Fica em cem.', 'desfecho' => 'preco', 'motivo' => null, 'dados' => ['total' => 100]];
    ($this->escreve)($c, 'lona 2x1');
    expect(($this->respostas)($c))->toBe(["Sou o assistente virtual.\n\nComo posso ajudar?", 'Fica em cem.']);
    [$biz, $fone, $falas] = $this->cerebro->recebeu[1];
    expect($biz)->toBe($this->biz->id)->and($fone)->toBe('+5547988887777')
        ->and(array_column($falas, 'de'))->toBe(['cliente', 'robo', 'cliente'])->and(end($falas)['texto'])->toBe('lona 2x1');
    $r = ($this->registro)($c);
    expect($r->desfecho)->toBe('preco')->and(json_decode($r->dados_json, true))->toBe(['total' => 100])->and($r->resposta_id)->not->toBeNull()->and((int) $r->business_id)->toBe($this->biz->id);
});

it('US-WA-333 · passa para uma pessoa e se cala: a conversa espera um atendente', function () {
    $this->cerebro->diz = ['texto' => 'Vou chamar uma pessoa.', 'desfecho' => 'pessoa', 'motivo' => 'reclamacao', 'dados' => []];
    $c = ($this->conversa)();
    ($this->escreve)($c, 'veio errado');
    ($this->escreve)($c, 'alguém aí?');
    expect(($this->respostas)($c))->toHaveCount(1)->and(DB::table('conversations')->where('id', $c)->value('status'))->toBe('awaiting_human')
        ->and(($this->registro)($c)->motivo)->toBe('com_pessoa')->and($this->cerebro->recebeu)->toHaveCount(1);
});

it('US-WA-333 · arquivo, áudio e foto vão para uma pessoa sem gastar IA', function () {
    $c = ($this->conversa)();
    ($this->escreve)($c, '', ['type' => 'image']);
    expect(($this->respostas)($c)[0])->toContain('Eu só leio texto')->and($this->cerebro->recebeu)->toBe([])->and(($this->registro)($c)->motivo)->toBe('arquivo');
});

it('US-WA-333 · PARAR cala o robô naquela conversa, mesmo dias depois, até a pessoa escrever VOLTAR', function () {
    $c = ($this->conversa)();
    $this->cerebro->diz = ['texto' => 'Certo, parei.', 'desfecho' => 'parar', 'motivo' => 'pediu_para_parar', 'dados' => []];
    ($this->escreve)($c, 'parar');
    ($this->escreve)($c, 'oi');
    DB::table('whatsapp_bot_menu_sessoes')->where('conversation_id', $c)->update(['updated_at' => now()->subDays(5)]);
    ($this->escreve)($c, 'oi de novo');
    expect(($this->respostas)($c))->toHaveCount(1);
    $this->cerebro->diz = ['texto' => 'Como posso ajudar?', 'desfecho' => 'conversa', 'motivo' => null, 'dados' => []];
    ($this->escreve)($c, 'Voltar');
    expect(($this->respostas)($c))->toHaveCount(2);
});

it('US-WA-333 · não se mete quando alguém da equipe está na conversa, desligou o robô para o contato ou bloqueou', function () {
    $assumida = ($this->conversa)(['assigned_user_id' => \App\User::factory()->create(['business_id' => $this->biz->id])->id]);
    $bloqueada = ($this->conversa)(['is_blocked' => true]);
    $peloCelular = ($this->conversa)();
    ($this->escreve)($peloCelular, 'Já vejo para você', ['direction' => 'outbound', 'sender_kind' => 'human', 'status' => 'sent']);
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz->id, 'type' => 'customer', 'name' => 'Fulano T', 'mobile' => '47 90000-0001', 'created_by' => \App\User::factory()->create(['business_id' => $this->biz->id])->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('whatsapp_contact_bot_overrides')->insert(['business_id' => $this->biz->id, 'contact_id' => $contato, 'bot_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
    $desligado = ($this->conversa)(['contact_id' => $contato]);
    foreach ([$assumida, $bloqueada, $peloCelular, $desligado] as $c) {
        ($this->escreve)($c, 'oi');
        expect(($this->respostas)($c))->toBe([]);
    }
    expect($this->cerebro->recebeu)->toBe([]);
});

it('US-WA-333 · quem escreve em pedaços recebe uma resposta só, e a mesma mensagem nunca é respondida duas vezes', function () {
    Queue::fake();
    $c = ($this->conversa)();
    $a = ($this->escreve)($c, 'oi');
    $b = ($this->escreve)($c, 'quanto custa');
    Queue::assertPushed(ResponderComoAssistenteJob::class, 2);
    $robo = app(AssistenteVirtual::class);
    $robo->responder($this->biz->id, $a->id);
    expect(($this->respostas)($c))->toBe([]);
    $robo->responder($this->biz->id, $b->id);
    $robo->responder($this->biz->id, $b->id); // a fila repetiu
    expect(($this->respostas)($c))->toHaveCount(1);
});

it('US-WA-333 · limite de IA, limite do dia e falha terminam numa pessoa, nunca em silêncio', function () {
    $this->cerebro->falha = new LimiteDeIaAtingido(app(\App\Contracts\Ia\LimiteDeIa::class)->estado($this->biz->id));
    $a = ($this->conversa)();
    ($this->escreve)($a, 'oi');
    $this->cerebro->falha = new RuntimeException('provedor fora');
    $b = ($this->conversa)();
    ($this->escreve)($b, 'oi');
    $this->cerebro->falha = null;
    config(['robo_whatsapp.respostas_por_dia' => 1]);
    $c = ($this->conversa)();
    ($this->escreve)($c, 'oi');
    ($this->escreve)($c, 'e aí');
    expect(($this->registro)($a)->motivo)->toBe('limite_de_ia')->and(($this->registro)($b)->motivo)->toBe('erro')->and(($this->registro)($c)->motivo)->toBe('limite_do_dia');
    foreach ([$a, $b, $c] as $x) {
        expect(DB::table('conversations')->where('id', $x)->value('status'))->toBe('awaiting_human')->and(last(($this->respostas)($x)))->toContain('Vou chamar uma pessoa');
    }
});

it('US-WA-333 · o envio falhou: a conversa espera uma pessoa e o registro diz que não saiu', function () {
    $this->noAr = false;
    $c = ($this->conversa)();
    ($this->escreve)($c, 'oi');
    expect(($this->registro)($c)->motivo)->toBe('nao_saiu')->and(DB::table('conversations')->where('id', $c)->value('status'))->toBe('awaiting_human');
});

it('US-WA-333 · Tier 0: mensagem, sessão e registro de outra empresa não são lidos', function () {
    $c = ($this->conversa)();
    Queue::fake();
    $m = ($this->escreve)($c, 'oi');
    app(AssistenteVirtual::class)->responder($this->outra->id, $m->id);
    expect(($this->respostas)($c))->toBe([]);
    DB::table('whatsapp_bot_menu_sessoes')->insert(['business_id' => $this->outra->id, 'conversation_id' => $c, 'estado' => 'robo_parou', 'tentativas' => 0, 'created_at' => now(), 'updated_at' => now()]);
    app(AssistenteVirtual::class)->responder($this->biz->id, $m->id);
    expect(($this->respostas)($c))->toHaveCount(1)->and(DB::table('whatsapp_bot_menu_sessoes')->where('business_id', $this->outra->id)->where('conversation_id', $c)->value('estado'))->toBe('robo_parou');
    $registros = app(\App\Contracts\Atendimento\AssistenteNoWhatsapp::class);
    expect(array_column($registros->ultimas($this->biz->id), 'conversa_id'))->toContain($c)->and(array_column($registros->ultimas($this->outra->id), 'conversa_id'))->not->toContain($c)
        ->and(array_column($registros->canais($this->outra->id), 'id'))->not->toContain($this->canal->id);
});

it('US-WA-333 · onde o assistente cuida, o menu não responde junto', function () {
    config(['whatsapp.bot_menu.enabled' => true]);
    DB::table('whatsapp_bot_menus')->insert(['business_id' => $this->biz->id, 'channel_id' => $this->canal->id, 'ativo' => true, 'saudacao' => 'Menu', 'opcoes' => json_encode([['tecla' => '1', 'rotulo' => 'Vendas', 'fila' => null, 'resposta' => null]]), 'pergunta_nome' => false, 'created_at' => now(), 'updated_at' => now()]);
    $c = ($this->conversa)();
    ($this->escreve)($c, 'oi');
    expect(($this->respostas)($c))->toHaveCount(1)->and(($this->respostas)($c)[0])->toContain('Sou o assistente virtual.');
});
