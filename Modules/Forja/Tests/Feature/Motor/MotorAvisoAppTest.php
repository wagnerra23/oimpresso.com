<?php

declare(strict_types=1);

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoApp;
use Modules\Forja\Http\Controllers\DataController;
use Modules\Forja\Notifications\Motor\AvisoDaJanaNotification;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;

uses(Tests\TestCase::class);

/**
 * A Jana fala primeiro, sem Firebase (pedido [W] 2026-12-15; ADR 0428, "Manter sem Firebase").
 *
 * - O aviso vira linha em `notifications` (sino da web e tela de notificações do app), com destino na Jana.
 * - Resumo da manhã na hora do resumo, uma vez por dia, sem valor em reais.
 * - Decisão urgente nova vai uma vez só, dentro da faixa 09h–22h.
 * - Não depende da chave do WhatsApp; precisa do motor ligado e da chave do sistema.
 *
 * Empresas fictícias 98 e 99 (ADR 0358); donos 7 na 98 e 8 na 99 (dublê de DonoDaEmpresa). Era-sqlite:
 * tabelas sintéticas. Casos em Resources/js/Pages/Forja/Motor/Celular.casos.md (UC-MOTOR-455..459).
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
    Schema::dropIfExists('notifications');
}

/** Avisos gravados para o dono, mais antigos primeiro. @return list<array{user: int, tipo: string, texto: string, url: string}> */
function avappAvisos(): array
{
    return DB::table('notifications')->where('type', AvisoDaJanaNotification::class)->orderBy('created_at')->orderByRaw('rowid')->get()
        ->map(fn ($r) => ['user' => (int) $r->notifiable_id] + json_decode((string) $r->data, true))->all();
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
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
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
    Schema::create('notifications', function ($t) {
        $t->uuid('id')->primary();
        $t->string('type');
        $t->string('notifiable_type');
        $t->unsignedBigInteger('notifiable_id');
        $t->text('data');
        $t->timestamp('read_at')->nullable();
        $t->timestamps();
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

it('UC-MOTOR-455 · resumo da manhã vira aviso do dono na hora do resumo, uma vez por dia, sem valor e com destino na Jana', function () {
    avappTarefa(AVAPP_BIZ, 'Cobrar Ana Souza', ['aviso' => 'imediato', 'pontuacao' => 90.0]);
    avappTarefa(AVAPP_BIZ, 'Repor papel couché', ['acao_tipo' => 'repor_estoque', 'acao_chave' => 'repor_estoque:t']);

    expect(avappNa(AVAPP_BIZ, fn () => avapp()->resumoDaManha(AVAPP_BIZ, avappEm('2026-12-14 07:29')))['status'])->toBe('fora_do_horario');
    $r = avappNa(AVAPP_BIZ, fn () => avapp()->resumoDaManha(AVAPP_BIZ, avappEm('2026-12-14 07:30')));
    expect($r['status'])->toBe('avisado')->and($r['quantidade'])->toBe(2);
    $avisos = avappAvisos();
    expect($avisos)->toHaveCount(1)
        ->and($avisos[0]['user'])->toBe(7)
        ->and($avisos[0]['tipo'])->toBe(\Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoApp::TIPO_RESUMO)
        ->and($avisos[0]['texto'])->toBe('Bom dia! 2 coisas precisam de você hoje. Primeiro: Cobrar Ana Souza.')
        ->and($avisos[0]['url'])->toBe('/jana');
    expect($avisos[0]['texto'])->not->toContain('R$');

    expect(avappNa(AVAPP_BIZ, fn () => avapp()->resumoDaManha(AVAPP_BIZ, avappEm('2026-12-14 08:15')))['status'])->toBe('ja_avisado')
        ->and(avappAvisos())->toHaveCount(1);
});

it('UC-MOTOR-456 · decisão urgente nova vira aviso uma vez só, e o que foi no resumo não repete', function () {
    avappTarefa(AVAPP_BIZ, 'Cobrar Ana Souza', ['aviso' => 'imediato']);
    avappTarefa(AVAPP_BIZ, 'Cobrar comum');

    expect(avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 10:05')))['status'])->toBe('avisado')
        ->and(avappAvisos()[0]['texto'])->toBe('Nova decisão: Cobrar Ana Souza. Toque para ver.');
    expect(avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 10:20')))['status'])->toBe('nada_novo');

    avappTarefa(AVAPP_BIZ, 'Nota rejeitada', ['aviso' => 'imediato', 'acao_tipo' => 'nfe', 'acao_chave' => 'nfe:t']);
    avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 10:35')));
    expect(avappAvisos())->toHaveCount(2)->and(avappAvisos()[1]['texto'])->toBe('Nova decisão: Nota rejeitada. Toque para ver.');

    avappTarefa(AVAPP_BIZ, 'Urgente da noite', ['aviso' => 'imediato', 'acao_chave' => 'cobrar_cliente:noite']);
    expect(avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 23:10')))['status'])->toBe('fora_do_horario');
});

it('UC-MOTOR-457 · motor desligado ou chave do sistema desligada: nenhum aviso e nenhuma linha', function () {
    avappTarefa(AVAPP_BIZ, 'Cobrar Ana Souza', ['aviso' => 'imediato']);

    Politica::query()->where('business_id', AVAPP_BIZ)->update(['ligado' => false]);
    expect(avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 10:05')))['status'])->toBe('motor_desligado');

    Politica::query()->where('business_id', AVAPP_BIZ)->update(['ligado' => true]);
    config(['projectmgmt.motor.aviso_dono_app' => false]);
    expect(avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 10:05')))['status'])->toBe('desligado_sistema');

    expect(avappAvisos())->toBe([])->and(DB::table('forja_motor_avisos_dono')->count())->toBe(0);
});

it('UC-MOTOR-458 · Tier 0: o aviso vai só ao dono da empresa do cartão, e o comando roda sem o WhatsApp ligado', function () {
    avappTarefa(AVAPP_OUTRA, 'Cobrar cliente da 99', ['aviso' => 'imediato']);

    expect(avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 10:05')))['status'])->toBe('nada_novo');

    Carbon::setTestNow(Carbon::parse('2026-12-14 13:05:00', 'UTC')); // 10:05 em Brasília
    $this->artisan('forja:motor:aviso-celular', ['--business' => 'all'])->assertExitCode(0);
    expect(avappAvisos())->toHaveCount(1)->and(avappAvisos()[0]['user'])->toBe(8);
});

it('UC-MOTOR-459 · o sino traduz o aviso da Jana e ignora notificação de outro tipo', function () {
    avappTarefa(AVAPP_BIZ, 'Cobrar Ana Souza', ['aviso' => 'imediato']);
    avappNa(AVAPP_BIZ, fn () => avapp()->decisaoNova(AVAPP_BIZ, avappEm('2026-12-14 10:05')));
    $linha = new \Illuminate\Notifications\DatabaseNotification();
    // Como vem do banco: forceFill passaria o JSON pelo cast de novo e o texto sumiria.
    $linha->setRawAttributes((array) DB::table('notifications')->first());

    $sino = (new DataController())->parse_notification($linha);
    expect($sino['msg'])->toBe('Jana: Nova decisão: Cobrar Ana Souza. Toque para ver.')
        ->and($sino['link'])->toEndWith('/forja/motor');

    $outra = new \Illuminate\Notifications\DatabaseNotification();
    $outra->forceFill(['type' => 'App\\Notifications\\Qualquer', 'data' => '{}']);
    expect((new DataController())->parse_notification($outra))->toBe([]);
});
