<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Contracts\Fiscal\RetransmissaoDeNota;
use App\Services\FeatureFlagService;
use App\Tenancy\ContextoEmpresa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Degrau;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\RegraCliente;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Jobs\Motor\RetransmitirNfeJob;
use Modules\Forja\Services\Motor\Acoes\AcaoAoCliente;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\RetransmitirNfeAcao;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\DegrausDeConfianca;
use Modules\Forja\Services\Motor\RegrasDoDono;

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
 * A nota rejeitada (`corrigir_nfe_rejeitada`, chave `janaSimCorrigirNfe`) é ação interna: ligada, o sim
 * do dono retransmite a nota pelo NfeBrasil quando a causa já pode ter sido resolvida (erro no envio,
 * ou o cadastro mudou depois da rejeição); senão segue o recado ao contador (UC-MOTOR-490 a 494).
 * A SEFAZ é dublê (contrato `RetransmissaoDeNota`): nada sai.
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
    return ['comvis_orcamentos', 'fin_titulos', 'fin_titulo_baixas', 'fin_titulo_lembretes', 'contacts', 'business', 'transactions', 'jana_acao_aprovacoes', 'users', 'products', 'purchase_lines', 'nfe_emissoes', 'transaction_sell_lines'];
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
        $t->string('invoice_no')->nullable();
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
        ->and($cartao['mensagem'])->toContain('OS 501')->toContain('está atrasado');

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

/** Notas recusadas da 98 (801 por NCM, 802 por erro no envio, 803 por duplicidade) e da 99 (811), as vendas e os produtos. */
function simNfeMontar(): object
{
    Schema::create('nfe_emissoes', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('transaction_id')->nullable();
        $t->string('modelo', 2)->default('55');
        $t->string('serie', 3)->nullable();
        $t->string('numero', 9)->nullable();
        $t->string('status', 20);
        $t->string('cstat', 5)->nullable();
        $t->string('motivo')->nullable();
        $t->decimal('valor_total', 14, 2)->default(0);
        $t->timestamps();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('products', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->timestamp('updated_at')->nullable();
    });
    Schema::create('transaction_sell_lines', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedBigInteger('transaction_id');
        $t->unsignedInteger('product_id');
    });
    // O contador é achado pelo tipo do contato (representante) e pelo nome.
    Schema::table('contacts', fn ($t) => $t->string('type')->nullable());
    $quando = '2026-12-13 10:00:00';
    $nota = fn (int $id, int $biz, int $venda, string $status, ?string $cstat) => ['id' => $id, 'business_id' => $biz, 'transaction_id' => $venda, 'modelo' => '55', 'serie' => '1', 'numero' => (string) $id, 'status' => $status, 'cstat' => $cstat, 'motivo' => 'Rejeição: Informado NCM inexistente', 'valor_total' => 1500, 'created_at' => $quando, 'updated_at' => $quando, 'deleted_at' => null];
    DB::table('nfe_emissoes')->insert([$nota(801, 98, 900, 'rejeitada', '778'), $nota(802, 98, 901, 'erro_envio', null), $nota(803, 98, 902, 'rejeitada', '539'), $nota(811, 99, 990, 'rejeitada', '778')]);
    foreach ([[900, 98, 30], [901, 98, 30], [902, 98, 30], [990, 99, 40]] as [$id, $biz, $cliente]) {
        DB::table('transactions')->insert(['id' => $id, 'business_id' => $biz, 'contact_id' => $cliente, 'type' => 'sell', 'status' => 'final', 'final_total' => 1500, 'transaction_date' => '2026-12-13 09:00:00']);
    }
    DB::table('products')->insert([['id' => 5, 'business_id' => 98, 'name' => 'Lona', 'updated_at' => '2026-12-01 08:00:00'], ['id' => 6, 'business_id' => 99, 'name' => 'Lona', 'updated_at' => '2026-12-01 08:00:00']]);
    DB::table('transaction_sell_lines')->insert([['transaction_id' => 900, 'product_id' => 5], ['transaction_id' => 902, 'product_id' => 5], ['transaction_id' => 990, 'product_id' => 6]]);
    DB::table('contacts')->insert([
        ['id' => 120, 'business_id' => 98, 'type' => 'representative', 'name' => 'Contabilidade Exata', 'mobile' => '48911117777', 'whatsapp_consent' => null, 'deleted_at' => null],
        ['id' => 220, 'business_id' => 99, 'type' => 'representative', 'name' => 'Contabilidade da Outra', 'mobile' => '48900008888', 'whatsapp_consent' => null, 'deleted_at' => null],
    ]);

    // Dublê da SEFAZ: registra o pedido e responde "autorizada". Nenhuma chamada real.
    $sefaz = new class implements RetransmissaoDeNota {
        /** @var list<array{0: int, 1: int}> */
        public array $chamadas = [];

        public function retransmitir(int $businessId, int $emissaoId): array
        {
            $this->chamadas[] = [$businessId, $emissaoId];

            return ['retransmitida' => true, 'status' => 'autorizada', 'numero' => '950', 'cstat' => '100', 'motivo' => 'Autorizado o uso da NF-e'];
        }
    };
    app()->instance(RetransmissaoDeNota::class, $sefaz);

    return $sefaz;
}

function simNfeTarefa(int $biz, int $emissao, int $venda, string $status = 'rejeitada', ?string $cstat = '778'): Tarefa
{
    return simAtrasoTarefa($biz, 0, $emissao, [
        'objetivo'   => 'fiscal',
        'acao_tipo'  => 'corrigir_nfe_rejeitada',
        'acao_chave' => 'corrigir_nfe_rejeitada:nfe',
        'chave'      => 'nfe:'.$emissao,
        'titulo'     => 'Corrigir NF-e '.$emissao,
        'explicacao' => ['tabela' => 'nfe_emissoes', 'emissao_id' => $emissao, 'tipo' => 'nfe', 'numero' => '1-'.$emissao, 'status' => $status, 'cstat' => $cstat, 'motivo' => 'Rejeição: Informado NCM inexistente', 'valor' => 1500.0, 'transaction_id' => $venda, 'rejeitada_em' => '2026-12-13 10:00:00'],
    ]);
}

/** O produto da venda foi corrigido depois da rejeição (13/12 às 10h). */
function simNfeProdutoCorrigido(int $produto = 5): void
{
    DB::table('products')->where('id', $produto)->update(['updated_at' => '2026-12-13 15:00:00']);
}

function simNfeExecucao(Tarefa $t): array
{
    return ExecutorDeAcoes::json(Tarefa::query()->whereKey($t->id)->value('execucao'));
}

it('UC-MOTOR-490 · sem a chave da empresa, a nota rejeitada segue no recado ao contador e nada é retransmitido', function () {
    $sefaz = simNfeMontar();
    simNfeProdutoCorrigido();
    $antes = DB::table('nfe_emissoes')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
    $t = simNfeTarefa(98, 801, 900);
    $cartao = simAtrasoCartao(98, $t);

    expect($cartao['status'])->toBe('pronto')
        ->and($cartao['canal'])->toBe('whatsapp')
        ->and($cartao['destinatario']['pessoa_id'])->toBe(120)
        ->and($cartao['mensagem'])->toContain('código 778')
        ->and($cartao['campos'])->not->toHaveKey('sem_retransmissao');

    $t = simAtrasoAprovar(98, $t, $cartao['hash']);
    expect(simAtrasoRodar(98, $t)['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)
        ->and($sefaz->chamadas)->toBe([])
        ->and(DB::table('nfe_emissoes')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all())->toBe($antes);
});

it('UC-MOTOR-491 · com a chave ligada e o cadastro corrigido, o sim do dono retransmite a nota uma vez só', function () {
    $sefaz = simNfeMontar();
    simAtrasoChave([98], 'janaSimCorrigirNfe');
    simNfeProdutoCorrigido();
    $t = simNfeTarefa(98, 801, 900);
    $cartao = simAtrasoCartao(98, $t);

    expect($cartao['status'])->toBe('pronto')
        ->and($cartao['canal'])->toBe(RetransmitirNfeAcao::CANAL)
        ->and($cartao['destinatario'])->toBeNull()
        ->and($cartao['mensagem'])->toContain('Retransmitir a NF-e nº 1-801')->toContain('código 778')->toContain('dos produtos mudou')
        ->and($cartao['mensagem'])->toContain(RetransmitirNfeAcao::NO_SIM);

    $t = simAtrasoAprovar(98, $t, $cartao['hash']);
    expect(simAtrasoRodar(98, $t)['status'])->toBe(RetransmitirNfeAcao::NA_FILA)
        ->and($sefaz->chamadas)->toBe([[98, 801]])
        ->and(simNfeExecucao($t)['status'])->toBe(RetransmitirNfeAcao::RETRANSMITIDA)
        ->and(simNfeExecucao($t)['motivo'])->toContain('nº 950');

    // Rodar de novo, ou o job repetido, não retransmite outra vez.
    expect(simAtrasoRodar(98, $t)['status'])->toBe('ja_executada');
    (new RetransmitirNfeJob(98, (int) $t->id, 801))->handle(app(RetransmitirNfeAcao::class));
    expect($sefaz->chamadas)->toHaveCount(1);
});

it('UC-MOTOR-492 · cadastro sem mudança ou duplicidade seguem no recado ao contador; erro no envio retransmite', function () {
    $sefaz = simNfeMontar();
    simAtrasoChave([98], 'janaSimCorrigirNfe');

    // Nada mudou no cadastro desde a rejeição: retransmitir daria a mesma recusa.
    $parada = simAtrasoCartao(98, simNfeTarefa(98, 801, 900));
    expect($parada['canal'])->toBe('whatsapp')
        ->and($parada['destinatario']['pessoa_id'])->toBe(120)
        ->and($parada['campos']['sem_retransmissao'])->toContain('não mudou');

    // Duplicidade (539) nunca se retransmite pelo cartão, mesmo com o produto corrigido.
    simNfeProdutoCorrigido();
    $dup = simAtrasoCartao(98, simNfeTarefa(98, 803, 902, 'rejeitada', '539'));
    expect($dup['canal'])->toBe('whatsapp')
        ->and($dup['campos']['sem_retransmissao'])->toContain('Duplicidade');

    // Erro no envio: nada a corrigir no cadastro, o sim manda de novo.
    $t = simNfeTarefa(98, 802, 901, 'erro_envio', null);
    $cartao = simAtrasoCartao(98, $t);
    expect($cartao['canal'])->toBe(RetransmitirNfeAcao::CANAL)
        ->and($cartao['mensagem'])->toContain('não chegou à SEFAZ');
    $t = simAtrasoAprovar(98, $t, $cartao['hash']);
    simAtrasoRodar(98, $t);
    expect($sefaz->chamadas)->toBe([[98, 802]]);
});

it('UC-MOTOR-493 · a chave de uma empresa não vale para a outra, e o "faz e me avisa" nunca retransmite', function () {
    $sefaz = simNfeMontar();
    simAtrasoChave([98], 'janaSimCorrigirNfe');
    simNfeProdutoCorrigido(6);
    $t = simNfeTarefa(99, 811, 990);
    $cartao = simAtrasoCartao(99, $t);

    expect($cartao['canal'])->toBe('whatsapp')
        ->and($cartao['destinatario']['pessoa_id'])->toBe(220)
        ->and(RetransmitirNfeAcao::ligadaNaEmpresa(99))->toBeFalse()
        ->and(app(DegrausDeConfianca::class)->podeFazerSozinho('corrigir_nfe_rejeitada'))->toBeFalse();

    $t = simAtrasoAprovar(99, $t, $cartao['hash']);
    simAtrasoRodar(99, $t);
    expect($sefaz->chamadas)->toBe([]);

    // A 98 não lê nem retransmite a nota da 99.
    expect(simAtrasoCartao(98, simNfeTarefa(98, 811, 990))['status'])->toBe('dispensada')
        ->and($sefaz->chamadas)->toBe([]);
});

it('UC-MOTOR-494 · nota autorizada entre o sim e a rodada: nada é retransmitido e a nota não é apagada', function () {
    $sefaz = simNfeMontar();
    simAtrasoChave([98], 'janaSimCorrigirNfe');
    simNfeProdutoCorrigido();
    $t = simNfeTarefa(98, 801, 900);
    $t = simAtrasoAprovar(98, $t, simAtrasoCartao(98, $t)['hash']);

    // Alguém retransmitiu pela tela do Fiscal antes da rodada: a venda já tem nota autorizada.
    DB::table('nfe_emissoes')->where('id', 801)->update(['status' => 'inutilizada', 'transaction_id' => null]);
    DB::table('nfe_emissoes')->insert(['id' => 804, 'business_id' => 98, 'transaction_id' => 900, 'modelo' => '55', 'serie' => '1', 'numero' => '804', 'status' => 'autorizada', 'valor_total' => 1500, 'created_at' => now(), 'updated_at' => now()]);

    expect(simAtrasoRodar(98, $t)['status'])->toBe('dispensada')
        ->and($sefaz->chamadas)->toBe([])
        ->and(DB::table('nfe_emissoes')->where('id', 801)->exists())->toBeTrue();
});

// ── o texto das três mensagens (UC-MOTOR-548 a 550) ─────────────────────────────

it('UC-MOTOR-548 · as três mensagens seguem o tom do cliente, sem mudar valor, número nem data', function () {
    $tarefas = [simOrcTarefa(98, 71, 30), simRecompraTarefa(98, 30), simAtrasoTarefa(98, 30, 501)];
    $textos = fn (): array => array_map(fn (Tarefa $t): string => simAtrasoCartao(98, $t)['mensagem'], $tarefas);
    // Tudo que tem algarismo na mensagem: valor, número do orçamento ou da OS e datas.
    $numeros = function (string $texto): array {
        preg_match_all('/\d[\d.,\/]*/', $texto, $m);

        return $m[0];
    };

    $padrao = $textos();
    app(RegrasDoDono::class)->salvar(98, 30, RegraCliente::TOM, 'formal', 7);
    $formal = $textos();
    $campos = simAtrasoCartao(98, $tarefas[0])['campos'];
    app(RegrasDoDono::class)->salvar(98, 30, RegraCliente::TOM, 'amigavel', 7);
    $amigavel = $textos();

    expect($campos['tom'])->toBe('formal');
    foreach ([0, 1, 2] as $i) {
        expect($padrao[$i])->toStartWith('Olá, Ana!')
            ->and($formal[$i])->toStartWith('Olá, Ana Teste.')
            ->and($amigavel[$i])->toStartWith('Oi, Ana! Tudo bem?')
            ->and($numeros($padrao[$i]))->not->toBe([])
            ->and($numeros($formal[$i]))->toBe($numeros($padrao[$i]))
            ->and($numeros($amigavel[$i]))->toBe($numeros($padrao[$i]));
    }
});

it('UC-MOTOR-548 · o tom escolhido por uma empresa não muda a mensagem de outra', function () {
    app(RegrasDoDono::class)->salvar(98, 30, RegraCliente::TOM, 'formal', 7);

    expect(simAtrasoCartao(99, simAtrasoTarefa(99, 40, 777))['mensagem'])->toStartWith('Olá, Cliente!');
});

it('UC-MOTOR-549 · no dia do prazo a mensagem diz que vai atrasar; depois dele, que está atrasado', function (string $prazo, string $frase) {
    $t = simAtrasoTarefa(98, 30, 501, ['explicacao' => [
        'cliente_id' => 30, 'os_tipo' => 'pcp_ordem', 'os_id' => 501, 'numero' => 'OS 501', 'prazo' => $prazo,
    ]]);

    expect(simAtrasoCartao(98, $t)['mensagem'])->toContain('o seu pedido (OS 501) '.$frase."\nA nova previsão de entrega é 16/12/2026.");
})->with([
    'vence hoje'      => ['2026-12-14', 'vai atrasar. O prazo é 14/12/2026.'],
    'passou ontem'    => ['2026-12-13', 'está atrasado. O prazo era 13/12/2026.'],
    'sem prazo salvo' => ['', 'está atrasado.'],
]);

it('UC-MOTOR-550 · orçamento sem número de venda não mostra o id interno ao cliente', function (?string $numero, string $trecho) {
    DB::table('transactions')->insert([
        'id' => 9071, 'business_id' => 98, 'contact_id' => 30, 'type' => 'sell', 'status' => 'draft', 'invoice_no' => $numero, 'final_total' => 80,
    ]);
    $t = simAtrasoTarefa(98, 30, 0, ['acao_tipo' => 'lembrar_orcamento', 'chave' => 'orcamento_venda:9071', 'explicacao' => ['origem' => 'venda', 'orcamento_id' => 9071]]);

    $texto = simAtrasoCartao(98, $t)['mensagem'];
    expect($texto)->toContain($trecho)
        ->and($texto)->not->toContain('9071');
})->with([
    'sem número' => [null, 'dúvida sobre o seu orçamento, no valor de'],
    'com número' => ['V-12', 'dúvida sobre o orçamento V-12, no valor de'],
]);
