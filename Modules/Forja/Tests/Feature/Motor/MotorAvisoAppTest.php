<?php

declare(strict_types=1);

use App\Contracts\Notificacao\PushNoApp;
use App\Tenancy\ContextoEmpresa;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoApp;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;

uses(Tests\TestCase::class);

/**
 * A Jana fala primeiro: push no app do dono (pedido [W] 2026-12-15, D17 do app).
 *
 * - Resumo da manhã na hora do resumo, uma vez por dia, sem valor em reais (aparece na tela bloqueada).
 * - Decisão urgente nova vai uma vez só ao app, dentro da faixa 09h–22h; toque abre a Jana (`url=/jana`).
 * - Não depende da chave do WhatsApp; precisa do motor ligado e do dono com aparelho.
 * - Rota do app registra o aparelho de qualquer usuário, com empresa e usuário do token (Tier 0).
 *
 * O push é FALSO (dublê de PushNoApp): nada sai. Empresas fictícias 98 e 99 (ADR 0358); donos 7 na 98
 * e 8 na 99 (dublê de DonoDaEmpresa). Era-sqlite: tabelas sintéticas.
 * Casos em Resources/js/Pages/Forja/Motor/Celular.casos.md (UC-MOTOR-455..459).
 */
const AVAPP_BIZ = 98;
const AVAPP_OUTRA = 99;

function avappMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');

    return [
        require $dir.'2026_12_12_100000_create_forja_motor_tables.php',
        require $dir.'2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        require $dir.'2026_12_12_300000_motor_fase3_execucao.php',
        require $dir.'2026_12_12_510000_motor_fase4_aviso_dono_celular.php',
        require $dir.'2026_12_12_600000_motor_avisos_whatsapp_do_dono.php',
    ];
}

function avappDerrubar(): void
{
    foreach (array_reverse(avappMigrations()) as $m) {
        $m->down();
    }
    Schema::dropIfExists('business');
}

/** Push falso: guarda o que seria mandado; aparelho por [biz, user]. */
function avappPush(array $comAparelho = [[AVAPP_BIZ, 7]]): object
{
    return new class($comAparelho) implements PushNoApp {
        public array $enviados = [];

        public array $registrados = [];

        public function __construct(private array $comAparelho) {}

        public function registrar(int $businessId, int $userId, string $token, string $plataforma): void
        {
            $this->registrados[] = [$businessId, $userId, $token, $plataforma];
        }

        public function desativar(int $businessId, int $userId, string $token): int
        {
            return 1;
        }

        public function temAparelho(int $businessId, int $userId): bool
        {
            return in_array([$businessId, $userId], $this->comAparelho, true);
        }

        public function enviar(int $businessId, int $userId, string $titulo, string $corpo, array $dados = []): array
        {
            $this->enviados[] = compact('businessId', 'userId', 'titulo', 'corpo', 'dados');

            return ['enviados' => 1, 'motivo' => null];
        }
    };
}

/** @param  array<string, mixed>  $extra */
function avappTarefa(int $biz, string $titulo, array $extra = []): Tarefa
{
    return Tarefa::query()->create(array_merge([
        'business_id' => $biz, 'ciclo_data' => '2026-12-14', 'objetivo' => 'caixa',
        'acao_tipo' => 'cobrar_cliente', 'acao_chave' => 'cobrar_cliente:teste', 'chave' => 'cliente:'.md5($titulo),
        'titulo' => $titulo, 'explicacao' => ['cliente' => $titulo], 'rs_em_jogo' => 3500.0, 'chance' => 0.5,
        'urgencia' => 1.0, 'minutos_dono' => 3, 'risco' => 0.1, 'pontuacao' => 150.0,
        'grupo' => Tarefa::GRUPO_TRATADO, 'aviso' => 'lista', 'status' => Tarefa::PROPOSTA,
    ], $extra));
}

function avapp(): AvisoAoDonoNoApp
{
    return app(AvisoAoDonoNoApp::class);
}

function avappEm(string $quando): CarbonImmutable
{
    return CarbonImmutable::parse($quando, 'America/Sao_Paulo');
}

function avappNa(int $biz, callable $fn): mixed
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, $fn);
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC'));
    config([
        'projectmgmt.motor.aviso_dono_app' => true,
        'projectmgmt.motor.aviso_dono_horario' => ['dias' => [1, 2, 3, 4, 5, 6, 7], 'de' => '09:00', 'ate' => '22:00'],
        'projectmgmt.motor.aviso_dono_checkin_horas' => 3,
        'projectmgmt.motor.aviso_dono_resumo_janela_horas' => 3,
    ]);
    avappDerrubar();
    foreach (avappMigrations() as $m) {
        $m->up();
    }
    Schema::create('business', function ($t) {
        $t->increments('id');
        $t->string('name');
        $t->unsignedInteger('owner_id')->nullable();
        $t->string('time_zone')->nullable();
    });
    DB::table('business')->insert([
        ['id' => AVAPP_BIZ, 'name' => 'Empresa 98', 'owner_id' => 7, 'time_zone' => 'America/Sao_Paulo'],
        ['id' => AVAPP_OUTRA, 'name' => 'Empresa 99', 'owner_id' => 8, 'time_zone' => 'America/Sao_Paulo'],
    ]);
    app()->instance(DonoDaEmpresa::class, new class extends DonoDaEmpresa {
        public function confere(int $businessId, int $userId): bool
        {
            return ([AVAPP_BIZ => 7, AVAPP_OUTRA => 8][$businessId] ?? null) === $userId;
        }

        public function doNegocio(int $businessId): ?int
        {
            return [AVAPP_BIZ => 7, AVAPP_OUTRA => 8][$businessId] ?? null;
        }
    });
    // Motor ligado nas duas; WhatsApp DESLIGADO (o app não depende dele).
    foreach ([AVAPP_BIZ, AVAPP_OUTRA] as $biz) {
        Politica::query()->updateOrCreate(['business_id' => $biz], ['ligado' => true, 'resumo_whatsapp' => false, 'hora_resumo' => '07:30']);
    }
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') === 'sqlite') {
        avappDerrubar();
    }
});

it('UC-MOTOR-455 · resumo da manhã no app na hora do resumo, uma vez por dia, sem valor e abrindo a Jana', function () {
    $push = avappPush();
    app()->instance(PushNoApp::class, $push);
    avappTarefa(AVAPP_BIZ, 'Cobrar Ana Souza', ['aviso' => 'imediato', 'pontuacao' => 90.0]);
    avappTarefa(AVAPP_BIZ, 'Repor papel couché', ['acao_tipo' => 'repor_estoque', 'acao_chave' => 'repor_estoque:t']);

    expect(avappNa(AVAPP_BIZ, fn () => avapp()->resumoDaManha(AVAPP_BIZ, avappEm('2026-12-14 07:29')))['status'])->toBe('fora_do_horario');
    $r = avappNa(AVAPP_BIZ, fn () => avapp()->resumoDaManha(AVAPP_BIZ, avappEm('2026-12-14 07:30')));
    expect($r['status'])->toBe('avisado')->and($r['quantidade'])->toBe(2);
    expect($push->enviados)->toHaveCount(1);
    $e = $push->enviados[0];
    expect($e['businessId'])->toBe(AVAPP_BIZ)->and($e['userId'])->toBe(7)
        ->and($e['titulo'])->toBe('Jana')
        ->and($e['corpo'])->toBe('Bom dia! 2 coisas precisam de você hoje. Primeiro: Cobrar Ana Souza.')
        ->and($e['corpo'])->not->toContain('R$')
        ->and($e['dados'])->toBe(['url' => '/jana']);

    expect(avappNa(AVAPP_BIZ, fn () => avapp()->resumoDaManha(AVAPP_BIZ, avappEm('2026-12-14 08:15')))['status'])->toBe('ja_avisado')
        ->and($push->enviados)->toHaveCount(1);
});

it('UC-MOTOR-456 · decisão urgente nova vai uma vez só ao app, e o que foi no resumo não repete', function () {
    $push = avappPush();
    app()->instance(PushNoApp::class, $push);
    avappTarefa(AVAPP_BIZ, 'Cobrar Ana Souza', ['aviso' => 'imediato']);
    avappTarefa(AVAPP_BIZ, 'Cobrar comum');

    $r = avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 10:05')));
    expect($r['status'])->toBe('avisado')
        ->and($push->enviados[0]['corpo'])->toBe('Nova decisão: Cobrar Ana Souza. Toque para ver.');
    // Rodada seguinte: nada novo.
    expect(avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 10:20')))['status'])->toBe('nada_novo');

    // Outra urgente nasce: vai, e só ela.
    avappTarefa(AVAPP_BIZ, 'Nota rejeitada', ['aviso' => 'imediato', 'acao_tipo' => 'nfe', 'acao_chave' => 'nfe:t']);
    avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 10:35')));
    expect($push->enviados)->toHaveCount(2)->and($push->enviados[1]['corpo'])->toBe('Nova decisão: Nota rejeitada. Toque para ver.');

    // Fora da faixa 09h–22h, nada.
    avappTarefa(AVAPP_BIZ, 'Urgente da noite', ['aviso' => 'imediato', 'acao_chave' => 'cobrar_cliente:noite']);
    expect(avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 23:10')))['status'])->toBe('fora_do_horario');
});

it('UC-MOTOR-457 · sem aparelho, com o motor desligado ou com a chave do sistema desligada, nada sai e nada é gravado', function () {
    $push = avappPush([]); // ninguém tem o app com aviso
    app()->instance(PushNoApp::class, $push);
    avappTarefa(AVAPP_BIZ, 'Cobrar Ana Souza', ['aviso' => 'imediato']);

    expect(avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 10:05')))['status'])->toBe('sem_aparelho');
    expect(DB::table('forja_motor_avisos_dono')->count())->toBe(0);

    app()->instance(PushNoApp::class, avappPush());
    Politica::query()->where('business_id', AVAPP_BIZ)->update(['ligado' => false]);
    expect(avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 10:05')))['status'])->toBe('motor_desligado');

    Politica::query()->where('business_id', AVAPP_BIZ)->update(['ligado' => true]);
    config(['projectmgmt.motor.aviso_dono_app' => false]);
    expect(avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 10:05')))['status'])->toBe('desligado_sistema');
});

it('UC-MOTOR-458 · Tier 0: o push vai só ao dono da empresa do cartão, e o comando roda o app sem o WhatsApp ligado', function () {
    $push = avappPush([[AVAPP_BIZ, 7], [AVAPP_OUTRA, 8]]);
    app()->instance(PushNoApp::class, $push);
    avappTarefa(AVAPP_OUTRA, 'Cobrar cliente da 99', ['aviso' => 'imediato']);

    expect(avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 10:05')))['status'])->toBe('nada_novo');

    Carbon::setTestNow(Carbon::parse('2026-12-14 13:05:00', 'UTC')); // 10:05 em Brasília
    $this->artisan('forja:motor:aviso-celular', ['--business' => 'all'])->assertExitCode(0);
    expect($push->enviados)->toHaveCount(1)
        ->and($push->enviados[0]['businessId'])->toBe(AVAPP_OUTRA)
        ->and($push->enviados[0]['userId'])->toBe(8);
});

it('UC-MOTOR-459 · a rota do app registra o aparelho de qualquer usuário com a empresa e o usuário do token', function () {
    $push = avappPush();
    app()->instance(PushNoApp::class, $push);
    $this->withoutMiddleware(ThrottleRequests::class);
    if (! file_exists(storage_path('oauth-public.key'))) {
        Artisan::call('passport:keys', ['--force' => true]);
    }
    $user = new User();
    $user->forceFill(['id' => 7, 'business_id' => AVAPP_BIZ]);
    $user->exists = true;
    Passport::actingAs($user, [], 'api');

    // O corpo não escolhe empresa nem usuário.
    $this->postJson('/api/app/push/dispositivo', ['token' => 'tok-1', 'plataforma' => 'android', 'business_id' => AVAPP_OUTRA, 'user_id' => 8])
        ->assertOk()->assertJson(['ativo' => true]);
    expect($push->registrados)->toBe([[AVAPP_BIZ, 7, 'tok-1', 'android']]);

    $this->postJson('/api/app/push/dispositivo', ['token' => 'tok-2', 'plataforma' => 'windows'])
        ->assertStatus(422)->assertJsonPath('erro', 'validacao');
    $this->deleteJson('/api/app/push/dispositivo', ['token' => 'tok-1'])->assertOk()->assertJson(['ativo' => false]);
});
