<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\MensagemDoDono;
use Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoCelular;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\Celular\LinkDoCelular;
use Modules\Forja\Services\Motor\DecisaoDoDono;

uses(Tests\TestCase::class);

/**
 * Motor fase 4: o dono aprova as cobranças do dia pelo celular (tela /forja/motor/celular).
 *
 * - Link assinado de 12 h (empresa + usuário na URL) que NÃO faz login no sistema: dá à sessão
 *   uma permissão que só as rotas da tela do celular leem.
 * - A decisão passa pela mesma DecisaoDoDono (hash do texto visto); o recibo leva origem celular.
 * - Aviso diário ao dono, desligado por padrão (chave do sistema + da empresa), em horário
 *   comercial, 1 por dia, só com pendência. Sem canal de WhatsApp para usuário: só log.
 *
 * Duas empresas (1 e 2, nunca a 4). Donos: usuário 7 na empresa 1 e 8 na empresa 2 (dublê de
 * DonoDaEmpresa: a lane sqlite não tem as tabelas de papéis). Era-sqlite: tabelas sintéticas.
 * Casos em Resources/js/Pages/Forja/Motor/Celular.casos.md (UC-MOTOR-150..159; onda B, desfazer
 * pelo celular: UC-MOTOR-220..222).
 *
 * @covers-us US-FORJA-013
 * @covers-us US-FORJA-014
 */
function celMotorMigrations(): array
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

function celMotorDerrubar(): void
{
    foreach (array_reverse(celMotorMigrations()) as $m) {
        $m->down();
    }
    foreach (['fin_titulos', 'fin_titulo_baixas', 'fin_titulo_lembretes', 'contacts', 'business', 'transactions', 'jana_acao_aprovacoes'] as $t) {
        Schema::dropIfExists($t);
    }
}

function celMotorMontar(): void
{
    celMotorDerrubar();
    foreach (celMotorMigrations() as $m) {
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

/** Dono 7 na empresa 1 e dono 8 na empresa 2; `$fora` = usuários que deixaram de ser dono. */
function celMotorDonos(array $fora = []): DonoDaEmpresa
{
    return new class($fora) extends DonoDaEmpresa {
        public function __construct(public array $fora) {}

        public function confere(int $businessId, int $userId): bool
        {
            return ! in_array($userId, $this->fora, true) && ([1 => 7, 2 => 8][$businessId] ?? null) === $userId;
        }

        public function doNegocio(int $businessId): ?int
        {
            $dono = [1 => 7, 2 => 8][$businessId] ?? null;

            return $dono !== null && $this->confere($businessId, $dono) ? $dono : null;
        }
    };
}

/** @param  array<string, mixed>  $extra */
function celMotorTarefa(int $biz, int $cliente, array $titulos, array $extra = []): Tarefa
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
        'aviso'        => 'lista',
        'status'       => Tarefa::PROPOSTA,
    ], $extra));
}

function celMotorLink(int $biz = 1, int $user = 7, ?Carbon $expira = null): string
{
    return URL::temporarySignedRoute(LinkDoCelular::ROTA, $expira ?? now()->addHours(12), ['business' => $biz, 'user' => $user]);
}

/** GET como o Inertia faz (JSON da página), com a versão do bundle. */
function celMotorInertia($t, string $url)
{
    return $t->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);
}

/** @return array<string, mixed> */
function celMotorRecibo(Tarefa $t): array
{
    $r = DB::table('jana_acao_aprovacoes')->where('id', $t->refresh()->aprovacao_id)->first();

    return $r === null ? [] : ['user_id' => (int) $r->user_id, 'previa' => (string) $r->previa, 'contexto' => json_decode((string) $r->contexto, true)];
}

function celMotorCartao(int $biz, Tarefa $t): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(ExecutorDeAcoes::class)->acao('cobrar_cliente')->preparar($biz, $t));
}

/** O aviso do dia virou o resumo da manhã na hora do dono (US-FORJA-014). */
function celMotorAvisar(int $biz, string $quando): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(AvisoAoDonoNoCelular::class)->resumoDaManha($biz, CarbonImmutable::parse($quando, 'America/Sao_Paulo')));
}

function celMotorCanal(): object
{
    return new class implements AvisaUsuarioWhatsapp {
        /** @var list<array{business_id: int, user_id: int, texto: string, gravado: string}> */
        public array $chamadas = [];

        public function avisarUsuario(int $businessId, int $userId, string $texto, string $gravado): array
        {
            $this->chamadas[] = ['business_id' => $businessId, 'user_id' => $userId, 'texto' => $texto, 'gravado' => $gravado];

            return ['enviado' => true, 'motivo' => null];
        }
    };
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: tabelas sintéticas só no sqlite :memory:');
    }
    // Segunda-feira, 10h em Brasília: dentro do horário comercial.
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC')->setTimezone((string) config('app.timezone')));
    config([
        'projectmgmt.motor.envio_cliente'       => true,
        'projectmgmt.motor.envio_cliente_acoes' => ['cobrar_cliente', 'lembrar_antes_vencimento'],
        'projectmgmt.motor.controle_percent'    => 0,
        'projectmgmt.motor.aviso_dono_celular'  => false,
        'projectmgmt.motor.celular_link_horas'  => 12,
        'financeiro.link_pagamento.enabled'     => false,
    ]);
    $this->withoutMiddleware(ThrottleRequests::class);
    $this->withoutVite();
    celMotorMontar();
    app()->instance(DonoDaEmpresa::class, celMotorDonos());

    DB::table('business')->insert([['id' => 1, 'name' => 'Gráfica Um', 'owner_id' => 7], ['id' => 2, 'name' => 'Gráfica Dois', 'owner_id' => 8]]);
    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 1, 'name' => 'Ana Souza', 'mobile' => '(48) 99999-1234', 'whatsapp_consent' => null, 'deleted_at' => null],
        ['id' => 12, 'business_id' => 1, 'name' => 'Carla Dias', 'mobile' => '48955554444', 'whatsapp_consent' => null, 'deleted_at' => null],
        ['id' => 20, 'business_id' => 2, 'name' => 'Cliente da Outra', 'mobile' => '48977776666', 'whatsapp_consent' => null, 'deleted_at' => null],
    ]);
    DB::table('fin_titulos')->insert([
        ['id' => 1, 'business_id' => 1, 'numero' => 'R-101', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 10, 'valor_aberto' => 3000.00, 'vencimento' => '2026-11-20', 'deleted_at' => null],
        ['id' => 2, 'business_id' => 1, 'numero' => 'R-102', 'tipo' => 'receber', 'status' => 'parcial', 'cliente_id' => 10, 'valor_aberto' => 500.00, 'vencimento' => '2026-12-01', 'deleted_at' => null],
        ['id' => 3, 'business_id' => 2, 'numero' => 'R-900', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 20, 'valor_aberto' => 7000.00, 'vencimento' => '2026-11-01', 'deleted_at' => null],
        ['id' => 5, 'business_id' => 1, 'numero' => 'R-104', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 12, 'valor_aberto' => 200.00, 'vencimento' => '2026-11-28', 'deleted_at' => null],
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') !== 'sqlite') {
        return;
    }
    celMotorDerrubar();
});

// ── Link, tela e aprovação ──────────────────────────────────────────────────────

it('UC-MOTOR-150 · link válido abre a tela só com os cartões da empresa e aprova pelo hash do texto visto', function () {
    $t = celMotorTarefa(1, 10, [1 => 3000.0, 2 => 500.0]);
    celMotorTarefa(2, 20, [3 => 7000.0]);

    $this->get(celMotorLink())->assertRedirect(route('forja.motor.celular'));
    $this->assertGuest(); // o link não faz login no sistema

    $r = celMotorInertia($this, '/forja/motor/celular')->assertOk();
    expect($r->json('component'))->toBe('Forja/Motor/Celular')
        ->and($r->json('props.total'))->toBe(1)
        ->and(array_column($r->json('props.cartoes'), 'id'))->toBe([(int) $t->id]);
    $mensagem = $r->json('props.cartoes.0.mensagem');
    expect($mensagem['status'])->toBe('pronto')
        ->and($mensagem['destinatario']['celular'])->toBe('(••) •••••-1234')
        ->and($mensagem['hash'])->toBe(celMotorCartao(1, $t)['hash']);

    $this->post('/forja/motor/celular/'.$t->id.'/decidir', ['decisao' => 'aprovar', 'preparado_hash' => $mensagem['hash']])
        ->assertRedirect(route('forja.motor.celular'))
        ->assertSessionHasNoErrors();

    expect($t->refresh()->status)->toBe(Tarefa::APROVADA)
        ->and((int) $t->decidida_por)->toBe(7);
    $recibo = celMotorRecibo($t);
    expect($recibo['user_id'])->toBe(7)
        ->and($recibo['previa'])->toBe($mensagem['texto'])
        ->and($recibo['contexto']['preparado_hash'])->toBe($mensagem['hash'])
        ->and($recibo['contexto']['origem'])->toBe(DecisaoDoDono::ORIGEM_CELULAR)
        ->and($recibo['contexto']['aprovador'])->toBe('dono:7');
});

it('UC-MOTOR-151 · link expirado, adulterado ou sem assinatura dá 403 e não abre nada', function () {
    $t = celMotorTarefa(1, 10, [1 => 3000.0, 2 => 500.0]);
    $link = celMotorLink();

    $this->get(celMotorLink(1, 7, now()->subMinute()))->assertForbidden();
    $this->get(str_replace('/entrar/1/7', '/entrar/2/7', $link))->assertForbidden();   // outra empresa
    $this->get(str_replace('/entrar/1/7', '/entrar/1/8', $link))->assertForbidden();   // outro usuário
    $this->get(preg_replace('/expires=\d+/', 'expires='.now()->addDays(30)->getTimestamp(), $link))->assertForbidden(); // prazo esticado
    $this->get('/forja/motor/celular/entrar/1/7')->assertForbidden();                  // sem assinatura

    // Nenhuma das tentativas deu acesso: a tela e as ações seguem fechadas.
    $this->get('/forja/motor/celular')->assertForbidden();
    $this->post('/forja/motor/celular/'.$t->id.'/decidir', ['decisao' => 'aprovar', 'preparado_hash' => str_repeat('a', 64)])->assertForbidden();
    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and(DB::table('jana_acao_aprovacoes')->count())->toBe(0);

    // A permissão da sessão vence junto com o link: 12 h depois, 403 mesmo sem sair da tela.
    $this->get($link)->assertRedirect();
    celMotorInertia($this, '/forja/motor/celular')->assertOk();
    Carbon::setTestNow(now()->addHours(12)->addMinute());
    $this->get('/forja/motor/celular')->assertForbidden();
});

it('UC-MOTOR-152 · link de uma empresa não aprova tarefa de outra, nem sozinha nem no lote', function () {
    $daOutra = celMotorTarefa(2, 20, [3 => 7000.0]);
    $hashDaOutra = celMotorCartao(2, $daOutra)['hash'];

    $this->get(celMotorLink(1, 7))->assertRedirect();

    $this->post('/forja/motor/celular/'.$daOutra->id.'/decidir', ['decisao' => 'aprovar', 'preparado_hash' => $hashDaOutra])->assertNotFound();
    $this->post('/forja/motor/celular/lote', ['itens' => [['tarefa' => $daOutra->id, 'preparado_hash' => $hashDaOutra]]])
        ->assertRedirect(route('forja.motor.celular'))
        ->assertSessionHasErrors('lote');
    $this->post('/forja/motor/celular/'.$daOutra->id.'/decidir', ['decisao' => 'recusar', 'motivo_tipo' => 'bom_pagador'])->assertNotFound();

    expect($daOutra->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and(DB::table('jana_acao_aprovacoes')->count())->toBe(0);
    // Mandar empresa no corpo não muda nada: a empresa vem da permissão da sessão.
    $r = celMotorInertia($this, '/forja/motor/celular?business_id=2');
    expect($r->json('props.total'))->toBe(0);
});

it('UC-MOTOR-153 · o link não abre outras rotas do sistema', function () {
    $this->get(celMotorLink())->assertRedirect();
    $this->assertGuest();
    expect(session()->has('user'))->toBeFalse()
        ->and(session(LinkDoCelular::SESSAO)['business_id'])->toBe(1);

    // As telas do sistema pedem login (middleware `auth`); a permissão do celular não é login.
    foreach (['forja.motor.index', 'forja.motor.conferencia', 'forja.motor.envio', 'forja.motor.decidir', 'forja.motor.lote', 'forja.motor.aviso-celular'] as $nome) {
        expect(Route::getRoutes()->getByName($nome)->gatherMiddleware())->toContain('auth');
    }
    foreach (['/forja/motor', '/forja/motor/conferencia'] as $url) {
        $r = celMotorInertia($this, $url);
        expect($r->status())->not->toBe(200, "{$url} abriu com a permissão do celular");
    }
    $this->post('/forja/motor/envio', ['ligado' => true]);
    expect(Politica::query()->where('business_id', 1)->value('envio_cliente'))->not->toBeTrue();
    $this->assertGuest();
});

it('UC-MOTOR-154 · quem deixou de ser dono perde o acesso, mesmo com link válido', function () {
    $t = celMotorTarefa(1, 10, [1 => 3000.0, 2 => 500.0]);
    $hash = celMotorCartao(1, $t)['hash'];

    $this->get(celMotorLink())->assertRedirect();
    celMotorInertia($this, '/forja/motor/celular')->assertOk();

    app()->instance(DonoDaEmpresa::class, celMotorDonos([7])); // o papel de dono foi tirado
    $this->get('/forja/motor/celular')->assertForbidden();
    $this->post('/forja/motor/celular/'.$t->id.'/decidir', ['decisao' => 'aprovar', 'preparado_hash' => $hash])->assertForbidden();
    $this->get(celMotorLink())->assertForbidden(); // link novo também não entra

    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and(DB::table('jana_acao_aprovacoes')->count())->toBe(0);
});

// ── Aviso ao dono ───────────────────────────────────────────────────────────────

it('UC-MOTOR-155 · o aviso não sai com a chave do sistema ou a da empresa desligada', function () {
    $canal = celMotorCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    celMotorTarefa(1, 10, [1 => 3000.0, 2 => 500.0]);

    // Chave geral desligada (aqui no beforeEach; no config ela vem ligada, só para emergência).
    expect(celMotorAvisar(1, '2026-12-14 10:00')['status'])->toBe('desligado_sistema');
    Politica::query()->updateOrCreate(['business_id' => 1], ['ligado' => true, 'resumo_whatsapp' => true]);
    expect(celMotorAvisar(1, '2026-12-14 10:00')['status'])->toBe('desligado_sistema');

    config(['projectmgmt.motor.aviso_dono_celular' => true]);
    Politica::query()->where('business_id', 1)->update(['resumo_whatsapp' => false]);
    expect(celMotorAvisar(1, '2026-12-14 10:00')['status'])->toBe('desligado_empresa');
    // Ligar na empresa 2 não liga na 1.
    Politica::query()->updateOrCreate(['business_id' => 2], ['ligado' => true, 'resumo_whatsapp' => true]);
    expect(celMotorAvisar(1, '2026-12-14 10:00')['status'])->toBe('desligado_empresa');

    expect($canal->chamadas)->toBe([])
        ->and(DB::table('forja_motor_avisos_dono')->where('business_id', 1)->count())->toBe(0);
    $this->artisan('forja:motor:aviso-celular', ['--business' => 'all'])->assertExitCode(0);
    expect(collect($canal->chamadas)->pluck('business_id')->unique()->all())->not->toContain(1);
});

it('UC-MOTOR-156 · aviso só na hora do dono, uma vez por dia, só com pendência, e o link vai só para o canal', function () {
    // Desde a US-FORJA-014 é o resumo da manhã: na hora escolhida pelo dono (aqui 10:00), até 3 h depois.
    config(['projectmgmt.motor.aviso_dono_celular' => true, 'projectmgmt.motor.aviso_dono_horario' => ['dias' => [1, 2, 3, 4, 5], 'de' => '09:00', 'ate' => '22:00']]);
    Politica::query()->updateOrCreate(['business_id' => 1], ['ligado' => true, 'resumo_whatsapp' => true, 'hora_resumo' => '10:00']);
    $canal = celMotorCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);

    expect(celMotorAvisar(1, '2026-12-14 10:00')['status'])->toBe('nada_pendente');
    celMotorTarefa(1, 10, [1 => 3000.0, 2 => 500.0]);
    celMotorTarefa(1, 12, [5 => 200.0]);
    celMotorTarefa(1, 12, [], ['acao_tipo' => 'repor_estoque', 'acao_chave' => 'repor_estoque:teste', 'chave' => 'produto:1', 'rs_em_jogo' => 900.0]);
    celMotorTarefa(1, 10, [1 => 3000.0], ['grupo' => Tarefa::GRUPO_CONTROLE, 'chave' => 'cliente:controle']);

    expect(celMotorAvisar(1, '2026-12-19 10:00')['status'])->toBe('fora_do_horario')  // sábado, fora dos dias
        ->and(celMotorAvisar(1, '2026-12-14 09:59')['status'])->toBe('fora_do_horario')
        ->and(celMotorAvisar(1, '2026-12-14 13:00')['status'])->toBe('fora_do_horario')  // passou a janela de 3 h
        ->and($canal->chamadas)->toBe([]);

    $r = celMotorAvisar(1, '2026-12-14 10:00');
    expect($r['status'])->toBe('avisado')->and($r['quantidade'])->toBe(3)->and($r['total'])->toBe(3700.0);
    expect($canal->chamadas)->toHaveCount(1);
    $chamada = $canal->chamadas[0];
    expect($chamada['business_id'])->toBe(1)
        ->and($chamada['user_id'])->toBe(7)
        ->and($chamada['texto'])->toContain('Você tem 2 cobranças para aprovar hoje, total R$ 3.700,00, e mais 1 decisão.')
        ->and($chamada['texto'])->toContain('/forja/motor/celular/entrar/1/7')->toContain('signature=')
        ->and($chamada['gravado'])->not->toContain('signature=')->toContain(AvisoAoDonoNoCelular::MARCA_LINK);

    // O link do aviso abre a tela do dono.
    preg_match('#https?://\S+#', $chamada['texto'], $m);
    $this->get($m[0])->assertRedirect(route('forja.motor.celular'));

    // Uma vez por dia, mesmo rodando de novo.
    expect(celMotorAvisar(1, '2026-12-14 11:00')['status'])->toBe('ja_avisado')
        ->and($canal->chamadas)->toHaveCount(1);
    $linha = DB::table('forja_motor_avisos_dono')->where('business_id', 1)->first();
    expect($linha->resultado)->toBe('enviado')->and((int) $linha->user_id)->toBe(7);

    expect(AvisoAoDonoNoCelular::frase(1, 200.0, 0))->toBe('Você tem 1 cobrança para aprovar hoje, total R$ 200,00')
        ->and(AvisoAoDonoNoCelular::frase(0, 0.0, 2))->toBe('Você tem 2 decisões para tomar hoje');
});

it('UC-MOTOR-157 · sem canal de WhatsApp para usuário, o padrão só registra no log, sem o link', function () {
    config(['projectmgmt.motor.aviso_dono_celular' => true]);
    Politica::query()->updateOrCreate(['business_id' => 1], ['ligado' => true, 'resumo_whatsapp' => true, 'hora_resumo' => '10:00']);
    celMotorTarefa(1, 10, [1 => 3000.0, 2 => 500.0]);
    // Sem o módulo Whatsapp ninguém implementa o contrato (com ele, é o AvisoAoDonoPeloNotificador).
    app()->offsetUnset(AvisaUsuarioWhatsapp::class);
    expect(app()->bound(AvisaUsuarioWhatsapp::class))->toBeFalse();
    Log::spy();

    $r = celMotorAvisar(1, '2026-12-14 10:00');

    expect($r['status'])->toBe('avisado')->and($r['resultado'])->toBe('so_log');
    Log::shouldHaveReceived('info')->withArgs(fn (string $msg, array $ctx = []) => $msg === 'aviso.usuario.whatsapp.so_log'
        && $ctx['business_id'] === 1 && $ctx['user_id'] === 7 && ! str_contains((string) $ctx['texto'], 'signature='));
    Log::shouldHaveReceived('info')->withArgs(fn (string $msg, array $ctx = []) => $msg === 'forja.motor.aviso_celular'
        && $ctx['resultado'] === 'so_log' && ! str_contains((string) json_encode($ctx), 'signature='));
    expect(DB::table('forja_motor_avisos_dono')->where('business_id', 1)->value('resultado'))->toBe('so_log');
});

it('UC-MOTOR-158 · aprovar pelo celular com texto editado e "aprovar todas" gravam o recibo com o mesmo preparado_hash e origem celular', function () {
    $a = celMotorTarefa(1, 10, [1 => 3000.0, 2 => 500.0]);
    $b = celMotorTarefa(1, 12, [5 => 200.0]);
    $c = celMotorTarefa(1, 10, [1 => 3000.0], ['chave' => 'cliente:10b', 'pontuacao' => 10.0]);
    $this->get(celMotorLink())->assertRedirect();

    // Texto editado: o recibo guarda o texto do dono e o hash dele, preso ao hash do sistema.
    $cartaoA = celMotorCartao(1, $a);
    $editado = "Oi Ana, ficou em aberto o R-101 (R$ 3.000,00) e o R-102 (R$ 500,00).\nTotal: R$ 3.500,00.";
    $this->post('/forja/motor/celular/'.$a->id.'/decidir', ['decisao' => 'aprovar', 'preparado_hash' => $cartaoA['hash'], 'mensagem' => $editado])
        ->assertSessionHasNoErrors();
    $final = MensagemDoDono::normalizar($editado);
    $recibo = celMotorRecibo($a);
    expect($recibo['contexto']['mensagem_aprovada'])->toBe($final)
        ->and($recibo['contexto']['hash_sistema'])->toBe($cartaoA['hash'])
        ->and($recibo['contexto']['preparado_hash'])->toBe(MensagemDoDono::hash($cartaoA['hash'], $final))
        ->and($recibo['contexto']['origem'])->toBe('celular');

    // Lote: cada item pelo hash visto; o que mudou no caminho não passa.
    $hashB = celMotorCartao(1, $b)['hash'];
    $this->post('/forja/motor/celular/lote', ['itens' => [
        ['tarefa' => $b->id, 'preparado_hash' => $hashB],
        ['tarefa' => $c->id, 'preparado_hash' => str_repeat('b', 64)],
    ]])->assertSessionHasErrors('lote');

    expect($b->refresh()->status)->toBe(Tarefa::APROVADA)
        ->and(celMotorRecibo($b)['contexto']['preparado_hash'])->toBe($hashB)
        ->and(celMotorRecibo($b)['contexto']['origem'])->toBe('celular')
        ->and($c->refresh()->status)->toBe(Tarefa::PROPOSTA);

    // Hash errado no cartão sozinho: nada aprovado, erro no cartão.
    $this->post('/forja/motor/celular/'.$c->id.'/decidir', ['decisao' => 'aprovar', 'preparado_hash' => str_repeat('c', 64)])
        ->assertSessionHasErrors(['decisao' => DecisaoDoDono::MENSAGEM_MUDOU]);
    expect($c->refresh()->status)->toBe(Tarefa::PROPOSTA);

    // A tela do computador segue sem origem no recibo.
    $d = celMotorTarefa(1, 12, [5 => 200.0], ['chave' => 'cliente:12b']);
    $t = app(DecisaoDoDono::class)->decidir(1, (int) $d->id, 'aprovar', 7, null, celMotorCartao(1, $d)['hash']);
    expect(celMotorRecibo($t)['contexto'])->not->toHaveKey('origem');
});

it('UC-MOTOR-159 · recusar pelo celular pede motivo e guarda a origem; rotas e agendamento no lugar', function () {
    $t = celMotorTarefa(1, 10, [1 => 3000.0, 2 => 500.0]);
    $this->get(celMotorLink())->assertRedirect();

    $this->post('/forja/motor/celular/'.$t->id.'/decidir', ['decisao' => 'recusar', 'motivo_tipo' => 'outro', 'motivo' => ''])
        ->assertSessionHasErrors('decisao');
    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA);

    $this->post('/forja/motor/celular/'.$t->id.'/decidir', ['decisao' => 'recusar', 'motivo_tipo' => 'ja_falei'])->assertSessionHasNoErrors();
    expect($t->refresh()->status)->toBe(Tarefa::RECUSADA)
        ->and($t->explicacao['recusa']['origem'])->toBe('celular')
        ->and($t->explicacao['recusa']['tipo'])->toBe('ja_falei');

    // Origem desconhecida é recusada pelo serviço.
    $u = celMotorTarefa(1, 12, [5 => 200.0]);
    expect(fn () => app(DecisaoDoDono::class)->decidir(1, (int) $u->id, 'parquear', 7, null, null, null, null, 'sms'))
        ->toThrow(InvalidArgumentException::class);

    // Rotas: a de entrada é assinada; nenhuma da tela do celular usa o login do sistema.
    expect(Route::getRoutes()->getByName('forja.motor.celular.entrar')->gatherMiddleware())->toContain('signed');
    foreach (['forja.motor.celular.entrar', 'forja.motor.celular', 'forja.motor.celular.decidir', 'forja.motor.celular.lote'] as $nome) {
        expect(Route::has($nome))->toBeTrue("rota {$nome} sumiu");
        expect(Route::getRoutes()->getByName($nome)->gatherMiddleware())->not->toContain('auth');
    }
    // Chave geral ligada (só emergência; quem decide é a empresa, US-FORJA-014) e o agendamento no Kernel.
    $cfg = require base_path('Modules/Forja/Config/config.php');
    expect($cfg['motor']['aviso_dono_celular'])->toBeTrue()
        ->and($cfg['motor']['aviso_dono_horario'])->toBe(['dias' => [1, 2, 3, 4, 5, 6, 7], 'de' => '09:00', 'ate' => '22:00']);
    $kernel = (string) file_get_contents(base_path('app/Console/Kernel.php'));
    expect($kernel)->toContain("command('forja:motor:aviso-celular --business=all')")
        ->and($kernel)->toContain("name('forja-motor-aviso-celular')");
    expect(LinkDoCelular::horas())->toBe(12);

    // O interruptor "Aviso no celular" da tela do computador é do dono e grava só na empresa dele.
    $src = (string) file_get_contents(base_path('Modules/Forja/Http/Controllers/Motor/MotorController.php'));
    expect(preg_match('/public function avisoCelular\(.*?\n    \}/s', $src, $m))->toBe(1);
    expect($m[0])->toContain('$this->empresaDoDono($request)')
        ->and($m[0])->toContain("\$campos = ['resumo_whatsapp' => \$ligado]")
        ->and($m[0])->toContain("updateOrCreate(['business_id' => \$businessId], \$campos)");
});

// ── Onda B: desfazer pelo celular ───────────────────────────────────────────────

/** Aprova pelo celular (link da empresa 1 já aberto), com o hash do texto visto. */
function celMotorAprovar($t, Tarefa $tarefa): void
{
    $t->post('/forja/motor/celular/'.$tarefa->id.'/decidir', ['decisao' => 'aprovar', 'preparado_hash' => celMotorCartao(1, $tarefa)['hash']])
        ->assertRedirect(route('forja.motor.celular'))
        ->assertSessionHasNoErrors();
}

it('UC-MOTOR-220 · aprovar no celular abre a janela e a tela traz o que dá para desfazer, só da própria empresa', function () {
    config(['projectmgmt.motor.desfazer_minutos' => 5]);
    $ana = celMotorTarefa(1, 10, [1 => 3000.0, 2 => 500.0]);
    $carla = celMotorTarefa(1, 12, [5 => 200.0]);
    $daOutra = celMotorTarefa(2, 20, [3 => 7000.0]);
    // A empresa 2 também aprovou agora: a janela dela não aparece para a empresa 1.
    $hashOutra = celMotorCartao(2, $daOutra)['hash'];
    app(ContextoEmpresa::class)->comEmpresa(2, fn () => app(DecisaoDoDono::class)->decidir(2, (int) $daOutra->id, 'aprovar', 8, null, $hashOutra));
    expect($daOutra->refresh()->desfazer_ate)->not->toBeNull();

    $this->get(celMotorLink())->assertRedirect();
    expect(celMotorInertia($this, '/forja/motor/celular')->json('props.desfazer'))->toBe([]);

    celMotorAprovar($this, $ana);
    $ate = Carbon::now()->addMinutes(5);
    expect($ana->refresh()->desfazer_ate?->equalTo($ate))->toBeTrue();

    $r = celMotorInertia($this, '/forja/motor/celular')->assertOk();
    expect($r->json('props.desfazer'))->toBe([[
        'lote'    => null,
        'ate'     => $ana->desfazer_ate->toIso8601String(),
        'tarefas' => [['id' => (int) $ana->id, 'titulo' => 'Cobrar cliente 10', 'cliente' => 'Cliente 10']],
    ]])->and(array_column($r->json('props.cartoes'), 'id'))->toBe([(int) $carla->id]);

    // Lote pelo celular: um grupo só, com o mesmo lote nas tarefas, e a frase diz que dá para desfazer.
    $this->post('/forja/motor/celular/lote', ['itens' => [['tarefa' => $carla->id, 'preparado_hash' => celMotorCartao(1, $carla)['hash']]]])
        ->assertSessionHasNoErrors();
    $lote = (string) $carla->refresh()->lote_id;
    expect($lote)->not->toBe('');
    $grupos = celMotorInertia($this, '/forja/motor/celular')->json('props.desfazer');
    expect($grupos)->toHaveCount(2)
        ->and(collect($grupos)->firstWhere('lote', $lote)['tarefas'])->toBe([['id' => (int) $carla->id, 'titulo' => 'Cobrar cliente 12', 'cliente' => 'Cliente 12']])
        ->and(collect($grupos)->pluck('tarefas.*.id')->flatten()->all())->not->toContain((int) $daOutra->id);

    // A empresa 2 vê só a dela, pelo link dela.
    $this->get(celMotorLink(2, 8))->assertRedirect();
    expect(collect(celMotorInertia($this, '/forja/motor/celular')->json('props.desfazer'))->pluck('tarefas.*.id')->flatten()->all())
        ->toBe([(int) $daOutra->id]);

    // Passado o tempo, a janela sai das props (a ação segue na rodada de sempre).
    Carbon::setTestNow(now()->addMinutes(6));
    expect(celMotorInertia($this, '/forja/motor/celular')->json('props.desfazer'))->toBe([]);
});

it('UC-MOTOR-221 · desfazer pelo celular devolve o cartão para decidir na mesma tela, sozinho ou o lote', function () {
    config(['projectmgmt.motor.desfazer_minutos' => 5]);
    $ana = celMotorTarefa(1, 10, [1 => 3000.0, 2 => 500.0]);
    $carla = celMotorTarefa(1, 12, [5 => 200.0]);
    $ana2 = celMotorTarefa(1, 10, [1 => 3000.0], ['chave' => 'cliente:10b', 'pontuacao' => 10.0]);
    $this->get(celMotorLink())->assertRedirect();

    celMotorAprovar($this, $ana);
    $recibo = (int) $ana->refresh()->aprovacao_id;
    $this->post('/forja/motor/celular/'.$ana->id.'/desfazer')
        ->assertRedirect(route('forja.motor.celular'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', ['success' => 1, 'msg' => 'Desfeito. O cartão voltou para você decidir; nada saiu.']);

    expect($ana->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($ana->desfazer_ate)->toBeNull()
        ->and($ana->aprovacao_id)->toBeNull()
        ->and($ana->explicacao['desfeitas'][0]['origem'])->toBe(DecisaoDoDono::ORIGEM_CELULAR)
        ->and((int) $ana->explicacao['desfeitas'][0]['por'])->toBe(7)
        ->and(DB::table('jana_acao_aprovacoes')->where('id', $recibo)->value('status'))->toBe(DecisaoDoDono::RECIBO_DESFEITO);
    $r = celMotorInertia($this, '/forja/motor/celular');
    expect($r->json('props.desfazer'))->toBe([])
        ->and(array_column($r->json('props.cartoes'), 'id'))->toContain((int) $ana->id);

    // Lote de dois: "Desfazer o lote" devolve os dois.
    $this->post('/forja/motor/celular/lote', ['itens' => [
        ['tarefa' => $carla->id, 'preparado_hash' => celMotorCartao(1, $carla)['hash']],
        ['tarefa' => $ana2->id, 'preparado_hash' => celMotorCartao(1, $ana2)['hash']],
    ]])->assertSessionHasNoErrors();
    $lote = (string) $carla->refresh()->lote_id;
    expect($ana2->refresh()->lote_id)->toBe($lote);

    $this->post('/forja/motor/celular/lote/'.$lote.'/desfazer')
        ->assertRedirect(route('forja.motor.celular'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', ['success' => 1, 'msg' => 'Desfeito: 2 cartões voltaram para você decidir. Nada saiu.']);
    expect($carla->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($ana2->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($carla->explicacao['desfeitas'][0]['lote_id'])->toBe($lote)
        ->and($carla->explicacao['desfeitas'][0]['origem'])->toBe(DecisaoDoDono::ORIGEM_CELULAR);
    expect(array_column(celMotorInertia($this, '/forja/motor/celular')->json('props.cartoes'), 'id'))
        ->toContain((int) $carla->id)->toContain((int) $ana2->id);
});

it('UC-MOTOR-222 · desfazer pelo celular fora da janela, já feita ou de outra empresa é recusado em português claro', function () {
    config(['projectmgmt.motor.desfazer_minutos' => 5]);
    $ana = celMotorTarefa(1, 10, [1 => 3000.0, 2 => 500.0]);
    $carla = celMotorTarefa(1, 12, [5 => 200.0]);
    $daOutra = celMotorTarefa(2, 20, [3 => 7000.0]);
    $hashOutra = celMotorCartao(2, $daOutra)['hash'];
    $loteOutra = app(ContextoEmpresa::class)->comEmpresa(2, fn () => app(DecisaoDoDono::class)->aprovarLote(2, [['tarefa' => $daOutra->id, 'preparado_hash' => $hashOutra]], 8))['lote'];

    // Sem o link (nem login): 403, nada volta.
    $this->post('/forja/motor/celular/'.$daOutra->id.'/desfazer')->assertForbidden();
    $this->post('/forja/motor/celular/lote/'.$loteOutra.'/desfazer')->assertForbidden();

    $this->get(celMotorLink())->assertRedirect();
    celMotorAprovar($this, $ana);
    celMotorAprovar($this, $carla);

    // Tarefa ou lote de outra empresa: 404 e "não achei"; a aprovação da empresa 2 fica.
    $this->post('/forja/motor/celular/'.$daOutra->id.'/desfazer')->assertNotFound();
    $this->post('/forja/motor/celular/lote/'.$loteOutra.'/desfazer')
        ->assertRedirect(route('forja.motor.celular'))
        ->assertSessionHasErrors(['desfazer' => 'Não achei esse lote para desfazer.']);
    expect($daOutra->refresh()->status)->toBe(Tarefa::APROVADA);

    // Já feita: recusa com o motivo, no cartão certo.
    DB::table('forja_motor_tarefas')->where('id', $carla->id)->update(['executada_em' => now()]);
    $this->post('/forja/motor/celular/'.$carla->id.'/desfazer')
        ->assertSessionHasErrors(['desfazer' => 'Esta ação já foi feita: não dá mais para desfazer.', 'tarefa' => (string) $carla->id]);
    expect($carla->refresh()->status)->toBe(Tarefa::APROVADA);

    // Tempo acabou: recusa, e a ação segue aprovada para a próxima rodada.
    Carbon::setTestNow(now()->addMinutes(5)->addSecond());
    $this->post('/forja/motor/celular/'.$ana->id.'/desfazer')
        ->assertRedirect(route('forja.motor.celular'))
        ->assertSessionHasErrors(['desfazer' => 'O tempo para desfazer acabou. A ação segue na próxima rodada.']);
    expect($ana->refresh()->status)->toBe(Tarefa::APROVADA)
        ->and($ana->aprovacao_id)->not->toBeNull();

    // Rotas do celular, sem o login do sistema, com o lote só em formato de UUID.
    foreach (['forja.motor.celular.desfazer', 'forja.motor.celular.lote.desfazer'] as $nome) {
        expect(Route::has($nome))->toBeTrue("rota {$nome} sumiu");
        expect(Route::getRoutes()->getByName($nome)->gatherMiddleware())->not->toContain('auth');
    }
    $this->post('/forja/motor/celular/lote/nao-e-lote/desfazer')->assertNotFound();
});
