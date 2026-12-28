<?php

declare(strict_types=1);

use App\Contracts\Financeiro\AprovacaoDePagamento;
use App\Services\FeatureFlagService;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\AprovacaoDePagamentoDoTitulo;
use Modules\Forja\Entities\Motor\Degrau;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\AprovarPagamentoAcao;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Celular\CodigoDoCartao;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\DegrausDeConfianca;
use Modules\Forja\Services\Motor\EstadoDoCartao;
use Modules\Forja\Services\Motor\Fontes\PagamentoEsperandoAprovacaoFonte;
use Modules\Forja\Services\Motor\RelatorioMensal;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class);

/**
 * Etapa 5 da tela única da Jana ("o sim que executa", RUNBOOK-tela-unica): o título a pagar
 * esperando aprovação vira cartão (`aprovar_pagamento`), e o sim do dono NAQUELE cartão aprova o
 * título no Financeiro, pela regra do Financeiro. Nunca paga, nunca baixa, nunca muda valor,
 * vencimento ou status do título.
 *  - chave por empresa `janaSimAprovaPagamento` (GrowthBook), desligada por padrão;
 *  - o "faz e me avisa" nunca aprova; o código do WhatsApp também não (só pelo link);
 *  - a regra (pendente + permissão `financeiro.titulo.aprovar`) é do serviço do Financeiro.
 *
 * GrowthBook é dublê. Empresas fictícias 98 e 99 (ADR 0358; nunca a 1 nem a 4). Era-sqlite:
 * tabelas sintéticas, só na lane sqlite.
 *
 * @covers-us US-FORJA-014
 */
function simPagMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');

    return [
        require $dir.'2026_12_12_100000_create_forja_motor_tables.php',
        require $dir.'2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        require $dir.'2026_12_12_300000_motor_fase3_execucao.php',
        require $dir.'2026_12_12_330000_motor_fase4_regras_do_dono.php',
        require $dir.'2026_12_13_100000_forja_motor_desfazer_aprovacao.php',
        require $dir.'2026_12_13_110000_forja_motor_degraus_de_confianca.php',
        require $dir.'2026_12_13_300000_motor_envio_por_tipo_de_destinatario.php',
    ];
}

function simPagOrigem(): array
{
    return ['fin_titulos', 'contacts', 'business', 'jana_acao_aprovacoes', 'users', 'activity_log',
        'model_has_permissions', 'model_has_roles', 'role_has_permissions', 'permissions', 'roles'];
}

function simPagDerrubar(): void
{
    foreach (array_reverse(simPagMigrations()) as $m) {
        $m->down();
    }
    foreach (simPagOrigem() as $t) {
        Schema::dropIfExists($t);
    }
}

function simPagMontar(): void
{
    simPagDerrubar();
    foreach (simPagMigrations() as $m) {
        $m->up();
    }
    Schema::create('business', function ($t) {
        $t->increments('id');
        $t->string('name');
    });
    Schema::create('contacts', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->string('type')->default('supplier');
    });
    Schema::create('fin_titulos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('numero', 20)->nullable();
        $t->string('tipo');
        $t->string('status');
        $t->unsignedInteger('cliente_id')->nullable();
        $t->string('cliente_descricao')->nullable();
        $t->decimal('valor_total', 14, 2)->default(0);
        $t->decimal('valor_aberto', 14, 2)->default(0);
        $t->date('vencimento');
        $t->string('aprovacao_status')->nullable();
        $t->unsignedInteger('aprovado_by')->nullable();
        $t->timestamp('aprovado_at')->nullable();
        $t->string('aprovacao_motivo', 500)->nullable();
        $t->timestamps();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('activity_log', function ($t) {
        $t->id();
        $t->string('log_name')->nullable();
        $t->text('description');
        $t->nullableMorphs('subject', 'subject');
        $t->string('event')->nullable();
        $t->nullableMorphs('causer', 'causer');
        $t->longText('properties')->nullable();
        $t->uuid('batch_uuid')->nullable();
        $t->timestamps();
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
    Schema::create('users', function ($t) {
        $t->increments('id');
        $t->string('username', 100)->nullable();
        $t->string('email', 100)->nullable();
        $t->unsignedInteger('business_id');
        $t->string('password')->nullable();
        $t->softDeletes();
        $t->timestamps();
    });
    Schema::create('permissions', function ($t) {
        $t->bigIncrements('id');
        $t->string('name');
        $t->string('guard_name')->default('web');
        $t->timestamps();
        $t->unique(['name', 'guard_name']);
    });
    Schema::create('roles', function ($t) {
        $t->bigIncrements('id');
        $t->string('name');
        $t->string('guard_name')->default('web');
        $t->unsignedInteger('business_id')->nullable();
        $t->timestamps();
        $t->unique(['name', 'guard_name']);
    });
    Schema::create('model_has_permissions', function ($t) {
        $t->unsignedBigInteger('permission_id');
        $t->string('model_type');
        $t->unsignedBigInteger('model_id');
        $t->primary(['permission_id', 'model_id', 'model_type']);
    });
    Schema::create('model_has_roles', function ($t) {
        $t->unsignedBigInteger('role_id');
        $t->string('model_type');
        $t->unsignedBigInteger('model_id');
        $t->primary(['role_id', 'model_id', 'model_type']);
    });
    Schema::create('role_has_permissions', function ($t) {
        $t->unsignedBigInteger('permission_id');
        $t->unsignedBigInteger('role_id');
        $t->primary(['permission_id', 'role_id']);
    });
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

/** Dublê do GrowthBook: a chave liga só nas empresas listadas. */
function simPagChave(array $empresas): void
{
    app()->instance(FeatureFlagService::class, new class($empresas) extends FeatureFlagService
    {
        public function __construct(private array $empresas) {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return $flag === AprovarPagamentoAcao::CHAVE && in_array((int) ($attrs['business_id'] ?? 0), $this->empresas, true);
        }
    });
}

/** Usuário da empresa; `$como` = permissao (direta), admin (papel Admin#biz) ou nada. */
function simPagUsuario(int $id, int $biz, string $como): void
{
    DB::table('users')->insert(['id' => $id, 'username' => 'teste'.$id, 'email' => 'teste'.$id.'@exemplo.test', 'business_id' => $biz, 'created_at' => now(), 'updated_at' => now()]);
    $user = \App\User::query()->findOrFail($id);
    Permission::findOrCreate('financeiro.titulo.aprovar', 'web');
    if ($como === 'permissao') {
        $user->givePermissionTo('financeiro.titulo.aprovar');
    } elseif ($como === 'admin') {
        $user->assignRole(Role::findOrCreate('Admin#'.$biz, 'web'));
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

function simPagTitulo(int $biz, array $extra = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId(array_merge([
        'business_id'      => $biz,
        'numero'           => 'P-501',
        'tipo'             => 'pagar',
        'status'           => 'aberto',
        'cliente_id'       => 30,
        'cliente_descricao' => 'Papel Teste',
        'valor_total'      => 1200.00,
        'valor_aberto'     => 1200.00,
        'vencimento'       => '2026-12-16',
        'aprovacao_status' => 'pendente',
        'created_at'       => now(),
        'updated_at'       => now(),
    ], $extra));
}

function simPagTarefa(int $biz, int $tituloId): Tarefa
{
    return Tarefa::query()->create([
        'business_id'  => $biz,
        'ciclo_data'   => '2026-12-14',
        'objetivo'     => 'caixa',
        'acao_tipo'    => AprovarPagamentoAcao::ACAO,
        'acao_chave'   => 'aprovar_pagamento:vence_logo',
        'chave'        => 'aprovar_titulo:'.$tituloId,
        'titulo'       => 'Aprovar pagamento do título '.$tituloId,
        'explicacao'   => ['titulo_id' => $tituloId, 'fornecedor' => 'Papel Teste'],
        'rs_em_jogo'   => 1200.00,
        'chance'       => 0.5,
        'urgencia'     => 1.5,
        'minutos_dono' => 2,
        'risco'        => 0.0,
        'pontuacao'    => 100.0,
        'grupo'        => Tarefa::GRUPO_TRATADO,
        'aviso'        => 'lista',
        'status'       => Tarefa::PROPOSTA,
    ]);
}

function simPagCartao(int $biz, Tarefa $t): array
{
    return app(ExecutorDeAcoes::class)->acao(AprovarPagamentoAcao::ACAO)->preparar($biz, $t);
}

function simPagSim(int $biz, Tarefa $t, int $dono = 7): Tarefa
{
    return app(DecisaoDoDono::class)->decidir($biz, (int) $t->id, 'aprovar', $dono, null, simPagCartao($biz, $t)['hash'] ?? null);
}

function simPagRodar(int $biz, Tarefa $t, int $userId = 7): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(ExecutorDeAcoes::class)->executar($biz, $t->refresh(), $userId));
}

function simPagLinha(int $id): object
{
    return DB::table('fin_titulos')->where('id', $id)->first();
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('roda na lane sqlite (ci-sqlite-pest.list): tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC')->setTimezone((string) config('app.timezone')));
    config([
        'projectmgmt.motor.envio_por_regra'  => true,
        'projectmgmt.motor.controle_percent' => 0,
        'projectmgmt.motor.desfazer_minutos' => 0,
        'projectmgmt.motor.conversa_ia'      => false,
    ]);
    simPagMontar();
    simPagChave([]);
    // O Financeiro é o dono da regra (bind no provider dele, conferido no UC-MOTOR-448).
    app()->bind(AprovacaoDePagamento::class, AprovacaoDePagamentoDoTitulo::class);

    DB::table('business')->insert([['id' => 98, 'name' => 'Gráfica Teste'], ['id' => 99, 'name' => 'Gráfica Outra']]);
    DB::table('contacts')->insert([
        ['id' => 30, 'business_id' => 98, 'name' => 'Papel Teste', 'type' => 'supplier'],
        ['id' => 40, 'business_id' => 99, 'name' => 'Fornecedor da Outra', 'type' => 'supplier'],
    ]);
    simPagUsuario(7, 98, 'permissao'); // o dono da 98
    simPagUsuario(8, 98, 'nada');      // da 98, sem permissão de aprovar
    simPagUsuario(9, 99, 'permissao'); // o dono da 99
    simPagUsuario(10, 98, 'admin');    // papel Admin#98, sem a permissão explícita
});

afterEach(function () {
    Carbon::setTestNow();
    app()->forgetInstance(FeatureFlagService::class);
    if (config('database.default') !== 'sqlite') {
        return;
    }
    simPagDerrubar();
});

it('UC-MOTOR-440 · título a pagar esperando aprovação vira cartão, lido só pelo contrato do Financeiro', function () {
    $pendente = simPagTitulo(98);
    simPagTitulo(98, ['aprovacao_status' => 'aprovado', 'numero' => 'P-502']);
    simPagTitulo(98, ['aprovacao_status' => null, 'numero' => 'P-503']);
    simPagTitulo(98, ['tipo' => 'receber', 'numero' => 'R-504']);
    simPagTitulo(98, ['status' => 'quitado', 'valor_aberto' => 0, 'numero' => 'P-505']);
    simPagTitulo(99, ['cliente_id' => 40, 'numero' => 'P-506']);

    $ctx = new ContextoDoCiclo(98, CarbonImmutable::parse('2026-12-14'), (array) config('projectmgmt.motor', []), null, 50000.0);
    $c = app(PagamentoEsperandoAprovacaoFonte::class)->candidatas($ctx);

    expect($c)->toHaveCount(1)
        ->and($c[0]->acaoTipo)->toBe('aprovar_pagamento')
        ->and($c[0]->semControle)->toBeTrue() // UC-MOTOR-528
        ->and($c[0]->rsEmJogo)->toBe(1200.0)
        ->and($c[0]->explicacao['titulo_id'])->toBe($pendente)
        ->and($c[0]->explicacao['fornecedor'])->toBe('Papel Teste')
        ->and($c[0]->assunto())->toBe('fornecedor:30')
        ->and($c[0]->titulo)->toContain('Papel Teste')->toContain('1.200,00')->not->toContain('pago');

    // Catálogo, rótulo e a Forja sem ler fin_titulos nem importar o Financeiro.
    $src = (string) file_get_contents(base_path('Modules/Forja/Services/Motor/Fontes/PagamentoEsperandoAprovacaoFonte.php'));
    expect((array) config('projectmgmt.motor.fontes'))->toContain(PagamentoEsperandoAprovacaoFonte::class)
        ->and(RelatorioMensal::ROTULOS['aprovar_pagamento'])->not->toContain('pago')
        ->and(ExecutorDeAcoes::ACOES)->toHaveKey('aprovar_pagamento')
        ->and(preg_match("/DB::table\\('fin_/", $src))->toBe(0)
        ->and(preg_match('/use Modules\\\\Financeiro\\\\/', $src))->toBe(0);
});

it('UC-MOTOR-441 · o cartão mostra o título exato e diz que nada é pago; título que já saiu de pendente é dispensado', function () {
    $id = simPagTitulo(98);
    $t = simPagTarefa(98, $id);
    $cartao = simPagCartao(98, $t);

    expect($cartao['status'])->toBe('pronto')
        ->and($cartao['mensagem'])->toContain('P-501')->toContain('Papel Teste')->toContain('1.200,00')->toContain('16/12/2026')
        ->and($cartao['mensagem'])->toContain(AprovarPagamentoAcao::FRASE)
        ->and($cartao['hash'])->toBe(hash('sha256', 'aprovar_pagamento|titulo:'.$id.'|'.$cartao['mensagem']))
        ->and(app(AprovarPagamentoAcao::class)->chegaAoCliente())->toBeFalse()
        ->and(app(EstadoDoCartao::class)->estadoDaProposta($t, null, false)['proximo'])->toContain(AprovarPagamentoAcao::FRASE);

    DB::table('fin_titulos')->where('id', $id)->update(['aprovacao_status' => 'rejeitado']);
    expect(simPagCartao(98, $t)['status'])->toBe('dispensada');
});

it('UC-MOTOR-442 · com a chave desligada, o sim do dono não aprova e diz para aprovar no Financeiro', function () {
    $id = simPagTitulo(98);
    $t = simPagSim(98, simPagTarefa(98, $id));
    $r = simPagRodar(98, $t);

    expect($r['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)
        ->and($r['motivo'])->toBe(AprovarPagamentoAcao::DESLIGADA)
        ->and(simPagLinha($id)->aprovacao_status)->toBe('pendente')
        ->and(simPagLinha($id)->aprovado_by)->toBeNull();
});

it('UC-MOTOR-443 · com a chave ligada, o sim do dono aprova o título e não paga nada', function () {
    simPagChave([98]);
    $id = simPagTitulo(98);
    $antes = simPagLinha($id);
    $t = simPagSim(98, simPagTarefa(98, $id));
    $r = simPagRodar(98, $t);
    $depois = simPagLinha($id);

    expect($r['status'])->toBe(AprovarPagamentoAcao::APROVADO)
        ->and($r['motivo'])->toContain('Nada foi pago')
        ->and($depois->aprovacao_status)->toBe('aprovado')
        ->and((int) $depois->aprovado_by)->toBe(7)
        ->and($depois->aprovado_at)->not->toBeNull()
        ->and((float) $depois->valor_aberto)->toBe((float) $antes->valor_aberto)
        ->and((float) $depois->valor_total)->toBe((float) $antes->valor_total)
        ->and($depois->status)->toBe('aberto')
        ->and(substr((string) $depois->vencimento, 0, 10))->toBe('2026-12-16');

    // Rodar de novo não aprova outra vez.
    expect(simPagRodar(98, $t)['status'])->toBe('ja_executada');
});

it('UC-MOTOR-444 · título que deixou de ser pendente depois do sim não muda', function () {
    simPagChave([98]);
    $id = simPagTitulo(98);
    $t = simPagSim(98, simPagTarefa(98, $id));
    DB::table('fin_titulos')->where('id', $id)->update(['aprovacao_status' => 'rejeitado', 'aprovacao_motivo' => 'sem contrato']);

    $r = simPagRodar(98, $t);
    expect($r['status'])->toBe('dispensada')
        ->and(simPagLinha($id)->aprovacao_status)->toBe('rejeitado')
        ->and(simPagLinha($id)->aprovacao_motivo)->toBe('sem contrato')
        ->and(simPagLinha($id)->aprovado_by)->toBeNull();
});

it('UC-MOTOR-445 · outra empresa nunca: nem a tarefa, nem o título, nem a chave', function () {
    simPagChave([98]);
    $da98 = simPagTitulo(98);
    $da99 = simPagTitulo(99, ['cliente_id' => 40, 'numero' => 'P-601']);
    $t = simPagSim(98, simPagTarefa(98, $da98));

    // A tarefa da 98 não roda como 99.
    expect(fn () => simPagRodar(99, $t, 9))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    // O contrato não aprova título de outra empresa, nem com o dono dela.
    $r = app(AprovacaoDePagamento::class)->aprovar(99, $da98, 9);
    expect($r['aprovado'])->toBeFalse()->and($r['encontrado'])->toBeFalse()
        ->and(simPagLinha($da98)->aprovacao_status)->toBe('pendente');
    // A chave ligada na 98 não vale na 99.
    $t99 = simPagSim(99, simPagTarefa(99, $da99), 9);
    expect(simPagRodar(99, $t99, 9)['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)
        ->and(simPagLinha($da99)->aprovacao_status)->toBe('pendente');
});

it('UC-MOTOR-446 · o "faz e me avisa" nunca aprova pagamento, e o código do WhatsApp também não', function () {
    simPagChave([98]);
    $degraus = app(DegrausDeConfianca::class);
    expect($degraus->podeFazerSozinho('aprovar_pagamento'))->toBeFalse()
        ->and($degraus->permitidos('aprovar_pagamento'))->toBe([Degrau::CADA_UM])
        ->and(CodigoDoCartao::ACOES_DE_PAGAMENTO)->toContain('aprovar_pagamento')
        ->and(app(CodigoDoCartao::class)->soPeloLink('aprovar_pagamento'))->toBeTrue();

    // Recibo gravado por um degrau (não pelo dono): fecha sem aprovar.
    $id = simPagTitulo(98);
    $t = simPagTarefa(98, $id);
    $cartao = simPagCartao(98, $t);
    $degrau = DB::table('forja_motor_degraus')->insertGetId(['business_id' => 98, 'acao' => 'aprovar_pagamento', 'degrau' => Degrau::AVISA, 'created_at' => now(), 'updated_at' => now()]);
    $recibo = DB::table('jana_acao_aprovacoes')->insertGetId([
        'business_id' => 98, 'user_id' => 7, 'acao_key' => 'forja_motor.aprovar_pagamento', 'status' => 'aprovada',
        'previa'      => $cartao['mensagem'],
        'contexto'    => json_encode(['tarefa_id' => $t->id, 'preparado_hash' => $cartao['hash'], 'aprovador' => 'degrau:'.$degrau]),
        'aprovada_em' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $t->forceFill(['status' => Tarefa::APROVADA, 'aprovacao_id' => $recibo, 'decidida_por' => 7])->save();

    $r = simPagRodar(98, $t);
    expect($r['status'])->toBe(AprovarPagamentoAcao::NAO_APROVADO)
        ->and(simPagLinha($id)->aprovacao_status)->toBe('pendente');

    // Nem no lote: o cartão de pagamento fica de fora e continua pendente.
    $id2 = simPagTitulo(98, ['numero' => 'P-446L']);
    $t2 = simPagTarefa(98, $id2);
    $lote = app(\Modules\Forja\Services\Motor\DecisaoDoDono::class)->aprovarLote(98, [['tarefa' => $t2->id]], 7);
    expect($lote['aprovadas'])->toBe([])
        ->and($lote['falhas'][0]['erro'] ?? null)->toBe(\Modules\Forja\Services\Motor\DecisaoDoDono::PAGAMENTO_SO_UM_POR_VEZ)
        ->and($t2->fresh()->status)->not->toBe(Tarefa::APROVADA);
});

it('UC-MOTOR-447 · quem aprovou o cartão sem a permissão de aprovar no Financeiro não aprova', function () {
    simPagChave([98]);
    $id = simPagTitulo(98);
    $t = simPagSim(98, simPagTarefa(98, $id), 8);
    $r = simPagRodar(98, $t, 8);

    expect($r['status'])->toBe(AprovarPagamentoAcao::NAO_APROVADO)
        ->and($r['motivo'])->toContain(AprovacaoDePagamentoDoTitulo::SEM_PERMISSAO)
        ->and(simPagLinha($id)->aprovacao_status)->toBe('pendente')
        ->and(simPagLinha($id)->aprovado_by)->toBeNull();
});

it('UC-MOTOR-448 · a regra é do Financeiro: pendente, permissão (ou papel Admin da empresa) e só a empresa pedida', function () {
    $servico = app(AprovacaoDePagamentoDoTitulo::class);
    $cedo = simPagTitulo(98, ['vencimento' => '2026-12-15', 'numero' => 'P-701']);
    $tarde = simPagTitulo(98, ['vencimento' => '2026-12-20', 'numero' => 'P-702', 'status' => 'parcial']);
    simPagTitulo(98, ['aprovacao_status' => 'aprovado', 'numero' => 'P-703']);
    simPagTitulo(99, ['cliente_id' => 40, 'numero' => 'P-704']);

    expect(array_column($servico->pendentes(98, 10), 'titulo_id'))->toBe([$cedo, $tarde])
        ->and(array_column($servico->pendentes(98, 1), 'titulo_id'))->toBe([$cedo])
        ->and($servico->titulo(99, $cedo))->toBeNull();

    // Usuário de outra empresa: não aprova.
    expect($servico->aprovar(98, $cedo, 9))->toBe(['aprovado' => false, 'motivo' => AprovacaoDePagamentoDoTitulo::USUARIO_DE_FORA, 'encontrado' => true]);
    // Papel Admin#98 sem a permissão explícita passa pelo Gate::before do app (o dono no UltimatePOS).
    expect($servico->aprovar(98, $cedo, 10)['aprovado'])->toBeTrue()
        ->and((int) simPagLinha($cedo)->aprovado_by)->toBe(10);
    // Já aprovado: não aprova de novo.
    expect($servico->aprovar(98, $cedo, 7))->toBe(['aprovado' => false, 'motivo' => AprovacaoDePagamentoDoTitulo::NAO_PENDENTE, 'encontrado' => true])
        ->and((int) simPagLinha($cedo)->aprovado_by)->toBe(10);

    // Um dono só da regra: a tela e o provider passam pelo serviço.
    $controller = (string) file_get_contents(base_path('Modules/Financeiro/Http/Controllers/UnificadoController.php'));
    $provider = (string) file_get_contents(base_path('Modules/Financeiro/Providers/FinanceiroServiceProvider.php'));
    expect($controller)->toContain('$aprovacao->aprovarComo($businessId, $id, $user)')
        ->and($provider)->toContain('\\Modules\\Financeiro\\Services\\AprovacaoDePagamentoDoTitulo::class');
});

it('UC-MOTOR-449 · título que mudou de valor depois do sim espera o dono de novo e não é aprovado', function () {
    simPagChave([98]);
    $id = simPagTitulo(98);
    $t = simPagSim(98, simPagTarefa(98, $id));
    DB::table('fin_titulos')->where('id', $id)->update(['valor_aberto' => 1500.00, 'valor_total' => 1500.00]);

    $r = simPagRodar(98, $t);
    expect($r['status'])->toBe(ExecutorDeAcoes::AGUARDA_APROVACAO)
        ->and(simPagLinha($id)->aprovacao_status)->toBe('pendente')
        ->and((float) simPagLinha($id)->valor_aberto)->toBe(1500.0);

    // Recibo sem o texto visto (sem hash) também não aprova: espera o dono de novo.
    $id2 = simPagTitulo(98, ['numero' => 'P-449S']);
    $t2 = simPagSim(98, simPagTarefa(98, $id2));
    $rec = DB::table('jana_acao_aprovacoes')->where('id', $t2->fresh()->aprovacao_id)->first();
    $ctx = json_decode((string) $rec->contexto, true);
    unset($ctx['preparado_hash']);
    DB::table('jana_acao_aprovacoes')->where('id', $rec->id)->update(['contexto' => json_encode($ctx)]);

    $r2 = simPagRodar(98, $t2);
    expect($r2['status'])->toBe(ExecutorDeAcoes::AGUARDA_APROVACAO)
        ->and(simPagLinha($id2)->aprovacao_status)->toBe('pendente');
});
