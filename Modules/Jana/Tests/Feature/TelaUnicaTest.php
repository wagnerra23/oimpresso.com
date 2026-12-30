<?php

declare(strict_types=1);

use App\Contracts\Jana\Ajuste;
use App\Contracts\Jana\ModuloConectado;
use App\Contracts\Motor\TelaDoDono;
use App\Contracts\Motor\TrabalhosLongosDoMes;
use App\User;
use Carbon\CarbonImmutable;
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
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Services\Ai\LaravelAiSdkDriver;
use Modules\Jana\Services\AssuntosDaJana;
use Modules\Jana\Services\CombinadosDoAssunto;
use Modules\Jana\Services\IaFora\MonitorDaIa;
use Modules\Jana\Services\RegistroDoDono;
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
    // A Conversa tem LogsActivity: a conversa de um assunto nasce pelo Eloquent, e activity_log não é
    // garantida aqui (outro arquivo pode apagá-la antes). O log de auditoria não é o que este arquivo testa.
    config(['activitylog.enabled' => false]);
    foreach (['jana_conversas', 'jana_mensagens', 'jana_sugestoes', 'jana_assuntos'] as $t) {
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
        $t->boolean('falhou')->nullable();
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
    (require base_path('Modules/Jana/Database/Migrations/2026_12_16_120000_create_jana_assuntos_table.php'))->up();
    (require base_path('Modules/Jana/Database/Migrations/2026_12_16_130000_add_combinados_to_jana_assuntos.php'))->up();
    // Assuntos de partida (UC-JUNICA-55): no teste a empresa 98 tem o Financeiro e a 99 não tem nada.
    app()->instance(AssuntosDaJana::class, new AssuntosDaJana(fn (int $biz, string $m): bool => $biz === 98 && $m === 'financeiro_module'));
    // As chaves da Jana saíram em 2026-12-17 (decisão [W]): nenhuma chave ligada no teste.
    config(['feature-flags.forced_on' => '']);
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

        /** O que `doResponsavel` devolve (ADR 0506). */
        public ?array $responsavel = null;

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

        public function doResponsavel(Request $request): ?array
        {
            return $this->dono ? null : $this->responsavel;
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

it('UC-JUNICA-01 · vale para toda empresa, sem chave (decisão [W] 2026-12-17); sem empresa, volta ao Painel', function () {
    expect(TelaUnicaController::ligada(98))->toBeTrue()
        ->and(TelaUnicaController::ligada(99))->toBeTrue()
        ->and(TelaUnicaController::ligada(0))->toBeFalse();
});

it('UC-JUNICA-01 · o menu da Jana entra pela tela única', function () {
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
    // As sugestões (UC-JUNICA-72) e os artefatos (UC-JUNICA-54) só a tela única monta, em TelaDoDonoDoMotor::dados:
    // /forja/motor não paga as leituras.
    $daTela = (string) file_get_contents(base_path('Modules/Forja/Services/Motor/TelaDoDonoDoMotor.php'));
    expect(preg_match('/public function dados\(.*?\n    \}/s', $daTela, $t))->toBe(1);
    foreach (TelaDoDono::PARTES as $parte) {
        expect(in_array($parte, ['sugestoes', 'artefatos'], true) ? $t[0] : $m[0])->toContain("'{$parte}'");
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

it('UC-JUNICA-55 · [T0] os assuntos de partida vêm dos módulos da empresa, de cada pessoa, e não entram nas conversas anteriores', function () {
    $ass = app(AssuntosDaJana::class);
    // Antes de entrar na sessão da 98 (o escopo da empresa vale daí em diante).
    $daOutra = $ass->daPessoa(99, 10)[0]['conversa_id'];

    expect(array_column($ass->daPessoa(98, 10), 'nome'))->toBe(['Cobrança', 'Vendas', 'Contas e notas'])
        ->and(DB::table('jana_assuntos')->where('business_id', 99)->pluck('nome')->all())->toBe(['Vendas'])
        ->and($ass->daPessoa(98, 10)[0])->toHaveKeys(['id', 'nome', 'conversa_id', 'meu'])
        ->and($ass->daPessoa(98, 10)[0]['meu'])->toBeFalse()
        ->and($ass->daPessoa(0, 10))->toBe([]);
    // Abrir de novo não duplica.
    expect(DB::table('jana_assuntos')->where('business_id', 98)->where('user_id', 10)->count())->toBe(3);

    $cobranca = $ass->daPessoa(98, 10)[0]['conversa_id'];
    // Sem chave desde 2026-12-17 (decisão [W]): toda empresa válida leva Assuntos.
    expect(AssuntosDaJana::ligada(98))->toBeTrue()
        ->and(AssuntosDaJana::ligada(0))->toBeFalse();

    $props = tuProps(tuReq(tuUsuario(false), ['conversa' => $cobranca]));
    expect($props['assunto'])->toBe(['id' => $ass->daPessoa(98, 10)[0]['id'], 'nome' => 'Cobrança', 'meu' => false, 'combinados' => [], 'perguntas' => ['Quem está devendo?'], 'decisoes' => AssuntosDaJana::DECISOES['Cobrança']])
        ->and($props['assuntos'])->toBeInstanceOf(DeferProp::class)
        ->and(array_column(($props['assuntos'])(), 'nome'))->toBe(['Cobrança', 'Vendas', 'Contas e notas']);

    // A conversa do assunto não vira a conversa de hoje nem aparece em Anteriores.
    $hoje = tuProps(tuReq(tuUsuario(false)));
    expect($hoje['assunto'])->toBeNull()
        ->and((int) $hoje['conversa']['id'])->not->toBe($cobranca)
        ->and(array_column((new ReflectionMethod(TelaUnicaController::class, 'buildConversasListPayload'))->invoke(app(TelaUnicaController::class), 98, 10, null)['recentes'], 'titulo'))->not->toContain('Cobrança');

    // Conversa de assunto de outra empresa não abre aqui.
    expect(fn () => tuProps(tuReq(tuUsuario(false), ['conversa' => $daOutra])))->toThrow(ModelNotFoundException::class);
});

it('UC-JUNICA-87 · [T0] a conversa sem nome aparece com a primeira pergunta da pessoa; o gravado e as de outra pessoa ou empresa ficam como estão', function () {
    $msg = fn (int $conversa, string $role, string $texto) => DB::table('jana_mensagens')->insert(['conversa_id' => $conversa, 'role' => $role, 'content' => $texto, 'created_at' => now(), 'updated_at' => now()]);
    foreach ([[21, 98, 10, 'Nova conversa'], [22, 98, 10, 'Nova conversa'], [23, 98, 10, 'Fechamento'], [24, 98, 10, null], [25, 98, 11, 'Nova conversa'], [26, 99, 10, 'Nova conversa']] as [$id, $biz, $user, $titulo]) {
        DB::table('jana_conversas')->insert(['id' => $id, 'business_id' => $biz, 'user_id' => $user, 'titulo' => $titulo, 'status' => 'ativa', 'iniciada_em' => now()]);
    }
    $msg(21, 'assistant', 'Bom dia.');
    $msg(21, 'user', "Quem está\n devendo?");
    $msg(21, 'user', 'E o que vence amanhã?');
    $msg(22, 'assistant', 'Bom dia.');
    $msg(23, 'user', 'Fecha o mês para mim');
    $msg(24, 'user', str_repeat('a', 200));
    $msg(25, 'user', 'pergunta de outra pessoa');
    $msg(26, 'user', 'pergunta de outra empresa');

    tuReq(tuUsuario(false));
    $lista = (new ReflectionMethod(TelaUnicaController::class, 'buildConversasListPayload'))->invoke(app(TelaUnicaController::class), 98, 10, null)['recentes'];
    $por = array_column($lista, null, 'id');

    expect($por['21']['titulo'])->toBe('Quem está devendo?')
        ->and($por['21']['tem_pergunta'])->toBeTrue()
        // Só a Jana falou: segue sem nome, e a lista sabe que ninguém perguntou nada.
        ->and($por['22']['titulo'])->toBe('Nova conversa')
        ->and($por['22']['tem_pergunta'])->toBeFalse()
        // O nome que já existe não é trocado.
        ->and($por['23']['titulo'])->toBe('Fechamento')
        ->and($por['23']['tem_pergunta'])->toBeTrue()
        ->and(mb_strlen($por['24']['titulo']))->toBe(90)
        ->and($por)->not->toHaveKey('25')
        ->and($por)->not->toHaveKey('26')
        ->and(DB::table('jana_conversas')->where('id', 21)->value('titulo'))->toBe('Nova conversa');
});

it('UC-JUNICA-89 · [T0] cada assunto diz as decisões que entram nele e a última mensagem da pessoa; a de outra pessoa ou empresa não conta', function () {
    $ass = app(AssuntosDaJana::class);
    $ass->criar(98, 10, 'Feira');
    $de = fn (int $biz, int $user, string $nome) => collect($ass->daPessoa($biz, $user))->firstWhere('nome', $nome);
    $msg = fn (int $conversa, string $role, string $em) => DB::table('jana_mensagens')->insert(['conversa_id' => $conversa, 'role' => $role, 'content' => 'x', 'created_at' => $em, 'updated_at' => $em]);
    $msg($de(98, 10, 'Cobrança')['conversa_id'], 'user', '2026-12-28 09:00:00');
    $msg($de(98, 10, 'Cobrança')['conversa_id'], 'assistant', '2026-12-29 10:00:00');
    // Mensagem de sistema não é conversa: não muda o dia da linha.
    $msg($de(98, 10, 'Cobrança')['conversa_id'], 'system', '2026-12-30 10:00:00');
    $msg($de(98, 11, 'Vendas')['conversa_id'], 'user', '2026-12-30 10:00:00');
    $msg($de(99, 10, 'Vendas')['conversa_id'], 'user', '2026-12-30 10:00:00');

    expect($de(98, 10, 'Cobrança')['ultima_em'])->toStartWith('2026-12-29T10:00:00')
        ->and($de(98, 10, 'Cobrança')['decisoes'])->toContain('cobrar_cliente')
        ->and($de(98, 10, 'Vendas')['ultima_em'])->toBeNull()
        ->and($de(98, 10, 'Feira')['decisoes'])->toBe([]);
});

it('UC-JUNICA-55 · criar dá nome de 1 a 24 letras sem repetir; só o criado se apaga, e as mensagens voltam para Tudo', function () {
    $ass = app(AssuntosDaJana::class);
    $conversa = $ass->criar(98, 10, '  Instalações  ');
    $meu = collect($ass->daPessoa(98, 10))->firstWhere('nome', 'Instalações');

    expect($meu['conversa_id'])->toBe($conversa)->and($meu['meu'])->toBeTrue()
        ->and(array_column($ass->daPessoa(98, 10), 'nome'))->toBe(['Cobrança', 'Vendas', 'Contas e notas', 'Instalações'])
        ->and(array_column($ass->daPessoa(98, 11), 'nome'))->not->toContain('Instalações');
    foreach (['', str_repeat('a', 25), 'instalações', 'Vendas'] as $ruim) {
        expect(fn () => $ass->criar(98, 10, $ruim))->toThrow(InvalidArgumentException::class);
    }

    DB::table('jana_mensagens')->insert(['conversa_id' => $conversa, 'role' => 'user', 'content' => 'a lona chegou?']);
    $vendas = collect($ass->daPessoa(98, 10))->firstWhere('nome', 'Vendas');
    expect(fn () => $ass->apagar(98, 10, $vendas['id']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $ass->apagar(99, 10, $meu['id']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $ass->apagar(98, 11, $meu['id']))->toThrow(InvalidArgumentException::class);

    $ass->apagar(98, 10, $meu['id']);
    expect(array_column($ass->daPessoa(98, 10), 'nome'))->not->toContain('Instalações')
        ->and(DB::table('jana_mensagens')->where('content', 'a lona chegou?')->value('conversa_id'))->toBe(1)
        ->and(DB::table('jana_conversas')->where('id', $conversa)->exists())->toBeFalse()
        ->and(app('router')->getRoutes()->getByName('jana.unica.assuntos.apagar')?->uri())->toBe('ia/unica/assuntos/{id}');
});

it('UC-JUNICA-63 · [T0] em Tudo entram as mensagens de hoje dos assuntos da pessoa, cada uma com o assunto; fora de Tudo, não', function () {
    $ass = app(AssuntosDaJana::class);
    $daOutraEmpresa = collect($ass->daPessoa(99, 10))->firstWhere('nome', 'Vendas')['conversa_id'];
    $porNome = collect($ass->daPessoa(98, 10))->keyBy('nome');
    $cobranca = $porNome['Cobrança'];
    $daOutraPessoa = collect($ass->daPessoa(98, 11))->firstWhere('nome', 'Vendas')['conversa_id'];
    $msg = fn (int $conversa, string $texto, $quando) => DB::table('jana_mensagens')->insert(['conversa_id' => $conversa, 'role' => 'user', 'content' => $texto, 'created_at' => $quando, 'updated_at' => $quando]);
    $msg(1, 'Bom dia, Jana', now()->addMinute());
    $msg($cobranca['conversa_id'], 'Quem está devendo?', now()->addMinutes(2));
    $msg($cobranca['conversa_id'], 'de ontem', now()->subDay());
    $msg($daOutraPessoa, 'da outra pessoa', now()->addMinutes(3));
    $msg($daOutraEmpresa, 'da outra empresa', now()->addMinutes(3));

    $linhas = fn (array $props) => collect($props['mensagens'])->map(fn ($m) => is_array($m) ? $m : $m->toArray())->values();

    $tudo = $linhas(tuProps(tuReq(tuUsuario(false))));
    expect($tudo->pluck('content')->all())->toBe(['Bom dia, Jana', 'Quem está devendo?'])
        ->and($tudo[0])->not->toHaveKey('assunto')
        ->and($tudo[1]['assunto'])->toBe(['id' => $cobranca['id'], 'nome' => 'Cobrança', 'conversa_id' => $cobranca['conversa_id']]);

    // Dentro do assunto: só as mensagens dele, sem selo.
    $noAssunto = $linhas(tuProps(tuReq(tuUsuario(false), ['conversa' => $cobranca['conversa_id']])));
    expect($noAssunto->pluck('content')->sort()->values()->all())->toBe(['Quem está devendo?', 'de ontem'])
        ->and($noAssunto->every(fn ($m) => ! array_key_exists('assunto', $m)))->toBeTrue();
});

it('UC-JUNICA-57 · cada assunto de partida traz as perguntas prontas dele; o criado pela pessoa, nenhuma', function () {
    $ass = app(AssuntosDaJana::class);
    $daPessoa = $ass->criar(98, 10, 'Instalações');
    $porNome = collect($ass->daPessoa(98, 10))->keyBy('nome');

    expect($ass->daConversa(98, 10, $porNome['Cobrança']['conversa_id'])['perguntas'])->toBe(['Quem está devendo?'])
        ->and($ass->daConversa(98, 10, $porNome['Vendas']['conversa_id'])['perguntas'])->toBe(['Faça um relatório das vendas do mês'])
        ->and($ass->daConversa(98, 10, $porNome['Contas e notas']['conversa_id'])['perguntas'])->toBe(['Como está o caixa da semana?'])
        ->and($ass->daConversa(98, 10, $daPessoa)['perguntas'])->toBe([])
        // Outra pessoa não abre o assunto desta.
        ->and($ass->daConversa(98, 11, $daPessoa))->toBeNull()
        // Toda pergunta de partida tem um assunto de partida, e nenhuma cita cliente de exemplo.
        ->and(array_diff(array_keys(AssuntosDaJana::PERGUNTAS), array_keys(AssuntosDaJana::DE_PARTIDA)))->toBe([])
        ->and(implode(' ', array_merge(...array_values(AssuntosDaJana::PERGUNTAS))))->not->toContain('Bar do Zé');
});

it('UC-JUNICA-59 · cada assunto de partida leva os tipos de decisão dele; o criado pela pessoa, nenhum; recado a uma pessoa só em Tudo', function () {
    $ass = app(AssuntosDaJana::class);
    $daPessoa = $ass->criar(98, 10, 'Instalações');
    $porNome = collect($ass->daPessoa(98, 10))->keyBy('nome');

    expect($ass->daConversa(98, 10, $porNome['Cobrança']['conversa_id'])['decisoes'])->toBe(['cobrar_cliente', 'lembrar_antes_vencimento', 'lembrar_titulo_grande'])
        ->and($ass->daConversa(98, 10, $porNome['Contas e notas']['conversa_id'])['decisoes'])->toBe(['corrigir_nfe_rejeitada', 'aprovar_pagamento', 'revisar_furo_caixa', 'renovar_certificado'])
        ->and($ass->daConversa(98, 10, $porNome['Vendas']['conversa_id'])['decisoes'])->toContain('orcamento_pela_conversa')
        ->and($ass->daConversa(98, 10, $daPessoa)['decisoes'])->toBe([])
        // A 98 não tem Produção: as decisões de Produção ficam só em Tudo.
        ->and($porNome->has('Produção'))->toBeFalse();

    $tipos = array_merge(...array_values(AssuntosDaJana::DECISOES));
    // Cada tipo em um assunto só; o recado a uma pessoa fica fora (só em Tudo).
    expect(count($tipos))->toBe(count(array_unique($tipos)))
        ->and($tipos)->not->toContain('mensagem_a_pessoa')
        ->and(array_diff(array_keys(AssuntosDaJana::DECISOES), array_keys(AssuntosDaJana::DE_PARTIDA)))->toBe([]);

    // Todo tipo existe no motor da Forja (um erro de digitação esconderia a decisão do assunto).
    $doMotor = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('Modules/Forja/Services/Motor'))) as $arq) {
        if ($arq->isFile() && $arq->getExtension() === 'php' && preg_match_all("/const ACAO = '([a-z_]+)'/", (string) file_get_contents($arq->getPathname()), $m)) {
            array_push($doMotor, ...$m[1]);
        }
    }
    expect(array_values(array_diff($tipos, $doMotor)))->toBe([]);
});

it('UC-JUNICA-56 · [T0] "lembre que" num assunto guarda só nele, responde sem a IA e vai junto para a IA dali', function () {
    $ass = app(AssuntosDaJana::class);
    $comb = app(CombinadosDoAssunto::class);
    [$cobranca, $vendas] = $ass->daPessoa(98, 10);
    $daOutraPessoa = $ass->daPessoa(98, 11)[0];
    // SUPERADMIN: o teste lê a conversa sem sessão; o serviço confere empresa e pessoa.
    $conv = fn (int $id): Conversa => Conversa::query()->withoutGlobalScopes()->findOrFail($id);
    $combinados = fn (int $user, array $a): array => $ass->daConversa(98, $user, $a['conversa_id'])['combinados'];

    expect((new LaravelAiSdkDriver())->responderChat($conv($cobranca['conversa_id']), 'Lembre que  o João só paga no dia 10.'))
        ->toBe('Guardei, e vale só em Cobrança.')
        ->and($combinados(10, $cobranca))->toBe(['O João só paga no dia 10'])
        ->and($combinados(10, $vendas))->toBe([])
        ->and($combinados(11, $daOutraPessoa))->toBe([])
        ->and($comb->paraConversa($conv($cobranca['conversa_id'])))->toContain('assunto "Cobrança"')->toContain('- O João só paga no dia 10')
        ->and($comb->paraConversa($conv($vendas['conversa_id'])))->toBe('')
        // Em Tudo e em pergunta comum, segue o caminho de sempre.
        ->and($comb->guardarSePedido($conv(1), 'lembre que o caixa fecha às 18h'))->toBeNull()
        ->and($comb->guardarSePedido($conv($cobranca['conversa_id']), 'quem está devendo?'))->toBeNull();

    foreach ([[99, 10, 0], [98, 11, 0], [98, 10, 5]] as [$biz, $user, $indice]) {
        expect(fn () => $comb->esquecer($biz, $user, $cobranca['id'], $indice))->toThrow(InvalidArgumentException::class);
    }
    $comb->esquecer(98, 10, $cobranca['id'], 0);
    expect($combinados(10, $cobranca))->toBe([])
        ->and(app('router')->getRoutes()->getByName('jana.unica.assuntos.combinado.esquecer')?->uri())->toBe('ia/unica/assuntos/{id}/combinados/{indice}');
});

it('UC-JUNICA-75 · [T0] o topo do assunto traz a última conversa de um dia anterior, só da pessoa e da empresa dela', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 10:00:00'));
    $ass = app(AssuntosDaJana::class);
    [$cobranca, $vendas, $contas] = $ass->daPessoa(98, 10);
    $daOutraPessoa = $ass->daPessoa(98, 11)[0]['conversa_id'];
    $daOutraEmpresa = $ass->daPessoa(99, 10)[0]['conversa_id'];
    $msg = function (int $conversa, string $role, string $texto, string $quando): int {
        return (int) DB::table('jana_mensagens')->insertGetId(['conversa_id' => $conversa, 'role' => $role, 'content' => $texto, 'created_at' => $quando, 'updated_at' => $quando]);
    };
    $c = $cobranca['conversa_id'];
    $msg($c, 'user', 'Pergunta de anteontem', '2026-12-15 09:00:00');
    $msg($c, 'assistant', 'Resposta de anteontem', '2026-12-15 09:00:05');
    $ontem = $msg($c, 'user', 'O cliente   7 pagou?', '2026-12-16 15:00:00');
    $msg($c, 'assistant', 'Ainda não. '.str_repeat('Detalhe ', 40), '2026-12-16 15:00:05');
    // A de hoje já aparece na conversa logo abaixo: não vai para o topo.
    $msg($c, 'user', 'Pergunta de hoje', '2026-12-17 08:00:00');
    $msg($vendas['conversa_id'], 'user', 'Vendas de sábado', '2026-12-12 11:00:00');
    $msg($contas['conversa_id'], 'user', 'Caixa do começo do mês', '2026-12-01 11:00:00');
    $msg($contas['conversa_id'], 'user', 'Só hoje', '2026-12-17 09:00:00');
    // Mensagens de outra pessoa e de outra empresa, que nunca podem aparecer aqui.
    $msg($daOutraPessoa, 'user', 'Da outra pessoa', '2026-12-16 16:00:00');
    $msg($daOutraEmpresa, 'user', 'Da outra empresa', '2026-12-16 16:00:00');

    $ultima = $ass->ultimaConversa(98, 10, $c);
    expect($ultima)->toMatchArray(['mensagem_id' => $ontem, 'quando' => 'ontem', 'pergunta' => 'O cliente 7 pagou?'])
        ->and($ultima['resposta'])->toStartWith('Ainda não.')->toEndWith('…')
        ->and(mb_strlen($ultima['resposta']))->toBeLessThanOrEqual(160)
        ->and($ass->ultimaConversa(98, 10, $vendas['conversa_id']))->toMatchArray(['quando' => 'sábado', 'pergunta' => 'Vendas de sábado', 'resposta' => null])
        ->and($ass->ultimaConversa(98, 10, $contas['conversa_id'])['quando'])->toBe('em 01/12')
        // Conversa de outra pessoa ou de outra empresa, ou que não é de assunto: nada.
        ->and($ass->ultimaConversa(98, 11, $c))->toBeNull()
        ->and($ass->ultimaConversa(98, 10, $daOutraPessoa))->toBeNull()
        ->and($ass->ultimaConversa(99, 10, $c))->toBeNull()
        ->and($ass->ultimaConversa(98, 10, $daOutraEmpresa))->toBeNull()
        ->and($ass->ultimaConversa(98, 10, 1))->toBeNull();

    // Na tela: vem depois da primeira pintura; em Tudo, nada.
    $props = tuProps(tuReq(tuUsuario(false), ['conversa' => $c]));
    expect($props['ultimaDoAssunto'])->toBeInstanceOf(DeferProp::class)
        ->and(($props['ultimaDoAssunto'])()['pergunta'])->toBe('O cliente 7 pagou?')
        ->and((tuProps(tuReq(tuUsuario(false)))['ultimaDoAssunto'])())->toBeNull();
});

it('UC-JUNICA-55 · [T0] a conversa do assunto cabe em jana_conversas.status (o enum nasceu só com ativa e arquivada)', function () {
    Schema::drop('jana_conversas');
    Schema::create('jana_conversas', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->string('titulo')->nullable();
        $t->enum('status', ['ativa', 'arquivada'])->default('ativa');
        $t->timestamp('iniciada_em')->nullable();
        $t->timestamps();
    });
    $doAssunto = fn () => DB::table('jana_conversas')->insert(['business_id' => 98, 'user_id' => 10, 'titulo' => 'Cobrança', 'status' => 'assunto']);
    expect($doAssunto)->toThrow(\Illuminate\Database\QueryException::class);

    (require base_path('Modules/Jana/Database/Migrations/2026_12_16_121000_jana_conversas_aceita_status_assunto.php'))->up();
    $doAssunto();
    expect(DB::table('jana_conversas')->where('status', 'assunto')->count())->toBe(1);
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

/** Livro de aprovações sintético (sem as chaves estrangeiras da migration), com 4 linhas de 2 empresas. */
function tuLivroDeAprovacoes(): void
{
    Schema::dropIfExists('jana_acao_aprovacoes');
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
    if (! Schema::hasTable('users')) {
        Schema::create('users', function ($t) {
            $t->increments('id');
            $t->string('username')->nullable();
            $t->string('email')->nullable();
            $t->unsignedInteger('business_id')->nullable();
            $t->string('first_name')->nullable();
            $t->string('status')->nullable();
            $t->boolean('allow_login')->default(true);
            $t->timestamps();
        });
    }
    DB::table('users')->updateOrInsert(['id' => 11], ['username' => 'maria98', 'email' => 'maria98@exemplo.test', 'business_id' => 98, 'first_name' => 'Maria', 'status' => 'active', 'allow_login' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $em = fn (string $d) => ['aprovada_em' => $d, 'created_at' => $d, 'updated_at' => $d];
    DB::table('jana_acao_aprovacoes')->insert([
        ['business_id' => 98, 'user_id' => 10, 'acao_key' => 'forja_motor.cobrar_cliente', 'status' => 'aprovada', 'previa' => "Oi, tudo bem?\nSegue o boleto.", 'contexto' => json_encode(['aprovador' => 'dono:10', 'origem' => 'celular'])] + $em('2026-12-16 09:12:00'),
        ['business_id' => 98, 'user_id' => 10, 'acao_key' => 'forja_motor.lembrar_antes_vencimento', 'status' => 'aprovada', 'previa' => 'Lembrar do boleto de amanhã', 'contexto' => json_encode(['aprovador' => 'degrau:3'])] + $em('2026-12-15 18:00:00'),
        ['business_id' => 98, 'user_id' => 11, 'acao_key' => 'forja_motor.mensagem_a_pessoa', 'status' => 'desfeita', 'previa' => 'Avisar o fornecedor', 'contexto' => json_encode(['aprovador' => 'dono:11', 'origem' => 'whatsapp'])] + $em('2026-12-14 10:40:00'),
        ['business_id' => 99, 'user_id' => 10, 'acao_key' => 'forja_motor.cobrar_cliente', 'status' => 'aprovada', 'previa' => 'Da outra empresa', 'contexto' => null] + $em('2026-12-16 08:00:00'),
        ['business_id' => 98, 'user_id' => 10, 'acao_key' => 'regua-whatsapp', 'status' => 'aprovada', 'previa' => 'Velha demais', 'contexto' => null] + $em('2026-10-01 08:00:00'),
    ]);
}

it('UC-JUNICA-58 · [T0] o Registro lista só as aprovações da empresa, dos últimos 30 dias, com quem, por onde e se foi desfeita', function () {
    tuLivroDeAprovacoes();
    $lista = app(RegistroDoDono::class)->lista(98, 10, CarbonImmutable::parse('2026-12-17 12:00:00'));

    expect(array_column($lista, 'oque'))->toBe(['Oi, tudo bem?', 'Lembrar do boleto de amanhã', 'Avisar o fornecedor'])
        ->and(array_column($lista, 'tipo'))->toBe(['Cobrança', 'Lembrete antes do vencimento', 'Recado'])
        ->and(array_column($lista, 'quem'))->toBe(['Você', 'Sua regra "faz e me avisa"', 'Maria'])
        ->and(array_column($lista, 'onde'))->toBe(['pelo celular', 'na tela', 'pelo WhatsApp'])
        ->and(array_column($lista, 'desfeita'))->toBe([false, false, true])
        ->and(app(RegistroDoDono::class)->lista(0, 10, CarbonImmutable::now()))->toBe([]);
});

it('UC-JUNICA-58 · o Registro vai ao dono de toda empresa, sem chave; quem não é dono não recebe', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 12:00:00'));
    tuLivroDeAprovacoes();
    tuMotor(true);
    $props = tuProps(tuReq(tuUsuario(true)));
    expect($props['registro'])->toBeInstanceOf(DeferProp::class)
        ->and(array_column(($props['registro'])(), 'tipo'))->toContain('Cobrança')
        ->and(RegistroDoDono::ligada(0))->toBeFalse();

    tuMotor(false);
    expect(tuProps(tuReq(tuUsuario(false))))->not->toHaveKey('registro');
});

it('UC-SB-24 · [T0] o anel do menu conta as respostas do mês por empresa, guardadas 5 min sem misturar empresas', function () {
    Cache::flush();
    config(['copiloto.pro_franquia.respostas' => 1000]);
    $msg = fn (int $conversa, string $role) => DB::table('jana_mensagens')->insert(['conversa_id' => $conversa, 'role' => $role, 'content' => 'x', 'created_at' => now()]);
    $msg(1, 'assistant');
    $msg(2, 'assistant');
    $msg(1, 'user');       // fala da pessoa: não conta
    $msg(3, 'assistant');  // empresa 99

    // O plano Pro das duas, sem montar a assinatura do Superadmin.
    app()->instance(\App\Support\Plataforma\PlanoDaJana::class, new class extends \App\Support\Plataforma\PlanoDaJana
    {
        public function ehPro(int $businessId): bool
        {
            return true;
        }
    });

    tuProps(tuReq(tuUsuario(true)));  // sessão na empresa 98
    $uso = fn (int $biz) => (new ReflectionMethod(\App\Http\Middleware\HandleInertiaRequests::class, 'janaUsoNoMes'))
        ->invoke(app(\App\Http\Middleware\HandleInertiaRequests::class), $biz);

    expect($uso(98))->toBe(['respostas' => 2, 'franquia' => 1000, 'parada' => false, 'conversa' => true])
        // A 99 não lê o que ficou guardado da 98.
        ->and($uso(99)['respostas'])->not->toBe(2);

    // Dentro dos 5 min a conta não roda de novo: o menu sai em toda página.
    $msg(1, 'assistant');
    expect($uso(98)['respostas'])->toBe(2);
    Cache::forget('jana:uso:biz:98');
    expect($uso(98)['respostas'])->toBe(3);
});

it('UC-JUNICA-85 · quem não é dono recebe, depois da primeira pintura, só a parte de quem responde; o dono não recebe', function () {
    $motor = tuMotor(false);
    $motor->responsavel = ['areas' => ['Financeiro'], 'propostas' => [], 'motivosRecusa' => [], 'envioLigado' => false, 'emPausa' => false];
    $props = tuProps(tuReq(tuUsuario(false)));

    expect($props['ehDono'])->toBeFalse()
        ->and($props['responsavel'])->toBeInstanceOf(DeferProp::class)
        ->and(($props['responsavel'])()['areas'])->toBe(['Financeiro'])
        ->and($motor->montagens)->toBe(0);

    tuMotor(true);
    expect(tuProps(tuReq(tuUsuario(true))))->not->toHaveKey('responsavel');
});
