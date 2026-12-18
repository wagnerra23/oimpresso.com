<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Services\FeatureFlagService;
use App\Tenancy\ContextoEmpresa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Degrau;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\AcaoAoCliente;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\DegrausDeConfianca;

uses(Tests\TestCase::class);

/**
 * Etapa 5 da tela única da Jana ("o sim que executa", RUNBOOK-tela-unica): o aviso de OS atrasada
 * (`avisar_atraso_os`) passa a sair para o cliente, mas só
 *  - na empresa com a chave `janaSimAvisoAtrasoOs` ligada (GrowthBook por empresa, desligada por padrão);
 *  - com o sim do dono NAQUELE cartão, pelo hash do texto que ele viu (ADR 0497 item 3);
 *  - com as travas de sempre: envio ao cliente ligado na empresa, horário comercial.
 * O "faz e me avisa" (degrau e regra de envio) nunca manda este aviso: ele lê só a lista fixa.
 *
 * O lembrete de orçamento parado (`lembrar_orcamento`, chave `janaSimLembrarOrcamento`) segue as mesmas
 * travas (UC-MOTOR-480 a 484) e ainda relê o orçamento na hora de mandar: respondido = nada sai.
 * Número, valor e validade saem do banco; a ação não calcula nada.
 *
 * A recompra (`reativar_cliente`, chave `janaSimReativarCliente`) segue as mesmas travas
 * (UC-MOTOR-485 a 489) e relê as vendas na hora de mandar: o cliente que voltou a comprar não recebe nada.
 *
 * Canal de WhatsApp e GrowthBook são dublês: nada sai, nenhum número real. Empresas fictícias 98 e
 * 99 (ADR 0358; nunca a 1 nem a 4). Era-sqlite: tabelas sintéticas, só na lane sqlite.
 *
 * @covers-us US-FORJA-014
 */
function simAtrasoMigrations(): array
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

function simAtrasoOrigem(): array
{
    return ['comvis_orcamentos', 'fin_titulos', 'fin_titulo_baixas', 'fin_titulo_lembretes', 'contacts', 'business', 'transactions', 'jana_acao_aprovacoes', 'users', 'products', 'purchase_lines'];
}

function simAtrasoDerrubar(): void
{
    foreach (array_reverse(simAtrasoMigrations()) as $m) {
        $m->down();
    }
    foreach (simAtrasoOrigem() as $t) {
        Schema::dropIfExists($t);
    }
}

function simAtrasoMontar(): void
{
    simAtrasoDerrubar();
    foreach (simAtrasoMigrations() as $m) {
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
        $t->string('mobile')->nullable();
        $t->boolean('whatsapp_consent')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('comvis_orcamentos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('numero', 20);
        $t->unsignedInteger('contato_id')->nullable();
        $t->string('status', 20);
        $t->decimal('total', 14, 2)->default(0);
        $t->date('data_validade')->nullable();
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

/** Dublê do GrowthBook: a chave liga só nas empresas listadas. */
function simAtrasoChave(array $empresas, string $chave = 'janaSimAvisoAtrasoOs'): void
{
    app()->instance(FeatureFlagService::class, new class($empresas, $chave) extends FeatureFlagService
    {
        public function __construct(private array $empresas, private string $chave) {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return $flag === $this->chave && in_array((int) ($attrs['business_id'] ?? 0), $this->empresas, true);
        }
    });
}

function simAtrasoCanal(): object
{
    return new class implements AvisaClienteWhatsapp, AvisaClienteCobrancaWhatsapp {
        /** @var list<array{business_id: int, contact_id: int, texto: string}> */
        public array $chamadas = [];

        public function avisar(int $businessId, int $contactId, string $texto): array
        {
            $this->chamadas[] = ['business_id' => $businessId, 'contact_id' => $contactId, 'texto' => $texto];

            return ['enviado' => true, 'motivo' => null];
        }

        public function avisarCobranca(int $businessId, int $contactId, string $texto): array
        {
            $this->chamadas[] = ['business_id' => $businessId, 'contact_id' => $contactId, 'texto' => $texto];

            return ['enviado' => true, 'motivo' => null];
        }
    };
}

function simAtrasoTarefa(int $biz, int $cliente, int $os, array $extra = []): Tarefa
{
    return Tarefa::query()->create(array_merge([
        'business_id'  => $biz,
        'ciclo_data'   => '2026-12-14',
        'objetivo'     => 'entrega',
        'acao_tipo'    => 'avisar_atraso_os',
        'acao_chave'   => 'avisar_atraso_os:teste',
        'chave'        => 'os:'.$os,
        'titulo'       => 'OS atrasada '.$os,
        'explicacao'   => ['cliente_id' => $cliente, 'os_tipo' => 'pcp_ordem', 'os_id' => $os, 'numero' => 'OS '.$os, 'prazo' => '2026-12-10'],
        'rs_em_jogo'   => 0,
        'chance'       => 0.5,
        'urgencia'     => 1.0,
        'minutos_dono' => 2,
        'risco'        => 0.1,
        'pontuacao'    => 120.0,
        'grupo'        => Tarefa::GRUPO_TRATADO,
        'aviso'        => 'lista',
        'status'       => Tarefa::PROPOSTA,
    ], $extra));
}

function simAtrasoCartao(int $biz, Tarefa $t): array
{
    return app(ExecutorDeAcoes::class)->acao((string) $t->acao_tipo)->preparar($biz, $t);
}

/** Orçamento da gráfica enviado e parado, e a tarefa do motor que o lembra. */
function simOrcTarefa(int $biz, int $orcamento, int $contato, string $status = 'enviado'): Tarefa
{
    DB::table('comvis_orcamentos')->insert([
        'id' => $orcamento, 'business_id' => $biz, 'numero' => 'ORC-'.$orcamento, 'contato_id' => $contato,
        'status' => $status, 'total' => 1250.00, 'data_validade' => '2026-12-31', 'deleted_at' => null,
    ]);

    return simAtrasoTarefa($biz, $contato, $orcamento, [
        'objetivo'   => 'vendas',
        'acao_tipo'  => 'lembrar_orcamento',
        'acao_chave' => 'lembrar_orcamento:teste',
        'chave'      => 'orcamento:'.$orcamento,
        'titulo'     => 'Orçamento parado '.$orcamento,
        'explicacao' => ['origem' => 'grafica', 'orcamento_id' => $orcamento],
    ]);
}

/** Cliente que parou de comprar (última venda em 02/11/2025) e a tarefa do motor que propõe o contato. */
function simRecompraTarefa(int $biz, int $cliente): Tarefa
{
    DB::table('transactions')->insert([
        'business_id' => $biz, 'contact_id' => $cliente, 'type' => 'sell', 'status' => 'final',
        'final_total' => 0, 'transaction_date' => '2025-11-02 15:00:00',
    ]);

    return simAtrasoTarefa($biz, $cliente, 0, [
        'objetivo'   => 'vendas',
        'acao_tipo'  => 'reativar_cliente',
        'acao_chave' => 'reativar_cliente:365+',
        'chave'      => 'cliente:'.$cliente,
        'titulo'     => 'Cliente parado '.$cliente,
        'explicacao' => ['cliente_id' => $cliente, 'ultima_compra' => '2025-11-02'],
    ]);
}

function simAtrasoAprovar(int $biz, Tarefa $t, ?string $hash, ?string $mensagem = null): Tarefa
{
    return app(DecisaoDoDono::class)->decidir($biz, (int) $t->id, 'aprovar', 7, null, $hash, $mensagem);
}

function simAtrasoRodar(int $biz, Tarefa $t): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(ExecutorDeAcoes::class)->executar($biz, $t->refresh(), 7));
}

function simAtrasoLigarEnvio(int $biz): void
{
    Politica::query()->updateOrCreate(['business_id' => $biz], ['ligado' => true, 'envio_cliente' => true]);
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('roda na lane sqlite (ci-sqlite-pest.list): tabelas sintéticas só no sqlite :memory:');
    }
    // Segunda-feira, 10h em Brasília: dentro do horário comercial.
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC')->setTimezone((string) config('app.timezone')));
    config([
        'projectmgmt.motor.envio_cliente'       => true,
        'projectmgmt.motor.envio_cliente_acoes' => ['cobrar_cliente', 'lembrar_antes_vencimento'],
        'projectmgmt.motor.envio_por_regra'     => true,
        'projectmgmt.motor.controle_percent'    => 0,
        'projectmgmt.motor.desfazer_minutos'    => 0,
        'projectmgmt.motor.conversa_ia'         => false,
    ]);
    simAtrasoMontar();
    simAtrasoChave([]);

    $this->canal = simAtrasoCanal();
    app()->instance(AvisaClienteWhatsapp::class, $this->canal);
    app()->instance(AvisaClienteCobrancaWhatsapp::class, $this->canal);

    DB::table('business')->insert([['id' => 98, 'name' => 'Gráfica Teste'], ['id' => 99, 'name' => 'Gráfica Outra']]);
    DB::table('contacts')->insert([
        ['id' => 30, 'business_id' => 98, 'name' => 'Ana Teste', 'mobile' => '(48) 90000-0001', 'whatsapp_consent' => null, 'deleted_at' => null],
        ['id' => 40, 'business_id' => 99, 'name' => 'Cliente da Outra', 'mobile' => '48900000002', 'whatsapp_consent' => null, 'deleted_at' => null],
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    app()->forgetInstance(FeatureFlagService::class);
    if (config('database.default') !== 'sqlite') {
        return;
    }
    simAtrasoDerrubar();
});

it('UC-MOTOR-430 · sem a chave da empresa o aviso de atraso aprovado não sai, e o cartão diz isso', function () {
    simAtrasoLigarEnvio(98);
    $t = simAtrasoTarefa(98, 30, 501);
    $cartao = simAtrasoCartao(98, $t);
    expect($cartao['status'])->toBe('pronto')
        ->and($cartao['mensagem'])->toContain('OS 501')->toContain('atrasou');

    $t = simAtrasoAprovar(98, $t, $cartao['hash']);
    $r = simAtrasoRodar(98, $t);

    expect($r['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)
        ->and($r['motivo'])->toBe(AcaoAoCliente::FORA_DA_LISTA)
        ->and($this->canal->chamadas)->toBe([])
        ->and(app(ChaveDeEnvio::class)->acaoNaListaDaEmpresa('avisar_atraso_os', 98))->toBeFalse();
});

it('UC-MOTOR-431 · com a chave ligada só na 98, o sim do dono manda exatamente o texto que ele viu, ao cliente dela', function () {
    simAtrasoChave([98]);
    simAtrasoLigarEnvio(98);
    $t = simAtrasoTarefa(98, 30, 501);
    $cartao = simAtrasoCartao(98, $t);

    $t = simAtrasoAprovar(98, $t, $cartao['hash']);
    $r = simAtrasoRodar(98, $t);

    expect($r['status'])->toBe('enviada')
        ->and($this->canal->chamadas)->toHaveCount(1)
        ->and($this->canal->chamadas[0]['business_id'])->toBe(98)
        ->and($this->canal->chamadas[0]['contact_id'])->toBe(30)
        ->and($this->canal->chamadas[0]['texto'])->toBe($cartao['mensagem']);

    // Rodar de novo não manda outra vez.
    expect(simAtrasoRodar(98, $t)['status'])->toBe('ja_executada')
        ->and($this->canal->chamadas)->toHaveCount(1);
});

it('UC-MOTOR-432 · a chave de uma empresa não vale para a outra', function () {
    simAtrasoChave([98]);
    simAtrasoLigarEnvio(99);
    $t = simAtrasoTarefa(99, 40, 777);
    $t = simAtrasoAprovar(99, $t, simAtrasoCartao(99, $t)['hash']);

    expect(simAtrasoRodar(99, $t)['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)
        ->and($this->canal->chamadas)->toBe([])
        ->and(app(ChaveDeEnvio::class)->acaoNaListaDaEmpresa('avisar_atraso_os', 99))->toBeFalse();
});

it('UC-MOTOR-433 · aprovar sem o texto visto não vale; texto editado pelo dono é o que sai', function () {
    simAtrasoChave([98]);
    simAtrasoLigarEnvio(98);
    $t = simAtrasoTarefa(98, 30, 501);

    expect(fn () => simAtrasoAprovar(98, $t, 'hash-que-o-dono-nao-viu'))->toThrow(\DomainException::class);
    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA);

    $cartao = simAtrasoCartao(98, $t);
    $editado = str_replace('Pedimos desculpas', 'Desculpe a demora', $cartao['mensagem']);
    $t = simAtrasoAprovar(98, $t, $cartao['hash'], $editado);

    expect(simAtrasoRodar(98, $t)['status'])->toBe('enviada')
        ->and($this->canal->chamadas[0]['texto'])->toBe($editado);
});

it('UC-MOTOR-434 · o "faz e me avisa" nunca manda o aviso de atraso, mesmo com a chave ligada', function () {
    simAtrasoChave([98]);
    simAtrasoLigarEnvio(98);

    expect(app(DegrausDeConfianca::class)->permitidos('avisar_atraso_os'))->not->toContain(Degrau::AVISA)
        ->and(app(ChaveDeEnvio::class)->acaoNaLista('avisar_atraso_os'))->toBeFalse();

    // Recibo gravado por um degrau (não pelo dono): o executor lê só a lista fixa.
    $t = simAtrasoTarefa(98, 30, 501);
    $cartao = simAtrasoCartao(98, $t);
    $degrau = DB::table('forja_motor_degraus')->insertGetId(['business_id' => 98, 'acao' => 'avisar_atraso_os', 'degrau' => Degrau::AVISA, 'created_at' => now(), 'updated_at' => now()]);
    $id = DB::table('jana_acao_aprovacoes')->insertGetId([
        'business_id' => 98, 'user_id' => 7, 'acao_key' => 'forja_motor.avisar_atraso_os', 'status' => 'aprovada',
        'previa'      => $cartao['mensagem'],
        'contexto'    => json_encode(['tarefa_id' => $t->id, 'preparado_hash' => $cartao['hash'], 'aprovador' => 'degrau:'.$degrau]),
        'aprovada_em' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $t->forceFill(['status' => Tarefa::APROVADA, 'aprovacao_id' => $id])->save();

    $r = simAtrasoRodar(98, $t);
    expect($r['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)
        ->and($r['motivo'])->toBe(AcaoAoCliente::FORA_DA_LISTA)
        ->and($this->canal->chamadas)->toBe([]);
});

it('UC-MOTOR-480 · sem a chave da empresa o lembrete de orçamento aprovado não sai, e o cartão diz isso', function () {
    simAtrasoLigarEnvio(98);
    $t = simOrcTarefa(98, 501, 30);
    $cartao = simAtrasoCartao(98, $t);
    expect($cartao['status'])->toBe('pronto')
        ->and($cartao['mensagem'])->toContain('ORC-501')->toContain('1.250,00')->toContain('31/12/2026');

    $t = simAtrasoAprovar(98, $t, $cartao['hash']);
    $r = simAtrasoRodar(98, $t);

    expect($r['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)
        ->and($r['motivo'])->toBe(AcaoAoCliente::FORA_DA_LISTA)
        ->and($this->canal->chamadas)->toBe([])
        ->and(app(ChaveDeEnvio::class)->acaoNaListaDaEmpresa('lembrar_orcamento', 98))->toBeFalse();
});

it('UC-MOTOR-481 · com a chave ligada só na 98, o sim do dono manda exatamente o texto que ele viu, ao cliente dela', function () {
    simAtrasoChave([98], 'janaSimLembrarOrcamento');
    simAtrasoLigarEnvio(98);
    $t = simOrcTarefa(98, 501, 30);
    $cartao = simAtrasoCartao(98, $t);

    $t = simAtrasoAprovar(98, $t, $cartao['hash']);
    $r = simAtrasoRodar(98, $t);

    expect($r['status'])->toBe('enviada')
        ->and($this->canal->chamadas)->toHaveCount(1)
        ->and($this->canal->chamadas[0]['business_id'])->toBe(98)
        ->and($this->canal->chamadas[0]['contact_id'])->toBe(30)
        ->and($this->canal->chamadas[0]['texto'])->toBe($cartao['mensagem']);

    // Rodar de novo não manda outra vez.
    expect(simAtrasoRodar(98, $t)['status'])->toBe('ja_executada')
        ->and($this->canal->chamadas)->toHaveCount(1);
});

it('UC-MOTOR-482 · a chave de uma empresa não vale para a outra', function () {
    simAtrasoChave([98], 'janaSimLembrarOrcamento');
    simAtrasoLigarEnvio(99);
    $t = simOrcTarefa(99, 777, 40);
    $t = simAtrasoAprovar(99, $t, simAtrasoCartao(99, $t)['hash']);

    expect(simAtrasoRodar(99, $t)['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)
        ->and($this->canal->chamadas)->toBe([])
        ->and(app(ChaveDeEnvio::class)->acaoNaListaDaEmpresa('lembrar_orcamento', 99))->toBeFalse();
});

it('UC-MOTOR-483 · o orçamento respondido depois do sim não recebe lembrete', function () {
    simAtrasoChave([98], 'janaSimLembrarOrcamento');
    simAtrasoLigarEnvio(98);
    $t = simOrcTarefa(98, 501, 30);
    $t = simAtrasoAprovar(98, $t, simAtrasoCartao(98, $t)['hash']);

    DB::table('comvis_orcamentos')->where('id', 501)->update(['status' => 'aprovado']);

    expect(simAtrasoRodar(98, $t)['status'])->toBe('dispensada')
        ->and($this->canal->chamadas)->toBe([]);
});

it('UC-MOTOR-484 · o "faz e me avisa" nunca manda o lembrete de orçamento, mesmo com a chave ligada', function () {
    simAtrasoChave([98], 'janaSimLembrarOrcamento');
    simAtrasoLigarEnvio(98);

    expect(app(DegrausDeConfianca::class)->permitidos('lembrar_orcamento'))->not->toContain(Degrau::AVISA)
        ->and(app(ChaveDeEnvio::class)->acaoNaLista('lembrar_orcamento'))->toBeFalse();

    // Recibo gravado por um degrau (não pelo dono): o executor lê só a lista fixa.
    $t = simOrcTarefa(98, 501, 30);
    $cartao = simAtrasoCartao(98, $t);
    $degrau = DB::table('forja_motor_degraus')->insertGetId(['business_id' => 98, 'acao' => 'lembrar_orcamento', 'degrau' => Degrau::AVISA, 'created_at' => now(), 'updated_at' => now()]);
    $id = DB::table('jana_acao_aprovacoes')->insertGetId([
        'business_id' => 98, 'user_id' => 7, 'acao_key' => 'forja_motor.lembrar_orcamento', 'status' => 'aprovada',
        'previa'      => $cartao['mensagem'],
        'contexto'    => json_encode(['tarefa_id' => $t->id, 'preparado_hash' => $cartao['hash'], 'aprovador' => 'degrau:'.$degrau]),
        'aprovada_em' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $t->forceFill(['status' => Tarefa::APROVADA, 'aprovacao_id' => $id])->save();

    $r = simAtrasoRodar(98, $t);
    expect($r['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)
        ->and($r['motivo'])->toBe(AcaoAoCliente::FORA_DA_LISTA)
        ->and($this->canal->chamadas)->toBe([]);
});

it('UC-MOTOR-485 · sem a chave da empresa a recompra aprovada não sai, e o cartão diz isso', function () {
    simAtrasoLigarEnvio(98);
    $t = simRecompraTarefa(98, 30);
    $cartao = simAtrasoCartao(98, $t);
    expect($cartao['status'])->toBe('pronto')
        ->and($cartao['mensagem'])->toContain('Ana')->toContain('02/11/2025')->not->toContain('R$');

    $t = simAtrasoAprovar(98, $t, $cartao['hash']);
    $r = simAtrasoRodar(98, $t);

    expect($r['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)
        ->and($r['motivo'])->toBe(AcaoAoCliente::FORA_DA_LISTA)
        ->and($this->canal->chamadas)->toBe([])
        ->and(app(ChaveDeEnvio::class)->acaoNaListaDaEmpresa('reativar_cliente', 98))->toBeFalse();
});

it('UC-MOTOR-486 · com a chave ligada só na 98, o sim do dono manda exatamente o texto que ele viu, ao cliente dela', function () {
    simAtrasoChave([98], 'janaSimReativarCliente');
    simAtrasoLigarEnvio(98);
    $t = simRecompraTarefa(98, 30);
    $cartao = simAtrasoCartao(98, $t);

    $t = simAtrasoAprovar(98, $t, $cartao['hash']);
    $r = simAtrasoRodar(98, $t);

    expect($r['status'])->toBe('enviada')
        ->and($this->canal->chamadas)->toHaveCount(1)
        ->and($this->canal->chamadas[0]['business_id'])->toBe(98)
        ->and($this->canal->chamadas[0]['contact_id'])->toBe(30)
        ->and($this->canal->chamadas[0]['texto'])->toBe($cartao['mensagem']);

    // Rodar de novo não manda outra vez.
    expect(simAtrasoRodar(98, $t)['status'])->toBe('ja_executada')
        ->and($this->canal->chamadas)->toHaveCount(1);
});

it('UC-MOTOR-487 · a chave da recompra de uma empresa não vale para a outra', function () {
    simAtrasoChave([98], 'janaSimReativarCliente');
    simAtrasoLigarEnvio(99);
    $t = simRecompraTarefa(99, 40);
    $t = simAtrasoAprovar(99, $t, simAtrasoCartao(99, $t)['hash']);

    expect(simAtrasoRodar(99, $t)['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)
        ->and($this->canal->chamadas)->toBe([])
        ->and(app(ChaveDeEnvio::class)->acaoNaListaDaEmpresa('reativar_cliente', 99))->toBeFalse();
});

it('UC-MOTOR-488 · o cliente que voltou a comprar depois do sim não recebe a recompra', function () {
    simAtrasoChave([98], 'janaSimReativarCliente');
    simAtrasoLigarEnvio(98);
    $t = simRecompraTarefa(98, 30);
    $t = simAtrasoAprovar(98, $t, simAtrasoCartao(98, $t)['hash']);

    DB::table('transactions')->insert([
        'business_id' => 98, 'contact_id' => 30, 'type' => 'sell', 'status' => 'final',
        'final_total' => 0, 'transaction_date' => '2026-12-14 09:00:00',
    ]);

    expect(simAtrasoRodar(98, $t)['status'])->toBe('dispensada')
        ->and($this->canal->chamadas)->toBe([]);
});

it('UC-MOTOR-489 · o "faz e me avisa" nunca manda a recompra, mesmo com a chave ligada', function () {
    simAtrasoChave([98], 'janaSimReativarCliente');
    simAtrasoLigarEnvio(98);

    expect(app(ChaveDeEnvio::class)->acaoNaLista('reativar_cliente'))->toBeFalse();

    // Recibo gravado por um degrau (não pelo dono): o executor lê só a lista fixa.
    $t = simRecompraTarefa(98, 30);
    $cartao = simAtrasoCartao(98, $t);
    $degrau = DB::table('forja_motor_degraus')->insertGetId(['business_id' => 98, 'acao' => 'reativar_cliente', 'degrau' => Degrau::AVISA, 'created_at' => now(), 'updated_at' => now()]);
    $id = DB::table('jana_acao_aprovacoes')->insertGetId([
        'business_id' => 98, 'user_id' => 7, 'acao_key' => 'forja_motor.reativar_cliente', 'status' => 'aprovada',
        'previa'      => $cartao['mensagem'],
        'contexto'    => json_encode(['tarefa_id' => $t->id, 'preparado_hash' => $cartao['hash'], 'aprovador' => 'degrau:'.$degrau]),
        'aprovada_em' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $t->forceFill(['status' => Tarefa::APROVADA, 'aprovacao_id' => $id])->save();

    $r = simAtrasoRodar(98, $t);
    expect($r['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)
        ->and($r['motivo'])->toBe(AcaoAoCliente::FORA_DA_LISTA)
        ->and($this->canal->chamadas)->toBe([]);
});
