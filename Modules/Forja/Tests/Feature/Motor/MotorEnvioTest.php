<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\RegraCliente;
use Modules\Forja\Entities\Motor\RegraEnvio;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\AcaoAoCliente;
use Modules\Forja\Services\Motor\Acoes\AcaoDeCobranca;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\LembrarAntesVencimentoAcao;
use Modules\Forja\Services\Motor\Acoes\MensagemDoDono;
use Modules\Forja\Services\Motor\CicloDoMotor;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\EstadoDoCartao;
use Modules\Forja\Services\Motor\RegraDeEnvioDoDono;
use Modules\Forja\Services\Motor\RegrasDoDono;
use Modules\Forja\Services\Motor\RelatorioMensal;

uses(Tests\TestCase::class);

/**
 * Fase 4 do motor: envio ao cliente ligado com aprovação pelo que o dono viu (ADR 0497),
 * lote, recusa com motivo rápido, estado do cartão, regras do dono por cliente e a regra
 * de envio sem perguntar dentro dos limites do dono (ADR 0498).
 *
 * Duas empresas (1 e 2 — nunca a 4, que é produção). Os canais de WhatsApp são dublês: o
 * teste prova quando NÃO são chamados e que, quando são, levam o texto exato aprovado.
 * Era-sqlite: tabelas de origem sintéticas, as do motor pelas migrations; só no sqlite.
 */
function envioMotorMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');

    return [
        require $dir.'2026_12_12_100000_create_forja_motor_tables.php',
        require $dir.'2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        require $dir.'2026_12_12_300000_motor_fase3_execucao.php',
        require $dir.'2026_12_12_330000_motor_fase4_regras_do_dono.php',
    ];
}

function envioMotorOrigem(): array
{
    return ['fin_titulos', 'fin_titulo_baixas', 'fin_titulo_lembretes', 'contacts', 'business', 'transactions', 'jana_acao_aprovacoes'];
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

function envioMotorRegraEnvio(int $biz, float $limite = 5000.0, int $minimo = 3, bool $ativo = true): RegraEnvio
{
    return app(RegraDeEnvioDoDono::class)->salvar($biz, 'cobrar_cliente', $limite, $minimo, $ativo, 7);
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: tabelas sintéticas só no sqlite :memory:');
    }
    // Segunda-feira, 10h em Brasília: dentro do horário comercial.
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC'));
    config([
        'projectmgmt.motor.envio_cliente'       => true,
        'projectmgmt.motor.envio_cliente_acoes' => ['cobrar_cliente', 'lembrar_antes_vencimento'],
        'projectmgmt.motor.envio_por_regra'     => true,
        'projectmgmt.motor.controle_percent'    => 0,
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
    expect($jaFalei->explicacao['recusa']['silencia_ate'])->toBe('2026-12-28')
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

it('UC-MOTOR-119 · "já falei com ele" tira o cliente daquela ação no ciclo por 14 dias; "não é a hora" não', function () {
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
        ->and($t->explicacao['aprovada_por_regra'])->toBe($regra->id);
    $recibo = envioMotorRecibo($t);
    expect($recibo['contexto']['aprovador'])->toBe('regra:'.$regra->id)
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
    RegraEnvio::query()->whereKey($regra->id)->update(['ativo' => false]);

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
    Carbon::setTestNow(Carbon::parse('2026-12-14 23:30:00', 'UTC'));
    $carla = envioMotorTarefa(1, 'cobrar_cliente', 12, [5 => 200.0]);
    $carla = envioMotorDecidir(1, $carla, 'aprovar', envioMotorCartao(1, $carla)['hash']);
    envioMotorRodar(1, $carla);
    expect($estado->estados(1, [$carla->refresh()])[$carla->id]['detalhe'])->toBe('Fora do horário comercial.');

    // Recusada com "já falei": diz até quando.
    $rec = envioMotorDecidir(1, envioMotorTarefa(1, 'cobrar_cliente', 12, [6 => 450.0], ['chave' => 'cliente:12b']), 'recusar', null, null, null, DecisaoDoDono::MOTIVO_JA_FALEI);
    expect($estado->estados(1, [$rec])[$rec->id]['proximo'])->toContain('28/12/2026');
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
    foreach (['index', 'decidir', 'lote', 'envio', 'salvarRegraCliente', 'removerRegraCliente', 'salvarRegraEnvio', 'conversar'] as $metodo) {
        expect(preg_match('/public function '.$metodo.'\(.*?\n    \}/s', $src, $m))->toBe(1, "método {$metodo} sumiu");
        expect($m[0])->toContain('$this->empresaDoDono($request)');
    }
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
