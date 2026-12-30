<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Contracts\Atendimento\AvisaFuncionarioWhatsapp;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\User as Autenticavel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Degrau;
use Modules\Forja\Entities\Motor\DegrauMudanca;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\RegraCliente;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Http\Controllers\Motor\MotorController;
use Modules\Forja\Services\Motor\Acoes\AcaoAoCliente;
use Modules\Forja\Services\Motor\Acoes\AcaoDeCobranca;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\LembrarAntesVencimentoAcao;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;
use Modules\Forja\Services\Motor\Acoes\MensagemDoDono;
use Modules\Forja\Services\Motor\CicloDoMotor;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\DegrausDeConfianca;
use Modules\Forja\Services\Motor\EstadoDoCartao;
use Modules\Forja\Services\Motor\Recados\RecadoAoFornecedorDoRascunho;
use Modules\Forja\Services\Motor\Recados\RecadoPedidoPeloDono;
use Modules\Forja\Services\Motor\RegraDeEnvioDoDono;
use Modules\Forja\Services\Motor\RegrasDoDono;
use Modules\Forja\Services\Motor\RelatorioMensal;

uses(Tests\TestCase::class);

/**
 * Fase 4 do motor: envio ao cliente ligado com aprovação pelo que o dono viu (ADR 0497),
 * lote, recusa com motivo rápido, estado do cartão, regras do dono por cliente e a regra
 * de envio sem perguntar dentro dos limites do dono (ADR 0498).
 * Onda B (UC-MOTOR-180 a 188): desfazer nos primeiros minutos e degraus de confiança por tipo de
 * tarefa. A janela de desfazer fica em 0 no beforeEach (os casos antigos executam na hora) e cada
 * caso da onda B liga os minutos que precisa.
 *
 * Duas empresas (1 e 2 — nunca a 4, que é produção). Os canais de WhatsApp são dublês: o
 * teste prova quando NÃO são chamados e que, quando são, levam o texto exato aprovado.
 * Era-sqlite: tabelas de origem sintéticas, as do motor pelas migrations; só no sqlite.
 *
 * Onda B parte 3 (UC-MOTOR-200 a 209): o mesmo cartão para recado a fornecedor, funcionário ou
 * parceiro, com a chave de envio de cada tipo (separada da do cliente) — no fim do arquivo.
 *
 * @covers-us US-FORJA-014
 * @covers-us US-FORJA-015 (UC-MOTOR-118, 119 e 126: motivo do não e o "já falei" de 7 dias)
 */
function envioMotorMigrations(): array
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

function envioMotorOrigem(): array
{
    return ['fin_titulos', 'fin_titulo_baixas', 'fin_titulo_lembretes', 'contacts', 'business', 'transactions', 'jana_acao_aprovacoes', 'users', 'products', 'purchase_lines'];
}

function envioMotorDerrubar(): void
{
    foreach (array_reverse(envioMotorMigrations()) as $m) {
        $m->down();
    }
    foreach (envioMotorOrigem() as $t) {
        Schema::dropIfExists($t);
    }
}

function envioMotorMontar(): void
{
    envioMotorDerrubar();
    foreach (envioMotorMigrations() as $m) {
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

function envioMotorCanal(): object
{
    return new class implements AvisaClienteWhatsapp, AvisaClienteCobrancaWhatsapp {
        /** @var list<array{tipo: string, business_id: int, contact_id: int, texto: string}> */
        public array $chamadas = [];

        public function avisar(int $businessId, int $contactId, string $texto): array
        {
            $this->chamadas[] = ['tipo' => 'avisar', 'business_id' => $businessId, 'contact_id' => $contactId, 'texto' => $texto];

            return ['enviado' => true, 'motivo' => null];
        }

        public function avisarCobranca(int $businessId, int $contactId, string $texto): array
        {
            $this->chamadas[] = ['tipo' => 'cobranca', 'business_id' => $businessId, 'contact_id' => $contactId, 'texto' => $texto];

            return ['enviado' => true, 'motivo' => null];
        }
    };
}

/** @param  array<string, mixed>  $extra */
function envioMotorTarefa(int $biz, string $acao, int $cliente, array $titulos, array $extra = []): Tarefa
{
    return Tarefa::query()->create(array_merge([
        'business_id'  => $biz,
        'ciclo_data'   => '2026-12-14',
        'objetivo'     => 'caixa',
        'acao_tipo'    => $acao,
        'acao_chave'   => $acao.':teste',
        'chave'        => 'cliente:'.$cliente,
        'titulo'       => 'Teste '.$acao.' '.$cliente,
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

function envioMotorCobranca(int $biz = 1, int $cliente = 10, array $titulos = [1 => 3000.0, 2 => 500.0]): Tarefa
{
    return envioMotorTarefa($biz, 'cobrar_cliente', $cliente, $titulos);
}

/** O que o cartão mostra ao dono: a mensagem montada agora, com o hash. */
function envioMotorCartao(int $biz, Tarefa $t): array
{
    return app(ExecutorDeAcoes::class)->acao((string) $t->acao_tipo)->preparar($biz, $t);
}

function envioMotorDecidir(int $biz, Tarefa $t, string $decisao, ?string $hash = null, ?string $mensagem = null, ?string $motivo = null, ?string $tipo = null): Tarefa
{
    return app(DecisaoDoDono::class)->decidir($biz, (int) $t->id, $decisao, 7, $motivo, $hash, $mensagem, $tipo);
}

function envioMotorRodar(int $biz, Tarefa $t): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(ExecutorDeAcoes::class)->executar($biz, $t->refresh(), 7));
}

function envioMotorLigar(int $biz): void
{
    config(['projectmgmt.motor.envio_cliente' => true]);
    Politica::query()->updateOrCreate(['business_id' => $biz], ['ligado' => true, 'envio_cliente' => true]);
}

/** @return array<string, mixed> */
function envioMotorRecibo(Tarefa $t): array
{
    $r = DB::table('jana_acao_aprovacoes')->where('id', $t->refresh()->aprovacao_id)->first();

    return $r === null ? [] : ['user_id' => (int) $r->user_id, 'previa' => (string) $r->previa, 'contexto' => json_decode((string) $r->contexto, true)];
}

function envioMotorPagos(int $biz, int $cliente, int $quantos): void
{
    for ($i = 0; $i < $quantos; $i++) {
        DB::table('fin_titulos')->insert(['business_id' => $biz, 'numero' => 'P-'.$cliente.'-'.$i, 'tipo' => 'receber', 'status' => 'quitado', 'cliente_id' => $cliente, 'valor_aberto' => 0, 'vencimento' => '2026-0'.($i + 1).'-10']);
    }
}

function envioMotorRegraEnvio(int $biz, float $limite = 5000.0, int $minimo = 3, bool $ativo = true): Degrau
{
    return app(RegraDeEnvioDoDono::class)->salvar($biz, 'cobrar_cliente', $limite, $minimo, $ativo, 7);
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
        'projectmgmt.motor.envio_por_regra'     => true,
        'projectmgmt.motor.controle_percent'    => 0,
        'projectmgmt.motor.desfazer_minutos'    => 0,
        'projectmgmt.motor.conversa_ia'         => false,
        'financeiro.link_pagamento.enabled'     => false,
    ]);
    envioMotorMontar();

    $this->canal = envioMotorCanal();
    app()->instance(AvisaClienteWhatsapp::class, $this->canal);
    app()->instance(AvisaClienteCobrancaWhatsapp::class, $this->canal);
    app()->instance(OsAtrasadaBloqueio::class, new class extends OsAtrasadaBloqueio {
        public function clientesBloqueados(int $businessId, CarbonImmutable $hoje): array
        {
            return [];
        }
    });

    DB::table('business')->insert([['id' => 1, 'name' => 'Gráfica Um'], ['id' => 2, 'name' => 'Gráfica Dois']]);
    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 1, 'name' => 'Ana Souza', 'mobile' => '(48) 99999-1234', 'whatsapp_consent' => null, 'deleted_at' => null],
        ['id' => 11, 'business_id' => 1, 'name' => 'Bruno Lima', 'mobile' => '48988887777', 'whatsapp_consent' => false, 'deleted_at' => null],
        ['id' => 12, 'business_id' => 1, 'name' => 'Carla Dias', 'mobile' => '48955554444', 'whatsapp_consent' => null, 'deleted_at' => null],
        ['id' => 20, 'business_id' => 2, 'name' => 'Cliente da Outra', 'mobile' => '48977776666', 'whatsapp_consent' => null, 'deleted_at' => null],
    ]);
    DB::table('fin_titulos')->insert([
        ['id' => 1, 'business_id' => 1, 'numero' => 'R-101', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 10, 'valor_aberto' => 3000.00, 'vencimento' => '2026-11-20', 'deleted_at' => null],
        ['id' => 2, 'business_id' => 1, 'numero' => 'R-102', 'tipo' => 'receber', 'status' => 'parcial', 'cliente_id' => 10, 'valor_aberto' => 500.00, 'vencimento' => '2026-12-01', 'deleted_at' => null],
        ['id' => 3, 'business_id' => 2, 'numero' => 'R-900', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 20, 'valor_aberto' => 7000.00, 'vencimento' => '2026-11-01', 'deleted_at' => null],
        ['id' => 5, 'business_id' => 1, 'numero' => 'R-104', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 12, 'valor_aberto' => 200.00, 'vencimento' => '2026-11-28', 'deleted_at' => null],
        ['id' => 6, 'business_id' => 1, 'numero' => 'R-105', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 12, 'valor_aberto' => 450.00, 'vencimento' => '2026-12-20', 'deleted_at' => null],
    ]);
    DB::table('transactions')->insert([
        ['business_id' => 1, 'contact_id' => 10, 'type' => 'sell', 'status' => 'final', 'final_total' => 100000, 'transaction_date' => '2026-12-01 10:00:00'],
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') !== 'sqlite') {
        return;
    }
    envioMotorDerrubar();
});

// ── 1 e 2: a mensagem exata no cartão e a aprovação pelo que foi visto ──────────

it('UC-MOTOR-110 · o cartão mostra a mensagem exata e aprovar com o hash dela grava o recibo com esse hash', function () {
    $t = envioMotorCobranca();
    $cartao = envioMotorCartao(1, $t);

    expect($cartao['status'])->toBe('pronto')
        ->and($cartao['destinatario'])->toBe(['cliente_id' => 10, 'nome' => 'Ana Souza', 'celular_final' => '1234'])
        ->and($cartao['mensagem'])->toContain('Olá, Ana!')->toContain('R$ 3.000,00')->toContain('Total em aberto: R$ 3.500,00');

    $t = envioMotorDecidir(1, $t, 'aprovar', $cartao['hash']);

    expect($t->status)->toBe(Tarefa::APROVADA);
    $recibo = envioMotorRecibo($t);
    expect($recibo['previa'])->toBe($cartao['mensagem'])
        ->and($recibo['contexto']['preparado_hash'])->toBe($cartao['hash'])
        ->and($recibo['contexto']['aprovador'])->toBe('dono:7')
        ->and($recibo['contexto']['cliente_id'])->toBe(10)
        ->and($recibo['contexto']['envio'])->not->toContain('proposta')
        ->and($recibo['contexto'])->not->toHaveKey('mensagem_aprovada');
});

it('UC-MOTOR-111 · hash diferente do que o dono viu (ou sem hash) não aprova nada', function () {
    $t = envioMotorCobranca();

    expect(fn () => envioMotorDecidir(1, $t, 'aprovar', str_repeat('a', 64)))
        ->toThrow(DomainException::class, DecisaoDoDono::MENSAGEM_MUDOU);
    expect(fn () => envioMotorDecidir(1, $t, 'aprovar'))
        ->toThrow(DomainException::class, DecisaoDoDono::MENSAGEM_MUDOU);

    // O dono viu a mensagem; depois o título 2 foi pago: a mensagem de agora é outra.
    $visto = envioMotorCartao(1, $t)['hash'];
    DB::table('fin_titulos')->where('business_id', 1)->where('id', 2)->update(['status' => 'quitado', 'valor_aberto' => 0]);
    expect(fn () => envioMotorDecidir(1, $t, 'aprovar', $visto))->toThrow(DomainException::class, 'A mensagem mudou desde que você viu. Confira de novo.');

    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and(DB::table('jana_acao_aprovacoes')->count())->toBe(0);
});

it('UC-MOTOR-112 · texto editado pelo dono é o que fica no recibo e o que sai, exatamente', function () {
    envioMotorLigar(1);
    $t = envioMotorCobranca();
    $cartao = envioMotorCartao(1, $t);
    $editado = "Oi Ana, tudo certo?\r\nFicou em aberto o R-101 (R$ 3.000,00) e o R-102 (R$ 500,00).\nTotal: R$ 3.500,00. Qualquer dúvida me chama.";
    $final = MensagemDoDono::normalizar($editado);

    $t = envioMotorDecidir(1, $t, 'aprovar', $cartao['hash'], $editado);

    $recibo = envioMotorRecibo($t);
    expect($recibo['contexto']['mensagem_aprovada'])->toBe($final)
        ->and($recibo['contexto']['hash_sistema'])->toBe($cartao['hash'])
        ->and($recibo['contexto']['preparado_hash'])->toBe(MensagemDoDono::hash($cartao['hash'], $final))
        ->and($recibo['previa'])->toBe($final);

    $r = envioMotorRodar(1, $t);

    expect($r['status'])->toBe('enviada')
        ->and($this->canal->chamadas)->toHaveCount(1)
        ->and($this->canal->chamadas[0]['texto'])->toBe($final)
        ->and($this->canal->chamadas[0]['contact_id'])->toBe(10);
    $prep = ExecutorDeAcoes::json($t->refresh()->getAttribute('preparado'));
    expect($prep['editada_pelo_dono'])->toBeTrue()
        ->and($prep['mensagem_sistema'])->toBe($cartao['mensagem']);
});

it('UC-MOTOR-113 · edição que muda valor, tira o link ou põe outro link é recusada', function () {
    $t = envioMotorCobranca();
    $cartao = envioMotorCartao(1, $t);

    expect(fn () => envioMotorDecidir(1, $t, 'aprovar', $cartao['hash'], 'Oi Ana, falta pagar R$ 2.000,00.'))
        ->toThrow(InvalidArgumentException::class, 'R$ 2.000,00');
    expect(fn () => envioMotorDecidir(1, $t, 'aprovar', $cartao['hash'], 'Oi Ana, paga em https://golpe.example R$ 3.000,00'))
        ->toThrow(InvalidArgumentException::class, 'link');
    expect(fn () => envioMotorDecidir(1, $t, 'aprovar', $cartao['hash'], '   '))
        ->toThrow(InvalidArgumentException::class);
    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA);

    // Com o link de pagamento, a marca tem de ficar no texto.
    $base = ['status' => 'pronto', 'mensagem' => "Olá!\nTotal: R$ 3.500,00.\nPara pagar: ".AcaoDeCobranca::MARCA_LINK, 'hash' => str_repeat('b', 64)];
    expect(MensagemDoDono::conferir($base, 'Olá! Total: R$ 3.500,00.'))->toContain(AcaoDeCobranca::MARCA_LINK)
        ->and(MensagemDoDono::conferir($base, 'Oi! Total R$ 3.500,00. Pague aqui: '.AcaoDeCobranca::MARCA_LINK))->toBeNull()
        ->and(MensagemDoDono::conferir($base, 'Oi! Total R$ 3500. '.AcaoDeCobranca::MARCA_LINK))->toBeNull(); // mesmo valor, escrito de outro jeito
});

it('UC-MOTOR-114 · texto editado aprovado e título pago depois: nada sai', function () {
    envioMotorLigar(1);
    $t = envioMotorCobranca();
    $cartao = envioMotorCartao(1, $t);
    $t = envioMotorDecidir(1, $t, 'aprovar', $cartao['hash'], 'Oi Ana! R-101 R$ 3.000,00 e R-102 R$ 500,00, total R$ 3.500,00.');
    DB::table('fin_titulos')->where('business_id', 1)->where('id', 2)->update(['status' => 'quitado', 'valor_aberto' => 0]);

    $r = envioMotorRodar(1, $t);

    expect($r['status'])->toBe(ExecutorDeAcoes::AGUARDA_APROVACAO)
        ->and($this->canal->chamadas)->toBe([]);
});

// ── 3: as chaves e a lista de ações ─────────────────────────────────────────────

it('UC-MOTOR-115 · ação fora da lista envio_cliente_acoes nunca envia, mesmo aprovada e com as chaves ligadas', function () {
    envioMotorLigar(1);
    $t = envioMotorTarefa(1, 'reativar_cliente', 10, [], ['explicacao' => ['cliente' => 'Ana Souza', 'cliente_id' => 10, 'ultima_compra' => '2026-12-01']]);
    $t = envioMotorDecidir(1, $t, 'aprovar', envioMotorCartao(1, $t)['hash']);

    $r = envioMotorRodar(1, $t);

    expect($r['status'])->toBe('preparada_sem_envio')
        ->and($r['motivo'])->toBe(AcaoAoCliente::FORA_DA_LISTA)
        ->and($this->canal->chamadas)->toBe([]);

    // Lista vazia: nem a cobrança sai.
    config(['projectmgmt.motor.envio_cliente_acoes' => []]);
    $c = envioMotorCobranca();
    $c = envioMotorDecidir(1, $c, 'aprovar', envioMotorCartao(1, $c)['hash']);
    expect(envioMotorRodar(1, $c)['status'])->toBe('preparada_sem_envio')
        ->and($this->canal->chamadas)->toBe([])
        ->and(app(ChaveDeEnvio::class)->acaoNaLista('cobrar_cliente'))->toBeFalse();
});

it('UC-MOTOR-116 · chave da empresa desligada (o padrão) nunca envia, nem por regra', function () {
    // Sistema ligado, empresa sem política: desligada.
    expect(app(ChaveDeEnvio::class)->ligado(1))->toBeFalse()
        ->and(app(ChaveDeEnvio::class)->estado(1)['motivo'])->toContain('política da empresa');

    $t = envioMotorCobranca();
    $t = envioMotorDecidir(1, $t, 'aprovar', envioMotorCartao(1, $t)['hash']);
    $r = envioMotorRodar(1, $t);

    expect($r['status'])->toBe('preparada_sem_envio')
        ->and($this->canal->chamadas)->toBe([]);

    envioMotorPagos(1, 10, 3);
    envioMotorRegraEnvio(1);
    $outra = envioMotorTarefa(1, 'cobrar_cliente', 10, [1 => 3000.0], ['chave' => 'cliente:10b']);
    expect(app(RegraDeEnvioDoDono::class)->aplicar(1)['aprovadas'])->toBe([])
        ->and($outra->refresh()->status)->toBe(Tarefa::PROPOSTA);
});

// ── 4: lote ─────────────────────────────────────────────────────────────────────

it('UC-MOTOR-117 · lote: cada item é conferido sozinho e o sucesso parcial é informado', function () {
    $ok = envioMotorCobranca();
    $mudou = envioMotorTarefa(1, 'cobrar_cliente', 12, [5 => 200.0]);
    $alheia = envioMotorCobranca(2, 20, [3 => 7000.0]);

    $r = app(DecisaoDoDono::class)->aprovarLote(1, [
        ['tarefa' => $ok->id, 'preparado_hash' => envioMotorCartao(1, $ok)['hash']],
        ['tarefa' => $mudou->id, 'preparado_hash' => str_repeat('c', 64)],
        ['tarefa' => $alheia->id, 'preparado_hash' => envioMotorCartao(2, $alheia)['hash']],
    ], 7);

    expect($r['aprovadas'])->toBe([$ok->id])
        ->and($r['falhas'])->toHaveCount(2)
        ->and($r['falhas'][0])->toBe(['tarefa' => $mudou->id, 'erro' => DecisaoDoDono::MENSAGEM_MUDOU])
        ->and($r['falhas'][1]['tarefa'])->toBe($alheia->id)
        ->and($ok->refresh()->status)->toBe(Tarefa::APROVADA)
        ->and($mudou->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($alheia->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and(envioMotorRecibo($ok)['contexto']['preparado_hash'])->toBe(envioMotorCartao(1, $ok)['hash']);

    expect(fn () => app(DecisaoDoDono::class)->aprovarLote(1, array_fill(0, DecisaoDoDono::LIMITE_LOTE + 1, ['tarefa' => 1]), 7))
        ->toThrow(InvalidArgumentException::class);
});

// ── 5: recusa com motivo rápido ─────────────────────────────────────────────────

it('UC-MOTOR-118 · cada motivo rápido de recusa fica guardado, com o efeito dele', function () {
    $bom = envioMotorDecidir(1, envioMotorCobranca(), 'recusar', null, null, null, DecisaoDoDono::MOTIVO_BOM_PAGADOR);
    expect($bom->status)->toBe(Tarefa::RECUSADA)
        ->and($bom->motivo)->toBe(DecisaoDoDono::MOTIVOS[DecisaoDoDono::MOTIVO_BOM_PAGADOR])
        ->and($bom->explicacao['recusa']['tipo'])->toBe('bom_pagador');

    $jaFalei = envioMotorDecidir(1, envioMotorTarefa(1, 'cobrar_cliente', 12, [5 => 200.0]), 'recusar', null, null, 'liguei ontem', DecisaoDoDono::MOTIVO_JA_FALEI);
    expect($jaFalei->explicacao['recusa']['silencia_ate'])->toBe('2026-12-21')
        ->and($jaFalei->motivo)->toBe(DecisaoDoDono::MOTIVOS[DecisaoDoDono::MOTIVO_JA_FALEI].': liguei ontem');

    $valor = envioMotorDecidir(1, envioMotorTarefa(1, 'cobrar_cliente', 10, [1 => 3000.0, 2 => 500.0], ['chave' => 'cliente:10b']), 'recusar', null, null, null, DecisaoDoDono::MOTIVO_VALOR_ERRADO);
    expect(array_column($valor->explicacao['recusa']['conferencia'], 'titulo_id'))->toBe([1, 2])
        ->and($valor->explicacao['recusa']['conferencia'][0])->toMatchArray(['business_id' => 1, 'motivo' => 'valor_errado', 'pedido_por' => 7]);

    $hora = envioMotorDecidir(1, envioMotorTarefa(1, 'cobrar_cliente', 12, [6 => 450.0], ['chave' => 'cliente:12b']), 'recusar', null, null, null, DecisaoDoDono::MOTIVO_NAO_E_HORA);
    expect($hora->explicacao['recusa']['tipo'])->toBe('nao_e_hora')
        ->and($hora->explicacao['recusa'])->not->toHaveKey('silencia_ate');

    // "Outro" pede texto; motivo desconhecido é recusado.
    $t = envioMotorTarefa(1, 'cobrar_cliente', 10, [1 => 3000.0], ['chave' => 'cliente:10c']);
    expect(fn () => envioMotorDecidir(1, $t, 'recusar', null, null, null, DecisaoDoDono::MOTIVO_OUTRO))->toThrow(InvalidArgumentException::class)
        ->and(fn () => envioMotorDecidir(1, $t, 'recusar', null, null, 'qualquer', 'inventado'))->toThrow(InvalidArgumentException::class);
    $outro = envioMotorDecidir(1, $t, 'recusar', null, null, 'cliente está em reforma', DecisaoDoDono::MOTIVO_OUTRO);
    expect($outro->motivo)->toBe('cliente está em reforma')
        ->and($outro->explicacao['recusa']['tipo'])->toBe('outro')
        ->and(CicloDoMotor::contaParaPeso($outro))->toBeFalse(); // recusa segue a regra de antes: guardada, fora da conta de sucesso
});

it('UC-MOTOR-119 · "já falei com ele" tira o cliente daquela ação no ciclo por 7 dias (padrão); "não é a hora" não', function () {
    envioMotorTarefa(1, 'cobrar_cliente', 10, [1 => 3000.0], [
        'ciclo_data' => '2026-12-10', 'status' => Tarefa::RECUSADA, 'decidida_em' => '2026-12-10 12:00:00',
        'explicacao' => ['cliente_id' => 10, 'recusa' => ['tipo' => DecisaoDoDono::MOTIVO_JA_FALEI]],
    ]);
    envioMotorTarefa(1, 'cobrar_cliente', 12, [5 => 200.0], [
        'ciclo_data' => '2026-12-10', 'status' => Tarefa::RECUSADA, 'decidida_em' => '2026-12-10 12:00:00',
        'explicacao' => ['cliente_id' => 12, 'recusa' => ['tipo' => DecisaoDoDono::MOTIVO_NAO_E_HORA]],
    ]);

    app(ContextoEmpresa::class)->comEmpresa(1, fn () => app(CicloDoMotor::class)->rodar(1, CarbonImmutable::parse('2026-12-14')));

    $novas = Tarefa::query()->where('business_id', 1)->where('status', Tarefa::PROPOSTA)->where('acao_tipo', 'cobrar_cliente')->pluck('chave')->all();
    expect($novas)->toContain('cliente:12')->not->toContain('cliente:10');
    expect(app(RegrasDoDono::class)->silenciado(1, 'cobrar_cliente', 10, CarbonImmutable::parse('2026-12-14')))->toBeTrue()
        ->and(app(RegrasDoDono::class)->silenciado(1, 'cobrar_cliente', 10, CarbonImmutable::parse('2026-12-25')))->toBeFalse();
});

// ── 7: regras do dono por cliente ───────────────────────────────────────────────

it('UC-MOTOR-120 · "não cobrar": o ciclo não propõe, o executor não manda e as abertas são encerradas', function () {
    envioMotorLigar(1);
    $aprovada = envioMotorCobranca();
    $aprovada = envioMotorDecidir(1, $aprovada, 'aprovar', envioMotorCartao(1, $aprovada)['hash']);
    $aberta = envioMotorTarefa(1, 'cobrar_cliente', 10, [2 => 500.0], ['ciclo_data' => '2026-12-13']);

    app(RegrasDoDono::class)->salvar(1, 10, RegraCliente::NAO_COBRAR, null, 7);

    expect($aberta->refresh()->status)->toBe(Tarefa::EXPIRADA);
    $r = envioMotorRodar(1, $aprovada);
    expect($r['status'])->toBe('dispensada')
        ->and($r['motivo'])->toBe(RegrasDoDono::MOTIVO_NAO_COBRAR)
        ->and($this->canal->chamadas)->toBe([]);

    app(ContextoEmpresa::class)->comEmpresa(1, fn () => app(CicloDoMotor::class)->rodar(1, CarbonImmutable::parse('2026-12-15')));
    $chaves = Tarefa::query()->where('business_id', 1)->where('status', Tarefa::PROPOSTA)->where('acao_tipo', 'cobrar_cliente')->pluck('chave')->all();
    expect($chaves)->not->toContain('cliente:10')->toContain('cliente:12');

    // Cliente de outra empresa não recebe regra daqui.
    expect(fn () => app(RegrasDoDono::class)->salvar(1, 20, RegraCliente::NAO_COBRAR, null, 7))->toThrow(InvalidArgumentException::class);
});

it('UC-MOTOR-121 · o tom do cliente muda o jeito de escrever, nunca os números', function () {
    $t = envioMotorCobranca();
    $padrao = envioMotorCartao(1, $t)['mensagem'];

    app(RegrasDoDono::class)->salvar(1, 10, RegraCliente::TOM, 'formal', 7);
    $formal = envioMotorCartao(1, $t);
    app(RegrasDoDono::class)->salvar(1, 10, RegraCliente::TOM, 'amigavel', 7);
    $amigavel = envioMotorCartao(1, $t)['mensagem'];
    app(RegrasDoDono::class)->tirarTom(1, 10);

    expect($padrao)->toStartWith('Olá, Ana!')
        ->and($formal['mensagem'])->toStartWith('Olá, Ana Souza.')->toContain('Informamos que constam em aberto')
        ->and($formal['campos']['tom'])->toBe('formal')
        ->and($amigavel)->toStartWith('Oi, Ana! Tudo bem?')
        ->and(MensagemDoDono::valores($formal['mensagem']))->toBe(MensagemDoDono::valores($padrao))
        ->and(MensagemDoDono::valores($amigavel))->toBe(MensagemDoDono::valores($padrao))
        ->and(envioMotorCartao(1, $t)['mensagem'])->toBe($padrao)
        ->and(fn () => app(RegrasDoDono::class)->salvar(1, 10, RegraCliente::TOM, 'grosso', 7))->toThrow(InvalidArgumentException::class);
});

// ── 8: regra de envio sem perguntar (ADR 0498) ──────────────────────────────────

it('UC-MOTOR-122 · regra do dono dentro dos limites aprova sozinha e o texto exato sai', function () {
    envioMotorLigar(1);
    envioMotorPagos(1, 10, 3);
    $regra = envioMotorRegraEnvio(1, 5000.0);
    $t = envioMotorCobranca();
    $hash = envioMotorCartao(1, $t)['hash'];

    $r = app(RegraDeEnvioDoDono::class)->aplicar(1);

    expect($r['aprovadas'])->toBe([$t->id]);
    $t->refresh();
    expect($t->status)->toBe(Tarefa::APROVADA)
        ->and($t->explicacao['aprovada_por_degrau'])->toBe($regra->id)
        ->and($regra->degrau)->toBe(Degrau::AVISA);
    $recibo = envioMotorRecibo($t);
    expect($recibo['contexto']['aprovador'])->toBe('degrau:'.$regra->id)
        ->and($recibo['contexto']['preparado_hash'])->toBe($hash)
        ->and($recibo['user_id'])->toBe(7);

    $env = envioMotorRodar(1, $t);
    expect($env['status'])->toBe('enviada')
        ->and($this->canal->chamadas)->toHaveCount(1)
        ->and($this->canal->chamadas[0]['texto'])->toBe($recibo['previa']);
});

it('UC-MOTOR-123 · fora de qualquer limite da regra o cartão continua esperando o dono', function () {
    envioMotorLigar(1);
    envioMotorPagos(1, 10, 3);
    envioMotorPagos(1, 12, 2); // Carla: só 2 pagos
    $t = envioMotorCobranca();
    $carla = envioMotorTarefa(1, 'cobrar_cliente', 12, [5 => 200.0]);
    $regras = app(RegraDeEnvioDoDono::class);

    // Valor acima do limite (título de R$ 3.000 contra limite de R$ 1.000).
    envioMotorRegraEnvio(1, 1000.0);
    $r = $regras->aplicar(1);
    expect($r['aprovadas'])->toBe([])
        ->and($r['esperando'][$t->id])->toContain('acima do limite')
        ->and($r['esperando'][$carla->id])->toContain('menos de 3 títulos pagos');

    // Fora do horário comercial.
    envioMotorRegraEnvio(1, 5000.0);
    expect($regras->aplicar(1, CarbonImmutable::parse('2026-12-14 23:30:00', 'UTC'))['esperando'][$t->id])->toBe('Fora do horário comercial.');

    // Chave de emergência desligada.
    config(['projectmgmt.motor.envio_por_regra' => false]);
    expect($regras->aplicar(1)['aprovadas'])->toBe([]);
    config(['projectmgmt.motor.envio_por_regra' => true]);

    // Regra desligada pelo dono.
    envioMotorRegraEnvio(1, 5000.0, 3, false);
    expect($regras->aplicar(1)['aprovadas'])->toBe([]);

    // Cliente com "não cobrar".
    envioMotorRegraEnvio(1, 5000.0);
    DB::table('forja_motor_regras_cliente')->insert(['business_id' => 1, 'contato_id' => 10, 'tipo' => 'nao_cobrar', 'created_at' => now(), 'updated_at' => now()]);
    expect($regras->aplicar(1)['esperando'][$t->id])->toContain('não cobrar');

    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($carla->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and(DB::table('jana_acao_aprovacoes')->count())->toBe(0);

    // Limites mínimos da regra: nunca menos de 3 pagos, só ações da lista.
    expect(fn () => $regras->salvar(1, 'cobrar_cliente', 500.0, 2, true, 7))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $regras->salvar(1, 'reativar_cliente', 500.0, 3, true, 7))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $regras->salvar(1, 'cobrar_cliente', 0.0, 3, true, 7))->toThrow(InvalidArgumentException::class);
});

it('UC-MOTOR-124 · regra desligada depois de aprovar: o executor não manda', function () {
    envioMotorLigar(1);
    envioMotorPagos(1, 10, 3);
    $regra = envioMotorRegraEnvio(1);
    $t = envioMotorCobranca();
    app(RegraDeEnvioDoDono::class)->aplicar(1);
    Degrau::query()->whereKey($regra->id)->update(['degrau' => Degrau::CADA_UM]);

    $r = envioMotorRodar(1, $t);

    expect($r['status'])->toBe('parada_regra_desligada')
        ->and($this->canal->chamadas)->toBe([]);
});

// ── isolamento entre empresas ───────────────────────────────────────────────────

it('UC-MOTOR-125 · regras, aprovações e lote de uma empresa não tocam a outra', function () {
    envioMotorLigar(1);
    envioMotorLigar(2);
    envioMotorPagos(2, 20, 5);
    envioMotorPagos(1, 10, 3);
    envioMotorRegraEnvio(2, 10000.0); // regra só da empresa 2
    $daUm = envioMotorCobranca();
    $daDois = envioMotorCobranca(2, 20, [3 => 7000.0]);

    expect(app(RegraDeEnvioDoDono::class)->aplicar(1)['aprovadas'])->toBe([])
        ->and($daUm->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and(app(RegraDeEnvioDoDono::class)->aplicar(2)['aprovadas'])->toBe([$daDois->id]);

    $regraUm = app(RegrasDoDono::class)->salvar(1, 10, RegraCliente::NAO_COBRAR, null, 7);
    expect(app(RegrasDoDono::class)->lista(2))->toBe([])
        ->and(fn () => app(RegrasDoDono::class)->remover(2, $regraUm->id))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class)
        ->and(RegrasDoDono::naoCobrar(2, 10))->toBeFalse()
        ->and(fn () => envioMotorDecidir(1, $daDois, 'recusar', null, null, null, DecisaoDoDono::MOTIVO_BOM_PAGADOR))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);

    // O estado do cartão só olha a própria empresa.
    expect(app(EstadoDoCartao::class)->estados(1, [$daDois->refresh()]))->toBe([]);
});

// ── 6: estado do cartão ─────────────────────────────────────────────────────────

it('UC-MOTOR-126 · estado do cartão: esperando o cliente, resolvido com o valor que entrou e parado com o motivo', function () {
    envioMotorLigar(1);
    $estado = app(EstadoDoCartao::class);
    $t = envioMotorCobranca();
    $t = envioMotorDecidir(1, $t, 'aprovar', envioMotorCartao(1, $t)['hash']);

    expect($estado->estados(1, [$t])[$t->id]['chave'])->toBe('na_fila');

    envioMotorRodar(1, $t);
    $e = $estado->estados(1, [$t->refresh()])[$t->id];
    expect($e['chave'])->toBe('esperando')
        ->and($e['rotulo'])->toBe('Esperando o cliente')
        ->and($e['proximo'])->not->toBeNull();

    DB::table('fin_titulo_baixas')->insert([
        ['business_id' => 1, 'titulo_id' => 1, 'valor_baixa' => 3000.00, 'data_baixa' => '2026-12-14', 'estorno_de_id' => null],
        ['business_id' => 1, 'titulo_id' => 2, 'valor_baixa' => 100.00, 'data_baixa' => '2026-11-30', 'estorno_de_id' => null], // antes da mensagem: não conta
    ]);
    $e = $estado->estados(1, [$t->refresh()])[$t->id];
    expect($e['chave'])->toBe('resolvido')
        ->and($e['rotulo'])->toBe('Resolvido: entrou R$ 3.000,00')
        ->and($e['valor'])->toBe(3000.0);

    // Parado: o mesmo cliente de novo dentro de 48 h.
    $outra = envioMotorTarefa(1, 'cobrar_cliente', 10, [2 => 500.0], ['chave' => 'cliente:10b']);
    $outra = envioMotorDecidir(1, $outra, 'aprovar', envioMotorCartao(1, $outra)['hash']);
    envioMotorRodar(1, $outra);
    $p = $estado->estados(1, [$outra->refresh()])[$outra->id];
    expect($p['chave'])->toBe('parado')
        ->and($p['rotulo'])->toBe('Parado')
        ->and($p['detalhe'])->toContain('48 h');

    // Parado: fora do horário.
    Carbon::setTestNow(Carbon::parse('2026-12-14 23:30:00', 'UTC')->setTimezone((string) config('app.timezone')));
    $carla = envioMotorTarefa(1, 'cobrar_cliente', 12, [5 => 200.0]);
    $carla = envioMotorDecidir(1, $carla, 'aprovar', envioMotorCartao(1, $carla)['hash']);
    envioMotorRodar(1, $carla);
    expect($estado->estados(1, [$carla->refresh()])[$carla->id]['detalhe'])->toBe('Fora do horário comercial.');

    // Recusada com "já falei": diz até quando.
    $rec = envioMotorDecidir(1, envioMotorTarefa(1, 'cobrar_cliente', 12, [6 => 450.0], ['chave' => 'cliente:12b']), 'recusar', null, null, null, DecisaoDoDono::MOTIVO_JA_FALEI);
    expect($estado->estados(1, [$rec])[$rec->id]['proximo'])->toContain('21/12/2026');
});

// ── 9: lembrar antes do vencimento ──────────────────────────────────────────────

it('UC-MOTOR-127 · lembrete antes do vencimento: só títulos a vencer, mesmas travas, registrado e com rótulo', function () {
    $acao = app(ExecutorDeAcoes::class)->acao('lembrar_antes_vencimento');
    expect($acao)->toBeInstanceOf(LembrarAntesVencimentoAcao::class)
        ->and(ExecutorDeAcoes::tipos())->toContain('lembrar_antes_vencimento')
        ->and(RelatorioMensal::ROTULOS['lembrar_antes_vencimento'])->toBe('Lembrar antes do vencimento (cliente que costuma atrasar)')
        ->and((array) config('projectmgmt.motor.acoes_eventos'))->toContain('lembrar_antes_vencimento');

    $t = envioMotorTarefa(1, 'lembrar_antes_vencimento', 12, [5 => 200.0, 6 => 450.0]); // 5 já venceu, 6 vence dia 20
    $p = $acao->preparar(1, $t);
    expect($p['status'])->toBe('pronto')
        ->and($p['mensagem'])->toContain('vence em 20/12/2026')->toContain('Total a vencer: R$ 450,00')->not->toContain('R-104');

    // Sem a chave da empresa: não sai.
    $t = envioMotorDecidir(1, $t, 'aprovar', $p['hash']);
    expect(envioMotorRodar(1, $t)['status'])->toBe('preparada_sem_envio')
        ->and($this->canal->chamadas)->toBe([]);

    // Com a chave: sai pelo canal de cobrança, uma vez.
    envioMotorLigar(1);
    $t2 = envioMotorTarefa(1, 'lembrar_antes_vencimento', 12, [6 => 450.0], ['chave' => 'cliente:12-lembrete']);
    $t2 = envioMotorDecidir(1, $t2, 'aprovar', envioMotorCartao(1, $t2)['hash']);
    expect(envioMotorRodar(1, $t2)['status'])->toBe('enviada')
        ->and($this->canal->chamadas)->toHaveCount(1)
        ->and($this->canal->chamadas[0]['tipo'])->toBe('cobranca');

    // Tudo vencido: dispensada.
    $vencido = envioMotorTarefa(1, 'lembrar_antes_vencimento', 12, [5 => 200.0], ['chave' => 'cliente:12-vencido']);
    expect($acao->preparar(1, $vencido)['status'])->toBe('dispensada');
});

// ── telas e rotas ───────────────────────────────────────────────────────────────

it('UC-MOTOR-128 · as rotas novas existem e toda ação da tela passa pela checagem de dono', function () {
    foreach (['forja.motor.envio', 'forja.motor.lote', 'forja.motor.regras-cliente.salvar', 'forja.motor.regras-cliente.remover', 'forja.motor.regras-envio.salvar'] as $nome) {
        expect(Route::has($nome))->toBeTrue("rota {$nome} sumiu");
    }

    $src = (string) file_get_contents(base_path('Modules/Forja/Http/Controllers/Motor/MotorController.php'));
    foreach (['dadosDaTela', 'lote', 'envio', 'salvarRegraCliente', 'removerRegraCliente', 'salvarRegraEnvio', 'conversar'] as $metodo) {
        expect(preg_match('/public function '.$metodo.'\(.*?\n    \}/s', $src, $m))->toBe(1, "método {$metodo} sumiu");
        expect($m[0])->toContain('$this->empresaDoDono($request)');
    }
    // ADR 0506: decidir aceita o dono ou quem responde pela área da tarefa, e confere a área.
    expect(preg_match('/public function decidir\(.*?\n    \}/s', $src, $m))->toBe(1, 'método decidir sumiu');
    expect($m[0])->toContain('$this->empresaDeQuemDecide($request)')->toContain('$this->aprovadorDaTarefa(');
    expect($src)->toContain("Inertia::render('Forja/Motor/Index', \$this->dadosDaTela(\$request))");
    // A tela não promete "nada é enviado" quando o envio está ligado.
    expect($src)->not->toContain("'envioLigado' => false")
        ->and($src)->not->toContain('Nada foi enviado ao cliente: o envio segue desligado.');
});

it('UC-MOTOR-129 · ligar o envio da empresa vale só para ela e desligar para tudo dela', function () {
    expect(app(ChaveDeEnvio::class)->ligado(1))->toBeFalse();

    Politica::query()->updateOrCreate(['business_id' => 1], ['envio_cliente' => true]);
    expect(app(ChaveDeEnvio::class)->ligado(1))->toBeTrue()
        ->and(app(ChaveDeEnvio::class)->ligado(2))->toBeFalse();

    // A chave do sistema desligada vence a da empresa.
    config(['projectmgmt.motor.envio_cliente' => false]);
    expect(app(ChaveDeEnvio::class)->ligado(1))->toBeFalse()
        ->and(app(ChaveDeEnvio::class)->estado(1)['motivo'])->toContain('sistema');
});

// ── Onda B: desfazer nos primeiros minutos ─────────────────────────────────────

/** Aprova a cobrança pelo cartão, com a janela de desfazer ligada em $minutos. */
function envioMotorAprovarComJanela(int $biz, Tarefa $t, int $minutos = 5): Tarefa
{
    config(['projectmgmt.motor.desfazer_minutos' => $minutos]);

    return envioMotorDecidir($biz, $t, 'aprovar', envioMotorCartao($biz, $t)['hash']);
}

function envioMotorStatusDoRecibo(int $id): ?string
{
    $s = DB::table('jana_acao_aprovacoes')->where('id', $id)->value('status');

    return $s === null ? null : (string) $s;
}

it('UC-MOTOR-180 · aprovar mensagem ao cliente abre a janela de desfazer: nada sai antes, e a rodada de sempre manda depois', function () {
    envioMotorLigar(1);
    $t = envioMotorAprovarComJanela(1, envioMotorCobranca());

    expect($t->status)->toBe(Tarefa::APROVADA)
        ->and($t->desfazer_ate?->toIso8601String())->toBe(Carbon::now()->addMinutes(5)->toIso8601String())
        ->and($t->lote_id)->toBeNull();

    // Dentro da janela o executor não faz nem grava nada.
    $r = envioMotorRodar(1, $t);
    expect($r['status'])->toBe(ExecutorDeAcoes::NA_JANELA)
        ->and($this->canal->chamadas)->toBe([])
        ->and($t->refresh()->executada_em)->toBeNull()
        ->and($t->execucao)->toBeNull();
    $estado = app(EstadoDoCartao::class)->estados(1, [$t])[$t->id];
    expect($estado['chave'])->toBe('na_janela')
        ->and($estado['precisa_de_voce'])->toBeFalse()
        ->and($estado['proximo'])->toContain('Desfazer até as 10:05');

    // A rodada de 15 em 15 minutos pula quem está na janela...
    $this->artisan('forja:motor:executar', ['--business' => '1'])->assertExitCode(0);
    expect($t->refresh()->executada_em)->toBeNull()
        ->and($this->canal->chamadas)->toBe([]);

    // ...e manda depois dela, sem polling novo.
    Carbon::setTestNow(Carbon::now()->addMinutes(6));
    $this->artisan('forja:motor:executar', ['--business' => '1'])->assertExitCode(0);
    expect($t->refresh()->executada_em)->not->toBeNull()
        ->and($t->execucao['status'])->toBe('enviada')
        ->and($this->canal->chamadas)->toHaveCount(1);
});

it('UC-MOTOR-181 · desfazer dentro da janela: o cartão volta para o dono, o recibo fica desfeito e o histórico guarda', function () {
    envioMotorLigar(1);
    $t = envioMotorAprovarComJanela(1, envioMotorCobranca());
    $reciboId = (int) $t->aprovacao_id;

    $volta = app(DecisaoDoDono::class)->desfazer(1, (int) $t->id, 7);

    expect($volta->status)->toBe(Tarefa::PROPOSTA)
        ->and($volta->decidida_em)->toBeNull()
        ->and($volta->decidida_por)->toBeNull()
        ->and($volta->aprovacao_id)->toBeNull()
        ->and($volta->desfazer_ate)->toBeNull()
        ->and($volta->explicacao['desfeitas'])->toHaveCount(1)
        ->and($volta->explicacao['desfeitas'][0]['por'])->toBe(7)
        ->and($volta->explicacao['desfeitas'][0]['recibo_id'])->toBe($reciboId)
        ->and(envioMotorStatusDoRecibo($reciboId))->toBe(DecisaoDoDono::RECIBO_DESFEITO);

    // Nada roda: o executor só aceita tarefa aprovada com recibo válido.
    expect(fn () => envioMotorRodar(1, $volta))->toThrow(DomainException::class)
        ->and($this->canal->chamadas)->toBe([]);

    // O dono pode aprovar de novo: recibo novo, o desfeito continua no livro.
    $de_novo = envioMotorAprovarComJanela(1, $volta);
    expect($de_novo->status)->toBe(Tarefa::APROVADA)
        ->and((int) $de_novo->aprovacao_id)->not->toBe($reciboId)
        ->and(DB::table('jana_acao_aprovacoes')->count())->toBe(2);
});

it('UC-MOTOR-182 · desfazer fora da janela é recusado; já feita ou sem janela também', function () {
    envioMotorLigar(1);
    $decisao = app(DecisaoDoDono::class);
    $t = envioMotorAprovarComJanela(1, envioMotorCobranca());

    Carbon::setTestNow(Carbon::now()->addMinutes(6));
    expect(fn () => $decisao->desfazer(1, (int) $t->id, 7))->toThrow(DomainException::class, 'O tempo para desfazer acabou. A ação segue na próxima rodada.')
        ->and($t->refresh()->status)->toBe(Tarefa::APROVADA)
        ->and(envioMotorStatusDoRecibo((int) $t->aprovacao_id))->toBe('aprovada');

    expect(envioMotorRodar(1, $t)['status'])->toBe('enviada')
        ->and(fn () => $decisao->desfazer(1, (int) $t->id, 7))->toThrow(DomainException::class, 'Esta ação já foi feita: não dá mais para desfazer.');

    // Janela desligada no config: aprovar não abre janela, desfazer é recusado.
    $carla = envioMotorAprovarComJanela(1, envioMotorTarefa(1, 'cobrar_cliente', 12, [5 => 200.0]), 0);
    expect($carla->desfazer_ate)->toBeNull()
        ->and(fn () => $decisao->desfazer(1, (int) $carla->id, 7))->toThrow(DomainException::class, 'Esta aprovação não tem tempo para desfazer.');

    // Ação interna (rascunho de compra) não sai da empresa: sem janela.
    config(['projectmgmt.motor.desfazer_minutos' => 5]);
    $compra = envioMotorDecidir(1, envioMotorTarefa(1, 'repor_estoque', 0, [], ['chave' => 'produto:1', 'explicacao' => ['produto_id' => 1]]), 'aprovar');
    expect($compra->status)->toBe(Tarefa::APROVADA)
        ->and($compra->desfazer_ate)->toBeNull()
        ->and(DecisaoDoDono::minutosParaDesfazer())->toBe(5);

    // O teto da janela é de 60 minutos.
    config(['projectmgmt.motor.desfazer_minutos' => 600]);
    expect(DecisaoDoDono::minutosParaDesfazer())->toBe(DecisaoDoDono::DESFAZER_MAXIMO);
});

it('UC-MOTOR-183 · a aprovação em lote se desfaz inteira, ou não se desfaz', function () {
    envioMotorLigar(1);
    config(['projectmgmt.motor.desfazer_minutos' => 5]);
    $decisao = app(DecisaoDoDono::class);
    $ana = envioMotorCobranca();
    $carla = envioMotorTarefa(1, 'cobrar_cliente', 12, [5 => 200.0]);
    $itens = [
        ['tarefa' => $ana->id, 'preparado_hash' => envioMotorCartao(1, $ana)['hash']],
        ['tarefa' => $carla->id, 'preparado_hash' => envioMotorCartao(1, $carla)['hash']],
    ];

    $r = $decisao->aprovarLote(1, $itens, 7);
    expect($r['aprovadas'])->toBe([$ana->id, $carla->id])
        ->and($ana->refresh()->lote_id)->toBe($r['lote'])
        ->and($carla->refresh()->lote_id)->toBe($r['lote']);

    expect($decisao->desfazerLote(1, $r['lote'], 7))->toBe([$ana->id, $carla->id])
        ->and($ana->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($carla->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and(DB::table('jana_acao_aprovacoes')->where('status', DecisaoDoDono::RECIBO_DESFEITO)->count())->toBe(2)
        ->and($ana->explicacao['desfeitas'][0]['lote_id'])->toBe($r['lote']);

    // Um cartão do lote já fora da janela: o lote inteiro fica como está.
    $de_novo = $decisao->aprovarLote(1, $itens, 7);
    DB::table('forja_motor_tarefas')->where('id', $carla->id)->update(['desfazer_ate' => Carbon::now()->subMinute()]);
    expect(fn () => $decisao->desfazerLote(1, $de_novo['lote'], 7))->toThrow(DomainException::class, 'O tempo para desfazer acabou. A ação segue na próxima rodada.')
        ->and($ana->refresh()->status)->toBe(Tarefa::APROVADA)
        ->and($carla->refresh()->status)->toBe(Tarefa::APROVADA);
});

it('UC-MOTOR-184 · desfazer e degraus só valem na própria empresa, pelas rotas do dono', function () {
    envioMotorLigar(1);
    $decisao = app(DecisaoDoDono::class);
    $t = envioMotorAprovarComJanela(1, envioMotorCobranca());
    $carla = envioMotorTarefa(1, 'cobrar_cliente', 12, [5 => 200.0]);
    $lote = $decisao->aprovarLote(1, [['tarefa' => $carla->id, 'preparado_hash' => envioMotorCartao(1, $carla)['hash']]], 7);
    expect($lote['aprovadas'])->toBe([$carla->id]);

    expect(fn () => $decisao->desfazer(2, (int) $t->id, 7))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class)
        ->and(fn () => $decisao->desfazerLote(2, $lote['lote'], 7))->toThrow(DomainException::class, 'Não achei esse lote para desfazer.')
        ->and($t->refresh()->status)->toBe(Tarefa::APROVADA);

    $degraus = app(DegrausDeConfianca::class);
    $degraus->mudar(1, 'cobrar_cliente', Degrau::LOTE, 7, DegrauMudanca::TELA);
    expect($degraus->degrau(1, 'cobrar_cliente'))->toBe(Degrau::LOTE)
        ->and($degraus->degrau(2, 'cobrar_cliente'))->toBe(Degrau::CADA_UM)
        ->and($degraus->paraTela(2))->toBe([])
        ->and(collect($degraus->paraTela(1))->firstWhere('acao', 'cobrar_cliente')['degrau'])->toBe(Degrau::LOTE);

    foreach (['forja.motor.desfazer', 'forja.motor.lote.desfazer', 'forja.motor.degraus.salvar', 'forja.motor.degraus.sugestao'] as $nome) {
        expect(Route::has($nome))->toBeTrue("rota {$nome} sumiu");
    }
    $src = (string) file_get_contents(base_path('Modules/Forja/Http/Controllers/Motor/MotorController.php'));
    foreach (['desfazerLote', 'salvarDegrau', 'dispensarSugestaoDegrau'] as $metodo) {
        expect(preg_match('/public function '.$metodo.'\(.*?\n    \}/s', $src, $m))->toBe(1, "método {$metodo} sumiu");
        expect($m[0])->toContain('$this->empresaDoDono($request)');
    }
    // ADR 0506: desfazer segue quem pode decidir aquela tarefa (o dono ou o responsável da área).
    expect(preg_match('/public function desfazer\(.*?\n    \}/s', $src, $m))->toBe(1, 'método desfazer sumiu');
    expect($m[0])->toContain('$this->empresaDeQuemDecide($request)')->toContain('$this->aprovadorDaTarefa(');
});

// ── Onda B: degraus de confiança por tipo de tarefa ────────────────────────────

it('UC-MOTOR-185 · as duas regras de envio da cobrança viram degraus sem perder nada, e o recibo antigo segue valendo', function () {
    envioMotorLigar(1);
    $migracao = require base_path('Modules/Forja/Database/Migrations/2026_12_13_110000_forja_motor_degraus_de_confianca.php');
    $migracao->down();
    DB::table('forja_motor_regras_envio')->insert([
        ['id' => 41, 'business_id' => 1, 'acao' => 'cobrar_cliente', 'limite_valor' => 5000, 'min_titulos_pagos' => 4, 'ativo' => true, 'criado_por' => 7, 'created_at' => now(), 'updated_at' => now()],
        ['id' => 42, 'business_id' => 2, 'acao' => 'cobrar_cliente', 'limite_valor' => 800, 'min_titulos_pagos' => 3, 'ativo' => false, 'criado_por' => 9, 'created_at' => now(), 'updated_at' => now()],
    ]);
    $migracao->up();
    $migracao->up(); // rodar de novo não duplica

    $um = Degrau::query()->where('business_id', 1)->get();
    $dois = Degrau::query()->where('business_id', 2)->get();
    expect($um)->toHaveCount(1)
        ->and($um[0]->degrau)->toBe(Degrau::AVISA)
        ->and((float) $um[0]->limite_valor)->toBe(5000.0)
        ->and($um[0]->min_titulos_pagos)->toBe(4)
        ->and($um[0]->regra_envio_id)->toBe(41)
        ->and($um[0]->mudado_por)->toBe(7)
        ->and($dois)->toHaveCount(1)
        ->and($dois[0]->degrau)->toBe(Degrau::CADA_UM)
        ->and((float) $dois[0]->limite_valor)->toBe(800.0)
        ->and(DegrauMudanca::query()->where('origem', DegrauMudanca::MIGRACAO)->count())->toBe(1)
        ->and(DB::table('forja_motor_regras_envio')->count())->toBe(2); // a antiga fica, como histórico

    // A tela de "Mandar sem me perguntar" continua mostrando a regra, agora pelo degrau.
    expect(app(RegraDeEnvioDoDono::class)->lista(1)[0])->toMatchArray(['acao' => 'cobrar_cliente', 'limite_valor' => 5000.0, 'min_titulos_pagos' => 4, 'ativo' => true])
        ->and(app(RegraDeEnvioDoDono::class)->lista(2)[0]['ativo'])->toBeFalse();

    // Recibo antigo "regra:41" (aprovado antes da migração) ainda sai enquanto o degrau está em "faz e me avisa".
    $t = envioMotorCobranca();
    $p = envioMotorCartao(1, $t);
    $recibo = DB::table('jana_acao_aprovacoes')->insertGetId([
        'business_id' => 1, 'user_id' => 7, 'acao_key' => 'forja_motor.cobrar_cliente', 'status' => 'aprovada', 'previa' => $p['mensagem'],
        'contexto' => json_encode(['tarefa_id' => $t->id, 'aprovador' => 'regra:41', 'preparado_hash' => $p['hash']]), 'aprovada_em' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $t->update(['status' => Tarefa::APROVADA, 'decidida_em' => now(), 'decidida_por' => 7, 'aprovacao_id' => $recibo, 'explicacao' => $t->explicacao + ['aprovada_por_regra' => 41]]);
    expect(envioMotorRodar(1, $t)['status'])->toBe('enviada');

    // Com o degrau de volta a "eu aprovo cada um", o recibo antigo para.
    app(DegrausDeConfianca::class)->mudar(1, 'cobrar_cliente', Degrau::CADA_UM, 7, DegrauMudanca::TELA);
    $carla = envioMotorTarefa(1, 'cobrar_cliente', 12, [5 => 200.0]);
    $pc = envioMotorCartao(1, $carla);
    $reciboC = DB::table('jana_acao_aprovacoes')->insertGetId([
        'business_id' => 1, 'user_id' => 7, 'acao_key' => 'forja_motor.cobrar_cliente', 'status' => 'aprovada', 'previa' => $pc['mensagem'],
        'contexto' => json_encode(['tarefa_id' => $carla->id, 'aprovador' => 'regra:41', 'preparado_hash' => $pc['hash']]), 'aprovada_em' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $carla->update(['status' => Tarefa::APROVADA, 'decidida_em' => now(), 'decidida_por' => 7, 'aprovacao_id' => $reciboC]);
    expect(envioMotorRodar(1, $carla)['status'])->toBe('parada_regra_desligada')
        ->and($this->canal->chamadas)->toHaveCount(1);
});

it('UC-MOTOR-186 · o degrau só sobe pela mão do dono; o motor só sugere', function () {
    config(['projectmgmt.motor.degrau_sugestao_aprovacoes' => 3]);
    $degraus = app(DegrausDeConfianca::class);

    // Nenhuma origem além da tela e da conversa; tipo sem executor não chega a "faz e me avisa";
    // mensagem ao cliente em "faz e me avisa" pede os limites.
    expect(fn () => $degraus->mudar(1, 'cobrar_cliente', Degrau::LOTE, 7, DegrauMudanca::MIGRACAO))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $degraus->mudar(1, 'cobrar_cliente', Degrau::LOTE, 7, 'motor'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $degraus->mudar(1, 'revisar_furo_caixa', Degrau::AVISA, 7, DegrauMudanca::TELA))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $degraus->mudar(1, 'cobrar_cliente', Degrau::AVISA, 7, DegrauMudanca::TELA))->toThrow(InvalidArgumentException::class)
        ->and($degraus->permitidos('revisar_furo_caixa'))->toBe([Degrau::CADA_UM, Degrau::LOTE])
        ->and($degraus->permitidos('repor_estoque'))->toBe(Degrau::ORDEM)
        ->and($degraus->sugestao(1, 'cobrar_cliente'))->toBeNull();

    // Três aprovações seguidas do dono, sem editar: o motor sugere "aprovo em lote", mas não muda.
    foreach ([envioMotorCobranca(), envioMotorTarefa(1, 'cobrar_cliente', 12, [5 => 200.0]), envioMotorTarefa(1, 'cobrar_cliente', 12, [6 => 450.0], ['chave' => 'cliente:12b'])] as $t) {
        envioMotorDecidir(1, $t, 'aprovar', envioMotorCartao(1, $t)['hash']);
    }
    $s = $degraus->sugestao(1, 'cobrar_cliente');
    expect($s)->not->toBeNull()
        ->and($s['de'])->toBe(Degrau::CADA_UM)
        ->and($s['para'])->toBe(Degrau::LOTE)
        ->and($s['texto'])->toContain('Você aprovou as últimas 3')
        ->and($degraus->degrau(1, 'cobrar_cliente'))->toBe(Degrau::CADA_UM)
        ->and(Degrau::query()->count())->toBe(0)
        ->and($degraus->sugestao(2, 'cobrar_cliente'))->toBeNull();

    // "Agora não": a sugestão some até juntar novas aprovações.
    $degraus->dispensarSugestao(1, 'cobrar_cliente', 7);
    expect($degraus->sugestao(1, 'cobrar_cliente'))->toBeNull()
        ->and($degraus->degrau(1, 'cobrar_cliente'))->toBe(Degrau::CADA_UM);

    // O dono aceita pela tela: sobe um degrau e a mudança fica registrada.
    $linha = $degraus->mudar(1, 'cobrar_cliente', Degrau::LOTE, 7, DegrauMudanca::TELA);
    expect($linha->degrau)->toBe(Degrau::LOTE)
        ->and(DegrauMudanca::query()->where('business_id', 1)->where('para', Degrau::LOTE)->where('origem', DegrauMudanca::TELA)->count())->toBe(1);
});

it('UC-MOTOR-187 · "faz e me avisa": o motor aprova sozinho, sem janela, e a chave de envio da empresa continua mandando', function () {
    $degraus = app(DegrausDeConfianca::class);
    $regras = app(RegraDeEnvioDoDono::class);
    config(['projectmgmt.motor.desfazer_minutos' => 5]);

    // Rascunho de compra é interno: "faz e me avisa" aprova mesmo com o envio ao cliente desligado.
    $degrau = $degraus->mudar(1, 'repor_estoque', Degrau::AVISA, 7, DegrauMudanca::TELA);
    $compra = envioMotorTarefa(1, 'repor_estoque', 0, [], ['chave' => 'produto:1', 'explicacao' => ['produto_id' => 1]]);
    $controle = envioMotorTarefa(1, 'repor_estoque', 0, [], ['chave' => 'produto:2', 'explicacao' => ['produto_id' => 2], 'grupo' => Tarefa::GRUPO_CONTROLE, 'status' => Tarefa::CONTROLE]);
    $daOutra = envioMotorTarefa(2, 'repor_estoque', 0, [], ['chave' => 'produto:3', 'explicacao' => ['produto_id' => 3]]);

    expect($regras->aplicar(1)['aprovadas'])->toBe([$compra->id]);
    $compra->refresh();
    $recibo = envioMotorRecibo($compra);
    expect($compra->status)->toBe(Tarefa::APROVADA)
        ->and($compra->explicacao['aprovada_por_degrau'])->toBe($degrau->id)
        ->and($compra->desfazer_ate)->toBeNull()
        ->and($recibo['contexto']['aprovador'])->toBe('degrau:'.$degrau->id)
        ->and($recibo['user_id'])->toBe(7)
        ->and($controle->refresh()->status)->toBe(Tarefa::CONTROLE)
        ->and($daOutra->refresh()->status)->toBe(Tarefa::PROPOSTA);

    // Cobrança em "faz e me avisa", com limites, mas o envio da empresa desligado: nada é aprovado (ADR 0497).
    envioMotorPagos(1, 10, 3);
    $regras->salvar(1, 'cobrar_cliente', 5000.0, 3, true, 7);
    $cobranca = envioMotorCobranca();
    expect($regras->aplicar(1)['aprovadas'])->toBe([])
        ->and($cobranca->refresh()->status)->toBe(Tarefa::PROPOSTA);

    // Com o envio ligado, aprova e o cartão diz que foi o motor.
    envioMotorLigar(1);
    expect($regras->aplicar(1)['aprovadas'])->toBe([$cobranca->id])
        ->and(app(EstadoDoCartao::class)->estados(1, [$cobranca->refresh()])[$cobranca->id]['detalhe'])->toContain('Feita pelo motor');

    // O "me avisa": o resumo da manhã seguinte conta o que o motor fez sozinho.
    $resumo = app(ContextoEmpresa::class)->comEmpresa(1, fn () => app(\Modules\Forja\Services\Motor\ResumoDaManha::class)->montar(1, CarbonImmutable::parse('2026-12-15')));
    expect($resumo->texto)->toContain('Ontem o motor fez 2 cartões sozinho')
        ->and($resumo->numeros['feitas_sozinho_ontem'])->toEqual(2);
});

it('UC-MOTOR-188 · o dono muda o degrau pela conversa; a Jana não muda', function () {
    $conversa = app(ConversaComDono::class);
    $degraus = app(DegrausDeConfianca::class);

    expect($conversa->intencao('Aprovo as cobranças em lote'))->toBe('degrau')
        ->and($conversa->intencao('faz os rascunhos de compra e me avisa'))->toBe('degrau')
        ->and($conversa->intencao('quero aprovar cada orçamento'))->toBe('degrau')
        ->and($conversa->intencao('cobra a Ana Souza'))->toBe('cobrar')
        ->and($conversa->intencao('por que a cobrança da Ana em lote?'))->not->toBe('degrau')
        ->and(App\Contracts\Motor\ConversaDoMotor::INTENCOES_QUE_CRIAM)->toContain('degrau');

    $r = $conversa->responder(1, 'Aprovo as cobranças em lote', null, 7);
    expect($r['resposta'])->toContain('"Aprovo em lote"')
        ->and($r['fontes'][0]['tipo'])->toBe('degrau')
        ->and($degraus->degrau(1, 'cobrar_cliente'))->toBe(Degrau::LOTE)
        ->and($degraus->degrau(2, 'cobrar_cliente'))->toBe(Degrau::CADA_UM)
        ->and(DegrauMudanca::query()->where('business_id', 1)->value('origem'))->toBe(DegrauMudanca::CONVERSA);

    // "Faz e me avisa" de cobrança sem os limites: explica e não muda.
    $sem = $conversa->responder(1, 'faz as cobranças e me avisa', null, 7);
    expect($sem['resposta'])->toContain('Nada foi mudado')
        ->and($degraus->degrau(1, 'cobrar_cliente'))->toBe(Degrau::LOTE);

    // Sem saber quem pede, nada muda.
    expect($conversa->responder(1, 'faz os rascunhos de compra e me avisa')['resposta'])->toContain('Só o dono muda o degrau')
        ->and($degraus->degrau(1, 'repor_estoque'))->toBe(Degrau::CADA_UM);
});

// ── UC-JUNICA-78: "pode cobrar até N sem me perguntar" pela conversa ──────────────────────────
// Tenant fictício 98 e o adversário 99 (ADR 0358), com cadastro próprio montado aqui.

function limiteMotorMontar(): void
{
    DB::table('business')->insert([['id' => 98, 'name' => 'Gráfica Teste'], ['id' => 99, 'name' => 'Gráfica Adversária']]);
    DB::table('contacts')->insert([
        ['id' => 980, 'business_id' => 98, 'name' => 'Dora Teste', 'mobile' => '48911112222', 'whatsapp_consent' => null, 'deleted_at' => null],
        ['id' => 981, 'business_id' => 98, 'name' => 'Edu Teste', 'mobile' => '48933334444', 'whatsapp_consent' => null, 'deleted_at' => null],
    ]);
    DB::table('fin_titulos')->insert([
        ['id' => 981, 'business_id' => 98, 'numero' => 'T-981', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 980, 'valor_aberto' => 500.00, 'vencimento' => '2026-11-20', 'deleted_at' => null],
        ['id' => 982, 'business_id' => 98, 'numero' => 'T-982', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 981, 'valor_aberto' => 500.01, 'vencimento' => '2026-11-20', 'deleted_at' => null],
    ]);
}

it('UC-JUNICA-78 · a frase e o valor: só "pode" + "até N" + "sozinha" vira limite, e o número é lido como no Brasil', function () {
    $conversa = app(ConversaComDono::class);

    expect($conversa->intencao('Pode cobrar até 500 sem me perguntar'))->toBe('degrau')
        ->and($conversa->intencao('pode cobrar sozinha até R$ 1.500,00'))->toBe('degrau')
        ->and($conversa->intencao('pode cobrar o João'))->not->toBe('degrau')
        ->and($conversa->intencao('pode cobrar até 500 do João'))->not->toBe('degrau')
        ->and($conversa->intencao('cobra a Ana Souza'))->toBe('cobrar');

    // Primeiro caminho da regra mestre de valor: cada forma escrita, com o número esperado à mão.
    $casos = [
        'pode cobrar até 500 sem me perguntar'           => 500.0,
        'pode cobrar até R$ 1.500,00 sem me perguntar'   => 1500.0,
        'pode cobrar até 1.234,56 sozinha'               => 1234.56,
        'pode cobrar até 2 mil sem me perguntar'         => 2000.0,
        'pode cobrar até 1,5 mil sozinha'                => 1500.0,
        'pode cobrar até 1500.50 sozinha'                => 1500.5,
        'pode cobrar até 750,5 sozinha'                  => 750.5,
        'pode cobrar até quinhentos sem me perguntar'    => null,
        'pode cobrar até 1.5000 sem me perguntar'        => null,
        'pode cobrar até 0 sem me perguntar'             => null,
    ];
    foreach ($casos as $frase => $esperado) {
        expect(DegrausDeConfianca::valorDoLimite($frase))->toBe($esperado, $frase);
    }
});

it('UC-JUNICA-78 · [T0] a conversa grava o mesmo limite que a tela, diz o que passou a valer e como desfazer', function () {
    limiteMotorMontar();
    $conversa = app(ConversaComDono::class);
    $degraus = app(DegrausDeConfianca::class);

    $r = $conversa->responder(98, 'pode cobrar até R$ 1.500,00 sem me perguntar', null, 7);
    $linha = $degraus->linha(98, 'cobrar_cliente');
    expect($linha->degrau)->toBe(Degrau::AVISA)
        ->and((float) $linha->limite_valor)->toBe(1500.0)
        ->and($linha->min_titulos_pagos)->toBe(RegraDeEnvioDoDono::minimoTitulosPagos())
        ->and($r['resposta'])->toContain('"Faz e me avisa" até R$ 1.500,00 por título')
        ->and($r['resposta'])->toContain(sprintf('pelo menos %d títulos pagos', RegraDeEnvioDoDono::minimoTitulosPagos()))
        ->and($r['resposta'])->toContain('Para desfazer, escreva "quero aprovar cada cobrança"')
        ->and($r['fontes'])->toBe([['tipo' => 'degrau', 'id' => (int) $linha->id]])
        ->and(DegrauMudanca::query()->where('business_id', 98)->where('origem', DegrauMudanca::CONVERSA)->where('para', Degrau::AVISA)->count())->toBe(1);

    // Segundo caminho: a tela ("Mandar sem me perguntar") com o número digitado grava a mesma linha.
    $tela = app(RegraDeEnvioDoDono::class)->salvar(99, 'cobrar_cliente', 1500.0, RegraDeEnvioDoDono::minimoTitulosPagos(), true, 7);
    expect([$tela->degrau, (float) $tela->limite_valor, $tela->min_titulos_pagos])
        ->toBe([$linha->degrau, (float) $linha->limite_valor, $linha->min_titulos_pagos]);

    // Ajustar só o valor, com os títulos pagos ditos: muda o limite, o degrau já era esse.
    $conversa->responder(98, 'pode cobrar até 500 sem me perguntar, com 5 títulos pagos', null, 7);
    expect((float) $degraus->linha(98, 'cobrar_cliente')->limite_valor)->toBe(500.0)
        ->and($degraus->linha(98, 'cobrar_cliente')->min_titulos_pagos)->toBe(5);

    // Desfazer pela frase da resposta: volta a "eu aprovo cada um", e a mudança fica registrada.
    $volta = $conversa->responder(98, 'quero aprovar cada cobrança', null, 7);
    expect($degraus->degrau(98, 'cobrar_cliente'))->toBe(Degrau::CADA_UM)
        ->and($volta['resposta'])->toContain('"Eu aprovo cada um"')
        ->and(DegrauMudanca::query()->where('business_id', 98)->where('para', Degrau::CADA_UM)->where('origem', DegrauMudanca::CONVERSA)->count())->toBe(1);

    // Valor ilegível ou tipo que não manda mensagem: explica e nada muda.
    expect($conversa->responder(98, 'pode cobrar até quinhentos sem me perguntar', null, 7)['resposta'])->toContain('Nada foi mudado')
        ->and($conversa->responder(98, 'pode fazer as compras até 500 sozinha', null, 7)['resposta'])->toContain('só vale para mensagem ao cliente')
        ->and($degraus->degrau(98, 'cobrar_cliente'))->toBe(Degrau::CADA_UM)
        ->and($degraus->degrau(98, 'repor_estoque'))->toBe(Degrau::CADA_UM);
});

it('UC-JUNICA-78 · [T0] o motor aprova sozinho até o valor dito, e um centavo acima continua esperando o dono', function () {
    limiteMotorMontar();
    envioMotorLigar(98);
    envioMotorPagos(98, 980, 3);
    envioMotorPagos(98, 981, 3);
    app(ConversaComDono::class)->responder(98, 'pode cobrar até 500 sem me perguntar', null, 7);

    $dentro = envioMotorTarefa(98, 'cobrar_cliente', 980, [981 => 500.0]);
    $acima = envioMotorTarefa(98, 'cobrar_cliente', 981, [982 => 500.01], ['chave' => 'cliente:981']);

    expect(app(RegraDeEnvioDoDono::class)->aplicar(98)['aprovadas'])->toBe([$dentro->id])
        ->and($dentro->refresh()->status)->toBe(Tarefa::APROVADA)
        ->and($acima->refresh()->status)->toBe(Tarefa::PROPOSTA);
});

it('UC-JUNICA-78 · [T0] só o dono cria pela conversa, e a regra de uma empresa não vale na outra', function () {
    limiteMotorMontar();
    $degraus = app(DegrausDeConfianca::class);

    // Pela Jana: quem não é dono recebe a recusa e nada é gravado.
    app()->instance(\Modules\Forja\Services\Motor\Celular\DonoDaEmpresa::class, new class extends \Modules\Forja\Services\Motor\Celular\DonoDaEmpresa {
        public function confere(int $businessId, int $userId): bool
        {
            return $businessId === 98 && $userId === 7;
        }
    });
    \Illuminate\Support\Facades\RateLimiter::clear(ConversaComDono::chaveDoLimite(8));
    \Illuminate\Support\Facades\RateLimiter::clear(ConversaComDono::chaveDoLimite(7));
    $jana = new \Modules\Forja\Services\Motor\ConversaDoMotorParaJana();
    $negado = $jana->perguntar(98, 8, 'pode cobrar até 500 sem me perguntar');
    expect($negado['atendida'])->toBeFalse()
        ->and(Degrau::query()->where('business_id', 98)->count())->toBe(0);

    // Sem saber quem pede, a regra do motor também não muda nada.
    expect(app(ConversaComDono::class)->responder(98, 'pode cobrar até 500 sem me perguntar')['resposta'])->toContain('Só o dono muda o degrau')
        ->and(Degrau::query()->where('business_id', 98)->count())->toBe(0);

    // O dono da 98, pela Jana: muda só a 98; a 99 segue em "eu aprovo cada um", sem linha.
    $dono = $jana->perguntar(98, 7, 'pode cobrar até 500 sem me perguntar');
    expect($dono['atendida'])->toBeTrue()
        ->and($dono['resposta'])->toContain('Para desfazer')
        ->and($degraus->degrau(98, 'cobrar_cliente'))->toBe(Degrau::AVISA)
        ->and($degraus->degrau(99, 'cobrar_cliente'))->toBe(Degrau::CADA_UM)
        ->and(Degrau::query()->where('business_id', 99)->count())->toBe(0);

    // O dono da 98 pedindo na 99 não é dono lá: nada muda na outra empresa.
    expect($jana->perguntar(99, 7, 'pode cobrar até 900 sem me perguntar')['atendida'])->toBeFalse()
        ->and(Degrau::query()->where('business_id', 99)->count())->toBe(0)
        ->and((float) $degraus->linha(98, 'cobrar_cliente')->limite_valor)->toBe(500.0);
});

// ── onda B parte 3: rascunho para qualquer pessoa (fornecedor, funcionário, parceiro) ──────────

/**
 * Cadastro das pessoas que não são cliente final, nas duas empresas: fornecedores (um achado pelo
 * produto que vendeu), funcionários (usuários do negócio), parceiro marcado e contato livre.
 */
function recadoMontar(): object
{
    config(['projectmgmt.motor.envio_pessoas' => true, 'projectmgmt.motor.conversa_ia' => false]);
    Schema::table('contacts', function ($t) {
        $t->string('type', 20)->default('customer');
        $t->string('supplier_business_name')->nullable();
    });
    Schema::table('transactions', function ($t) {
        $t->unsignedInteger('location_id')->nullable();
        $t->string('ref_no')->nullable();
        $t->text('additional_notes')->nullable();
        $t->unsignedInteger('created_by')->nullable();
        $t->timestamps();
    });
    Schema::create('users', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id')->nullable();
        $t->string('first_name');
        $t->string('last_name')->nullable();
        $t->string('contact_number')->nullable();
        $t->string('contact_no')->nullable();
        $t->string('status')->default('active');
        $t->string('user_type')->default('user');
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('products', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
    });
    Schema::create('purchase_lines', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedBigInteger('transaction_id');
        $t->unsignedInteger('product_id');
        $t->unsignedInteger('variation_id');
        $t->decimal('quantity', 14, 4)->default(1);
        $t->timestamps();
    });

    DB::table('contacts')->insert([
        ['id' => 30, 'business_id' => 1, 'name' => 'Lonas Sul Ltda', 'type' => 'supplier', 'mobile' => '48933332222', 'whatsapp_consent' => null, 'deleted_at' => null, 'supplier_business_name' => null],
        ['id' => 31, 'business_id' => 1, 'name' => 'Tintas Norte Ltda', 'type' => 'supplier', 'mobile' => '48922221111', 'whatsapp_consent' => null, 'deleted_at' => null, 'supplier_business_name' => null],
        ['id' => 32, 'business_id' => 1, 'name' => 'João Souza', 'type' => 'representative', 'mobile' => '48911110000', 'whatsapp_consent' => null, 'deleted_at' => null, 'supplier_business_name' => null],
        ['id' => 40, 'business_id' => 2, 'name' => 'Lonas da Outra Ltda', 'type' => 'supplier', 'mobile' => '48900009999', 'whatsapp_consent' => null, 'deleted_at' => null, 'supplier_business_name' => null],
        ['id' => 41, 'business_id' => 2, 'name' => 'Pedro Moura', 'type' => 'representative', 'mobile' => '48900008888', 'whatsapp_consent' => null, 'deleted_at' => null, 'supplier_business_name' => null],
    ]);
    DB::table('users')->insert([
        ['id' => 50, 'business_id' => 1, 'first_name' => 'João', 'last_name' => 'Lima', 'contact_number' => '48966665555', 'status' => 'active', 'user_type' => 'user', 'deleted_at' => null],
        ['id' => 51, 'business_id' => 1, 'first_name' => 'Marta', 'last_name' => 'Reis', 'contact_number' => '48955556666', 'status' => 'active', 'user_type' => 'user', 'deleted_at' => null],
        ['id' => 52, 'business_id' => 1, 'first_name' => 'João', 'last_name' => 'Antigo', 'contact_number' => '48944443333', 'status' => 'inactive', 'user_type' => 'user', 'deleted_at' => null],
        ['id' => 60, 'business_id' => 2, 'first_name' => 'Marta', 'last_name' => 'Gomes', 'contact_number' => '48933334444', 'status' => 'active', 'user_type' => 'user', 'deleted_at' => null],
    ]);
    // A empresa 1 comprou lona da Lonas Sul (é "o fornecedor da lona"); a 2, da Lonas da Outra.
    DB::table('products')->insert([
        ['id' => 70, 'business_id' => 1, 'name' => 'Lona 440g'],
        ['id' => 71, 'business_id' => 1, 'name' => 'Tinta ciano'],
        ['id' => 72, 'business_id' => 2, 'name' => 'Lona 440g'],
    ]);
    DB::table('transactions')->insert([
        ['id' => 900, 'business_id' => 1, 'contact_id' => 30, 'type' => 'purchase', 'status' => 'received', 'final_total' => 10, 'transaction_date' => '2026-11-10 10:00:00'],
        ['id' => 901, 'business_id' => 1, 'contact_id' => 31, 'type' => 'purchase', 'status' => 'received', 'final_total' => 10, 'transaction_date' => '2026-11-12 10:00:00'],
        ['id' => 902, 'business_id' => 2, 'contact_id' => 40, 'type' => 'purchase', 'status' => 'received', 'final_total' => 10, 'transaction_date' => '2026-11-15 10:00:00'],
    ]);
    DB::table('purchase_lines')->insert([
        ['transaction_id' => 900, 'product_id' => 70, 'variation_id' => 700, 'quantity' => 5],
        ['transaction_id' => 901, 'product_id' => 71, 'variation_id' => 710, 'quantity' => 5],
        ['transaction_id' => 902, 'product_id' => 72, 'variation_id' => 720, 'quantity' => 5],
    ]);

    $funcionarios = new class implements AvisaFuncionarioWhatsapp {
        /** @var list<array{business_id: int, user_id: int, texto: string}> */
        public array $chamadas = [];

        public function avisarFuncionario(int $businessId, int $userId, string $texto): array
        {
            $this->chamadas[] = ['business_id' => $businessId, 'user_id' => $userId, 'texto' => $texto];

            return ['enviado' => true, 'motivo' => null];
        }
    };
    app()->instance(AvisaFuncionarioWhatsapp::class, $funcionarios);

    return $funcionarios;
}

/** @return array{0: string, 1: list<array{tipo: string, id: int|string}>} */
function recadoPedir(int $biz, string $pedido): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(RecadoPedidoPeloDono::class)->pedir($biz, $pedido, CarbonImmutable::parse('2026-12-14')));
}

function recadoTarefa(int $biz): ?Tarefa
{
    return Tarefa::query()->where('business_id', $biz)->where('acao_tipo', MensagemAPessoaAcao::ACAO)->orderByDesc('id')->first();
}

function recadoLigar(int $biz, string $tipo): void
{
    Politica::query()->updateOrCreate(['business_id' => $biz], [ChaveDeEnvio::COLUNA_DA_PESSOA[$tipo] => true]);
}

/** Chama a rota de verdade (controller) com a empresa na sessão e o usuário dado. */
function recadoControlador(int $biz, array $papeis, string $metodo, array $dados, ?int $tarefa = null): int
{
    $u = new class extends Autenticavel
    {
        /** @var list<string> */
        public array $papeis = [];

        public function hasRole(string $papel): bool
        {
            return in_array($papel, $this->papeis, true);
        }

        public function can($abilities, $arguments = []): bool
        {
            return false;
        }
    };
    $u->papeis = $papeis;
    $u->setAttribute('id', 7);

    $req = Request::create('/forja/motor', 'POST', $dados);
    // Sessão própria de cada chamada, com a empresa já gravada como o login grava.
    $sessao = new \Illuminate\Session\Store('forja-teste', new \Illuminate\Session\ArraySessionHandler(10));
    $sessao->put('user', ['id' => 7, 'business_id' => $biz]);
    $req->setLaravelSession($sessao);
    app()->instance('request', $req);
    // Depois do instance: ao trocar o `request`, o Laravel religa o resolvedor de usuário ao guard.
    $req->setUserResolver(fn () => $u);

    try {
        $resposta = match ($metodo) {
            'pausa'        => app(MotorController::class)->pausa($req),
            'envioPessoas' => app(MotorController::class)->envioPessoas($req, app(ChaveDeEnvio::class)),
            default        => app(MotorController::class)->escolherDestinatario($req, (int) $tarefa, app(RecadoPedidoPeloDono::class)),
        };
    } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
        if (in_array('Admin#'.$biz, $papeis, true)) {
            throw $e; // o dono nunca leva 403 aqui: deixa o teste mostrar de onde veio
        }

        return $e->getStatusCode();
    }

    return $resposta->getStatusCode();
}

it('UC-MOTOR-200 · "pede pro fornecedor da lona mandar a cotação" vira cartão para o fornecedor da última compra, no tom de fornecedor', function () {
    recadoMontar();

    $r = app(ContextoEmpresa::class)->comEmpresa(1, fn () => app(ConversaComDono::class)->responder(1, 'pede pro fornecedor da lona mandar a cotação', CarbonImmutable::parse('2026-12-14')));

    $t = recadoTarefa(1);
    expect($t)->not->toBeNull()
        ->and(app(ConversaComDono::class)->intencao('pede pro fornecedor da lona mandar a cotação'))->toBe('recado')
        ->and($r['resposta'])->toContain('Criei a mensagem ao fornecedor Lonas Sul Ltda')
        ->and($r['acoes'][0]['tipo'] ?? null)->toBe('ver_cartao')
        ->and($t->status)->toBe(Tarefa::PROPOSTA)
        ->and($t->objetivo)->toBe('entrega')
        ->and($t->explicacao['pedido_do_dono'])->toBeTrue()
        ->and($t->explicacao['destinatario'])->toBe(['tipo' => 'fornecedor', 'id' => 30, 'nome' => 'Lonas Sul Ltda']);

    $p = envioMotorCartao(1, $t);
    // Nome de empresa: cumprimenta sem o nome; "da lona" volta para o texto; nada foi enviado.
    expect($p['status'])->toBe('pronto')
        ->and($p['canal'])->toBe('whatsapp')
        ->and($p['destinatario'])->toBe(['tipo' => 'fornecedor', 'pessoa_id' => 30, 'nome' => 'Lonas Sul Ltda', 'celular_final' => '2222'])
        ->and($p['mensagem'])->toBe("Olá! Tudo bem? Aqui é da Gráfica Um.\n\nVocê pode mandar a cotação da lona?\n\nObrigado!")
        ->and($this->canal->chamadas)->toBe([]);

    // O mesmo pedido de novo não cria outro cartão.
    [$resposta] = recadoPedir(1, 'Pede pro fornecedor da lona mandar a cotação!');
    expect($resposta)->toContain('já está nas suas decisões')
        ->and(Tarefa::query()->where('acao_tipo', MensagemAPessoaAcao::ACAO)->count())->toBe(1);
});

it('UC-MOTOR-201 · "avisa o João da produção que a OS 123 atrasou" acha o funcionário ativo da empresa e fala curto', function () {
    recadoMontar();

    [$resposta, $fontes] = recadoPedir(1, 'avisa o João da produção que a OS 123 atrasou');

    $t = recadoTarefa(1);
    // "produção" não é nome de ninguém; o João inativo (52) e as pessoas da empresa 2 não entram.
    expect($resposta)->toContain('Criei a mensagem ao funcionário João Lima')
        ->and($fontes)->toBe([['tipo' => 'tarefa', 'id' => (int) $t->id]])
        ->and($t->explicacao['destinatario'])->toBe(['tipo' => 'funcionario', 'id' => 50, 'nome' => 'João Lima'])
        ->and(envioMotorCartao(1, $t)['mensagem'])->toBe('Oi, João. A OS 123 atrasou.');
});

it('UC-MOTOR-202 · mais de uma pessoa com o nome: o cartão mostra a escolha e só aprova depois de escolher', function () {
    recadoMontar();

    // "João" = o funcionário João Lima e o parceiro João Souza (o inativo fica de fora).
    [$resposta] = recadoPedir(1, 'fala com o João que amanhã não abre');
    $t = recadoTarefa(1);
    $p = envioMotorCartao(1, $t);
    expect($resposta)->toContain('Achei 2 pessoas')
        ->and($p['status'])->toBe(MensagemAPessoaAcao::ESCOLHER)
        ->and(array_map(fn (array $c) => $c['tipo'].':'.$c['id'], $p['candidatos']))->toBe(['funcionario:50', 'parceiro:32']);

    expect(fn () => envioMotorDecidir(1, $t, 'aprovar', str_repeat('a', 64)))
        ->toThrow(DomainException::class, MensagemAPessoaAcao::MOTIVO_ESCOLHER);
    // Quem não está entre as opções não entra.
    expect(fn () => app(RecadoPedidoPeloDono::class)->escolher(1, (int) $t->id, 'fornecedor', 30))
        ->toThrow(InvalidArgumentException::class);

    app(RecadoPedidoPeloDono::class)->escolher(1, (int) $t->id, 'parceiro', 32);
    $p = envioMotorCartao(1, $t->refresh());
    expect($p['status'])->toBe('pronto')
        ->and($p['mensagem'])->toBe("Olá, João! Aqui é da Gráfica Um.\n\nAmanhã não abre.\n\nObrigado!")
        ->and($t->titulo)->toStartWith('Mensagem ao parceiro João Souza');
    expect(envioMotorDecidir(1, $t, 'aprovar', $p['hash'])->status)->toBe(Tarefa::APROVADA);
});

it('UC-MOTOR-464 · depois de escolher, o cartão pronto segue com as opções e trocar o contato muda o texto e o hash', function () {
    recadoMontar();
    $tela = new class extends MotorController
    {
        /** @return array<string, mixed>|null */
        public function mensagem(int $biz, Tarefa $t): ?array
        {
            return $this->mensagemDoCartao($biz, $t);
        }
    };

    recadoPedir(1, 'fala com o João que amanhã não abre');
    $t = recadoTarefa(1);
    app(RecadoPedidoPeloDono::class)->escolher(1, (int) $t->id, 'parceiro', 32);
    $antes = $tela->mensagem(1, $t->refresh());
    expect($antes['status'])->toBe('pronto')
        ->and($antes['destinatario']['nome'])->toBe('João Souza')
        ->and(array_map(fn (array $c) => $c['tipo'].':'.$c['id'], $antes['candidatos']))->toBe(['funcionario:50', 'parceiro:32']);

    // Usar outro contato: a mesma rota da escolha troca a pessoa; nada é enviado, o cartão continua proposto.
    app(RecadoPedidoPeloDono::class)->escolher(1, (int) $t->id, 'funcionario', 50);
    $depois = $tela->mensagem(1, $t->refresh());
    expect($t->status)->toBe(Tarefa::PROPOSTA)
        ->and($depois['destinatario']['nome'])->toBe('João Lima')
        ->and($depois['hash'])->not->toBe($antes['hash']);
    // O sim com o hash de antes da troca não passa: vale o que está no cartão agora.
    expect(fn () => envioMotorDecidir(1, $t, 'aprovar', $antes['hash']))->toThrow(DomainException::class);

    // Outra empresa não troca o contato do cartão desta.
    expect(fn () => app(RecadoPedidoPeloDono::class)->escolher(2, (int) $t->id, 'parceiro', 32))
        ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);

    // Recado com uma pessoa só não oferece troca.
    recadoPedir(1, 'avisa o João da produção que a OS 123 atrasou');
    $um = recadoTarefa(1);
    expect($um->id)->not->toBe($t->id)
        ->and($tela->mensagem(1, $um)['candidatos'])->toBe([]);
});

it('UC-JUNICA-79 · o recado que não saiu diz o motivo, e "Usar outro contato" volta à fila com outra pessoa sem enviar nada', function () {
    recadoMontar();
    recadoLigar(1, 'parceiro');
    // O canal recusa: a pessoa não tem celular válido para o WhatsApp.
    $canal = new class implements AvisaClienteWhatsapp {
        public int $chamadas = 0;

        public function avisar(int $businessId, int $contactId, string $texto): array
        {
            $this->chamadas++;

            return ['enviado' => false, 'motivo' => 'sem_celular'];
        }
    };
    app()->instance(AvisaClienteWhatsapp::class, $canal);
    $tela = new class extends MotorController
    {
        /** @return array<string, mixed> */
        public function cartaoDe(Tarefa $t): array
        {
            return $this->cartao($t);
        }
    };
    $falha = app(\Modules\Forja\Services\Motor\FalhaDoEnvio::class);
    $hoje = CarbonImmutable::parse('2026-12-14');

    recadoPedir(1, 'fala com o João que amanhã não abre');
    $t = recadoTarefa(1);
    app(RecadoPedidoPeloDono::class)->escolher(1, (int) $t->id, 'parceiro', 32);
    // Antes de sair, não há falha.
    expect($falha->para(1, $t->refresh()))->toBeNull();
    $t = envioMotorDecidir(1, $t, 'aprovar', envioMotorCartao(1, $t)['hash']);
    expect(envioMotorRodar(1, $t)['status'])->toBe('nao_enviada');

    $f = $tela->cartaoDe($t->refresh())['falha_envio'];
    expect($f['motivo'])->toBe('a pessoa não tem celular no cadastro')
        ->and($f['outro_contato'])->toBeTrue()
        ->and($f['fazer'])->toBe('Escolha outro contato.');

    // Outra empresa não reabre o recado desta.
    expect(fn () => app(RecadoPedidoPeloDono::class)->outroContato(2, (int) $t->id, $hoje))
        ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);

    $nova = app(RecadoPedidoPeloDono::class)->outroContato(1, (int) $t->id, $hoje);
    expect($nova->id)->not->toBe($t->id)
        ->and($nova->status)->toBe(Tarefa::PROPOSTA)
        ->and($nova->explicacao['destinatario'])->toBe(['tipo' => 'funcionario', 'id' => 50, 'nome' => 'João Lima'])
        ->and($tela->cartaoDe($nova)['reabre'])->toBe((int) $t->id)
        // A tarefa que falhou fica como está: é o registro do que aconteceu. Nada saiu de novo.
        ->and($t->refresh()->status)->toBe(Tarefa::APROVADA)
        ->and($canal->chamadas)->toBe(1);

    // Uma vez por tarefa: depois de reaberta, a conversa diz e não oferece de novo.
    $f = $falha->para(1, $t);
    expect($f['reaberta'])->toBeTrue()
        ->and($f['outro_contato'])->toBeFalse()
        ->and(fn () => app(RecadoPedidoPeloDono::class)->outroContato(1, (int) $t->id, $hoje))->toThrow(DomainException::class);

    // Recado com uma pessoa só: diz o que fazer e não tem outro contato.
    recadoPedir(1, 'pede pra Tintas Norte enviar o boleto');
    recadoLigar(1, 'fornecedor');
    $um = recadoTarefa(1);
    $um = envioMotorDecidir(1, $um, 'aprovar', envioMotorCartao(1, $um)['hash']);
    envioMotorRodar(1, $um);
    $f = $falha->para(1, $um->refresh());
    expect($f['outro_contato'])->toBeFalse()
        ->and($f['fazer'])->toBe('Faça o contato como sempre.')
        ->and(fn () => app(RecadoPedidoPeloDono::class)->outroContato(1, (int) $um->id, $hoje))->toThrow(DomainException::class);
});

it('UC-MOTOR-203 · ninguém com o nome, gente demais ou cliente: responde e não cria cartão', function () {
    recadoMontar();

    expect(recadoPedir(1, 'avisa o Zacarias que a OS 9 chegou')[0])->toContain('Não achei ninguém com esse nome')
        ->and(recadoPedir(1, 'avisa o cliente Ana Souza que o pedido chegou')[0])->toContain('cobra o João Silva')
        ->and(recadoPedir(1, 'avisa o João')[0])->toContain('não o que dizer');

    for ($i = 0; $i < 7; $i++) {
        DB::table('users')->insert(['business_id' => 1, 'first_name' => 'Rafael', 'last_name' => 'N'.$i, 'contact_number' => '4890000000'.$i, 'status' => 'active', 'user_type' => 'user']);
    }
    expect(recadoPedir(1, 'avisa o Rafael que a OS 9 chegou')[0])->toContain('Escreva o nome completo')
        ->and(recadoTarefa(1))->toBeNull();
});

it('UC-MOTOR-204 · aprovado com o texto editado, sai exatamente o texto do dono, e o funcionário recebe pelo contrato próprio', function () {
    $funcionarios = recadoMontar();
    recadoLigar(1, 'fornecedor');
    recadoLigar(1, 'funcionario');

    recadoPedir(1, 'pede pra Tintas Norte enviar o boleto');
    $t = recadoTarefa(1);
    $p = envioMotorCartao(1, $t);
    $editado = "Oi, pessoal da Tintas!\r\nPreciso do boleto da nota 5521 até sexta. Pode ser por aqui mesmo.";
    $t = envioMotorDecidir(1, $t, 'aprovar', $p['hash'], $editado);
    $recibo = envioMotorRecibo($t);

    expect(envioMotorRodar(1, $t)['status'])->toBe('enviada')
        ->and($this->canal->chamadas)->toBe([['tipo' => 'avisar', 'business_id' => 1, 'contact_id' => 31, 'texto' => MensagemDoDono::normalizar($editado)]])
        ->and($recibo['previa'])->toBe(MensagemDoDono::normalizar($editado))
        ->and($recibo['contexto']['destinatario'])->toBe('fornecedor:31')
        ->and($recibo['contexto']['mensagem_aprovada'])->toBe(MensagemDoDono::normalizar($editado))
        ->and($funcionarios->chamadas)->toBe([]);

    recadoPedir(1, 'avisa a Marta que a OS 77 ficou pronta');
    $f = recadoTarefa(1);
    $f = envioMotorDecidir(1, $f, 'aprovar', envioMotorCartao(1, $f)['hash']);
    expect(envioMotorRodar(1, $f)['status'])->toBe('enviada')
        ->and($funcionarios->chamadas)->toBe([['business_id' => 1, 'user_id' => 51, 'texto' => 'Oi, Marta. A OS 77 ficou pronta.']])
        ->and($this->canal->chamadas)->toHaveCount(1);
});

it('UC-MOTOR-205 · chave do tipo desligada não envia; é separada da do cliente; aprovar sem o texto visto não vale', function () {
    $funcionarios = recadoMontar();
    envioMotorLigar(1); // envio ao cliente ligado não liga o recado
    recadoLigar(1, 'funcionario'); // nem a chave de outro tipo

    recadoPedir(1, 'pede pro fornecedor da lona mandar a cotação');
    $t = recadoTarefa(1);
    expect(fn () => envioMotorDecidir(1, $t, 'aprovar'))->toThrow(DomainException::class, DecisaoDoDono::MENSAGEM_MUDOU);

    $t = envioMotorDecidir(1, $t, 'aprovar', envioMotorCartao(1, $t)['hash']);
    $r = envioMotorRodar(1, $t);
    expect($r['status'])->toBe(ExecutorDeAcoes::PREPARADA_SEM_ENVIO)
        ->and($r['motivo'])->toContain('fornecedores')
        ->and($this->canal->chamadas)->toBe([])
        ->and(app(EstadoDoCartao::class)->estados(1, [$t->refresh()])[(int) $t->id]['chave'])->toBe('parado');

    // A chave do sistema desligada vence a da empresa.
    recadoLigar(1, 'fornecedor');
    config(['projectmgmt.motor.envio_pessoas' => false]);
    expect(app(ChaveDeEnvio::class)->estadoParaPessoa(1, 'fornecedor')['ligado'])->toBeFalse()
        ->and(app(ChaveDeEnvio::class)->estadoParaPessoa(1, 'fornecedor')['motivo'])->toContain('sistema');
    // Padrão da empresa: tudo desligado até o dono ligar.
    config(['projectmgmt.motor.envio_pessoas' => true]);
    expect(app(ChaveDeEnvio::class)->pessoaLigada(2, 'fornecedor'))->toBeFalse()
        ->and(app(ChaveDeEnvio::class)->pessoaLigada(2, 'funcionario'))->toBeFalse()
        ->and(app(ChaveDeEnvio::class)->pessoaLigada(2, 'parceiro'))->toBeFalse()
        ->and($funcionarios->chamadas)->toBe([]);
});

it('UC-MOTOR-206 · uma empresa não acha, não escolhe nem manda para pessoa da outra', function () {
    recadoMontar();
    recadoLigar(2, 'parceiro');
    recadoLigar(2, 'fornecedor');

    // Na empresa 2, "Lonas Sul" e "João Souza" não existem; o fornecedor da lona é o dela.
    expect(recadoPedir(2, 'pede pra Lonas Sul enviar o boleto')[0])->toContain('Não achei')
        ->and(recadoPedir(2, 'avisa o João Souza que a feira mudou')[0])->toContain('Não achei');
    recadoPedir(2, 'pede pro fornecedor da lona mandar a cotação');
    expect(recadoTarefa(2)->explicacao['destinatario']['id'])->toBe(40);

    // Cartão da empresa 1 não é decidido nem escolhido pela 2.
    recadoPedir(1, 'fala com o João que amanhã não abre');
    $t1 = recadoTarefa(1);
    expect(fn () => app(RecadoPedidoPeloDono::class)->escolher(2, (int) $t1->id, 'parceiro', 32))
        ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect(fn () => envioMotorDecidir(2, $t1, 'aprovar', str_repeat('a', 64)))
        ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);

    // Cartão da empresa 2 que aponta para uma pessoa da 1: o cadastro é relido e nada sai.
    $forjado = Tarefa::query()->create([
        'business_id' => 2, 'ciclo_data' => '2026-12-14', 'objetivo' => 'vendas', 'acao_tipo' => MensagemAPessoaAcao::ACAO,
        'acao_chave' => 'mensagem_a_pessoa:parceiro', 'chave' => 'recado:forjado', 'titulo' => 'Mensagem forjada',
        'explicacao' => ['destinatario' => ['tipo' => 'parceiro', 'id' => 32, 'nome' => 'João Souza'], 'verbo' => 'aviso', 'conteudo' => 'oi', 'infinitivo' => false],
        'rs_em_jogo' => 0, 'chance' => 1, 'urgencia' => 1, 'minutos_dono' => 1, 'risco' => 0, 'pontuacao' => 0,
        'grupo' => Tarefa::GRUPO_TRATADO, 'aviso' => 'lista', 'status' => Tarefa::PROPOSTA,
    ]);
    expect(envioMotorCartao(2, $forjado)['status'])->toBe('sem_destinatario');
    $forjado = envioMotorDecidir(2, $forjado, 'aprovar');
    expect(envioMotorRodar(2, $forjado)['status'])->toBe('sem_destinatario')
        ->and($this->canal->chamadas)->toBe([]);
});

it('UC-MOTOR-208 · só o dono escolhe a pessoa e liga o envio por tipo; as rotas novas existem', function () {
    recadoMontar();
    recadoPedir(1, 'fala com o João que amanhã não abre');
    $t = recadoTarefa(1);

    expect(Route::has('forja.motor.destinatario'))->toBeTrue()
        ->and(Route::has('forja.motor.envio-pessoas'))->toBeTrue();
    expect(recadoControlador(1, [], 'envioPessoas', ['tipo' => 'fornecedor', 'ligado' => true]))->toBe(403)
        ->and(recadoControlador(1, ['Admin#2'], 'envioPessoas', ['tipo' => 'fornecedor', 'ligado' => true]))->toBe(403)
        ->and(recadoControlador(1, [], 'escolherDestinatario', ['tipo' => 'parceiro', 'pessoa_id' => 32], (int) $t->id))->toBe(403)
        ->and(app(ChaveDeEnvio::class)->pessoaLigadaNaEmpresa(1, 'fornecedor'))->toBeFalse()
        ->and($t->refresh()->explicacao['destinatario'])->toBeNull();

    // O dono liga só a chave do tipo pedido e escolhe a pessoa.
    expect(recadoControlador(1, ['Admin#1'], 'envioPessoas', ['tipo' => 'fornecedor', 'ligado' => true]))->toBe(302)
        ->and(app(ChaveDeEnvio::class)->pessoaLigadaNaEmpresa(1, 'fornecedor'))->toBeTrue()
        ->and(app(ChaveDeEnvio::class)->pessoaLigadaNaEmpresa(1, 'funcionario'))->toBeFalse()
        ->and(app(ChaveDeEnvio::class)->ligado(1))->toBeFalse();
    expect(recadoControlador(1, ['Admin#1'], 'escolherDestinatario', ['tipo' => 'parceiro', 'pessoa_id' => 32], (int) $t->id))->toBe(302)
        ->and($t->refresh()->explicacao['destinatario']['id'])->toBe(32);

    $src = (string) file_get_contents(base_path('Modules/Forja/Http/Controllers/Motor/MotorController.php'));
    foreach (['envioPessoas', 'escolherDestinatario'] as $metodo) {
        expect(preg_match('/public function '.$metodo.'\(.*?\n    \}/s', $src, $m))->toBe(1);
        expect($m[0])->toContain('$this->empresaDoDono($request)');
    }
});

it('UC-MOTOR-209 · rascunho de compra gera o cartão de cotação ao fornecedor da última compra, uma vez, sem enviar', function () {
    recadoMontar();
    recadoLigar(1, 'fornecedor');
    $origem = envioMotorTarefa(1, 'repor_estoque', 0, [], ['objetivo' => 'entrega', 'chave' => 'empresa']);
    $itens = [
        ['variation_id' => 700, 'produto' => 'Lona 440g', 'quantidade' => 8],
        ['variation_id' => 710, 'produto' => 'Tinta ciano', 'quantidade' => 2.5],
        ['variation_id' => 999, 'produto' => 'Item nunca comprado', 'quantidade' => 1],
    ];

    $ids = app(RecadoAoFornecedorDoRascunho::class)->propor(1, $origem, $itens);
    $de_novo = app(RecadoAoFornecedorDoRascunho::class)->propor(1, $origem, $itens);

    expect($ids)->toHaveCount(2)->and($de_novo)->toBe($ids);
    $lonas = Tarefa::query()->whereKey($ids[0])->first();
    expect($lonas->status)->toBe(Tarefa::PROPOSTA)
        ->and($lonas->explicacao['origem'])->toBe('acao')
        ->and($lonas->explicacao['pedido_do_dono'])->toBeFalse()
        ->and($lonas->explicacao['tarefa_origem'])->toBe((int) $origem->id)
        ->and(envioMotorCartao(1, $lonas)['mensagem'])->toBe("Olá! Tudo bem? Aqui é da Gráfica Um.\n\nPreciso de cotação deste item:\n- Lona 440g: 8 un.\nVocê pode mandar o preço e o prazo de entrega?\n\nObrigado!")
        ->and($this->canal->chamadas)->toBe([]);
    // Só com o cartão aprovado é que sai.
    $lonas = envioMotorDecidir(1, $lonas, 'aprovar', envioMotorCartao(1, $lonas)['hash']);
    expect(envioMotorRodar(1, $lonas)['status'])->toBe('enviada')
        ->and($this->canal->chamadas[0]['contact_id'])->toBe(30);
});

it('UC-MOTOR-210 · recado aprovado também espera a janela de desfazer, e desfazer devolve o cartão sem enviar', function () {
    recadoMontar();
    recadoLigar(1, 'fornecedor');
    recadoPedir(1, 'pede pra Tintas Norte enviar o boleto');
    $t = recadoTarefa(1);

    config(['projectmgmt.motor.desfazer_minutos' => 5]);
    $t = envioMotorDecidir(1, $t, 'aprovar', envioMotorCartao(1, $t)['hash']);
    expect($t->status)->toBe(Tarefa::APROVADA)
        ->and($t->desfazer_ate)->not->toBeNull();

    expect(envioMotorRodar(1, $t)['status'])->toBe(ExecutorDeAcoes::NA_JANELA)
        ->and($this->canal->chamadas)->toBe([]);
    expect(app(EstadoDoCartao::class)->estados(1, [$t])[$t->id]['chave'])->toBe('na_janela');

    $volta = app(DecisaoDoDono::class)->desfazer(1, (int) $t->id, 7);
    expect($volta->status)->toBe(Tarefa::PROPOSTA)
        ->and($this->canal->chamadas)->toBe([]);
});

// ── pausa geral do motor ────────────────────────────────────────────────────────

it('UC-MOTOR-413 · pausar segura também o que já foi aprovado; tirar a pausa manda uma vez só', function () {
    envioMotorLigar(1);
    $t = envioMotorCobranca();
    $cartao = envioMotorCartao(1, $t);
    $t = envioMotorDecidir(1, $t, 'aprovar', $cartao['hash']);
    Politica::query()->where('business_id', 1)->update(['ligado' => false]);

    expect(envioMotorRodar(1, $t)['status'])->toBe(ExecutorDeAcoes::EM_PAUSA);
    $this->artisan('forja:motor:executar', ['--business' => '1'])->assertExitCode(0);
    $t->refresh();
    expect($this->canal->chamadas)->toBe([])
        ->and($t->status)->toBe(Tarefa::APROVADA)
        ->and($t->getAttribute('executada_em'))->toBeNull();
    $estado = app(EstadoDoCartao::class)->estados(1, [$t])[$t->id];
    expect($estado['chave'])->toBe('em_pausa')
        ->and($estado['precisa_de_voce'])->toBeFalse();

    Politica::query()->where('business_id', 1)->update(['ligado' => true]);
    $this->artisan('forja:motor:executar', ['--business' => '1'])->assertExitCode(0);
    $this->artisan('forja:motor:executar', ['--business' => '1'])->assertExitCode(0);
    expect($this->canal->chamadas)->toHaveCount(1)
        ->and($this->canal->chamadas[0]['texto'])->toBe($cartao['mensagem']);
});

it('UC-MOTOR-414 · em pausa o "faz e me avisa" não aprova nada, e a outra empresa segue trabalhando', function () {
    envioMotorLigar(1);
    envioMotorPagos(1, 10, 3);
    envioMotorRegraEnvio(1, 5000.0);
    $t = envioMotorCobranca();

    Politica::query()->where('business_id', 1)->update(['ligado' => false]);
    expect(app(RegraDeEnvioDoDono::class)->aplicar(1)['aprovadas'])->toBe([])
        ->and($t->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and(Politica::emPausa(2))->toBeFalse();

    // A pausa da empresa 2 não segura a 1.
    Politica::query()->where('business_id', 1)->update(['ligado' => true]);
    Politica::query()->updateOrCreate(['business_id' => 2], ['ligado' => false]);
    expect(app(RegraDeEnvioDoDono::class)->aplicar(1)['aprovadas'])->toBe([$t->id]);
});

it('UC-MOTOR-415 · só o dono pausa, só a própria empresa, e a chave de envio não muda', function () {
    expect(Route::has('forja.motor.pausa'))->toBeTrue();
    envioMotorLigar(1);
    envioMotorLigar(2);

    expect(recadoControlador(1, ['Vendas#1'], 'pausa', ['pausado' => true]))->toBe(403)
        ->and(Politica::emPausa(1))->toBeFalse();

    expect(recadoControlador(1, ['Admin#1'], 'pausa', ['pausado' => true]))->toBe(302)
        ->and(Politica::emPausa(1))->toBeTrue()
        ->and(Politica::emPausa(2))->toBeFalse()
        ->and(app(ChaveDeEnvio::class)->ligado(1))->toBeTrue();

    expect(recadoControlador(1, ['Admin#1'], 'pausa', ['pausado' => false]))->toBe(302)
        ->and(Politica::emPausa(1))->toBeFalse();
});

it('UC-MOTOR-463 · trazer de volta o cartão deixado para depois: volta a esperar o dono, a volta fica anotada, e só vale para parqueado da própria empresa', function () {
    $decisao = app(DecisaoDoDono::class);
    $t = envioMotorCobranca();
    envioMotorDecidir(1, $t, DecisaoDoDono::PARQUEAR);
    expect($t->refresh()->status)->toBe(Tarefa::PARQUEADA);

    // Outra empresa não acha o cartão, e ele continua guardado.
    expect(fn () => $decisao->trazerDeVolta(2, (int) $t->id, 7))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class)
        ->and($t->refresh()->status)->toBe(Tarefa::PARQUEADA);

    $volta = $decisao->trazerDeVolta(1, (int) $t->id, 7);
    expect($volta->status)->toBe(Tarefa::PROPOSTA)
        ->and($volta->decidida_em)->toBeNull()
        ->and($volta->decidida_por)->toBeNull()
        ->and($volta->explicacao['trazidas'])->toHaveCount(1)
        ->and($volta->explicacao['trazidas'][0]['por'])->toBe(7)
        ->and($volta->explicacao['trazidas'][0]['parqueada_por'])->toBe(7)
        ->and($this->canal->chamadas)->toBe([]);

    // Já voltou: não volta de novo. Aprovado ou recusado também não "volta" por aqui.
    expect(fn () => $decisao->trazerDeVolta(1, (int) $t->id, 7))->toThrow(DomainException::class, 'Este cartão não está guardado para depois.');
    $outra = envioMotorCobranca(1, 11, [3 => 100.0]);
    envioMotorDecidir(1, $outra, DecisaoDoDono::RECUSAR, motivo: 'não', tipo: DecisaoDoDono::MOTIVO_OUTRO);
    expect(fn () => $decisao->trazerDeVolta(1, (int) $outra->id, 7))->toThrow(DomainException::class, 'Este cartão não está guardado para depois.')
        ->and($outra->refresh()->status)->toBe(Tarefa::RECUSADA);
});

it('UC-JUNICA-96 · [T0] a decisão adiada continua na lista mesmo depois de muitas decididas, e cada cartão diz quando chegou', function () {
    $decidida = function (int $biz, int $n, string $status, Carbon $em): Tarefa {
        $t = envioMotorTarefa($biz, 'cobrar_cliente', $n, [$n => 100.0], ['status' => $status]);
        $t->forceFill(['decidida_em' => $em])->save();

        return $t;
    };
    $adiada = $decidida(98, 500, Tarefa::PARQUEADA, now()->subDays(3));
    $antiga = $decidida(98, 501, Tarefa::PARQUEADA, now()->subDays(8));
    $alheia = $decidida(99, 502, Tarefa::PARQUEADA, now()->subHour());
    foreach (range(1, 25) as $n) {
        $decidida(98, 600 + $n, $n % 2 ? Tarefa::APROVADA : Tarefa::RECUSADA, now()->subMinutes($n));
    }

    $lista = (new ReflectionMethod(MotorController::class, 'decididasDaSemana'))->invoke(null, 98);
    $em = $lista->map(fn (Tarefa $t) => $t->decidida_em->getTimestamp())->all();
    $ordenado = $em;
    rsort($ordenado);

    expect($lista->pluck('id')->all())->toContain($adiada->id)
        ->not->toContain($antiga->id)
        ->not->toContain($alheia->id)
        // As aprovadas e recusadas seguem com o limite de 20, e a última decidida continua em cima.
        ->and($lista)->toHaveCount(21)
        ->and($em)->toBe($ordenado)
        ->and($lista->last()->id)->toBe($adiada->id);

    $adiada->forceFill(['created_at' => '2026-12-10 09:15:00'])->save();
    $cartao = (new ReflectionMethod(MotorController::class, 'cartao'))->invoke(app(MotorController::class), $adiada->refresh());
    expect(Carbon::parse($cartao['chegou_em'])->equalTo(Carbon::parse('2026-12-10 09:15:00')))->toBeTrue();
});

// ── Depois da fila: a tarefa sabe se a mensagem saiu (auditoria 2026-12-29, JS-01) ──────────

/** Canal que devolve o id da mensagem, como o do WhatsApp. */
function envioMotorCanalComRecibo(int $mensagemId): void
{
    app()->instance(AvisaClienteCobrancaWhatsapp::class, new class($mensagemId) implements AvisaClienteCobrancaWhatsapp {
        public function __construct(private int $id) {}

        public function avisarCobranca(int $businessId, int $contactId, string $texto): array
        {
            return ['enviado' => true, 'motivo' => null, 'mensagem_id' => $this->id];
        }
    });
}

function envioMotorNaFila(int $mensagemId): Tarefa
{
    envioMotorLigar(1);
    envioMotorCanalComRecibo($mensagemId);
    $t = envioMotorCobranca();
    envioMotorDecidir(1, $t, 'aprovar', envioMotorCartao(1, $t)['hash']);
    $r = envioMotorRodar(1, $t);
    expect([$r['status'], $r['mensagem_id'], $r['entrega']])->toBe(['enviada', $mensagemId, 'na_fila']);

    return $t->refresh();
}

it('UC-MOTOR-542 · a mensagem na fila aparece como na fila, e só vira enviada quando o WhatsApp aceita', function () {
    $t = envioMotorNaFila(501);
    $estado = fn () => app(EstadoDoCartao::class)->estados(1, [$t->refresh()])[$t->id];
    expect($estado()['chave'])->toBe('na_fila')->and($estado()['rotulo'])->toBe('Na fila do WhatsApp');

    // Desfecho de outra empresa ou de outra mensagem não mexe nesta tarefa.
    event(new App\Events\MensagemDoSistemaResolvida(2, 501, true));
    event(new App\Events\MensagemDoSistemaResolvida(1, 502, true));
    expect($estado()['chave'])->toBe('na_fila');

    event(new App\Events\MensagemDoSistemaResolvida(1, 501, true));
    expect($estado()['chave'])->toBe('esperando')->and($t->refresh()->execucao['entrega'])->toBe('enviada');
});

it('UC-MOTOR-543 · a mensagem que falhou depois da fila volta para a tarefa com o motivo e não conta no limite do cliente', function () {
    $t = envioMotorNaFila(601);
    $executor = app(ExecutorDeAcoes::class);
    expect($executor->recebeuHaPouco(1, 0, 10))->toBeTrue();

    event(new App\Events\MensagemDoSistemaResolvida(1, 601, false, 'sem_consentimento'));
    $t->refresh();
    expect($t->execucao['status'])->toBe('nao_enviada')
        ->and(app(EstadoDoCartao::class)->estados(1, [$t])[$t->id]['detalhe'])->toBe('Não saiu: a pessoa pediu para não receber mensagens.')
        ->and(app(Modules\Forja\Services\Motor\FalhaDoEnvio::class)->para(1, $t)['motivo'])->toBe('a pessoa pediu para não receber mensagens')
        ->and($executor->recebeuHaPouco(1, 0, 10))->toBeFalse();

    // Desfecho repetido não reescreve o que já foi decidido.
    event(new App\Events\MensagemDoSistemaResolvida(1, 601, true));
    expect($t->refresh()->execucao['status'])->toBe('nao_enviada');
});
