<?php

declare(strict_types=1);

use App\Contracts\Jana\Ajuste;
use App\Contracts\Jana\ModuloConectado;
use App\Contracts\Motor\TelaDoDono;
use App\Contracts\Motor\TrabalhosLongosDoMes;
use App\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\DeferProp;
use Modules\Forja\Services\Motor\TelaDoDonoDoMotor;
use Modules\Jana\Http\Controllers\IndexController;
use Modules\Jana\Http\Controllers\TelaUnicaController;
use Modules\Jana\Services\IaFora\MonitorDaIa;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Tests\TestCase::class);

/**
 * /ia/unica: a Jana numa tela só (RUNBOOK-tela-unica, etapa 2). Contrato em
 * `resources/js/Pages/Jana/TelaUnica.casos.md`.
 *
 * Empresas fictícias 98 e 99 (ADR 0358). Tabelas da conversa sintéticas: só roda no sqlite :memory:.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    foreach (['jana_conversas', 'jana_mensagens', 'jana_sugestoes'] as $t) {
        Schema::dropIfExists($t);
    }
    Schema::create('jana_conversas', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->string('titulo')->nullable();
        $t->string('status');
        $t->timestamp('iniciada_em')->nullable();
        $t->timestamps();
    });
    Schema::create('jana_mensagens', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedBigInteger('conversa_id');
        $t->string('role');
        $t->text('content');
        $t->timestamps();
    });
    Schema::create('jana_sugestoes', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedBigInteger('conversa_id');
        $t->text('payload_json')->nullable();
        $t->timestamp('escolhida_em')->nullable();
        $t->timestamp('rejeitada_em')->nullable();
        $t->timestamps();
    });
    foreach ([[1, 98, 10], [2, 98, 11], [3, 99, 10]] as [$id, $biz, $user]) {
        DB::table('jana_conversas')->insert(['id' => $id, 'business_id' => $biz, 'user_id' => $user, 'titulo' => "c{$id}", 'status' => 'ativa', 'iniciada_em' => now()]);
    }
    config(['feature-flags.forced_on' => TelaUnicaController::CHAVE]);
});

/** Usuário de mentira: papel decidido aqui, sem tocar nas tabelas de permissão. */
function tuUsuario(bool $dono, int $empresa = 98): User
{
    $u = new class extends User
    {
        public bool $ehDono = false;

        public int $empresa = 98;

        public function hasRole($roles, ?string $guard = null): bool
        {
            return $this->ehDono && $roles === 'Admin#'.$this->empresa;
        }

        public function can($abilities, $arguments = [])
        {
            return false;
        }

        public function roles(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
        {
            throw new RuntimeException('sem papéis no teste');
        }
    };
    $u->forceFill(['id' => 10, 'business_id' => $empresa, 'first_name' => 'Teste', 'username' => 'teste']);
    $u->ehDono = $dono;
    $u->empresa = $empresa;

    return $u;
}

function tuReq(User $u, array $query = [], int $empresa = 98, array $flash = []): Request
{
    session()->flush();
    session(['user.business_id' => $empresa, 'user.id' => 10, 'business.name' => 'Empresa Teste'] + $flash);
    test()->actingAs($u);
    $req = Request::create('/ia/unica', 'GET', $query);
    $req->setLaravelSession(app('session.store'));
    $req->setUserResolver(fn () => $u);

    return $req;
}

/** Motor de mentira: conta quantas vezes a montagem do dono rodou. */
function tuMotor(bool $dono): object
{
    $motor = new class($dono) implements TelaDoDono
    {
        public int $montagens = 0;

        public function __construct(private bool $dono) {}

        public function disponivelPara(Request $request): bool
        {
            return $this->dono;
        }

        public function esperando(Request $request): int
        {
            return $this->dono ? 1 : 0;
        }

        public function dados(Request $request): array
        {
            $this->montagens++;

            return array_fill_keys(self::PARTES, 'do-dono');
        }

        public function trabalhos(Request $request): array
        {
            return [['id' => 7, 'estado' => 'feito']];
        }
    };
    app()->instance(TelaDoDono::class, $motor);

    return $motor;
}

function tuProps(Request $req): array
{
    $r = app(TelaUnicaController::class)->index($req);
    $p = new ReflectionProperty($r, 'props');

    return $p->getValue($r);
}

it('UC-JUNICA-01 · com a chave desligada a tela não abre: volta ao Painel', function () {
    config(['feature-flags.forced_on' => '']);
    $r = app(TelaUnicaController::class)->index(tuReq(tuUsuario(true)));

    expect($r)->toBeInstanceOf(RedirectResponse::class)
        ->and($r->getTargetUrl())->toBe(route('jana.index'));
});

it('UC-JUNICA-01 · com a chave ligada o menu da Jana entra pela tela única', function () {
    $r = app()->call([app(IndexController::class), 'index'], ['request' => tuReq(tuUsuario(true))]);

    expect($r)->toBeInstanceOf(RedirectResponse::class)
        ->and($r->getTargetUrl())->toBe(route('jana.unica'));
});

it('UC-JUNICA-02 · quem não é dono não recebe nenhuma parte do dono, nem a montagem roda', function () {
    $motor = tuMotor(false);
    $props = tuProps(tuReq(tuUsuario(false)));

    expect($props['ehDono'])->toBeFalse()
        ->and(array_intersect(array_keys($props), TelaDoDono::PARTES))->toBe([])
        ->and($motor->montagens)->toBe(0)
        ->and($props['conversa']['id'])->toBe(1);
});

it('UC-JUNICA-03 · o dono recebe todas as partes depois da primeira pintura, numa montagem só', function () {
    $motor = tuMotor(true);
    $props = tuProps(tuReq(tuUsuario(true)));

    expect($props['ehDono'])->toBeTrue()->and($motor->montagens)->toBe(0);
    foreach (TelaDoDono::PARTES as $parte) {
        expect($props[$parte])->toBeInstanceOf(DeferProp::class)
            ->and(($props[$parte])())->toBe('do-dono');
    }
    expect($motor->montagens)->toBe(1);
});

it('UC-JUNICA-03 · logo depois de uma ação as partes vêm junto, sem a lista piscar', function () {
    tuMotor(true);
    $props = tuProps(tuReq(tuUsuario(true), [], 98, ['status' => ['success' => 1, 'msg' => 'ok']]));

    expect($props['propostas'])->toBeInstanceOf(Closure::class)
        ->and(($props['propostas'])())->toBe('do-dono');
});

it('UC-JUNICA-04 · conversa de outra pessoa ou de outra empresa não abre', function (int $id) {
    tuMotor(true);
    expect(fn () => tuProps(tuReq(tuUsuario(true), ['conversa' => $id])))->toThrow(ModelNotFoundException::class);
})->with(['outra pessoa' => 2, 'outra empresa' => 3]);

it('UC-JUNICA-02 · [T0] no motor de verdade, só o dono da empresa da sessão passa', function () {
    $tela = app(TelaDoDonoDoMotor::class);

    expect(app(TelaDoDono::class))->toBeInstanceOf(TelaDoDonoDoMotor::class)
        ->and($tela->disponivelPara(tuReq(tuUsuario(true))))->toBeTrue()
        ->and($tela->disponivelPara(tuReq(tuUsuario(false))))->toBeFalse()
        // Dono da 98 com a sessão na 99: não é dono de lá.
        ->and($tela->disponivelPara(tuReq(tuUsuario(true, 98), [], 99)))->toBeFalse()
        ->and(fn () => $tela->dados(tuReq(tuUsuario(false))))->toThrow(HttpException::class);
});

it('UC-JUNICA-14 · [T0] perguntar pelas tarefas responde só ao dono e não remonta a tela', function () {
    $motor = tuMotor(true);
    $c = app(TelaUnicaController::class);

    expect($c->trabalhos(tuReq(tuUsuario(true)), $motor)->getData(true))->toBe(['trabalhos' => [['id' => 7, 'estado' => 'feito']]])
        ->and($motor->montagens)->toBe(0)
        ->and(fn () => $c->trabalhos(tuReq(tuUsuario(false)), tuMotor(false)))->toThrow(HttpException::class)
        // No motor de verdade: dono da 98 com a sessão na 99 também não passa.
        ->and(fn () => app(TelaDoDonoDoMotor::class)->trabalhos(tuReq(tuUsuario(true, 98), [], 99)))->toThrow(HttpException::class)
        ->and(app('router')->getRoutes()->getByName('jana.unica.trabalhos')?->gatherMiddleware())->toContain('auth', 'SetSessionData', 'can:jana.access');
});

it('UC-JUNICA-03 · toda parte do contrato existe na montagem de /forja/motor', function () {
    $src = (string) file_get_contents(base_path('Modules/Forja/Http/Controllers/Motor/MotorController.php'));
    expect(preg_match('/public function dadosDaTela\(.*?\n    \}/s', $src, $m))->toBe(1);
    // Os artefatos (UC-JUNICA-54) só a tela única monta, em TelaDoDonoDoMotor::dados.
    $daTela = (string) file_get_contents(base_path('Modules/Forja/Services/Motor/TelaDoDonoDoMotor.php'));
    expect(preg_match('/public function dados\(.*?\n    \}/s', $daTela, $t))->toBe(1);
    foreach (TelaDoDono::PARTES as $parte) {
        expect($parte === 'artefatos' ? $t[0] : $m[0])->toContain("'{$parte}'");
    }
});

it('UC-JUNICA-09 · [T0] Ajustes recebe só os módulos que a pessoa pode configurar, na empresa dela', function () {
    $modulo = new class implements ModuloConectado
    {
        public array $vistas = [];

        public function modulo(): string { return 'Teste'; }

        public function nome(): string { return 'Módulo de teste'; }

        public function podeConfigurar(Authorizable $usuario, int $businessId): bool
        {
            $this->vistas[] = $businessId;

            return $usuario->ehDono && $businessId === 98;
        }

        public function ajustes(int $businessId): array { return [Ajuste::liga('x', 'Ajuste X', true)]; }

        public function salvar(int $businessId, string $chave, bool|int|string $valor): void {}

        public function telaCompleta(): ?string { return null; }
    };
    app()->instance('tu.modulo', $modulo);
    app()->tag('tu.modulo', ModuloConectado::TAG);
    $nomes = fn (User $u, int $empresa = 98) => array_column((tuProps(tuReq($u, [], $empresa))['modulos'])(), 'modulo');

    expect(tuProps(tuReq(tuUsuario(false)))['modulos'])->toBeInstanceOf(DeferProp::class)
        ->and($modulo->vistas)->toBe([]) // nada roda antes da primeira pintura
        ->and($nomes(tuUsuario(true)))->toBe(['Teste'])
        ->and($nomes(tuUsuario(false)))->toBe([])
        ->and($nomes(tuUsuario(true, 99), 99))->toBe([])
        ->and($modulo->vistas)->toBe([98, 98, 99]);
});

it('UC-JUNICA-05 · a rota usa o grupo protegido da Jana', function () {
    $rota = app('router')->getRoutes()->getByName('jana.unica');

    expect($rota)->not->toBeNull()
        ->and($rota->uri())->toBe('ia/unica')
        ->and($rota->gatherMiddleware())->toContain('auth', 'SetSessionData', 'can:jana.access');
});

it('UC-JUNICA-25 · com a IA fora a prop traz motivo e desde, para dono e não dono', function () {
    config(['cache.default' => 'array']);
    Cache::flush();
    Cache::forever(MonitorDaIa::CHAVE_ESTADO, [
        'motivo' => MonitorDaIa::SEM_CREDITO,
        'desde' => '2026-12-10T14:05:00-03:00',
        'falhas' => 40,
        'avisado' => true,
    ]);

    foreach ([true, false] as $dono) {
        tuMotor($dono);
        // Só motivo e desde: contagem de falhas e se já avisou ficam no servidor.
        expect(tuProps(tuReq(tuUsuario($dono)))['iaFora'])
            ->toBe(['motivo' => 'sem_credito', 'desde' => '2026-12-10T14:05:00-03:00']);
    }
});

it('UC-JUNICA-25 · com a IA respondendo a prop vem null', function () {
    config(['cache.default' => 'array']);
    Cache::flush();
    tuMotor(true);

    expect(tuProps(tuReq(tuUsuario(true))))->toHaveKey('iaFora')
        ->and(tuProps(tuReq(tuUsuario(true)))['iaFora'])->toBeNull();
});

it('UC-JUNICA-51 · o "+" oferece orçamento só a quem a Jana monta orçamento pela conversa', function (bool $disponivel) {
    tuMotor(true);
    $contrato = Mockery::mock(\App\Contracts\Motor\OrcamentoNaConversa::class);
    $contrato->shouldReceive('disponivelPara')->with(98, 10)->andReturn($disponivel);
    app()->instance(\App\Contracts\Motor\OrcamentoNaConversa::class, $contrato);

    expect(tuProps(tuReq(tuUsuario(true)))['orcamentoPelaConversa'])->toBe($disponivel);
})->with([true, false]);

it('UC-JUNICA-51 · se o contrato do orçamento falhar, o "+" fica sem orçamento e a tela abre', function () {
    tuMotor(true);
    $contrato = Mockery::mock(\App\Contracts\Motor\OrcamentoNaConversa::class);
    $contrato->shouldReceive('disponivelPara')->andThrow(new RuntimeException('sem forja'));
    app()->instance(\App\Contracts\Motor\OrcamentoNaConversa::class, $contrato);

    expect(tuProps(tuReq(tuUsuario(true)))['orcamentoPelaConversa'])->toBeFalse();
});

/** Trabalhos longos de mentira: guarda por qual empresa e desde quando a tela perguntou. */
function tuTrabalhosLongos(int $quantos): object
{
    $fake = new class($quantos) implements TrabalhosLongosDoMes
    {
        /** @var list<array{int, string}> */
        public array $perguntas = [];

        public function __construct(private int $n) {}

        public function quantos(int $businessId, CarbonInterface $desde): int
        {
            $this->perguntas[] = [$businessId, $desde->toDateTimeString()];

            return $this->n;
        }
    };
    app()->instance(TrabalhosLongosDoMes::class, $fake);

    return $fake;
}

it('UC-JUNICA-49 · [T0] o uso da IA do mês conta só as respostas da Jana na empresa da sessão', function () {
    tuMotor(true);
    $longos = tuTrabalhosLongos(7);
    $msg = fn (int $conversa, string $role, $quando) => DB::table('jana_mensagens')->insert(['conversa_id' => $conversa, 'role' => $role, 'content' => 'x', 'created_at' => $quando]);
    $msg(1, 'assistant', now());
    $msg(2, 'assistant', now());          // outra pessoa, mesma empresa: conta (o plano é da empresa)
    $msg(1, 'user', now());               // fala da pessoa: não conta
    $msg(1, 'assistant', now()->subMonthNoOverflow()->startOfMonth()); // mês passado: não conta
    $msg(3, 'assistant', now());          // empresa 99: não conta

    $props = tuProps(tuReq(tuUsuario(true)));

    expect($props['usoDaIa'])->toBeInstanceOf(DeferProp::class)
        ->and(($props['usoDaIa'])()['respostas'])->toBe(2)
        // Pedir a 99 com a sessão na 98 também não vaza: o escopo da empresa da Mensagem segura.
        ->and(TelaUnicaController::usoDaIaNoMes(99)['respostas'])->toBe(0)
        // Os trabalhos longos vêm do contrato do motor, perguntados pela empresa da sessão, desde o dia 1º.
        ->and(($props['usoDaIa'])()['trabalhosLongos'])->toBe(7)
        ->and($longos->perguntas[0])->toBe([98, now()->startOfMonth()->toDateTimeString()]);
});

it('UC-JUNICA-49 · a franquia do Pro vem do servidor, não da tela', function () {
    tuMotor(true);
    tuTrabalhosLongos(0);
    config(['copiloto.pro_franquia' => ['respostas' => 1000, 'trabalhos_longos' => 100]]);
    expect(TelaUnicaController::usoDaIaNoMes(98)['franquia'])->toBe(['respostas' => 1000, 'trabalhosLongos' => 100]);

    config(['copiloto.pro_franquia' => ['respostas' => 2000, 'trabalhos_longos' => 150]]);
    expect(TelaUnicaController::usoDaIaNoMes(98)['franquia'])->toBe(['respostas' => 2000, 'trabalhosLongos' => 150]);
});

/** AlertaService de mentira: a conta tem teste próprio (AlertasContratoTest); aqui só o que a tela pega. */
function tuAlertas(array $linhas): object
{
    $alertas = new class($linhas) extends \Modules\Jana\Services\AlertaService
    {
        public array $pedidas = [];

        public function __construct(private array $linhas) {}

        public function listar(int $businessId, array $lidasPorMeta = []): array
        {
            $this->pedidas[] = $businessId;

            return $this->linhas;
        }
    };
    app()->instance(\Modules\Jana\Services\AlertaService::class, $alertas);

    return $alertas;
}

function tuAlerta(int $id, float $desvio, bool $dispara): array
{
    return ['id' => $id, 'meta' => "Meta {$id}", 'slug' => "m{$id}", 'unidade' => 'R$', 'data_ref' => '2026-12-16',
        'projetado' => 100.0, 'realizado' => 100.0 + $desvio, 'desvio_pct' => $desvio, 'severidade' => 'alta',
        'dispara' => $dispara, 'status' => 'novo'];
}

it('UC-JUNICA-45 · Avisos da Jana: só os desvios que passaram do corte, o maior primeiro, da empresa da sessão', function () {
    $alertas = tuAlertas([tuAlerta(1, -12.0, true), tuAlerta(2, -5.0, false), tuAlerta(3, 40.0, true)]);
    tuMotor(true);
    $props = tuProps(tuReq(tuUsuario(true)));

    expect($props['avisos'])->toBeInstanceOf(DeferProp::class)->and($alertas->pedidas)->toBe([]);
    $avisos = ($props['avisos'])();
    expect(array_column($avisos, 'id'))->toBe([3, 1])
        ->and($avisos[0])->toBe(['id' => 3, 'meta' => 'Meta 3', 'unidade' => 'R$', 'projetado' => 100.0, 'realizado' => 140.0, 'desvio_pct' => 40.0, 'data_ref' => '2026-12-16'])
        ->and($alertas->pedidas)->toBe([98]);
});

it('UC-JUNICA-45 · quem não é dono não recebe avisos, nem a conta roda', function () {
    $alertas = tuAlertas([tuAlerta(1, -12.0, true)]);
    tuMotor(false);
    $props = tuProps(tuReq(tuUsuario(false)));

    expect($props)->not->toHaveKey('avisos')
        ->and($alertas->pedidas)->toBe([])
        ->and(TelaUnicaController::avisosDaJana(0))->toBe([]);
});
