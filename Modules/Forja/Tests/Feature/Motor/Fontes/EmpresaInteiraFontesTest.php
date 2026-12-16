<?php

declare(strict_types=1);

use App\Contracts\Motor\LeitorDeSinais;
use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Container\Container;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Crm\Services\Motor\NegocioParadoSinal;
use Modules\Financeiro\Services\Motor\ContasAPagarSemSaldoSinal;
use Modules\Financeiro\Services\Motor\ExtratoSemConciliarSinal;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\ClienteInsatisfeitoFonte;
use Modules\Forja\Services\Motor\Fontes\CompraAtrasadaFonte;
use Modules\Forja\Services\Motor\Fontes\ContaAPagarSemSaldoFonte;
use Modules\Forja\Services\Motor\Fontes\ExtratoSemConciliarFonte;
use Modules\Forja\Services\Motor\Fontes\NegocioParadoFonte;
use Modules\Forja\Services\Motor\Fontes\WhatsappSemRespostaFonte;
use Modules\Forja\Services\Motor\Regras;
use Modules\Forja\Services\Motor\RelatorioMensal;
use Modules\Whatsapp\Services\Motor\ConversaSemRespostaSinal;

uses(Tests\TestCase::class);

/**
 * Onda D, parte 3 — o gerente vê a empresa inteira: seis fontes novas do motor (UC-MOTOR-340 a 359).
 *
 *  - Caixa: conta a pagar sem saldo previsto (sinal do Financeiro) e extrato sem conciliar (sinal do Financeiro).
 *  - Vendas: cliente insatisfeito na pesquisa da entrega (núcleo), WhatsApp sem resposta (sinal do
 *    Whatsapp) e negócio parado no funil (sinal do Crm).
 *  - Entrega: pedido de compra atrasado (núcleo).
 *
 * Os sinais são as classes REAIS dos módulos, achadas pelo `LeitorDeSinais` (marcadas aqui também, para
 * o teste não depender da ordem dos providers). "Sem o módulo" = a marca do sinal some do container.
 * Para cada fonte: a candidata certa, outra empresa nunca entra, módulo ou tabela ausente = vazio, e o
 * resultado medido rende e não rende. Empresas 98 e 99 (nunca a 1 nem a 4). Tabelas de origem
 * sintéticas, só com as colunas lidas; só roda no sqlite :memory:. Hoje: 14/12/2026, 10h.
 * Casos em Resources/js/Pages/Forja/Motor/Index.casos.md.
 *
 * @covers-us US-FORJA-014
 */

/** @return list<string> */
function eifTabelas(): array
{
    return [
        'fin_titulos', 'fin_contas_bancarias', 'fin_extrato_lancamentos', 'accounts', 'contacts', 'transactions',
        'transaction_satisfaction_surveys', 'purchase_lines', 'products', 'conversations', 'channels',
        'whatsapp_numeros_internos', 'crm_deals',
    ];
}

function eifDerrubar(): void
{
    foreach (eifTabelas() as $t) {
        Schema::dropIfExists($t);
    }
}

function eifMontar(): void
{
    eifDerrubar();
    Schema::create('fin_titulos', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('numero');
        $t->string('tipo');
        $t->string('status');
        $t->unsignedInteger('cliente_id')->nullable();
        $t->string('cliente_descricao')->nullable();
        $t->decimal('valor_aberto', 22, 4)->default(0);
        $t->date('vencimento');
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('fin_contas_bancarias', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('account_id')->nullable();
        $t->string('banco_codigo', 3)->default('341');
        $t->string('agencia', 10)->default('0001');
        $t->decimal('saldo_cached', 15, 2)->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('fin_extrato_lancamentos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('conta_bancaria_id');
        $t->date('data');
        $t->decimal('valor', 15, 2);
        $t->char('tipo', 1);
        $t->string('status')->default('pendente');
    });
    Schema::create('accounts', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
    });
    Schema::create('contacts', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->string('type')->default('customer');
    });
    Schema::create('transactions', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('type');
        $t->string('status');
        $t->unsignedInteger('contact_id')->nullable();
        $t->string('invoice_no')->nullable();
        $t->string('ref_no')->nullable();
        $t->decimal('final_total', 22, 4)->default(0);
        $t->dateTime('transaction_date')->nullable();
        $t->dateTime('delivery_date')->nullable();
        $t->timestamp('cancelled_at')->nullable();
    });
    Schema::create('transaction_satisfaction_surveys', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('transaction_id');
        $t->unsignedInteger('contact_id')->nullable();
        $t->timestamp('entregue_em')->nullable();
        $t->unsignedTinyInteger('nota')->nullable();
        $t->timestamp('respondido_em')->nullable();
        $t->unsignedBigInteger('atendimento_schedule_id')->nullable();
    });
    Schema::create('purchase_lines', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('transaction_id');
        $t->unsignedInteger('product_id');
        $t->decimal('quantity', 22, 4)->default(0);
        $t->decimal('po_quantity_purchased', 22, 4)->default(0);
        $t->decimal('purchase_price', 22, 4)->default(0);
        $t->decimal('purchase_price_inc_tax', 22, 4)->default(0);
    });
    Schema::create('products', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
    });
    Schema::create('channels', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('type');
        $t->string('label');
    });
    Schema::create('conversations', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('channel_id');
        $t->unsignedInteger('contact_id')->nullable();
        $t->string('customer_external_id');
        $t->string('contact_name')->nullable();
        $t->string('status')->default('open');
        $t->unsignedInteger('assigned_user_id')->nullable();
        $t->boolean('is_blocked')->default(false);
        $t->timestamp('last_inbound_at')->nullable();
        $t->timestamp('last_outbound_at')->nullable();
        $t->unsignedInteger('unread_count')->default(0);
        $t->string('phone_e164')->nullable();
    });
    Schema::create('whatsapp_numeros_internos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('numero');
    });
    Schema::create('crm_deals', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('contact_id')->nullable();
        $t->string('titulo');
        $t->string('stage')->default('lead');
        $t->decimal('valor_estimado', 12, 2)->default(0);
        $t->date('data_fechamento_prevista')->nullable();
        $t->unsignedInteger('owner_user_id')->default(1);
        $t->timestamp('updated_at')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
}

/** @param  array<string, mixed>  $cfg */
function eifCtx(int $biz, array $cfg = []): ContextoDoCiclo
{
    return new ContextoDoCiclo($biz, CarbonImmutable::parse('2026-12-14'), array_merge((array) config('projectmgmt.motor', []), $cfg), null, 50000.0);
}

/** @param  array<string, mixed>  $explicacao */
function eifTarefa(int $biz, string $acao, array $explicacao, float $rs, string $data = '2026-12-14'): Tarefa
{
    return new Tarefa(['business_id' => $biz, 'ciclo_data' => $data, 'acao_tipo' => $acao, 'explicacao' => $explicacao, 'rs_em_jogo' => $rs]);
}

/**
 * @param  list<Candidata>  $lista
 * @return list<string>
 */
function eifChaves(array $lista): array
{
    return array_map(fn (Candidata $c) => $c->chave, $lista);
}

/** @param  list<Candidata>  $lista */
function eifTitulos(array $lista): string
{
    return implode(' | ', array_map(fn (Candidata $c) => $c->titulo, $lista));
}

function eifPagar(int $biz, ?int $contato, float $valor, string $vencimento, string $tipo = 'pagar', ?string $descricao = null): int
{
    return (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $biz, 'numero' => 'T'.random_int(1000, 9999), 'tipo' => $tipo, 'status' => 'aberto',
        'cliente_id' => $contato, 'cliente_descricao' => $descricao, 'valor_aberto' => $valor, 'vencimento' => $vencimento,
    ]);
}

/** @param  array<string, mixed>  $extra */
function eifTransacao(int $biz, string $tipo, string $status, ?int $contato, float $total, ?string $data, array $extra = []): int
{
    return (int) DB::table('transactions')->insertGetId(array_merge([
        'business_id' => $biz, 'type' => $tipo, 'status' => $status, 'contact_id' => $contato,
        'final_total' => $total, 'transaction_date' => $data,
    ], $extra));
}

/** "Sem o módulo": nenhum sinal marcado no container (o `LeitorDeSinais` devolve null). */
function eifSemModulos(): void
{
    $app = app();
    $tags = new ReflectionProperty(Container::class, 'tags');
    $todas = (array) $tags->getValue($app);
    unset($todas[SinaisDoModulo::TAG]);
    $tags->setValue($app, $todas);
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00'));
    eifMontar();
    app()->tag([ContasAPagarSemSaldoSinal::class, ExtratoSemConciliarSinal::class, ConversaSemRespostaSinal::class, NegocioParadoSinal::class], SinaisDoModulo::TAG);

    // Ids de contato repetidos de propósito: 10 a 13 só existem na empresa 98; o 20 só na 99.
    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 98, 'name' => 'Papelaria Gama', 'type' => 'supplier'],
        ['id' => 11, 'business_id' => 98, 'name' => 'Loja Beta', 'type' => 'customer'],
        ['id' => 12, 'business_id' => 98, 'name' => 'Dono Interno', 'type' => 'customer'],
        ['id' => 13, 'business_id' => 98, 'name' => 'Gráfica Alfa', 'type' => 'customer'],
        ['id' => 20, 'business_id' => 99, 'name' => 'Cliente da Outra', 'type' => 'customer'],
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') === 'sqlite') {
        eifDerrubar();
    }
});

// ── Caixa · conta a pagar sem saldo previsto ────────────────────────────────

it('UC-MOTOR-340 · conta a pagar sem saldo previsto vira cartão por título, com o que falta no caixa', function () {
    DB::table('fin_contas_bancarias')->insert([
        ['business_id' => 98, 'saldo_cached' => 1000.00, 'deleted_at' => null],
        ['business_id' => 98, 'saldo_cached' => 90000.00, 'deleted_at' => '2026-11-01 00:00:00'], // conta apagada
    ]);
    eifPagar(98, 10, 900.00, '2026-12-15');                          // coberto pelo saldo
    eifPagar(98, 13, 500.00, '2026-12-16', 'receber');               // entra antes dos pagamentos do dia
    $parte = eifPagar(98, 10, 800.00, '2026-12-16');                 // antes dele: 600 → faltam 200
    $nada = eifPagar(98, null, 300.00, '2026-12-18', 'pagar', 'Energia elétrica'); // antes: -200 → falta tudo
    eifPagar(98, 10, 5000.00, '2026-12-30');                         // fora dos 7 dias

    $ctx = eifCtx(98);
    $c = app(ContaAPagarSemSaldoFonte::class)->candidatas($ctx);

    expect(eifChaves($c))->toBe(['titulo_pagar:'.$nada, 'titulo_pagar:'.$parte]);
    expect($c[0]->acaoTipo)->toBe('pagar_conta_vencendo')
        ->and($c[0]->objetivo)->toBe('caixa')
        ->and($c[0]->rsEmJogo)->toBe(300.0)
        ->and($c[0]->acaoChave)->toBe('pagar_conta_vencendo:sem_nada')
        ->and($c[0]->assunto())->toBe('titulo_pagar:'.$nada)
        ->and($c[0]->titulo)->toContain('Energia elétrica')->toContain('vence em 18/12');
    expect($c[1]->rsEmJogo)->toBe(200.0)
        ->and($c[1]->acaoChave)->toBe('pagar_conta_vencendo:parte')
        ->and($c[1]->assunto())->toBe('fornecedor:10')
        ->and($c[1]->titulo)->toContain('Papelaria Gama')->toContain('800,00')->toContain('faltam')->toContain('200,00')
        ->and($c[1]->explicacao['saldo_antes'])->toBe(600.0)
        ->and($c[1]->explicacao['saldo_hoje'])->toBe(1000.0)
        ->and($c[1]->explicacao['fornecedor_id'])->toBe(10)
        ->and($c[1]->explicacao['referencia'])->toBe('titulo:'.$parte)
        ->and($c[1]->urgencia)->toBe(1.6)
        ->and($c[1]->prazoCurto)->toBeFalse();
    expect($ctx->sinal('contas_a_pagar_sem_saldo')['valor'])->toBe(2.0);
});

it('UC-MOTOR-341 · saldo, títulos e contatos da empresa 99 nunca entram na conta da empresa 98', function () {
    DB::table('fin_contas_bancarias')->insert([
        ['business_id' => 98, 'saldo_cached' => 100.00, 'deleted_at' => null],
        ['business_id' => 99, 'saldo_cached' => 1000000.00, 'deleted_at' => null], // não cobre o que é da 98
    ]);
    $meu = eifPagar(98, 20, 400.00, '2026-12-15', 'pagar', 'Fornecedor X'); // o contato 20 é da 99
    $alheio = eifPagar(99, 20, 70000.00, '2026-12-15');
    eifPagar(99, 20, 90000.00, '2026-12-15', 'receber');

    $um = app(ContaAPagarSemSaldoFonte::class)->candidatas(eifCtx(98));
    $dois = app(ContaAPagarSemSaldoFonte::class)->candidatas(eifCtx(99));

    expect(eifChaves($um))->toBe(['titulo_pagar:'.$meu])
        ->and($um[0]->rsEmJogo)->toBe(300.0)
        ->and(eifTitulos($um))->toContain('Fornecedor X')->not->toContain('Cliente da Outra')
        ->and($um[0]->assunto())->toBe('titulo_pagar:'.$meu);
    expect(eifChaves($dois))->not->toContain('titulo_pagar:'.$meu)
        ->and(eifChaves($dois))->not->toContain('titulo_pagar:'.$alheio); // a 99 tem saldo e recebimento que cobrem
});

it('UC-MOTOR-342 · conta a pagar: pago ou prazo negociado rende; aberta ou cancelada não; sem Financeiro ou sem saldo, nada', function () {
    DB::table('fin_contas_bancarias')->insert(['business_id' => 98, 'saldo_cached' => 0.00, 'deleted_at' => null]);
    $pago = eifPagar(98, 10, 500.00, '2026-12-15');
    $adiado = eifPagar(98, 10, 600.00, '2026-12-16');
    $aberto = eifPagar(98, 10, 700.00, '2026-12-17');
    $cancelado = eifPagar(98, 10, 800.00, '2026-12-17');
    $fonte = app(ContaAPagarSemSaldoFonte::class);
    $tarefas = [];
    foreach ($fonte->candidatas(eifCtx(98)) as $c) {
        $tarefas[$c->explicacao['titulo_id']] = eifTarefa(98, $c->acaoTipo, $c->explicacao, $c->rsEmJogo);
    }
    expect(array_keys($tarefas))->toEqualCanonicalizing([$pago, $adiado, $aberto, $cancelado]);

    DB::table('fin_titulos')->where('id', $pago)->update(['status' => 'quitado', 'valor_aberto' => 0]);
    DB::table('fin_titulos')->where('id', $adiado)->update(['vencimento' => '2027-01-10']);
    DB::table('fin_titulos')->where('id', $cancelado)->update(['status' => 'cancelado']);
    $depois = CarbonImmutable::parse('2026-12-24');

    expect($fonte->medir(98, $tarefas[$pago], $depois))->toMatchArray(['sucesso' => true, 'rs_recuperado' => 500.0])
        ->and($fonte->medir(98, $tarefas[$adiado], $depois)['sucesso'])->toBeTrue()
        ->and($fonte->medir(98, $tarefas[$adiado], $depois)['dados']['renegociado'])->toBeTrue()
        ->and($fonte->medir(98, $tarefas[$aberto], $depois))->toMatchArray(['sucesso' => false, 'rs_recuperado' => 0.0])
        ->and($fonte->medir(98, $tarefas[$cancelado], $depois)['sucesso'])->toBeFalse()
        // a tarefa da 98 medida na 99 não acha o título
        ->and($fonte->medir(99, $tarefas[$pago], $depois))->toBeNull();

    // Sem conta com saldo cadastrado o Financeiro não diz que falta dinheiro.
    DB::table('fin_contas_bancarias')->update(['saldo_cached' => null]);
    expect($fonte->candidatas(eifCtx(98)))->toBe([]);

    // Sem o módulo Financeiro: vazio e sem medida.
    eifSemModulos();
    expect(app(LeitorDeSinais::class)->porNome('contas_a_pagar_sem_saldo'))->toBeNull()
        ->and($fonte->candidatas(eifCtx(98)))->toBe([])
        ->and($fonte->medir(98, $tarefas[$pago], $depois))->toBeNull();
});

// ── Caixa · extrato sem conciliar ───────────────────────────────────────────

it('UC-MOTOR-343 · extrato com lançamentos sem conciliar há 5 dias vira um cartão por conta', function () {
    DB::table('accounts')->insert(['id' => 7, 'business_id' => 98, 'name' => 'Itaú PJ']);
    DB::table('fin_contas_bancarias')->insert(['id' => 1, 'business_id' => 98, 'account_id' => 7, 'saldo_cached' => 0]);
    $a = DB::table('fin_extrato_lancamentos')->insertGetId(['business_id' => 98, 'conta_bancaria_id' => 1, 'data' => '2026-12-01', 'valor' => 1500.00, 'tipo' => 'C', 'status' => 'pendente']);
    $b = DB::table('fin_extrato_lancamentos')->insertGetId(['business_id' => 98, 'conta_bancaria_id' => 1, 'data' => '2026-12-05', 'valor' => 320.00, 'tipo' => 'D', 'status' => 'sugerido']);
    $d = DB::table('fin_extrato_lancamentos')->insertGetId(['business_id' => 98, 'conta_bancaria_id' => 1, 'data' => '2026-12-08', 'valor' => 80.00, 'tipo' => 'D', 'status' => 'pendente']);
    DB::table('fin_extrato_lancamentos')->insert([
        ['business_id' => 98, 'conta_bancaria_id' => 1, 'data' => '2026-12-12', 'valor' => 99.00, 'tipo' => 'C', 'status' => 'pendente'],   // recente
        ['business_id' => 98, 'conta_bancaria_id' => 1, 'data' => '2026-11-20', 'valor' => 50.00, 'tipo' => 'C', 'status' => 'conciliado'], // já conciliado
        ['business_id' => 98, 'conta_bancaria_id' => 1, 'data' => '2026-11-21', 'valor' => 60.00, 'tipo' => 'D', 'status' => 'ignorado'],
    ]);

    $ctx = eifCtx(98);
    $c = app(ExtratoSemConciliarFonte::class)->candidatas($ctx);

    expect(eifChaves($c))->toBe(['conta_bancaria:1'])
        ->and($c[0]->acaoTipo)->toBe('conciliar_extrato')
        ->and($c[0]->objetivo)->toBe('caixa')
        ->and($c[0]->rsEmJogo)->toBe(0.0)
        ->and($c[0]->urgencia)->toBe(1.3)
        ->and($c[0]->titulo)->toContain('Itaú PJ')->toContain('3 lançamentos')->toContain('01/12')->toContain('1.500,00')->toContain('400,00')
        ->and($c[0]->explicacao['lancamentos'])->toBe([(int) $a, (int) $b, (int) $d])
        ->and($c[0]->explicacao['sugeridos'])->toBe(1)
        ->and($c[0]->explicacao['dias_mais_antigo'])->toBe(13);
    expect($ctx->sinal('extrato_sem_conciliar')['valor'])->toBe(3.0);
});

it('UC-MOTOR-344 · extrato e nome de conta da empresa 99 nunca aparecem na empresa 98', function () {
    DB::table('accounts')->insert(['id' => 7, 'business_id' => 99, 'name' => 'Conta da Outra']); // mesmo id de conta, outra empresa
    DB::table('fin_contas_bancarias')->insert([
        ['id' => 1, 'business_id' => 98, 'account_id' => 7, 'banco_codigo' => '341', 'agencia' => '0001', 'saldo_cached' => 0],
        ['id' => 2, 'business_id' => 99, 'account_id' => 7, 'banco_codigo' => '001', 'agencia' => '9999', 'saldo_cached' => 0],
    ]);
    DB::table('fin_extrato_lancamentos')->insert([
        ['business_id' => 98, 'conta_bancaria_id' => 1, 'data' => '2026-12-01', 'valor' => 10.00, 'tipo' => 'C', 'status' => 'pendente'],
        ['business_id' => 99, 'conta_bancaria_id' => 2, 'data' => '2026-12-01', 'valor' => 7000.00, 'tipo' => 'C', 'status' => 'pendente'],
        ['business_id' => 99, 'conta_bancaria_id' => 1, 'data' => '2026-12-01', 'valor' => 8000.00, 'tipo' => 'C', 'status' => 'pendente'], // conta da 98, linha da 99
    ]);

    $um = app(ExtratoSemConciliarFonte::class)->candidatas(eifCtx(98));
    $dois = app(ExtratoSemConciliarFonte::class)->candidatas(eifCtx(99));

    expect(eifChaves($um))->toBe(['conta_bancaria:1'])
        ->and($um[0]->explicacao['quantidade'])->toBe(1)
        ->and($um[0]->explicacao['entradas'])->toBe(10.0)
        ->and($um[0]->titulo)->toContain('banco 341 agência 0001')->not->toContain('Conta da Outra');
    // a 99 vê só as linhas dela, inclusive a que aponta para a conta da 98 (sem o nome da conta)
    expect(array_map(fn (Candidata $c) => $c->explicacao['entradas'], $dois))->toEqualCanonicalizing([7000.0, 8000.0])
        ->and(eifTitulos($dois))->not->toContain('banco 341 agência 0001');
});

it('UC-MOTOR-345 · extrato: 80% conciliado rende, menos não; sem Financeiro ou sem a coluna de conciliação, nada', function () {
    DB::table('fin_contas_bancarias')->insert(['id' => 1, 'business_id' => 98, 'saldo_cached' => 0]);
    $ids = [];
    foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05'] as $dia) {
        $ids[] = (int) DB::table('fin_extrato_lancamentos')->insertGetId(['business_id' => 98, 'conta_bancaria_id' => 1, 'data' => $dia, 'valor' => 10.00, 'tipo' => 'C', 'status' => 'pendente']);
    }
    $fonte = app(ExtratoSemConciliarFonte::class);
    $c = $fonte->candidatas(eifCtx(98));
    expect($c)->toHaveCount(1);
    $tarefa = eifTarefa(98, $c[0]->acaoTipo, $c[0]->explicacao, 0.0);
    $depois = CarbonImmutable::parse('2026-12-21');

    DB::table('fin_extrato_lancamentos')->whereIn('id', array_slice($ids, 0, 3))->update(['status' => 'conciliado']);
    expect($fonte->medir(98, $tarefa, $depois))->toMatchArray(['sucesso' => false, 'rs_recuperado' => 0.0])
        ->and($fonte->medir(98, $tarefa, $depois)['dados']['parcela_conciliada'])->toBe(0.6);

    DB::table('fin_extrato_lancamentos')->where('id', $ids[3])->update(['status' => 'ignorado']);
    expect($fonte->medir(98, $tarefa, $depois)['sucesso'])->toBeTrue();

    eifSemModulos();
    expect($fonte->candidatas(eifCtx(98)))->toBe([])
        ->and($fonte->medir(98, $tarefa, $depois))->toBeNull();

    app()->tag([ExtratoSemConciliarSinal::class], SinaisDoModulo::TAG);
    Schema::table('fin_extrato_lancamentos', fn ($t) => $t->dropColumn('status'));
    expect($fonte->candidatas(eifCtx(98)))->toBe([]);
});

// ── Vendas · cliente insatisfeito ───────────────────────────────────────────

it('UC-MOTOR-346 · nota baixa na pesquisa da entrega vira "Atender fulano", com o ticket do cliente em jogo', function () {
    $venda = eifTransacao(98, 'sell', 'final', 11, 1200.00, '2026-12-05 10:00:00', ['invoice_no' => 'V-0042']);
    eifTransacao(98, 'sell', 'final', 11, 2800.00, '2026-08-01 10:00:00');
    eifTransacao(98, 'sell', 'final', 11, 9000.00, '2025-06-01 10:00:00'); // fora dos 12 meses
    $boa = eifTransacao(98, 'sell', 'final', 13, 500.00, '2026-12-05 10:00:00');
    $velha = eifTransacao(98, 'sell', 'final', 13, 500.00, '2026-10-01 10:00:00');
    $baixa = DB::table('transaction_satisfaction_surveys')->insertGetId([
        'business_id' => 98, 'transaction_id' => $venda, 'contact_id' => 11, 'entregue_em' => '2026-12-09 15:00:00',
        'nota' => 1, 'respondido_em' => '2026-12-12 09:00:00', 'atendimento_schedule_id' => 55,
    ]);
    DB::table('transaction_satisfaction_surveys')->insert([
        ['business_id' => 98, 'transaction_id' => $boa, 'contact_id' => 13, 'entregue_em' => null, 'nota' => 4, 'respondido_em' => '2026-12-12 09:00:00', 'atendimento_schedule_id' => null],
        ['business_id' => 98, 'transaction_id' => $velha, 'contact_id' => 13, 'entregue_em' => null, 'nota' => 2, 'respondido_em' => '2026-10-05 09:00:00', 'atendimento_schedule_id' => null], // fora dos 30 dias
        ['business_id' => 98, 'transaction_id' => $boa, 'contact_id' => 13, 'entregue_em' => null, 'nota' => null, 'respondido_em' => null, 'atendimento_schedule_id' => null], // sem resposta
    ]);

    $c = app(ClienteInsatisfeitoFonte::class)->candidatas(eifCtx(98));

    expect(eifChaves($c))->toBe(['pesquisa:'.$baixa])
        ->and($c[0]->acaoTipo)->toBe('atender_cliente_insatisfeito')
        ->and($c[0]->objetivo)->toBe('vendas')
        ->and($c[0]->rsEmJogo)->toBe(2000.0)
        ->and($c[0]->assunto())->toBe('cliente:11')
        ->and($c[0]->urgencia)->toBe(2.0)
        ->and($c[0]->titulo)->toBe('Atender Loja Beta: nota 1 de 5 na entrega do pedido V-0042')
        ->and($c[0]->explicacao['nota_baixa'])->toBe(2)
        ->and($c[0]->explicacao['atendimento_no_crm'])->toBeTrue()
        ->and($c[0]->explicacao['compras_12m'])->toBe(2)
        ->and($c[0]->explicacao['cliente_id'])->toBe(11);
});

it('UC-MOTOR-347 · pesquisa e vendas da empresa 99 nunca entram no cartão da empresa 98', function () {
    $minha = eifTransacao(98, 'sell', 'final', 11, 1000.00, '2026-12-05 10:00:00', ['invoice_no' => 'V-1']);
    $alheia = eifTransacao(99, 'sell', 'final', 20, 5000.00, '2026-12-05 10:00:00', ['invoice_no' => 'V-OUTRA']);
    eifTransacao(99, 'sell', 'final', 11, 90000.00, '2026-11-05 10:00:00'); // o contato 11 na 99: não entra no ticket
    DB::table('transaction_satisfaction_surveys')->insert([
        ['business_id' => 98, 'transaction_id' => $minha, 'contact_id' => 11, 'entregue_em' => null, 'nota' => 2, 'respondido_em' => '2026-12-13 09:00:00', 'atendimento_schedule_id' => null],
        ['business_id' => 99, 'transaction_id' => $alheia, 'contact_id' => 20, 'entregue_em' => null, 'nota' => 1, 'respondido_em' => '2026-12-13 09:00:00', 'atendimento_schedule_id' => null],
        ['business_id' => 98, 'transaction_id' => $alheia, 'contact_id' => 20, 'entregue_em' => null, 'nota' => 1, 'respondido_em' => '2026-12-13 09:00:00', 'atendimento_schedule_id' => null], // linha da 98 com venda da 99
    ]);

    $um = app(ClienteInsatisfeitoFonte::class)->candidatas(eifCtx(98));

    expect($um)->toHaveCount(1)
        ->and($um[0]->rsEmJogo)->toBe(1000.0)
        ->and(eifTitulos($um))->toContain('Loja Beta')->not->toContain('V-OUTRA')->not->toContain('Cliente da Outra');
});

it('UC-MOTOR-348 · cliente insatisfeito: comprar de novo rende; sem compra, não; sem a pesquisa, nada', function () {
    $venda = eifTransacao(98, 'sell', 'final', 11, 1000.00, '2026-12-05 10:00:00', ['invoice_no' => 'V-1']);
    DB::table('transaction_satisfaction_surveys')->insert(['business_id' => 98, 'transaction_id' => $venda, 'contact_id' => 11, 'entregue_em' => null, 'nota' => 2, 'respondido_em' => '2026-12-13 09:00:00', 'atendimento_schedule_id' => null]);
    $fonte = app(ClienteInsatisfeitoFonte::class);
    $c = $fonte->candidatas(eifCtx(98));
    $tarefa = eifTarefa(98, $c[0]->acaoTipo, $c[0]->explicacao, $c[0]->rsEmJogo);
    $depois = CarbonImmutable::parse('2027-01-13');

    expect($fonte->medir(98, $tarefa, $depois))->toMatchArray(['sucesso' => false, 'rs_recuperado' => 0.0]);
    eifTransacao(99, 'sell', 'final', 11, 7000.00, '2026-12-20 10:00:00'); // outra empresa não conta
    eifTransacao(98, 'sell', 'final', 11, 650.00, '2026-12-20 10:00:00');
    expect($fonte->medir(98, $tarefa, $depois))->toMatchArray(['sucesso' => true, 'rs_recuperado' => 650.0]);

    $semCliente = eifTarefa(98, $c[0]->acaoTipo, ['cliente_id' => null], 0.0);
    expect($fonte->medir(98, $semCliente, $depois))->toBeNull();

    Schema::drop('transaction_satisfaction_surveys');
    expect($fonte->candidatas(eifCtx(98)))->toBe([]);
});

// ── Vendas · WhatsApp sem resposta ──────────────────────────────────────────

it('UC-MOTOR-349 · conversa de WhatsApp de contato sem resposta há 4 horas vira "Responder fulano"', function () {
    DB::table('channels')->insert([
        ['id' => 1, 'business_id' => 98, 'type' => 'whatsapp_meta', 'label' => 'Comercial'],
        ['id' => 2, 'business_id' => 98, 'type' => 'instagram', 'label' => 'Insta'],
    ]);
    DB::table('whatsapp_numeros_internos')->insert(['business_id' => 98, 'numero' => '+5548999990000']);
    $base = ['business_id' => 98, 'channel_id' => 1, 'status' => 'open', 'is_blocked' => false, 'unread_count' => 2, 'contact_name' => null, 'phone_e164' => null, 'last_outbound_at' => null];
    $atrasada = DB::table('conversations')->insertGetId(array_merge($base, ['contact_id' => 10, 'customer_external_id' => '+5548911110001', 'last_inbound_at' => '2026-12-14 05:00:00', 'last_outbound_at' => '2026-12-14 04:00:00']));
    DB::table('conversations')->insert([
        array_merge($base, ['contact_id' => 11, 'customer_external_id' => '+5548911110002', 'last_inbound_at' => '2026-12-14 08:00:00']),                                    // só 2 horas
        array_merge($base, ['contact_id' => 13, 'customer_external_id' => '+5548911110003', 'last_inbound_at' => '2026-12-14 03:00:00', 'last_outbound_at' => '2026-12-14 06:00:00']), // respondida
        array_merge($base, ['contact_id' => 13, 'customer_external_id' => '+5548911110004', 'channel_id' => 2, 'last_inbound_at' => '2026-12-13 03:00:00']),                  // Instagram
        array_merge($base, ['contact_id' => null, 'customer_external_id' => '+5548911110005', 'last_inbound_at' => '2026-12-13 03:00:00']),                                   // número desconhecido
        array_merge($base, ['contact_id' => 13, 'customer_external_id' => '+5548911110006', 'status' => 'resolved', 'last_inbound_at' => '2026-12-13 03:00:00']),            // resolvida
        array_merge($base, ['contact_id' => 13, 'customer_external_id' => '+5548911110007', 'is_blocked' => true, 'last_inbound_at' => '2026-12-13 03:00:00']),              // bloqueada
        array_merge($base, ['contact_id' => 12, 'customer_external_id' => '+5548999990000', 'last_inbound_at' => '2026-12-13 03:00:00']),                                    // celular do dono
    ]);

    $c = app(WhatsappSemRespostaFonte::class)->candidatas(eifCtx(98));

    expect(eifChaves($c))->toBe(['whatsapp:'.$atrasada])
        ->and($c[0]->acaoTipo)->toBe('responder_whatsapp')
        ->and($c[0]->objetivo)->toBe('vendas')
        ->and($c[0]->titulo)->toBe('Responder Papelaria Gama no WhatsApp: sem resposta há 5 horas')
        ->and($c[0]->rsEmJogo)->toBe(0.0)
        ->and($c[0]->prazoCurto)->toBeTrue()
        ->and($c[0]->assunto())->toBe('contato:10')
        ->and($c[0]->acaoChave)->toBe('responder_whatsapp:fornecedor')
        ->and($c[0]->explicacao['cliente_id'])->toBeNull()
        ->and($c[0]->explicacao['nao_lidas'])->toBe(2)
        ->and($c[0]->explicacao['canal'])->toBe('Comercial')
        ->and($c[0]->explicacao)->not->toHaveKey('texto');
    expect(config('projectmgmt.motor.acoes_eventos'))->toContain('responder_whatsapp');
});

it('UC-MOTOR-350 · conversa, canal e contato da empresa 99 nunca viram cartão na empresa 98', function () {
    DB::table('channels')->insert([
        ['id' => 1, 'business_id' => 98, 'type' => 'whatsapp_meta', 'label' => 'Comercial'],
        ['id' => 3, 'business_id' => 99, 'type' => 'whatsapp_meta', 'label' => 'Canal da Outra'],
    ]);
    $base = ['status' => 'open', 'is_blocked' => false, 'unread_count' => 1, 'contact_name' => null, 'phone_e164' => null, 'last_outbound_at' => null, 'last_inbound_at' => '2026-12-13 08:00:00'];
    $minha = DB::table('conversations')->insertGetId(array_merge($base, ['business_id' => 98, 'channel_id' => 1, 'contact_id' => 11, 'customer_external_id' => '+5548911110001']));
    DB::table('conversations')->insert([
        array_merge($base, ['business_id' => 99, 'channel_id' => 3, 'contact_id' => 20, 'customer_external_id' => '+5548911110002']),
        array_merge($base, ['business_id' => 98, 'channel_id' => 3, 'contact_id' => 11, 'customer_external_id' => '+5548911110003']), // canal da 99
        array_merge($base, ['business_id' => 98, 'channel_id' => 1, 'contact_id' => 20, 'customer_external_id' => '+5548911110004', 'contact_name' => 'Cliente da Outra']), // contato da 99
    ]);

    $um = app(WhatsappSemRespostaFonte::class)->candidatas(eifCtx(98));
    $dois = app(WhatsappSemRespostaFonte::class)->candidatas(eifCtx(99));

    expect(eifChaves($um))->toBe(['whatsapp:'.$minha])
        ->and(eifTitulos($um))->not->toContain('Cliente da Outra');
    expect($dois)->toHaveCount(1)
        ->and($dois[0]->titulo)->toContain('Cliente da Outra')->not->toContain('Loja Beta');
});

it('UC-MOTOR-351 · WhatsApp: resposta depois da mensagem ou conversa resolvida rende; sem resposta, não; sem o módulo, nada', function () {
    DB::table('channels')->insert(['id' => 1, 'business_id' => 98, 'type' => 'whatsapp_zapi', 'label' => 'Comercial']);
    $base = ['business_id' => 98, 'channel_id' => 1, 'status' => 'open', 'is_blocked' => false, 'unread_count' => 1, 'contact_name' => null, 'phone_e164' => null, 'last_outbound_at' => null, 'last_inbound_at' => '2026-12-14 01:00:00'];
    $a = DB::table('conversations')->insertGetId(array_merge($base, ['contact_id' => 11, 'customer_external_id' => '+5548911110001']));
    $b = DB::table('conversations')->insertGetId(array_merge($base, ['contact_id' => 13, 'customer_external_id' => '+5548911110002']));
    $fonte = app(WhatsappSemRespostaFonte::class);
    $tarefas = [];
    foreach ($fonte->candidatas(eifCtx(98)) as $c) {
        $tarefas[$c->explicacao['conversa_id']] = eifTarefa(98, $c->acaoTipo, $c->explicacao, 0.0);
    }
    expect(array_keys($tarefas))->toEqualCanonicalizing([$a, $b]);
    $depois = CarbonImmutable::parse('2026-12-16');

    expect($fonte->medir(98, $tarefas[$a], $depois))->toMatchArray(['sucesso' => false, 'rs_recuperado' => 0.0]);
    DB::table('conversations')->where('id', $a)->update(['last_outbound_at' => '2026-12-14 11:30:00']);
    DB::table('conversations')->where('id', $b)->update(['status' => 'resolved']);
    expect($fonte->medir(98, $tarefas[$a], $depois)['sucesso'])->toBeTrue()
        ->and($fonte->medir(98, $tarefas[$b], $depois)['sucesso'])->toBeTrue()
        ->and($fonte->medir(99, $tarefas[$a], $depois))->toBeNull();

    eifSemModulos();
    expect($fonte->candidatas(eifCtx(98)))->toBe([])
        ->and($fonte->medir(98, $tarefas[$a], $depois))->toBeNull();

    app()->tag([ConversaSemRespostaSinal::class], SinaisDoModulo::TAG);
    Schema::drop('channels');
    expect($fonte->candidatas(eifCtx(98)))->toBe([]);
});

// ── Vendas · negócio parado no funil ────────────────────────────────────────

it('UC-MOTOR-352 · negócio do funil parado há 14 dias vira "Retomar negócio", com o valor ponderado pela etapa', function () {
    $proposta = DB::table('crm_deals')->insertGetId(['business_id' => 98, 'contact_id' => 11, 'titulo' => 'Fachada ACM', 'stage' => 'proposta', 'valor_estimado' => 10000.00, 'data_fechamento_prevista' => '2026-12-18', 'updated_at' => '2026-11-20 10:00:00']);
    $lead = DB::table('crm_deals')->insertGetId(['business_id' => 98, 'contact_id' => null, 'titulo' => "Banner\nloja nova", 'stage' => 'lead', 'valor_estimado' => 2000.00, 'updated_at' => '2026-11-01 10:00:00']);
    DB::table('crm_deals')->insert([
        ['business_id' => 98, 'contact_id' => 11, 'titulo' => 'Recente', 'stage' => 'negociacao', 'valor_estimado' => 50000.00, 'data_fechamento_prevista' => null, 'updated_at' => '2026-12-10 10:00:00', 'deleted_at' => null],
        ['business_id' => 98, 'contact_id' => 11, 'titulo' => 'Ganho', 'stage' => 'ganho', 'valor_estimado' => 50000.00, 'data_fechamento_prevista' => null, 'updated_at' => '2026-10-10 10:00:00', 'deleted_at' => null],
        ['business_id' => 98, 'contact_id' => 11, 'titulo' => 'Perdido', 'stage' => 'perdido', 'valor_estimado' => 50000.00, 'data_fechamento_prevista' => null, 'updated_at' => '2026-10-10 10:00:00', 'deleted_at' => null],
        ['business_id' => 98, 'contact_id' => 11, 'titulo' => 'Apagado', 'stage' => 'proposta', 'valor_estimado' => 50000.00, 'data_fechamento_prevista' => null, 'updated_at' => '2026-10-10 10:00:00', 'deleted_at' => '2026-11-01 00:00:00'],
    ]);

    $c = app(NegocioParadoFonte::class)->candidatas(eifCtx(98));

    expect(eifChaves($c))->toBe(['negocio:'.$proposta, 'negocio:'.$lead])
        ->and($c[0]->acaoTipo)->toBe('retomar_negocio')
        ->and($c[0]->objetivo)->toBe('vendas')
        ->and($c[0]->rsEmJogo)->toBe(5000.0)
        ->and($c[0]->assunto())->toBe('cliente:11')
        ->and($c[0]->urgencia)->toBe(1.8)
        ->and($c[0]->titulo)->toStartWith('Retomar negócio «Fachada ACM» com Loja Beta: ')->toEndWith(' 10.000,00 parado há 24 dias na etapa proposta')
        ->and($c[0]->explicacao['probabilidade'])->toBe(0.5)
        ->and($c[0]->explicacao['cliente_id'])->toBe(11);
    expect($c[1]->rsEmJogo)->toBe(200.0)
        ->and($c[1]->assunto())->toBe('negocio:'.$lead)
        ->and($c[1]->titulo)->toContain('«Banner loja nova»')->toContain('contato sem cadastro')->toContain('etapa lead')
        ->and($c[1]->urgencia)->toBe(0.9);
});

it('UC-MOTOR-353 · negócio e contato da empresa 99 nunca entram nos cartões da empresa 98', function () {
    $meu = DB::table('crm_deals')->insertGetId(['business_id' => 98, 'contact_id' => 20, 'titulo' => 'Meu negócio', 'stage' => 'qualificacao', 'valor_estimado' => 4000.00, 'updated_at' => '2026-11-01 10:00:00']);
    DB::table('crm_deals')->insert(['business_id' => 99, 'contact_id' => 20, 'titulo' => 'Negócio da Outra', 'stage' => 'negociacao', 'valor_estimado' => 90000.00, 'updated_at' => '2026-11-01 10:00:00']);

    $um = app(NegocioParadoFonte::class)->candidatas(eifCtx(98));

    expect(eifChaves($um))->toBe(['negocio:'.$meu])
        ->and($um[0]->rsEmJogo)->toBe(1000.0)
        ->and($um[0]->assunto())->toBe('negocio:'.$meu)
        ->and(eifTitulos($um))->not->toContain('Cliente da Outra')->not->toContain('Negócio da Outra');
});

it('UC-MOTOR-354 · negócio: ganho ou etapa adiante rende; perdido ou parado, não; sem o CRM, nada', function () {
    $ids = [];
    foreach (['ganha', 'anda', 'perde', 'fica'] as $i => $nome) {
        $ids[$nome] = DB::table('crm_deals')->insertGetId(['business_id' => 98, 'contact_id' => 11, 'titulo' => $nome, 'stage' => 'proposta', 'valor_estimado' => 10000.00 + $i, 'updated_at' => '2026-11-01 10:00:00']);
    }
    $fonte = app(NegocioParadoFonte::class);
    $tarefas = [];
    foreach ($fonte->candidatas(eifCtx(98)) as $c) {
        $tarefas[$c->explicacao['negocio_id']] = eifTarefa(98, $c->acaoTipo, $c->explicacao, $c->rsEmJogo);
    }
    DB::table('crm_deals')->where('id', $ids['ganha'])->update(['stage' => 'ganho', 'valor_estimado' => 12000.00]);
    DB::table('crm_deals')->where('id', $ids['anda'])->update(['stage' => 'negociacao']);
    DB::table('crm_deals')->where('id', $ids['perde'])->update(['stage' => 'perdido']);
    DB::table('crm_deals')->where('id', $ids['fica'])->update(['updated_at' => '2026-12-20 10:00:00']);
    $depois = CarbonImmutable::parse('2026-12-28');

    expect($fonte->medir(98, $tarefas[$ids['ganha']], $depois))->toMatchArray(['sucesso' => true, 'rs_recuperado' => 12000.0])
        ->and($fonte->medir(98, $tarefas[$ids['anda']], $depois))->toMatchArray(['sucesso' => true, 'rs_recuperado' => 2500.25])
        ->and($fonte->medir(98, $tarefas[$ids['perde']], $depois))->toMatchArray(['sucesso' => false, 'rs_recuperado' => 0.0])
        ->and($fonte->medir(98, $tarefas[$ids['fica']], $depois))->toMatchArray(['sucesso' => false, 'rs_recuperado' => 0.0])
        ->and($fonte->medir(99, $tarefas[$ids['ganha']], $depois))->toBeNull();

    eifSemModulos();
    expect($fonte->candidatas(eifCtx(98)))->toBe([])
        ->and($fonte->medir(98, $tarefas[$ids['ganha']], $depois))->toBeNull();
});

// ── Entrega · pedido de compra atrasado ─────────────────────────────────────

it('UC-MOTOR-355 · pedido de compra com a data prometida para trás e item faltando vira "Cobrar fornecedor"', function () {
    DB::table('products')->insert([['id' => 501, 'business_id' => 98, 'name' => 'Lona 440g'], ['id' => 502, 'business_id' => 98, 'name' => 'Tinta solvente']]);
    $atrasado = eifTransacao(98, 'purchase_order', 'ordered', 10, 0, '2026-12-01 10:00:00', ['ref_no' => 'PO-0012', 'delivery_date' => '2026-12-10 00:00:00']);
    $parcial = eifTransacao(98, 'purchase_order', 'partial', 10, 0, '2026-12-01 10:00:00', ['ref_no' => 'PO-0013', 'delivery_date' => '2026-12-13 00:00:00']);
    $hoje = eifTransacao(98, 'purchase_order', 'ordered', 10, 0, '2026-12-01 10:00:00', ['ref_no' => 'PO-0014', 'delivery_date' => '2026-12-14 00:00:00']);
    $completo = eifTransacao(98, 'purchase_order', 'completed', 10, 0, '2026-12-01 10:00:00', ['ref_no' => 'PO-0015', 'delivery_date' => '2026-12-01 00:00:00']);
    $recebido = eifTransacao(98, 'purchase_order', 'ordered', 10, 0, '2026-12-01 10:00:00', ['ref_no' => 'PO-0016', 'delivery_date' => '2026-12-01 00:00:00']);
    $compra = eifTransacao(98, 'purchase', 'ordered', 10, 0, '2026-12-01 10:00:00', ['ref_no' => 'C-1', 'delivery_date' => '2026-12-01 00:00:00']);
    DB::table('purchase_lines')->insert([
        ['transaction_id' => $atrasado, 'product_id' => 501, 'quantity' => 10, 'po_quantity_purchased' => 4, 'purchase_price' => 45, 'purchase_price_inc_tax' => 50],
        ['transaction_id' => $atrasado, 'product_id' => 502, 'quantity' => 5, 'po_quantity_purchased' => 5, 'purchase_price' => 10, 'purchase_price_inc_tax' => 12],
        ['transaction_id' => $parcial, 'product_id' => 502, 'quantity' => 2, 'po_quantity_purchased' => 0, 'purchase_price' => 100, 'purchase_price_inc_tax' => 0],
        ['transaction_id' => $hoje, 'product_id' => 501, 'quantity' => 1, 'po_quantity_purchased' => 0, 'purchase_price' => 1, 'purchase_price_inc_tax' => 1],
        ['transaction_id' => $completo, 'product_id' => 501, 'quantity' => 1, 'po_quantity_purchased' => 0, 'purchase_price' => 1, 'purchase_price_inc_tax' => 1],
        ['transaction_id' => $recebido, 'product_id' => 501, 'quantity' => 3, 'po_quantity_purchased' => 3, 'purchase_price' => 1, 'purchase_price_inc_tax' => 1],
        ['transaction_id' => $compra, 'product_id' => 501, 'quantity' => 3, 'po_quantity_purchased' => 0, 'purchase_price' => 1, 'purchase_price_inc_tax' => 1],
    ]);

    $ctx = eifCtx(98);
    $c = app(CompraAtrasadaFonte::class)->candidatas($ctx);

    expect(eifChaves($c))->toBe(['pedido_compra:'.$atrasado, 'pedido_compra:'.$parcial])
        ->and($c[0]->acaoTipo)->toBe('cobrar_fornecedor_atraso')
        ->and($c[0]->objetivo)->toBe('entrega')
        ->and($c[0]->rsEmJogo)->toBe(300.0)
        ->and($c[0]->assunto())->toBe('fornecedor:10')
        ->and($c[0]->urgencia)->toBe(1.5)
        ->and($c[0]->titulo)->toStartWith('Cobrar Papelaria Gama: pedido de compra PO-0012 atrasado 4 dias, ')->toEndWith(' 300,00 ainda por entregar')
        ->and($c[0]->explicacao['itens'])->toBe([['produto' => 'Lona 440g', 'falta' => 6.0, 'valor' => 300.0]])
        ->and($c[0]->explicacao['fornecedor_id'])->toBe(10);
    expect($c[1]->rsEmJogo)->toBe(200.0)
        ->and($c[1]->urgencia)->toBe(1.2)
        ->and($c[1]->titulo)->toContain('atrasado 1 dia,');
    expect($ctx->sinal('compras_atrasadas')['valor'])->toBe(2.0);
});

it('UC-MOTOR-356 · pedido, fornecedor e produto da empresa 99 nunca entram no cartão da empresa 98', function () {
    DB::table('products')->insert([['id' => 501, 'business_id' => 99, 'name' => 'Produto da Outra']]);
    $meu = eifTransacao(98, 'purchase_order', 'ordered', 20, 0, null, ['ref_no' => 'PO-1', 'delivery_date' => '2026-12-01 00:00:00']);
    $alheio = eifTransacao(99, 'purchase_order', 'ordered', 20, 0, null, ['ref_no' => 'PO-OUTRA', 'delivery_date' => '2026-12-01 00:00:00']);
    DB::table('purchase_lines')->insert([
        ['transaction_id' => $meu, 'product_id' => 501, 'quantity' => 1, 'po_quantity_purchased' => 0, 'purchase_price' => 80, 'purchase_price_inc_tax' => 80],
        ['transaction_id' => $alheio, 'product_id' => 501, 'quantity' => 100, 'po_quantity_purchased' => 0, 'purchase_price' => 80, 'purchase_price_inc_tax' => 80],
    ]);

    $um = app(CompraAtrasadaFonte::class)->candidatas(eifCtx(98));

    expect(eifChaves($um))->toBe(['pedido_compra:'.$meu])
        ->and($um[0]->rsEmJogo)->toBe(80.0)
        ->and($um[0]->assunto())->toBe('pedido_compra:'.$meu)
        ->and($um[0]->titulo)->toContain('fornecedor sem cadastro')->not->toContain('Cliente da Outra')->not->toContain('PO-OUTRA')
        ->and($um[0]->explicacao['itens'][0]['produto'])->toBe('produto #501');
});

it('UC-MOTOR-357 · pedido de compra: chegar inteiro rende; chegar em parte não; sem as linhas do pedido, nada', function () {
    $pedido = eifTransacao(98, 'purchase_order', 'ordered', 10, 0, null, ['ref_no' => 'PO-1', 'delivery_date' => '2026-12-10 00:00:00']);
    $linha = DB::table('purchase_lines')->insertGetId(['transaction_id' => $pedido, 'product_id' => 501, 'quantity' => 10, 'po_quantity_purchased' => 4, 'purchase_price' => 50, 'purchase_price_inc_tax' => 50]);
    $fonte = app(CompraAtrasadaFonte::class);
    $c = $fonte->candidatas(eifCtx(98));
    $tarefa = eifTarefa(98, $c[0]->acaoTipo, $c[0]->explicacao, $c[0]->rsEmJogo);
    $depois = CarbonImmutable::parse('2026-12-21');

    DB::table('purchase_lines')->where('id', $linha)->update(['po_quantity_purchased' => 6]);
    expect($fonte->medir(98, $tarefa, $depois))->toMatchArray(['sucesso' => false, 'rs_recuperado' => 100.0]);

    DB::table('purchase_lines')->where('id', $linha)->update(['po_quantity_purchased' => 10]);
    DB::table('transactions')->where('id', $pedido)->update(['status' => 'completed']);
    expect($fonte->medir(98, $tarefa, $depois))->toMatchArray(['sucesso' => true, 'rs_recuperado' => 300.0])
        ->and($fonte->medir(99, $tarefa, $depois))->toBeNull();

    Schema::drop('purchase_lines');
    expect($fonte->candidatas(eifCtx(98)))->toBe([]);
});

// ── Conflitos e catálogo ────────────────────────────────────────────────────

it('UC-MOTOR-358 · não retomar negócio com quem está sendo cobrado ou acabou de dar nota baixa', function () {
    $venda = eifTransacao(98, 'sell', 'final', 11, 1000.00, '2026-12-05 10:00:00', ['invoice_no' => 'V-1']);
    DB::table('transaction_satisfaction_surveys')->insert(['business_id' => 98, 'transaction_id' => $venda, 'contact_id' => 11, 'entregue_em' => null, 'nota' => 1, 'respondido_em' => '2026-12-13 09:00:00', 'atendimento_schedule_id' => null]);
    DB::table('crm_deals')->insert([
        ['business_id' => 98, 'contact_id' => 11, 'titulo' => 'Com a Loja Beta', 'stage' => 'proposta', 'valor_estimado' => 8000.00, 'updated_at' => '2026-11-01 10:00:00', 'data_fechamento_prevista' => null],
        ['business_id' => 98, 'contact_id' => 13, 'titulo' => 'Com a Gráfica Alfa', 'stage' => 'proposta', 'valor_estimado' => 8000.00, 'updated_at' => '2026-11-01 10:00:00', 'data_fechamento_prevista' => null],
    ]);
    $conflitos = (array) config('projectmgmt.motor.conflitos');
    $ctx = eifCtx(98);
    $todas = array_merge(app(ClienteInsatisfeitoFonte::class)->candidatas($ctx), app(NegocioParadoFonte::class)->candidatas($ctx));

    [$ficam, $caidas] = Regras::resolverConflitos($todas, $conflitos);

    expect($conflitos['retomar_negocio'])->toBe(['cobrar_cliente', 'atender_cliente_insatisfeito'])
        ->and(array_map(fn (Candidata $c) => $c->acaoTipo.'|'.$c->assunto(), $ficam))->toBe(['atender_cliente_insatisfeito|cliente:11', 'retomar_negocio|cliente:13'])
        ->and($caidas)->toBe([['acao' => 'retomar_negocio', 'assunto' => 'cliente:11', 'por' => 'atender_cliente_insatisfeito']]);

    // Cobrança aberta para a Gráfica Alfa derruba a retomada do negócio dela.
    $cobranca = new Candidata('caixa', 'cobrar_cliente', 'cobrar_cliente:1-30', 'cliente:13', 'Cobrar Gráfica Alfa', 900.0, 1.0, 3, 0.1);
    [$ficam] = Regras::resolverConflitos(array_merge($ficam, [$cobranca]), $conflitos);
    expect(array_map(fn (Candidata $c) => $c->acaoTipo, $ficam))->not->toContain('retomar_negocio');
});

it('UC-MOTOR-359 · as seis fontes estão no catálogo, os sinais vêm dos módulos donos e nenhuma fonte manda nada', function () {
    $fontes = (array) config('projectmgmt.motor.fontes');
    $esperadas = [
        ContaAPagarSemSaldoFonte::class => ['caixa', 'pagar_conta_vencendo'],
        ExtratoSemConciliarFonte::class => ['caixa', 'conciliar_extrato'],
        ClienteInsatisfeitoFonte::class => ['vendas', 'atender_cliente_insatisfeito'],
        WhatsappSemRespostaFonte::class => ['vendas', 'responder_whatsapp'],
        NegocioParadoFonte::class       => ['vendas', 'retomar_negocio'],
        CompraAtrasadaFonte::class      => ['entrega', 'cobrar_fornecedor_atraso'],
    ];
    foreach ($esperadas as $classe => [$objetivo, $acao]) {
        $fonte = app($classe);
        expect($fontes)->toContain($classe)
            ->and($fonte->objetivo())->toBe($objetivo)
            ->and($fonte->acaoTipo())->toBe($acao)
            ->and(RelatorioMensal::ROTULOS)->toHaveKey($acao)
            ->and(ExecutorDeAcoes::ACOES)->not->toHaveKey($acao); // só revisa: aprovar não executa nada
    }

    $leitor = app(LeitorDeSinais::class);
    expect($leitor->porNome('contas_a_pagar_sem_saldo'))->toBeInstanceOf(ContasAPagarSemSaldoSinal::class)
        ->and($leitor->porNome('extrato_sem_conciliar'))->toBeInstanceOf(ExtratoSemConciliarSinal::class)
        ->and($leitor->porNome('whatsapp_sem_resposta'))->toBeInstanceOf(ConversaSemRespostaSinal::class)
        ->and($leitor->porNome('negocio_parado'))->toBeInstanceOf(NegocioParadoSinal::class);

    // A Forja não lê as tabelas dos módulos donos: os fatos chegam pelo contrato.
    foreach (['ContaAPagarSemSaldo', 'ExtratoSemConciliar', 'WhatsappSemResposta', 'NegocioParado'] as $nome) {
        $src = (string) file_get_contents(base_path("Modules/Forja/Services/Motor/Fontes/{$nome}Fonte.php"));
        expect(preg_match("/DB::table\\('(fin_|crm_|conversations|channels|whatsapp_)/", $src))->toBe(0, "{$nome}Fonte lê tabela de outro módulo")
            ->and(preg_match('/use Modules\\\\(Financeiro|Crm|Whatsapp)\\\\/', $src))->toBe(0, "{$nome}Fonte importa o módulo dono");
    }
});
