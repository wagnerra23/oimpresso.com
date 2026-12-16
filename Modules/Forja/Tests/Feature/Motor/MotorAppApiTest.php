<?php

declare(strict_types=1);

use App\Tenancy\ContextoEmpresa;
use App\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\DecisaoDoDono;

uses(Tests\TestCase::class);

/**
 * Decisões da Jana no app das lojas: GET /api/app/motor/cartoes e POST /api/app/motor/{id}/decidir.
 *
 * - Só o dono da empresa (mesma DonoDaEmpresa do link do celular); os outros recebem 403.
 * - A lista e o cartão são os da tela do celular; aprovar passa pela mesma DecisaoDoDono, pelo hash
 *   do texto que o dono viu, e o recibo leva origem celular.
 * - Tier 0: a empresa vem do usuário do token; tarefa de outra empresa = 404 e não muda nada.
 *
 * Duas empresas fictícias, 98 e 99 (ADR 0358). Donos: usuário 7 na 98 e 8 na 99 (dublê de
 * DonoDaEmpresa: a lane sqlite não tem as tabelas de papéis). Era-sqlite: tabelas sintéticas.
 * Casos em Resources/js/Pages/Forja/Motor/Celular.casos.md (UC-MOTOR-450..454, 460..461).
 *
 * @covers-us US-FORJA-013
 */
const APPMOTOR_BIZ = 98;
const APPMOTOR_OUTRA = 99;

function appMotorMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');

    return [
        require $dir.'2026_12_12_100000_create_forja_motor_tables.php',
        require $dir.'2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        require $dir.'2026_12_12_300000_motor_fase3_execucao.php',
        require $dir.'2026_12_12_330000_motor_fase4_regras_do_dono.php',
        require $dir.'2026_12_12_510000_motor_fase4_aviso_dono_celular.php',
        require $dir.'2026_12_12_600000_motor_avisos_whatsapp_do_dono.php',
        require $dir.'2026_12_13_100000_forja_motor_desfazer_aprovacao.php',
    ];
}

function appMotorDerrubar(): void
{
    foreach (array_reverse(appMotorMigrations()) as $m) {
        $m->down();
    }
    foreach (['fin_titulos', 'fin_titulo_baixas', 'fin_titulo_lembretes', 'contacts', 'business', 'transactions', 'jana_acao_aprovacoes'] as $t) {
        Schema::dropIfExists($t);
    }
}

function appMotorMontar(): void
{
    appMotorDerrubar();
    foreach (appMotorMigrations() as $m) {
        $m->up();
    }
    Schema::create('business', function ($t) {
        $t->increments('id');
        $t->string('name');
        $t->unsignedInteger('owner_id')->nullable();
        $t->string('time_zone')->nullable();
    });
    Schema::create('contacts', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->string('mobile')->nullable();
        $t->boolean('whatsapp_consent')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('fin_titulos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('numero', 20)->nullable();
        $t->string('tipo');
        $t->string('status');
        $t->unsignedInteger('cliente_id')->nullable();
        $t->string('cliente_descricao')->nullable();
        $t->decimal('valor_aberto', 14, 2)->default(0);
        $t->date('vencimento');
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('fin_titulo_baixas', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('titulo_id');
        $t->decimal('valor_baixa', 14, 2);
        $t->date('data_baixa');
        $t->unsignedBigInteger('estorno_de_id')->nullable();
    });
    Schema::create('transactions', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('contact_id')->nullable();
        $t->string('type');
        $t->string('status');
        $t->decimal('final_total', 14, 2)->default(0);
        $t->dateTime('transaction_date')->nullable();
    });
    Schema::create('jana_acao_aprovacoes', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->string('acao_key', 64);
        $t->string('status', 16)->default('aprovada');
        $t->text('previa');
        $t->json('contexto')->nullable();
        $t->timestamp('aprovada_em')->nullable();
        $t->timestamps();
    });
}

/** Dono 7 na 98 e dono 8 na 99. */
function appMotorDonos(): DonoDaEmpresa
{
    return new class extends DonoDaEmpresa {
        public function confere(int $businessId, int $userId): bool
        {
            return ([APPMOTOR_BIZ => 7, APPMOTOR_OUTRA => 8][$businessId] ?? null) === $userId;
        }

        public function doNegocio(int $businessId): ?int
        {
            return [APPMOTOR_BIZ => 7, APPMOTOR_OUTRA => 8][$businessId] ?? null;
        }
    };
}

/** O usuário do token, sem tocar na tabela users (a lane sqlite não a tem). */
function appMotorComo(int $userId, int $biz): void
{
    $user = new User();
    $user->forceFill(['id' => $userId, 'business_id' => $biz]);
    $user->exists = true;
    Passport::actingAs($user, [], 'api');
}

/** @param  array<string, mixed>  $extra */
function appMotorTarefa(int $biz, int $cliente, array $titulos, array $extra = []): Tarefa
{
    return Tarefa::query()->create(array_merge([
        'business_id'  => $biz,
        'ciclo_data'   => '2026-12-14',
        'objetivo'     => 'caixa',
        'acao_tipo'    => 'cobrar_cliente',
        'acao_chave'   => 'cobrar_cliente:teste',
        'chave'        => 'cliente:'.$cliente,
        'titulo'       => 'Cobrar cliente '.$cliente,
        'explicacao'   => ['cliente' => 'Cliente '.$cliente, 'cliente_id' => $cliente, 'titulos' => $titulos],
        'rs_em_jogo'   => array_sum($titulos),
        'chance'       => 0.5,
        'urgencia'     => 1.0,
        'minutos_dono' => 3,
        'risco'        => 0.1,
        'pontuacao'    => 150.0,
        'grupo'        => Tarefa::GRUPO_TRATADO,
        'aviso'        => 'resumo',
        'status'       => Tarefa::PROPOSTA,
    ], $extra));
}

/** @return array<string, mixed> */
function appMotorRecibo(Tarefa $t): array
{
    $r = DB::table('jana_acao_aprovacoes')->where('id', $t->refresh()->aprovacao_id)->first();

    return $r === null ? [] : ['user_id' => (int) $r->user_id, 'previa' => (string) $r->previa, 'contexto' => json_decode((string) $r->contexto, true)];
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    // O guard `api` do Passport precisa das chaves mesmo com Passport::actingAs.
    if (! file_exists(storage_path('oauth-public.key'))) {
        Artisan::call('passport:keys', ['--force' => true]);
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC')->setTimezone((string) config('app.timezone')));
    config([
        'projectmgmt.motor.envio_cliente'       => true,
        'projectmgmt.motor.envio_cliente_acoes' => ['cobrar_cliente', 'lembrar_antes_vencimento'],
        'projectmgmt.motor.controle_percent'    => 0,
        'projectmgmt.motor.aviso_dono_celular'  => false,
        'financeiro.link_pagamento.enabled'     => false,
    ]);
    $this->withoutMiddleware(ThrottleRequests::class);
    appMotorMontar();
    app()->instance(DonoDaEmpresa::class, appMotorDonos());

    DB::table('business')->insert([
        ['id' => APPMOTOR_BIZ, 'name' => 'Gráfica Teste', 'owner_id' => 7],
        ['id' => APPMOTOR_OUTRA, 'name' => 'Gráfica Adversária', 'owner_id' => 8],
    ]);
    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => APPMOTOR_BIZ, 'name' => 'Ana Souza', 'mobile' => '(48) 99999-1234', 'whatsapp_consent' => null, 'deleted_at' => null],
        ['id' => 20, 'business_id' => APPMOTOR_OUTRA, 'name' => 'Cliente da Outra', 'mobile' => '48977776666', 'whatsapp_consent' => null, 'deleted_at' => null],
    ]);
    DB::table('fin_titulos')->insert([
        ['id' => 1, 'business_id' => APPMOTOR_BIZ, 'numero' => 'R-101', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 10, 'valor_aberto' => 3000.00, 'vencimento' => '2026-11-20', 'deleted_at' => null],
        ['id' => 2, 'business_id' => APPMOTOR_BIZ, 'numero' => 'R-102', 'tipo' => 'receber', 'status' => 'parcial', 'cliente_id' => 10, 'valor_aberto' => 500.00, 'vencimento' => '2026-12-01', 'deleted_at' => null],
        ['id' => 3, 'business_id' => APPMOTOR_OUTRA, 'numero' => 'R-900', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 20, 'valor_aberto' => 7000.00, 'vencimento' => '2026-11-01', 'deleted_at' => null],
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') !== 'sqlite') {
        return;
    }
    appMotorDerrubar();
});

it('UC-MOTOR-450 · o dono recebe só os cartões da empresa dele, com a mensagem pronta e os registros ligados', function () {
    $t = appMotorTarefa(APPMOTOR_BIZ, 10, [1 => 3000.0, 2 => 500.0]);
    appMotorTarefa(APPMOTOR_BIZ, 10, [1 => 3000.0], ['aviso' => 'lista', 'chave' => 'cliente:10:b', 'pontuacao' => 10.0]);
    appMotorTarefa(APPMOTOR_OUTRA, 20, [3 => 7000.0]);
    appMotorComo(7, APPMOTOR_BIZ);

    $r = $this->getJson('/api/app/motor/cartoes')->assertOk();

    expect($r->json('total'))->toBe(2)
        ->and($r->json('hoje'))->toBe(1)
        ->and($r->json('hora_resumo'))->toMatch('/^\d{2}:\d{2}$/')
        ->and($r->json('cartoes.0.id'))->toBe((int) $t->id)
        ->and($r->json('cartoes.0.mensagem.status'))->toBe('pronto')
        ->and($r->json('cartoes.0.mensagem.destinatario.celular'))->toBe('(••) •••••-1234')
        ->and(array_column($r->json('cartoes.0.ligadas'), 'tipo'))->toContain('cliente', 'titulo')
        ->and(collect($r->json('cartoes'))->pluck('cliente_id')->unique()->values()->all())->toBe([10]);
});

it('UC-MOTOR-451 · quem não é dono recebe 403 nas duas rotas e nada muda', function () {
    $t = appMotorTarefa(APPMOTOR_BIZ, 10, [1 => 3000.0]);
    appMotorComo(55, APPMOTOR_BIZ);

    $this->getJson('/api/app/motor/cartoes')->assertForbidden()->assertJsonPath('erro', 'sem_permissao');
    $this->postJson('/api/app/motor/'.$t->id.'/decidir', ['decisao' => 'parquear'])->assertForbidden();

    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA);
});

it('UC-MOTOR-452 · aprovar pelo app usa o hash do texto visto e grava o recibo com origem celular', function () {
    $t = appMotorTarefa(APPMOTOR_BIZ, 10, [1 => 3000.0, 2 => 500.0]);
    appMotorComo(7, APPMOTOR_BIZ);
    $mensagem = $this->getJson('/api/app/motor/cartoes')->json('cartoes.0.mensagem');
    $esperado = app(ContextoEmpresa::class)->comEmpresa(APPMOTOR_BIZ, fn () => app(ExecutorDeAcoes::class)->acao('cobrar_cliente')->preparar(APPMOTOR_BIZ, $t));
    expect($mensagem['hash'])->toBe($esperado['hash']);

    $this->postJson('/api/app/motor/'.$t->id.'/decidir', ['decisao' => 'aprovar', 'preparado_hash' => $mensagem['hash']])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('status', Tarefa::APROVADA);

    $recibo = appMotorRecibo($t);
    expect($t->refresh()->status)->toBe(Tarefa::APROVADA)
        ->and((int) $t->decidida_por)->toBe(7)
        ->and($recibo['previa'])->toBe($mensagem['texto'])
        ->and($recibo['contexto']['preparado_hash'])->toBe($mensagem['hash'])
        ->and($recibo['contexto']['origem'])->toBe(DecisaoDoDono::ORIGEM_CELULAR);
});

it('UC-MOTOR-453 · aprovar sem o hash ou com hash velho volta 422 e não aprova', function () {
    $t = appMotorTarefa(APPMOTOR_BIZ, 10, [1 => 3000.0]);
    appMotorComo(7, APPMOTOR_BIZ);

    $this->postJson('/api/app/motor/'.$t->id.'/decidir', ['decisao' => 'aprovar', 'preparado_hash' => str_repeat('a', 64)])
        ->assertStatus(422)
        ->assertJsonPath('erro', 'decisao');
    $this->postJson('/api/app/motor/'.$t->id.'/decidir', ['decisao' => 'talvez'])
        ->assertStatus(422)
        ->assertJsonPath('erro', 'validacao');

    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA);
});

it('UC-MOTOR-454 · o dono de outra empresa não decide a tarefa desta: 404 e nada muda', function () {
    $t = appMotorTarefa(APPMOTOR_BIZ, 10, [1 => 3000.0]);
    appMotorComo(8, APPMOTOR_OUTRA);

    $this->postJson('/api/app/motor/'.$t->id.'/decidir', ['decisao' => 'recusar', 'motivo_tipo' => array_key_first(DecisaoDoDono::MOTIVOS)])
        ->assertNotFound();
    expect($this->getJson('/api/app/motor/cartoes')->json('cartoes'))->toBe([]);

    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA);
});

it('UC-MOTOR-460 · o histórico traz o que o dono decidiu, com o estado de cada uma, e 30 dias só quando pede', function () {
    $aprovada = appMotorTarefa(APPMOTOR_BIZ, 10, [1 => 3000.0]);
    appMotorComo(7, APPMOTOR_BIZ);
    $hash = $this->getJson('/api/app/motor/cartoes')->json('cartoes.0.mensagem.hash');
    $this->postJson('/api/app/motor/'.$aprovada->id.'/decidir', ['decisao' => 'aprovar', 'preparado_hash' => $hash])->assertOk();
    $antiga = appMotorTarefa(APPMOTOR_BIZ, 11, [2 => 500.0], [
        'chave' => 'cliente:11', 'status' => Tarefa::RECUSADA, 'decidida_em' => now()->subDays(12), 'motivo' => 'Já falei com ele',
    ]);
    appMotorTarefa(APPMOTOR_BIZ, 12, [], ['chave' => 'cliente:12']); // ainda proposta: não entra
    appMotorTarefa(APPMOTOR_OUTRA, 20, [], ['status' => Tarefa::APROVADA, 'decidida_em' => now()]); // outra empresa

    $r = $this->getJson('/api/app/motor/historico')->assertOk()->assertJsonPath('dias', 7);
    expect(array_column($r->json('decisoes'), 'id'))->toBe([(int) $aprovada->id])
        ->and($r->json('decisoes.0.status'))->toBe(Tarefa::APROVADA)
        ->and($r->json('decisoes.0.estado.chave'))->toBeString()->not->toBe('');

    $r30 = $this->getJson('/api/app/motor/historico?dias=30')->assertOk()->assertJsonPath('dias', 30);
    expect(array_column($r30->json('decisoes'), 'id'))->toBe([(int) $aprovada->id, (int) $antiga->id])
        ->and($r30->json('decisoes.1.estado.chave'))->toBe('recusada');

    appMotorComo(8, APPMOTOR_OUTRA);
    expect(array_column($this->getJson('/api/app/motor/historico')->json('decisoes'), 'id'))->not->toContain((int) $aprovada->id);
});

it('UC-MOTOR-461 · desfazer pelo app na janela volta o cartão a proposta; de outra empresa é 404 e quem não é dono 403', function () {
    config(['projectmgmt.motor.desfazer_minutos' => 5]);
    $t = appMotorTarefa(APPMOTOR_BIZ, 10, [1 => 3000.0]);
    appMotorComo(7, APPMOTOR_BIZ);
    $hash = $this->getJson('/api/app/motor/cartoes')->json('cartoes.0.mensagem.hash');
    $resp = $this->postJson('/api/app/motor/'.$t->id.'/decidir', ['decisao' => 'aprovar', 'preparado_hash' => $hash])->assertOk();
    expect($t->refresh()->desfazer_ate)->not->toBeNull()
        ->and($resp->json('desfazer_ate'))->toBe($t->desfazer_ate->toIso8601String());

    appMotorComo(8, APPMOTOR_OUTRA);
    $this->postJson('/api/app/motor/'.$t->id.'/desfazer')->assertNotFound();
    appMotorComo(9, APPMOTOR_BIZ);
    $this->postJson('/api/app/motor/'.$t->id.'/desfazer')->assertForbidden()->assertJsonPath('erro', 'sem_permissao');
    expect($t->refresh()->status)->toBe(Tarefa::APROVADA);

    appMotorComo(7, APPMOTOR_BIZ);
    $this->postJson('/api/app/motor/'.$t->id.'/desfazer')->assertOk()->assertJsonPath('ok', true);
    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA);
    // Fora da janela: 422 com a frase da regra.
    $this->postJson('/api/app/motor/'.$t->id.'/desfazer')->assertStatus(422)->assertJsonPath('erro', 'decisao');
});

it('UC-MOTOR-462 · mandar depois: a hora escolhida vira o fim da janela, nada sai antes e dá para desfazer até lá', function () {
    config(['projectmgmt.motor.desfazer_minutos' => 5]);
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC')->setTimezone((string) config('app.timezone'))); // seg 10:00 em Brasília
    $t = appMotorTarefa(APPMOTOR_BIZ, 10, [1 => 3000.0]);
    appMotorComo(7, APPMOTOR_BIZ);
    $hash = $this->getJson('/api/app/motor/cartoes')->json('cartoes.0.mensagem.hash');
    $amanha9h = '2026-12-15T09:00:00-03:00';

    $r = $this->postJson('/api/app/motor/'.$t->id.'/decidir', ['decisao' => 'aprovar', 'preparado_hash' => $hash, 'enviar_em' => $amanha9h])->assertOk();

    // O "agora" fixo fica no fuso do app (como no resto do arquivo): o Carbon lê a coluna no fuso do
    // agora fixado. Compara o instante em UTC; se falhar, a mensagem mostra as duas horas.
    expect($t->refresh()->desfazer_ate->copy()->utc()->toIso8601String())->toBe(Carbon::parse($amanha9h)->utc()->toIso8601String())
        ->and($r->json('desfazer_ate'))->toBe($t->desfazer_ate->toIso8601String());
    $recibo = DB::table('jana_acao_aprovacoes')->where('business_id', APPMOTOR_BIZ)->where('id', $t->aprovacao_id)->value('contexto');
    expect(Carbon::parse((string) (json_decode((string) $recibo, true)['enviar_em'] ?? ''))->equalTo(Carbon::parse($amanha9h)))->toBeTrue();

    // Antes da hora: o executor não roda (na janela) e o dono ainda desfaz.
    Carbon::setTestNow(Carbon::parse('2026-12-15 11:30:00', 'UTC')->setTimezone((string) config('app.timezone'))); // 08:30 em Brasília
    $exec = app(ContextoEmpresa::class)->comEmpresa(APPMOTOR_BIZ, fn () => app(ExecutorDeAcoes::class)->executar(APPMOTOR_BIZ, $t->refresh(), 7));
    expect($exec['status'])->toBe(ExecutorDeAcoes::NA_JANELA)->and($t->refresh()->executada_em)->toBeNull();
    $this->postJson('/api/app/motor/'.$t->id.'/desfazer')->assertOk();
    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA);
    Carbon::setTestNow();
});

it('UC-MOTOR-462 · mandar depois recusa hora passada, mais de 7 dias e decisão que não é aprovar — e nada muda', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC')->setTimezone((string) config('app.timezone')));
    $t = appMotorTarefa(APPMOTOR_BIZ, 10, [1 => 3000.0]);
    appMotorComo(7, APPMOTOR_BIZ);
    $hash = $this->getJson('/api/app/motor/cartoes')->json('cartoes.0.mensagem.hash');

    foreach (['2026-12-14T09:00:00-03:00', '2026-12-22T09:00:00-03:00'] as $quando) {
        $this->postJson('/api/app/motor/'.$t->id.'/decidir', ['decisao' => 'aprovar', 'preparado_hash' => $hash, 'enviar_em' => $quando])
            ->assertStatus(422)->assertJsonPath('erro', 'decisao');
    }
    $this->postJson('/api/app/motor/'.$t->id.'/decidir', ['decisao' => 'parquear', 'enviar_em' => '2026-12-15T09:00:00-03:00'])
        ->assertStatus(422)->assertJsonPath('erro', 'decisao');
    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA)->and($t->desfazer_ate)->toBeNull();
    Carbon::setTestNow();
});
