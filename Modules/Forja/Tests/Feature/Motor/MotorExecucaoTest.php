<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Tenancy\ContextoEmpresa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\AcaoAoCliente;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\RascunhoDeCompraAcao;

uses(Tests\TestCase::class);

/**
 * Fase 3 do motor de decisão: ações executáveis com o envio ao cliente DESLIGADO
 * (ADR 0496 item 4 + ADR 0497 proposta).
 *
 * Duas empresas (1 e 2 — nunca a 4, que é produção). Os canais de envio são dublês no
 * container: o teste prova que NÃO são chamados com uma das chaves desligada e que são
 * chamados uma vez só com as duas ligadas e o texto aprovado. Era-sqlite: tabelas de origem
 * sintéticas, as do motor pelas três migrations; só roda no sqlite :memory:.
 */
function execMotorMigrations(): array
{
    return [
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_100000_create_forja_motor_tables.php'),
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_200000_motor_fase2_objetivos_e_resumo.php'),
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_300000_motor_fase3_execucao.php'),
    ];
}

/** @return list<string> tabelas de origem sintéticas deste arquivo */
function execMotorOrigem(): array
{
    return ['fin_titulos', 'contacts', 'business', 'transactions', 'purchase_lines', 'variation_location_details', 'products', 'jana_acao_aprovacoes', 'fin_titulo_lembretes'];
}

function execMotorDerrubar(): void
{
    [$f1, $f2, $f3] = execMotorMigrations();
    $f3->down();
    $f2->down();
    $f1->down();
    foreach (execMotorOrigem() as $t) {
        Schema::dropIfExists($t);
    }
}

function execMotorMontar(): void
{
    execMotorDerrubar();
    foreach (execMotorMigrations() as $m) {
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
        $t->decimal('valor_aberto', 14, 2)->default(0);
        $t->date('vencimento');
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('transactions', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('location_id')->nullable();
        $t->unsignedInteger('contact_id')->nullable();
        $t->string('type');
        $t->string('status');
        $t->string('invoice_no')->nullable();
        $t->string('ref_no')->nullable();
        $t->decimal('final_total', 14, 2)->default(0);
        $t->dateTime('transaction_date')->nullable();
        $t->text('additional_notes')->nullable();
        $t->unsignedInteger('created_by')->nullable();
        $t->timestamps();
    });
    Schema::create('purchase_lines', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedBigInteger('transaction_id');
        $t->unsignedInteger('product_id');
        $t->unsignedInteger('variation_id');
        $t->decimal('quantity', 14, 4);
        $t->decimal('quantity_returned', 14, 4)->default(0);
        $t->decimal('purchase_price', 14, 4)->default(0);
        $t->decimal('purchase_price_inc_tax', 14, 4)->default(0);
        $t->decimal('item_tax', 14, 4)->default(0);
        $t->unsignedInteger('tax_id')->nullable();
        $t->timestamps();
    });
    Schema::create('products', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->decimal('alert_quantity', 14, 4)->nullable();
    });
    Schema::create('variation_location_details', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('product_id');
        $t->unsignedInteger('variation_id');
        $t->unsignedInteger('location_id');
        $t->decimal('qty_available', 14, 4)->default(0);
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

/** Dublê dos dois contratos de WhatsApp do núcleo: só anota quem chamou. */
function execMotorCanal(): object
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
function execMotorTarefa(int $biz, string $acao, string $chave, array $explicacao, array $extra = []): Tarefa
{
    return Tarefa::query()->create(array_merge([
        'business_id'  => $biz,
        'ciclo_data'   => '2026-12-14',
        'objetivo'     => $acao === 'repor_estoque' ? 'entrega' : ($acao === 'cobrar_cliente' ? 'caixa' : 'vendas'),
        'acao_tipo'    => $acao,
        'acao_chave'   => $acao.':teste',
        'chave'        => $chave,
        'titulo'       => 'Teste '.$acao,
        'explicacao'   => $explicacao,
        'rs_em_jogo'   => 1000.0,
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

/** Aprova como o DecisaoDoDono faz (recibo em jana_acao_aprovacoes); `$hash` = texto aprovado. */
function execMotorAprovar(Tarefa $t, int $userId = 7, ?string $hash = null): Tarefa
{
    $contexto = ['tarefa_id' => $t->id, 'chave' => $t->chave, 'envio' => 'desligado (ADR 0497 proposta)'];
    if ($hash !== null) {
        $contexto['preparado_hash'] = $hash;
    }
    $recibo = DB::table('jana_acao_aprovacoes')->insertGetId([
        'business_id' => $t->business_id, 'user_id' => $userId, 'acao_key' => 'forja_motor.'.$t->acao_tipo,
        'status' => 'aprovada', 'previa' => $t->titulo, 'contexto' => json_encode($contexto), 'aprovada_em' => now(),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    Tarefa::query()->whereKey($t->id)->update(['status' => Tarefa::APROVADA, 'decidida_em' => now(), 'decidida_por' => $userId, 'aprovacao_id' => $recibo]);

    return $t->refresh();
}

function execMotorRodar(int $biz, Tarefa $t, int $userId = 7): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(ExecutorDeAcoes::class)->executar($biz, $t, $userId));
}

function execMotorLigarEnvio(int $biz): void
{
    config(['projectmgmt.motor.envio_cliente' => true]);
    Politica::query()->updateOrCreate(['business_id' => $biz], ['ligado' => true, 'envio_cliente' => true]);
}

/** @return array<string, mixed> */
function execMotorJson(Tarefa $t, string $coluna): array
{
    return ExecutorDeAcoes::json($t->refresh()->getAttribute($coluna));
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: tabelas sintéticas só no sqlite :memory:');
    }
    // Segunda-feira, 10h em Brasília: dentro do horário comercial.
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC'));
    config(['projectmgmt.motor.envio_cliente' => false, 'financeiro.link_pagamento.enabled' => false]);
    execMotorMontar();

    $this->canal = execMotorCanal();
    app()->instance(AvisaClienteWhatsapp::class, $this->canal);
    app()->instance(AvisaClienteCobrancaWhatsapp::class, $this->canal);

    DB::table('business')->insert([['id' => 1, 'name' => 'Gráfica Um'], ['id' => 2, 'name' => 'Gráfica Dois']]);
    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 1, 'name' => 'Ana Souza', 'mobile' => '(48) 99999-1234', 'whatsapp_consent' => null, 'deleted_at' => null],
        ['id' => 11, 'business_id' => 1, 'name' => 'Bruno Lima', 'mobile' => '48988887777', 'whatsapp_consent' => false, 'deleted_at' => null],
        ['id' => 20, 'business_id' => 2, 'name' => 'Cliente da Outra', 'mobile' => '48977776666', 'whatsapp_consent' => null, 'deleted_at' => null],
    ]);
    DB::table('fin_titulos')->insert([
        ['id' => 1, 'business_id' => 1, 'numero' => 'R-101', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 10, 'valor_aberto' => 3000.00, 'vencimento' => '2026-11-20', 'deleted_at' => null],
        ['id' => 2, 'business_id' => 1, 'numero' => 'R-102', 'tipo' => 'receber', 'status' => 'parcial', 'cliente_id' => 10, 'valor_aberto' => 500.00, 'vencimento' => '2026-12-01', 'deleted_at' => null],
        ['id' => 3, 'business_id' => 2, 'numero' => 'R-900', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 20, 'valor_aberto' => 7000.00, 'vencimento' => '2026-11-01', 'deleted_at' => null],
    ]);
    DB::table('transactions')->insert([
        ['business_id' => 1, 'location_id' => 1, 'contact_id' => 10, 'type' => 'sell', 'status' => 'final', 'invoice_no' => 'V-1', 'final_total' => 800, 'transaction_date' => '2026-03-02 10:00:00', 'created_at' => now(), 'updated_at' => now()],
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') !== 'sqlite') {
        return;
    }
    execMotorDerrubar();
});

function execMotorCobranca(int $biz = 1, int $cliente = 10, array $titulos = [1 => 3000.0, 2 => 500.0]): Tarefa
{
    return execMotorTarefa($biz, 'cobrar_cliente', 'cliente:'.$cliente, ['cliente' => 'Ana Souza', 'cliente_id' => $cliente, 'titulos' => $titulos]);
}

it('UC-MOTOR-50 · aprovada com o envio desligado no sistema: guarda a mensagem exata e não envia nada', function () {
    $t = execMotorAprovar(execMotorCobranca());

    $r = execMotorRodar(1, $t);

    expect($r['status'])->toBe('preparada_sem_envio');
    expect($this->canal->chamadas)->toBe([]);
    $prep = execMotorJson($t, 'preparado');
    expect($prep['status'])->toBe('pronto');
    expect($prep['canal'])->toBe('whatsapp');
    expect($prep['destinatario'])->toBe(['cliente_id' => 10, 'nome' => 'Ana Souza', 'celular_final' => '1234']);
    expect($prep['mensagem'])->toContain('Olá, Ana!')->toContain('Gráfica Um')->toContain('R-101')->toContain('R$ 3.000,00')->toContain('Total em aberto: R$ 3.500,00');
    expect($prep['hash'])->toBe(AcaoAoCliente::hash('cobrar_cliente', 'whatsapp', 10, $prep['mensagem']));
    expect($t->refresh()->getAttribute('executada_em'))->not->toBeNull();
});

it('UC-MOTOR-51 · sistema ligado mas a chave da empresa desligada: continua só preparada', function () {
    config(['projectmgmt.motor.envio_cliente' => true]);
    Politica::query()->create(['business_id' => 1, 'ligado' => true, 'envio_cliente' => false]);
    $t = execMotorCobranca();
    $hash = app(ExecutorDeAcoes::class)->acao('cobrar_cliente')->preparar(1, $t)['hash'];
    $t = execMotorAprovar($t, 7, $hash);

    $r = execMotorRodar(1, $t);

    expect($r['status'])->toBe('preparada_sem_envio');
    expect($r['motivo'])->toContain('política da empresa');
    expect($this->canal->chamadas)->toBe([]);
});

it('UC-MOTOR-52 · as duas chaves ligadas e o texto aprovado: envia uma vez, pelo canal de cobrança, para o cliente da empresa', function () {
    execMotorLigarEnvio(1);
    $t = execMotorCobranca();
    $prep = app(ExecutorDeAcoes::class)->acao('cobrar_cliente')->preparar(1, $t);
    $t = execMotorAprovar($t, 7, $prep['hash']);

    $r = execMotorRodar(1, $t);

    expect($r['status'])->toBe('enviada');
    expect($this->canal->chamadas)->toHaveCount(1);
    expect($this->canal->chamadas[0])->toMatchArray(['tipo' => 'cobranca', 'business_id' => 1, 'contact_id' => 10]);
    expect($this->canal->chamadas[0]['texto'])->toBe($prep['mensagem']);
    expect(execMotorJson($t, 'execucao'))->toMatchArray(['status' => 'enviada', 'canal' => 'whatsapp', 'por' => 7]);
});

it('UC-MOTOR-53 · a mesma tarefa nunca é executada duas vezes', function () {
    execMotorLigarEnvio(1);
    $t = execMotorCobranca();
    $t = execMotorAprovar($t, 7, app(ExecutorDeAcoes::class)->acao('cobrar_cliente')->preparar(1, $t)['hash']);

    execMotorRodar(1, $t);
    $segunda = execMotorRodar(1, $t);

    expect($segunda['status'])->toBe('ja_executada');
    expect($this->canal->chamadas)->toHaveCount(1);
});

it('UC-MOTOR-54 · controle, não aprovada e tarefa de outra empresa são recusadas', function () {
    $controle = execMotorTarefa(1, 'cobrar_cliente', 'cliente:10', ['cliente_id' => 10, 'titulos' => [1 => 3000.0]], ['grupo' => Tarefa::GRUPO_CONTROLE, 'status' => Tarefa::CONTROLE]);
    $proposta = execMotorTarefa(1, 'reativar_cliente', 'cliente:10', ['cliente_id' => 10, 'ultima_compra' => '2026-03-02']);
    $alheia = execMotorAprovar(execMotorCobranca(2, 20, [3 => 7000.0]));

    expect(fn () => execMotorRodar(1, $controle))->toThrow(DomainException::class);
    expect(fn () => execMotorRodar(1, $proposta))->toThrow(DomainException::class);
    expect(fn () => execMotorRodar(1, $alheia))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect($alheia->refresh()->getAttribute('executada_em'))->toBeNull();
    expect($this->canal->chamadas)->toBe([]);
});

it('UC-MOTOR-55 · sem o recibo do dono em jana_acao_aprovacoes nada é executado', function () {
    $t = execMotorCobranca();
    Tarefa::query()->whereKey($t->id)->update(['status' => Tarefa::APROVADA, 'decidida_por' => 7, 'decidida_em' => now()]);

    expect(fn () => execMotorRodar(1, $t->refresh()))->toThrow(DomainException::class, 'recibo');

    // Recibo de OUTRA tarefa também não vale.
    $outra = execMotorAprovar(execMotorTarefa(1, 'reativar_cliente', 'cliente:10', ['cliente_id' => 10]));
    Tarefa::query()->whereKey($t->id)->update(['aprovacao_id' => $outra->aprovacao_id]);
    expect(fn () => execMotorRodar(1, $t->refresh()))->toThrow(DomainException::class, 'recibo');
});

it('UC-MOTOR-56 · no máximo uma mensagem do motor por cliente na janela, somando as ações', function () {
    execMotorLigarEnvio(1);
    // reativar_cliente não está na lista do sistema (envio_cliente_acoes): o teste a põe para medir a janela.
    config(['projectmgmt.motor.envio_cliente_acoes' => ['cobrar_cliente', 'reativar_cliente']]);
    $exec = app(ExecutorDeAcoes::class);
    $cobrar = execMotorCobranca();
    $cobrar = execMotorAprovar($cobrar, 7, $exec->acao('cobrar_cliente')->preparar(1, $cobrar)['hash']);
    $reativar = execMotorTarefa(1, 'reativar_cliente', 'cliente:10', ['cliente_id' => 10, 'ultima_compra' => '2026-03-02']);
    $reativar = execMotorAprovar($reativar, 7, $exec->acao('reativar_cliente')->preparar(1, $reativar)['hash']);

    expect(execMotorRodar(1, $cobrar)['status'])->toBe('enviada');
    $r = execMotorRodar(1, $reativar);

    expect($r['status'])->toBe('bloqueada_limite');
    expect($this->canal->chamadas)->toHaveCount(1);
    expect(execMotorJson($reativar, 'preparado')['mensagem'])->toContain('02/03/2026');
});

it('UC-MOTOR-57 · chaves ligadas mas o dono não aprovou o texto exato: não envia', function () {
    execMotorLigarEnvio(1);
    $t = execMotorAprovar(execMotorCobranca()); // recibo sem o hash do texto

    $r = execMotorRodar(1, $t);

    expect($r['status'])->toBe('preparada_aguarda_aprovacao');
    expect($this->canal->chamadas)->toBe([]);

    // Texto aprovado ≠ texto de hoje (o título 2 foi pago depois da aprovação): também não envia.
    $t2 = execMotorTarefa(1, 'cobrar_cliente', 'cliente:10b', ['cliente_id' => 10, 'titulos' => [1 => 3000.0, 2 => 500.0]]);
    $t2 = execMotorAprovar($t2, 7, app(ExecutorDeAcoes::class)->acao('cobrar_cliente')->preparar(1, $t2)['hash']);
    DB::table('fin_titulos')->where('business_id', 1)->where('id', 2)->update(['status' => 'quitado', 'valor_aberto' => 0]);
    expect(execMotorRodar(1, $t2)['status'])->toBe('preparada_aguarda_aprovacao');
    expect($this->canal->chamadas)->toBe([]);
});

it('UC-MOTOR-58 · rascunho de compra roda com o envio desligado, sem fornecedor, e uma vez só', function () {
    DB::table('products')->insert([
        ['id' => 1, 'business_id' => 1, 'name' => 'Lona 440g', 'alert_quantity' => 10],
        ['id' => 2, 'business_id' => 1, 'name' => 'Tinta ciano', 'alert_quantity' => 5],
    ]);
    DB::table('variation_location_details')->insert([
        ['id' => 100, 'product_id' => 1, 'variation_id' => 11, 'location_id' => 1, 'qty_available' => 2.5],
        ['id' => 101, 'product_id' => 2, 'variation_id' => 21, 'location_id' => 1, 'qty_available' => 9], // já voltou ao mínimo
    ]);
    $t = execMotorAprovar(execMotorTarefa(1, 'repor_estoque', 'empresa', ['itens' => [
        ['vld_id' => 100, 'variation_id' => 11, 'product_id' => 1, 'location_id' => 1, 'produto' => 'Lona 440g', 'saldo' => 2.5, 'minimo' => 10],
        ['vld_id' => 101, 'variation_id' => 21, 'product_id' => 2, 'location_id' => 1, 'produto' => 'Tinta ciano', 'saldo' => 1, 'minimo' => 5],
    ]]));

    $r = execMotorRodar(1, $t);
    $segunda = execMotorRodar(1, $t);

    expect($r['status'])->toBe('rascunho_criado');
    expect($segunda['status'])->toBe('ja_executada');
    $req = DB::table('transactions')->where('business_id', 1)->where('type', 'purchase_requisition')->get();
    expect($req)->toHaveCount(1);
    expect($req[0]->contact_id)->toBeNull();
    expect($req[0]->additional_notes)->toBe(RascunhoDeCompraAcao::marca($t->id));
    $linhas = DB::table('purchase_lines')->where('transaction_id', $req[0]->id)->get();
    expect($linhas)->toHaveCount(1);
    expect((int) $linhas[0]->variation_id)->toBe(11);
    expect((float) $linhas[0]->quantity)->toBe(8.0); // teto(10 − 2,5)
    expect($this->canal->chamadas)->toBe([]);
});

it('UC-MOTOR-59 · ação só interna não tem executor: a aprovação é o fim e nada é gravado', function () {
    $t = execMotorAprovar(execMotorTarefa(1, 'responder_cliente', 'cliente:10', []));

    $r = execMotorRodar(1, $t);

    expect($r['status'])->toBe('sem_executor');
    expect($t->refresh()->getAttribute('executada_em'))->toBeNull();
    expect($t->getAttribute('preparado'))->toBeNull();
    // Onda D: as revisões ganharam ação; sem executor sobrou só a resposta ao cliente.
    expect(ExecutorDeAcoes::tipos())->not->toContain('responder_cliente')
        ->toContain('revisar_furo_caixa')->toContain('renovar_certificado')->toContain('lembrar_titulo_grande');
});

it('UC-MOTOR-60 · título já pago ou cliente que pediu para não receber: tarefa dispensada, nada enviado', function () {
    execMotorLigarEnvio(1);
    DB::table('fin_titulos')->where('business_id', 1)->update(['status' => 'quitado', 'valor_aberto' => 0]);
    $paga = execMotorAprovar(execMotorCobranca());
    DB::table('fin_titulos')->insert(['id' => 4, 'business_id' => 1, 'numero' => 'R-103', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 11, 'valor_aberto' => 90, 'vencimento' => '2026-11-10']);
    $optOut = execMotorAprovar(execMotorTarefa(1, 'cobrar_cliente', 'cliente:11', ['cliente_id' => 11, 'titulos' => [4 => 90.0]]));

    expect(execMotorRodar(1, $paga)['status'])->toBe('dispensada');
    expect(execMotorRodar(1, $optOut)['status'])->toBe('dispensada');
    expect(execMotorJson($optOut, 'execucao')['motivo'])->toContain('não receber');
    expect($this->canal->chamadas)->toBe([]);
});

it('fora do horário comercial a mensagem espera a próxima rodada sem fechar a tarefa', function () {
    execMotorLigarEnvio(1);
    Carbon::setTestNow(Carbon::parse('2026-12-14 23:30:00', 'UTC')); // 20h30 em Brasília
    $t = execMotorCobranca();
    $t = execMotorAprovar($t, 7, app(ExecutorDeAcoes::class)->acao('cobrar_cliente')->preparar(1, $t)['hash']);

    expect(execMotorRodar(1, $t)['status'])->toBe('aguardando_horario');
    expect($t->refresh()->getAttribute('executada_em'))->toBeNull();
    expect($this->canal->chamadas)->toBe([]);
});
