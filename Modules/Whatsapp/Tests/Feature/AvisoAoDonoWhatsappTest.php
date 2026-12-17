<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaFuncionarioWhatsapp;
use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use App\Contracts\Atendimento\CanalDoUsuarioWhatsapp;
use App\Contracts\Atendimento\RecebeMensagemDoDono;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Events\OmnichannelMessageReceived;
use Modules\Whatsapp\Http\Controllers\Admin\CaixaUnificadaController;
use Modules\Whatsapp\Listeners\ResponderAoDonoComLink;
use Modules\Whatsapp\Services\BotMenu\MenuDeAtendimento;
use Modules\Whatsapp\Services\Notify\AvisoAoDonoPeloNotificador;
use Modules\Whatsapp\Services\Notify\AvisoAoFuncionarioPeloNotificador;
use Modules\Whatsapp\Services\Notify\NotificadorClienteWhatsapp;
use Modules\Whatsapp\Services\Notify\NumerosInternos;
use Modules\Whatsapp\Services\Notify\ResultadoNotificacao;

uses(Tests\TestCase::class);

/**
 * US-FORJA-014 — o canal de verdade do aviso do motor ao DONO, no Modules/Whatsapp.
 *
 * - O aviso sai pelo canal de saída padrão da própria empresa, no modo sigiloso (o link só no envio;
 *   a conversa guarda o texto com o marcador), e só para `business.owner_id`.
 * - Celular do dono igual ao número do canal: não envia e diz o motivo (a tela mostra a frase).
 * - O celular do dono sai da caixa de entrada e do robô de menu, só na empresa dele.
 * - O dono escreve do celular dele: o Whatsapp chama `RecebeMensagemDoDono` com o texto; cliente não chama.
 *
 * O notificador é FALSO (subclasse que só guarda): nenhuma mensagem é enfileirada nem enviada.
 * Empresas 1 e 2 (nunca a 4). Dono 7 na empresa 1, dono 8 na empresa 2. Era-sqlite: tabelas sintéticas.
 * Casos em Modules/Forja/Resources/js/Pages/Forja/Motor/Index.casos.md (UC-MOTOR-176..178).
 *
 * @covers-us US-FORJA-014
 */
function waAvisoMontar(): void
{
    foreach (['whatsapp_bot_menu_sessoes', 'whatsapp_bot_menus', 'whatsapp_queues', 'messages', 'conversations', 'channels', 'business_locations', 'users', 'business', NumerosInternos::TABELA] as $t) {
        Schema::dropIfExists($t);
    }
    Schema::create('business', function ($t) {
        $t->increments('id');
        $t->string('name');
        $t->unsignedInteger('owner_id')->nullable();
    });
    Schema::create('users', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id')->nullable();
        $t->string('first_name')->nullable();
        $t->char('contact_number', 20)->nullable();
        $t->char('contact_no', 15)->nullable();
        $t->string('alt_number')->nullable();
        $t->string('family_number')->nullable();
    });
    Schema::create('business_locations', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('mobile')->nullable();
        $t->string('alternate_number')->nullable();
    });
    Schema::create('channels', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('channel_uuid')->nullable();
        $t->string('label')->nullable();
        $t->string('type');
        $t->string('status')->default('active');
        $t->string('display_identifier')->nullable();
        $t->text('config_json')->nullable();
        $t->boolean('handles_repair_status')->default(false);
        $t->boolean('handles_billing')->default(false);
        $t->boolean('handles_jana_bot')->default(false);
        $t->boolean('handles_outbound_default')->default(false);
        $t->boolean('bot_enabled')->default(false);
        $t->string('channel_health')->default('healthy');
        $t->timestamps();
    });
    Schema::create('conversations', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('channel_id');
        $t->unsignedInteger('contact_id')->nullable();
        $t->string('customer_external_id');
        $t->string('contact_name')->nullable();
        $t->string('status')->default('open');
        $t->unsignedInteger('assigned_user_id')->nullable();
        $t->string('queue_override')->nullable();
        $t->boolean('bot_handling')->default(false);
        $t->boolean('is_blocked')->default(false);
        $t->unsignedInteger('unread_count')->default(0);
        $t->string('phone_e164')->nullable();
        $t->timestamp('last_message_at')->nullable();
        $t->timestamps();
    });
    Schema::create('messages', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('conversation_id');
        $t->string('direction');
        $t->string('provider')->nullable();
        $t->string('type')->default('text');
        $t->text('body')->nullable();
        $t->json('payload')->nullable();
        $t->string('status')->nullable();
        $t->string('sender_kind')->nullable();
        $t->boolean('is_internal_note')->default(false);
        $t->timestamps();
    });
    Schema::create('whatsapp_bot_menus', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('channel_id');
        $t->boolean('ativo')->default(false);
        $t->text('saudacao');
        $t->json('opcoes');
        $t->boolean('pergunta_nome')->default(false);
        $t->timestamps();
    });
    Schema::create('whatsapp_bot_menu_sessoes', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('conversation_id');
        $t->string('estado', 20);
        $t->unsignedTinyInteger('tentativas')->default(0);
        $t->string('opcao', 10)->nullable();
        $t->timestamps();
        $t->unique(['business_id', 'conversation_id']);
    });
    (require base_path('Modules/Whatsapp/Database/Migrations/2026_12_12_600000_create_whatsapp_numeros_internos_table.php'))->up();
    app()->forgetInstance('whatsapp.numeros_internos.tabela');
}

/** Notificador falso: guarda o que mandaria, nunca enfileira. */
function waAvisoNotificador(): NotificadorClienteWhatsapp
{
    return new class extends NotificadorClienteWhatsapp {
        /** @var list<array<string, mixed>> */
        public array $envios = [];

        public function notificarNumero(int $businessId, string $celular, string $nome, string $texto, ?string $gravado = null, ?string $rotulo = null): ResultadoNotificacao
        {
            $this->envios[] = compact('businessId', 'celular', 'nome', 'texto', 'gravado', 'rotulo');

            return ResultadoNotificacao::Enviado;
        }
    };
}

function waAvisoCanal(int $biz, string $numero, array $extra = []): int
{
    return (int) DB::table('channels')->insertGetId(array_merge([
        'business_id' => $biz, 'channel_uuid' => 'canal-'.$biz.'-'.$numero, 'label' => 'Atendimento', 'type' => 'whatsapp_whatsmeow',
        'status' => 'active', 'channel_health' => 'healthy', 'handles_outbound_default' => true, 'display_identifier' => $numero,
        'created_at' => now(), 'updated_at' => now(),
    ], $extra));
}

function waAvisoConversa(int $biz, int $canal, string $numero, ?string $phone = null): int
{
    return (int) DB::table('conversations')->insertGetId([
        'business_id' => $biz, 'channel_id' => $canal, 'customer_external_id' => $numero, 'phone_e164' => $phone,
        'contact_name' => 'Conversa '.$numero, 'status' => 'open', 'last_message_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Mensagem recebida em memória (sem gravar), como o observer entrega ao listener. */
function waAvisoRecebida(int $biz, int $conversa, string $texto = 'oi'): Message
{
    $m = new Message();
    $m->forceFill([
        'id' => 999, 'business_id' => $biz, 'conversation_id' => $conversa, 'direction' => Message::DIRECTION_INBOUND,
        'type' => 'text', 'body' => $texto, 'payload' => null, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return $m;
}

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: schema sintético só no sqlite :memory:');
    }
    config(['activitylog.enabled' => false]);
    Http::fake(['*' => Http::response(['ok' => true])]); // nenhum daemon é chamado de verdade
    waAvisoMontar();

    DB::table('business')->insert([['id' => 1, 'name' => 'Gráfica Um', 'owner_id' => 7], ['id' => 2, 'name' => 'Gráfica Dois', 'owner_id' => 8]]);
    DB::table('users')->insert([
        ['id' => 7, 'business_id' => 1, 'first_name' => 'Dono Um', 'contact_number' => '(48) 99999-1234', 'contact_no' => null],
        ['id' => 8, 'business_id' => 2, 'first_name' => 'Dono Dois', 'contact_number' => null, 'contact_no' => '48988887777'],
        ['id' => 9, 'business_id' => 1, 'first_name' => 'Atendente', 'contact_number' => '48977776666', 'contact_no' => null],
    ]);
    $this->notificador = waAvisoNotificador();
    app()->instance(NotificadorClienteWhatsapp::class, $this->notificador);
});

it('UC-MOTOR-176 · o aviso vai ao dono pelo canal da empresa, no modo sigiloso, e o celular dele sai da caixa e do robô só na empresa dele', function () {
    $canal1 = waAvisoCanal(1, '+55 48 3333-0000');
    $canal2 = waAvisoCanal(2, '+55 48 3222-0000');
    expect(app(AvisaUsuarioWhatsapp::class))->toBeInstanceOf(AvisoAoDonoPeloNotificador::class)
        ->and(app(CanalDoUsuarioWhatsapp::class))->toBeInstanceOf(AvisoAoDonoPeloNotificador::class);

    // Conversas: o dono já tinha escrito (forma de 12 dígitos, sem o 9), um cliente, outro número com
    // só o telefone real resolvido, e na empresa 2 um CLIENTE com o mesmo número do dono da 1.
    $doDono = waAvisoConversa(1, $canal1, '+554899991234');
    $cliente = waAvisoConversa(1, $canal1, '+5548911112222');
    $doDonoPorLid = waAvisoConversa(1, $canal1, '+123456789012345', '+5548999991234');
    $clienteDa2 = waAvisoConversa(2, $canal2, '+554899991234');

    $r = app(AvisaUsuarioWhatsapp::class)->avisarUsuario(1, 7, 'Bom dia! Abra os cartões: https://exemplo.test/x?signature=abc', 'Bom dia! Abra os cartões: [link]');
    expect($r)->toBe(['enviado' => true, 'motivo' => null]);
    expect($this->notificador->envios)->toHaveCount(1);
    $e = $this->notificador->envios[0];
    expect($e['businessId'])->toBe(1)
        ->and($e['celular'])->toBe('(48) 99999-1234')
        ->and($e['texto'])->toContain('signature=abc')
        ->and($e['gravado'])->toBe('Bom dia! Abra os cartões: [link]') // modo sigiloso: o link não fica na conversa
        ->and($e['rotulo'])->toBe(AvisoAoDonoPeloNotificador::ROTULO);

    // O número do dono virou interno na empresa 1, nas duas formas; na empresa 2, nada.
    expect(DB::table(NumerosInternos::TABELA)->where('business_id', 1)->orderBy('numero')->pluck('numero')->all())
        ->toBe(['+554899991234', '+5548999991234'])
        ->and(DB::table(NumerosInternos::TABELA)->where('business_id', 2)->count())->toBe(0);

    // Caixa de entrada (o filtro que a Caixa Unificada aplica a lista, contagens e conversa aberta),
    // mesmo para quem vê todos os canais.
    $caixa = new class extends CaixaUnificadaController {
        protected function canSeeAllChannels(): bool
        {
            return true;
        }

        public function filtrar($q, int $biz): void
        {
            $this->applyChannelAclFilter($q, $biz, 9);
        }
    };
    $q1 = Conversation::query()->withoutGlobalScopes()->where('business_id', 1);
    $caixa->filtrar($q1, 1);
    expect($q1->pluck('id')->all())->toBe([$cliente]);
    $q2 = Conversation::query()->withoutGlobalScopes()->where('business_id', 2);
    $caixa->filtrar($q2, 2);
    expect($q2->pluck('id')->all())->toBe([$clienteDa2]); // o mesmo número é cliente na empresa 2

    expect(NumerosInternos::conversaInterna(1, '+554899991234'))->toBeTrue()
        ->and(NumerosInternos::conversaInterna(1, '+123456789012345', '+5548999991234'))->toBeTrue()
        ->and(NumerosInternos::conversaInterna(2, '+554899991234'))->toBeFalse()
        ->and(NumerosInternos::conversaInterna(1, '+5548911112222'))->toBeFalse();

    // Robô de menu: responde ao cliente, nunca ao dono.
    config(['whatsapp.bot_menu.enabled' => true]);
    DB::table('whatsapp_bot_menus')->insert(['business_id' => 1, 'channel_id' => $canal1, 'ativo' => true, 'saudacao' => 'Olá!',
        'opcoes' => json_encode([['tecla' => '1', 'rotulo' => 'Financeiro', 'fila' => null, 'resposta' => null]]), 'pergunta_nome' => false,
        'created_at' => now(), 'updated_at' => now()]);
    $menu = app(MenuDeAtendimento::class);
    $menu->processar(waAvisoRecebida(1, $doDono));
    $menu->processar(waAvisoRecebida(1, $doDonoPorLid));
    expect(DB::table('whatsapp_bot_menu_sessoes')->where('business_id', 1)->count())->toBe(0);
    $menu->processar(waAvisoRecebida(1, $cliente));
    expect(DB::table('whatsapp_bot_menu_sessoes')->where('business_id', 1)->pluck('conversation_id')->all())->toBe([$cliente]);

    // As outras portas da caixa (endpoints do Inbox, app das lojas, disparo em massa) usam o mesmo filtro.
    foreach ([
        'Modules/Whatsapp/Http/Controllers/Admin/InboxController.php',
        'Modules/Whatsapp/Http/Controllers/Api/AppAtendimentoController.php',
        'Modules/Whatsapp/Http/Controllers/Admin/BroadcastController.php',
    ] as $arquivo) {
        expect((string) file_get_contents(base_path($arquivo)))->toContain('NumerosInternos::excluirDaConsulta(');
    }
});

it('UC-MOTOR-177 · celular do dono igual ao número do canal é recusado, e só o dono cadastrado recebe', function () {
    // O canal guarda o número sem o 9; o dono cadastrou com o 9: é o mesmo celular.
    waAvisoCanal(1, '+55 48 9999-1234');
    $canal = app(AvisaUsuarioWhatsapp::class);

    expect($canal->avisarUsuario(1, 7, 'texto com link', 'gravado'))->toBe(['enviado' => false, 'motivo' => 'mesmo_numero_do_canal'])
        ->and(app(CanalDoUsuarioWhatsapp::class)->situacao(1, 7))->toBe(['pronto' => false, 'motivo' => 'mesmo_numero_do_canal'])
        ->and(app(CanalDoUsuarioWhatsapp::class)->reservar(1, 7))->toBe(['pronto' => false, 'motivo' => 'mesmo_numero_do_canal'])
        ->and($this->notificador->envios)->toBe([])
        ->and(DB::table(NumerosInternos::TABELA)->count())->toBe(0);

    // Só o dono cadastrado (business.owner_id) e da própria empresa: nunca outro usuário, nunca cliente.
    expect($canal->avisarUsuario(1, 9, 'x', 'x')['motivo'])->toBe('nao_e_o_dono')
        ->and($canal->avisarUsuario(1, 8, 'x', 'x')['motivo'])->toBe('nao_e_o_dono')
        ->and($canal->avisarUsuario(2, 7, 'x', 'x')['motivo'])->toBe('nao_e_o_dono');

    // Sem canal na empresa 2: não sai. Com canal, sai com o celular do campo de reserva (contact_no).
    expect($canal->avisarUsuario(2, 8, 'x', 'x')['motivo'])->toBe('sem_canal');
    waAvisoCanal(2, '+55 48 3222-0000');
    expect($canal->avisarUsuario(2, 8, 'Novo e urgente: link', 'Novo e urgente: [link]'))->toBe(['enviado' => true, 'motivo' => null])
        ->and($this->notificador->envios[0]['businessId'])->toBe(2)
        ->and($this->notificador->envios[0]['celular'])->toBe('48988887777');

    // Sem celular no cadastro: não sai.
    DB::table('users')->where('id', 8)->update(['contact_no' => null]);
    expect($canal->avisarUsuario(2, 8, 'x', 'x')['motivo'])->toBe('sem_celular')
        ->and($this->notificador->envios)->toHaveCount(1);

    // A tela traduz o motivo na frase do dono.
    expect(\Modules\Forja\Http\Controllers\Motor\MotorController::motivoDoCanal('mesmo_numero_do_canal'))
        ->toBe('o celular do dono precisa ser diferente do número do canal');
    expect(NumerosInternos::mesmoNumero('+55 48 99999-1234', '554899991234'))->toBeTrue()
        ->and(NumerosInternos::mesmoNumero('48999991234', '48999991235'))->toBeFalse();
});

it('UC-MOTOR-176 · mensagem do dono vai à Forja pelo contrato, com o texto; a de cliente, mesmo com código, não', function () {
    $canal1 = waAvisoCanal(1, '+55 48 3333-0000');
    $canal2 = waAvisoCanal(2, '+55 48 3222-0000');
    $doDono = waAvisoConversa(1, $canal1, '+5548999991234');
    $cliente = waAvisoConversa(1, $canal1, '+5548911112222');
    $mesmoNumeroNa2 = waAvisoConversa(2, $canal2, '+5548999991234');
    expect(app(CanalDoUsuarioWhatsapp::class)->reservar(1, 7))->toBe(['pronto' => true, 'motivo' => null])
        ->and($this->notificador->envios)->toBe([]); // reservar não manda nada

    $recebe = new class implements RecebeMensagemDoDono {
        /** @var list<array{int, int, string}> */
        public array $chamadas = [];

        public function mensagemDoDono(int $businessId, int $userId, string $texto = '', ?string $mensagemId = null): void
        {
            $this->chamadas[] = [$businessId, $userId, $texto];
        }
    };
    app()->instance(RecebeMensagemDoDono::class, $recebe);
    $ouvinte = new ResponderAoDonoComLink();

    $ouvinte->handle(new OmnichannelMessageReceived(waAvisoRecebida(1, $doDono, '  aprova X7K9 ')));
    // O cliente (e o mesmo número em outra empresa) mandando um código não chega à Forja (UC-MOTOR-379).
    $ouvinte->handle(new OmnichannelMessageReceived(waAvisoRecebida(1, $cliente, 'X7K9')));
    $ouvinte->handle(new OmnichannelMessageReceived(waAvisoRecebida(2, $mesmoNumeroNa2, 'X7K9')));
    expect($recebe->chamadas)->toBe([[1, 7, 'aprova X7K9']]);

    // Mensagem antiga ou que saiu da empresa não conta.
    $velha = waAvisoRecebida(1, $doDono);
    $velha->forceFill(['created_at' => now()->subHour()]);
    $saiu = waAvisoRecebida(1, $doDono);
    $saiu->forceFill(['direction' => Message::DIRECTION_OUTBOUND]);
    $ouvinte->handle(new OmnichannelMessageReceived($velha));
    $ouvinte->handle(new OmnichannelMessageReceived($saiu));
    expect($recebe->chamadas)->toHaveCount(1);
});

it('UC-MOTOR-178 · sem celular, o canal acha o que o sistema já sabe do dono e o dono só confirma; nunca troca um celular que funciona', function () {
    waAvisoCanal(2, '+55 48 98888-0000');
    $contrato = app(CanalDoUsuarioWhatsapp::class);
    DB::table('users')->where('id', 8)->update(['contact_no' => null, 'alt_number' => '48 3333-4444', 'family_number' => '48 99555-6666']);
    DB::table('business_locations')->insert([
        ['business_id' => 2, 'mobile' => '(48) 98888-0000', 'alternate_number' => '48 3222-1111'], // o do canal e um fixo: não servem
        ['business_id' => 2, 'mobile' => '48 99777-5555', 'alternate_number' => null],
        ['business_id' => 1, 'mobile' => '48 99666-0000', 'alternate_number' => null], // de outra empresa
    ]);

    // O número da família e o fixo do cadastro não servem; o celular da loja serve. Só para o dono.
    expect($contrato->situacao(2, 8)['motivo'])->toBe('sem_celular')
        ->and($contrato->celularSugerido(2, 8))->toBe('48 99777-5555')
        ->and($contrato->celularSugerido(2, 7))->toBeNull()
        ->and($contrato->celularSugerido(1, 9))->toBeNull();
    // O outro número do cadastro do próprio dono vem antes do da loja.
    DB::table('users')->where('id', 8)->update(['alt_number' => '48 99111-2222']);
    expect($contrato->celularSugerido(2, 8))->toBe('48 99111-2222');
    DB::table('users')->where('id', 8)->update(['alt_number' => null]);
    // Quem já tem celular que serve recebe o próprio.
    expect($contrato->celularSugerido(1, 7))->toBe('(48) 99999-1234');

    // Confirmar: número ruim ou o do canal é recusado e nada é gravado.
    expect($contrato->confirmarCelular(2, 8, '123'))->toBe(['pronto' => false, 'motivo' => 'celular_invalido'])
        ->and($contrato->confirmarCelular(2, 8, '(48) 98888-0000'))->toBe(['pronto' => false, 'motivo' => 'mesmo_numero_do_canal'])
        ->and(DB::table('users')->where('id', 8)->value('contact_number'))->toBeNull();

    // Confirmado: vai para o cadastro do dono, vira número interno da empresa 2 e nada é mandado.
    expect($contrato->confirmarCelular(2, 8, '48 99777-5555'))->toBe(['pronto' => true, 'motivo' => null])
        ->and(trim((string) DB::table('users')->where('id', 8)->value('contact_number')))->toBe('48 99777-5555')
        ->and(DB::table(NumerosInternos::TABELA)->where('business_id', 2)->count())->toBeGreaterThan(0)
        ->and(DB::table(NumerosInternos::TABELA)->where('business_id', 1)->count())->toBe(0)
        ->and($this->notificador->envios)->toBe([]);

    // Celular que já funciona nunca é trocado; quem não é o dono não grava nada.
    expect($contrato->confirmarCelular(2, 8, '48 99000-0000')['pronto'])->toBeTrue()
        ->and(trim((string) DB::table('users')->where('id', 8)->value('contact_number')))->toBe('48 99777-5555')
        ->and($contrato->confirmarCelular(1, 9, '48 99000-0000'))->toBe(['pronto' => false, 'motivo' => 'nao_e_o_dono'])
        ->and(trim((string) DB::table('users')->where('id', 9)->value('contact_number')))->toBe('48977776666');
});

it('UC-MOTOR-204 · o recado aprovado vai ao funcionário da própria empresa pelo canal dela, sem virar número interno', function () {
    waAvisoCanal(1, '+55 48 3333-0000');
    $canal = app(AvisaFuncionarioWhatsapp::class);
    expect($canal)->toBeInstanceOf(AvisoAoFuncionarioPeloNotificador::class);

    expect($canal->avisarFuncionario(1, 9, 'Oi, Atendente. A OS 77 ficou pronta.'))->toBe(['enviado' => true, 'motivo' => null])
        ->and($this->notificador->envios)->toHaveCount(1)
        ->and($this->notificador->envios[0]['businessId'])->toBe(1)
        ->and($this->notificador->envios[0]['celular'])->toBe('48977776666')
        ->and($this->notificador->envios[0]['texto'])->toBe('Oi, Atendente. A OS 77 ficou pronta.')
        ->and($this->notificador->envios[0]['rotulo'])->toBe('Atendente')
        // A resposta do funcionário chega à caixa da empresa: o número não é reservado.
        ->and(DB::table(NumerosInternos::TABELA)->count())->toBe(0);

    // Usuário de outra empresa nunca recebe por esta.
    expect($canal->avisarFuncionario(2, 9, 'x')['motivo'])->toBe('usuario_de_outra_empresa')
        ->and($canal->avisarFuncionario(1, 8, 'x')['motivo'])->toBe('usuario_de_outra_empresa');

    // Celular igual ao número do canal (com ou sem o 9) e cadastro sem celular: não sai.
    waAvisoCanal(2, '+55 48 8888-7777');
    expect($canal->avisarFuncionario(2, 8, 'x')['motivo'])->toBe('mesmo_numero_do_canal');
    DB::table('users')->where('id', 9)->update(['contact_number' => null]);
    expect($canal->avisarFuncionario(1, 9, 'x')['motivo'])->toBe('sem_celular')
        ->and($this->notificador->envios)->toHaveCount(1);
});
