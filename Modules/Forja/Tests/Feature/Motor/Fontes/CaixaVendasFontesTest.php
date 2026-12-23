<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\ClienteParadoFonte;
use Modules\Forja\Services\Motor\Fontes\FuroDeCaixaFonte;
use Modules\Forja\Services\Motor\Fontes\OrcamentoParadoFonte;
use Modules\Forja\Services\Motor\Fontes\TituloGrandeVencendoFonte;
use Modules\Forja\Services\Motor\Fontes\VendasAbaixoDaMetaFonte;

uses(Tests\TestCase::class);

/**
 * Fontes de Caixa e Vendas do motor de decisão (ADR 0496): título grande vencendo,
 * furo de caixa, orçamento parado, cliente parado e vendas abaixo da meta.
 *
 * Para cada fonte: um caso em que ela propõe o que deve, e um caso entre empresas em que
 * dado da empresa 2 nunca aparece na empresa 1 (ADR 0093 Tier 0) — inclusive com ids
 * repetidos de cliente/venda entre as duas. Empresas 1 e 2 apenas (nunca a 4, produção).
 * Era-sqlite: tabelas de origem sintéticas com só as colunas lidas; as do motor pelas
 * migrations; só roda no sqlite :memory:. Hoje fixo: 2026-12-12.
 */
/** @return list<string> tabelas de origem sintéticas deste arquivo */
function cvfTabelas(): array
{
    return [
        'fin_titulos', 'fin_contas_bancarias', 'contacts', 'transactions', 'sale_process_stages',
        'sale_stage_history', 'comvis_orcamentos', 'comvis_os', 'jana_metas', 'jana_meta_periodos',
    ];
}

/** @return list<object> */
function cvfMigrations(): array
{
    return [
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_100000_create_forja_motor_tables.php'),
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_200000_motor_fase2_objetivos_e_resumo.php'),
    ];
}

function cvfDerrubar(): void
{
    [$fase1, $fase2] = cvfMigrations();
    $fase2->down();
    $fase1->down();
    foreach (cvfTabelas() as $t) {
        Schema::dropIfExists($t);
    }
}

function cvfMontar(): void
{
    cvfDerrubar();
    Schema::create('fin_titulos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('tipo');
        $t->string('status');
        $t->unsignedInteger('cliente_id')->nullable();
        $t->string('cliente_descricao')->nullable();
        $t->decimal('valor_aberto', 14, 2)->default(0);
        $t->date('vencimento');
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('fin_contas_bancarias', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->decimal('saldo_cached', 15, 2)->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('contacts', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->boolean('is_default')->default(false);
    });
    Schema::create('transactions', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('type');
        $t->string('status');
        $t->string('sub_status')->nullable();
        $t->unsignedInteger('contact_id')->nullable();
        $t->string('invoice_no')->nullable();
        $t->decimal('final_total', 14, 2)->default(0);
        $t->dateTime('transaction_date')->nullable();
        $t->unsignedBigInteger('current_stage_id')->nullable();
        $t->timestamp('cancelled_at')->nullable();
        $t->timestamp('created_at')->nullable();
    });
    Schema::create('sale_process_stages', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedBigInteger('process_id');
        $t->string('key');
    });
    Schema::create('sale_stage_history', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('transaction_id');
        $t->unsignedBigInteger('to_stage_id')->nullable();
        $t->timestamp('executed_at')->nullable();
    });
    Schema::create('comvis_orcamentos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('numero');
        $t->unsignedBigInteger('contato_id')->nullable();
        $t->string('status');
        $t->decimal('total', 15, 2)->default(0);
        $t->date('data_validade')->nullable();
        $t->timestamp('deleted_at')->nullable();
        $t->timestamp('updated_at')->nullable();
    });
    Schema::create('comvis_os', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('orcamento_id')->nullable();
    });
    Schema::create('jana_metas', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id')->nullable();
        $t->string('slug');
        $t->string('nome');
        $t->string('unidade')->default('R$');
        $t->boolean('ativo')->default(true);
    });
    Schema::create('jana_meta_periodos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedBigInteger('meta_id');
        $t->string('tipo_periodo')->default('mes');
        $t->date('data_ini');
        $t->date('data_fim');
        $t->decimal('valor_alvo', 15, 2);
    });
    foreach (cvfMigrations() as $m) {
        $m->up();
    }
}

/** @param  array<string, mixed>  $cfg */
function cvfCtx(int $biz, float $fat30 = 50000.0, array $cfg = []): ContextoDoCiclo
{
    return new ContextoDoCiclo($biz, CarbonImmutable::parse('2026-12-12'), array_merge((array) config('projectmgmt.motor', []), $cfg), null, $fat30);
}

function cvfTitulo(int $biz, ?int $clienteId, float $valor, string $vencimento, string $tipo = 'receber'): int
{
    return (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $biz, 'tipo' => $tipo, 'status' => 'aberto', 'cliente_id' => $clienteId,
        'valor_aberto' => $valor, 'vencimento' => $vencimento,
    ]);
}

/** @param  array<string, mixed>  $extra */
function cvfVenda(int $biz, ?int $contato, float $total, string $data, array $extra = []): int
{
    return (int) DB::table('transactions')->insertGetId(array_merge([
        'business_id' => $biz, 'type' => 'sell', 'status' => 'final', 'contact_id' => $contato,
        'final_total' => $total, 'transaction_date' => $data, 'created_at' => $data,
    ], $extra));
}

/**
 * @param  list<Candidata>  $lista
 * @return list<string>
 */
function cvfChaves(array $lista): array
{
    return array_map(fn (Candidata $c) => $c->chave, $lista);
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-12 05:30:00'));
    cvfMontar();

    // Ids de cliente repetidos de propósito: o 10 só existe na empresa 1; o 20 só na 2.
    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 1, 'name' => 'Gráfica Alfa', 'is_default' => false],
        ['id' => 11, 'business_id' => 1, 'name' => 'Loja Beta', 'is_default' => false],
        ['id' => 12, 'business_id' => 1, 'name' => 'Cliente Balcão', 'is_default' => true],
        ['id' => 13, 'business_id' => 1, 'name' => 'Papelaria Gama', 'is_default' => false],
        ['id' => 20, 'business_id' => 2, 'name' => 'Cliente da Outra', 'is_default' => false],
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') !== 'sqlite') {
        return;
    }
    cvfDerrubar();
});

// ── Caixa · título grande vencendo ─────────────────────────────────────────

it('UC-MOTOR-10 · título grande vencendo em até 3 dias vira lembrete por cliente, só acima do limiar', function () {
    $a = cvfTitulo(1, 10, 2500.00, '2026-12-13');
    $b = cvfTitulo(1, 10, 800.00, '2026-12-15');
    cvfTitulo(1, 11, 500.00, '2026-12-14');   // abaixo do limiar (2 mil reais)
    cvfTitulo(1, 10, 9000.00, '2026-12-20');  // fora da janela de 3 dias
    cvfTitulo(1, 10, 4000.00, '2026-12-01');  // vencido: é da cobrança, não daqui

    $c = app(TituloGrandeVencendoFonte::class)->candidatas(cvfCtx(1, 50000.0));

    expect(cvfChaves($c))->toBe(['cliente:10']);
    expect($c[0]->acaoTipo)->toBe('lembrar_titulo_grande');
    expect($c[0]->rsEmJogo)->toBe(3300.0);
    expect($c[0]->prazoCurto)->toBeTrue();
    expect($c[0]->assunto())->toBe('cliente:10');
    expect($c[0]->titulo)->toContain('Gráfica Alfa')->toContain('3.300,00')->toContain('amanhã');
    expect(array_map('intval', array_keys($c[0]->explicacao['titulos'])))->toBe([$a, $b]);
    expect($c[0]->explicacao['limiar'])->toBe(2000.0);
    expect($c[0]->urgencia)->toBeGreaterThanOrEqual(0.5)->toBeLessThanOrEqual(3.0);
});

it('UC-MOTOR-11 · título grande da empresa 2 nunca entra no lembrete da empresa 1', function () {
    cvfTitulo(1, 10, 2500.00, '2026-12-13');
    cvfTitulo(2, 20, 50000.00, '2026-12-13');
    $alheio = cvfTitulo(2, 10, 7000.00, '2026-12-13'); // mesmo id de cliente, outra empresa

    $um = app(TituloGrandeVencendoFonte::class)->candidatas(cvfCtx(1, 50000.0));
    $dois = app(TituloGrandeVencendoFonte::class)->candidatas(cvfCtx(2, 50000.0));

    expect(cvfChaves($um))->toBe(['cliente:10']);
    expect($um[0]->rsEmJogo)->toBe(2500.0);
    expect(array_key_exists($alheio, $um[0]->explicacao['titulos']))->toBeFalse();
    expect(implode(' ', array_map(fn ($x) => $x->titulo, $um)))->not->toContain('Cliente da Outra');
    // Na empresa 2 o cliente 10 não tem cadastro: nunca pega o nome da empresa 1.
    expect(implode(' ', array_map(fn ($x) => $x->titulo, $dois)))->not->toContain('Gráfica Alfa');
});

// ── Caixa · furo de caixa ───────────────────────────────────────────────────

it('UC-MOTOR-12 · projeção de 30 dias com saldo negativo vira uma revisão de caixa da empresa', function () {
    DB::table('fin_contas_bancarias')->insert([
        ['business_id' => 1, 'saldo_cached' => 1000.00, 'deleted_at' => null],
        ['business_id' => 1, 'saldo_cached' => 100000.00, 'deleted_at' => '2026-11-01 00:00:00'], // conta apagada
    ]);
    $pagar = cvfTitulo(1, null, 4000.00, '2026-12-15', 'pagar');
    cvfTitulo(1, 10, 500.00, '2026-12-20');
    cvfTitulo(1, null, 99999.00, '2027-02-01', 'pagar'); // além de 30 dias

    $ctx = cvfCtx(1);
    $c = app(FuroDeCaixaFonte::class)->candidatas($ctx);

    expect(cvfChaves($c))->toBe(['empresa']);
    expect($c[0]->acaoTipo)->toBe('revisar_furo_caixa');
    expect($c[0]->semControle)->toBeTrue(); // UC-MOTOR-528
    expect($c[0]->rsEmJogo)->toBe(3000.0);
    expect($c[0]->titulo)->toContain('3.000,00')->toContain('15/12');
    expect($c[0]->explicacao['saldo_inicial'])->toBe(1000.0);
    expect($c[0]->explicacao['pior_dia'])->toBe('2026-12-15');
    expect(array_map('intval', array_keys($c[0]->explicacao['maiores_pagar'])))->toBe([$pagar]);
    expect($c[0]->urgencia)->toBe(2.0);
    expect($ctx->sinal('furo_caixa_30d')['valor'])->toBe(3000.0);
});

it('UC-MOTOR-13 · saldo e títulos da empresa 2 não mexem na projeção da empresa 1', function () {
    DB::table('fin_contas_bancarias')->insert([
        ['business_id' => 1, 'saldo_cached' => 1000.00, 'deleted_at' => null],
        ['business_id' => 2, 'saldo_cached' => 1000000.00, 'deleted_at' => null],
    ]);
    cvfTitulo(1, null, 4000.00, '2026-12-15', 'pagar');
    cvfTitulo(2, 20, 1000000.00, '2026-12-14');

    $um = app(FuroDeCaixaFonte::class)->candidatas(cvfCtx(1));
    $dois = app(FuroDeCaixaFonte::class)->candidatas(cvfCtx(2));

    expect($um)->toHaveCount(1);
    expect($um[0]->rsEmJogo)->toBe(3000.0);
    expect($um[0]->explicacao['contas'])->toHaveCount(1);
    expect($dois)->toBe([]); // o a pagar da empresa 1 não fura o caixa da 2
});

// ── Vendas · orçamento parado ───────────────────────────────────────────────

it('UC-MOTOR-14 · orçamento enviado sem resposta há 3 dias ou mais vira lembrete (venda e gráfica)', function () {
    DB::table('sale_process_stages')->insert([
        ['id' => 1, 'process_id' => 1, 'key' => 'quote_sent'],
        ['id' => 2, 'process_id' => 1, 'key' => 'quote_draft'],
    ]);
    $base = ['status' => 'draft', 'sub_status' => 'quotation'];
    $parado = cvfVenda(1, 10, 4200.00, '2026-12-01 09:00:00', $base + ['invoice_no' => 'ORC-501', 'current_stage_id' => 1]);
    $recente = cvfVenda(1, 10, 900.00, '2026-12-01 09:00:00', $base + ['invoice_no' => 'ORC-502', 'current_stage_id' => 1]);
    cvfVenda(1, 10, 700.00, '2026-11-01 09:00:00', $base + ['invoice_no' => 'ORC-503', 'current_stage_id' => 2]); // rascunho: não foi enviado
    DB::table('sale_stage_history')->insert([
        ['business_id' => 1, 'transaction_id' => $parado, 'to_stage_id' => 1, 'executed_at' => '2026-12-05 10:00:00'],
        ['business_id' => 1, 'transaction_id' => $recente, 'to_stage_id' => 1, 'executed_at' => '2026-12-11 10:00:00'],
    ]);
    DB::table('comvis_orcamentos')->insert([
        ['id' => 701, 'business_id' => 1, 'numero' => 'ORC-2026-00701', 'contato_id' => 11, 'status' => 'enviado', 'total' => 1800.00, 'data_validade' => '2026-12-31', 'updated_at' => '2026-12-02 08:00:00'],
        ['id' => 702, 'business_id' => 1, 'numero' => 'ORC-2026-00702', 'contato_id' => 11, 'status' => 'enviado', 'total' => 5000.00, 'data_validade' => null, 'updated_at' => '2026-12-01 08:00:00'],
        ['id' => 703, 'business_id' => 1, 'numero' => 'ORC-2026-00703', 'contato_id' => 11, 'status' => 'enviado', 'total' => 3000.00, 'data_validade' => '2026-12-10', 'updated_at' => '2026-12-01 08:00:00'],
        ['id' => 704, 'business_id' => 1, 'numero' => 'ORC-2026-00704', 'contato_id' => 11, 'status' => 'aprovado', 'total' => 3000.00, 'data_validade' => null, 'updated_at' => '2026-12-01 08:00:00'],
    ]);
    DB::table('comvis_os')->insert(['business_id' => 1, 'orcamento_id' => 702]); // já virou OS

    $c = app(OrcamentoParadoFonte::class)->candidatas(cvfCtx(1));

    expect(cvfChaves($c))->toBe(['orcamento_venda:'.$parado, 'orcamento:701']);
    expect($c[0]->rsEmJogo)->toBe(4200.0);
    expect($c[0]->explicacao['dias_parado'])->toBe(7);
    expect($c[0]->titulo)->toContain('ORC-501')->toContain('Gráfica Alfa')->toContain('4.200,00');
    expect($c[1]->assunto())->toBe('orcamento:701'); // mesmo assunto da revisão de margem
    expect($c[1]->titulo)->toContain('Loja Beta')->toContain('1.800,00');
    expect($c[1]->explicacao['origem'])->toBe('grafica');
});

it('UC-MOTOR-15 · orçamento e histórico da empresa 2 nunca aparecem nem mudam a conta da empresa 1', function () {
    DB::table('sale_process_stages')->insert(['id' => 1, 'process_id' => 1, 'key' => 'quote_sent']);
    $base = ['status' => 'draft', 'sub_status' => 'quotation', 'current_stage_id' => 1];
    $doUm = cvfVenda(1, 10, 4200.00, '2026-12-01 09:00:00', $base + ['invoice_no' => 'ORC-501']);
    $doDois = cvfVenda(2, 20, 99999.00, '2026-10-01 09:00:00', $base + ['invoice_no' => 'ORC-OUTRA']);
    DB::table('sale_stage_history')->insert([
        ['business_id' => 1, 'transaction_id' => $doUm, 'to_stage_id' => 1, 'executed_at' => '2026-12-05 10:00:00'],
        // linha forjada da empresa 2 apontando para a venda da 1: não pode tornar o orçamento "recente"
        ['business_id' => 2, 'transaction_id' => $doUm, 'to_stage_id' => 1, 'executed_at' => '2026-12-11 10:00:00'],
    ]);
    DB::table('comvis_orcamentos')->insert([
        ['id' => 801, 'business_id' => 2, 'numero' => 'ORC-2026-00801', 'contato_id' => 20, 'status' => 'enviado', 'total' => 8000.00, 'data_validade' => null, 'updated_at' => '2026-11-01 08:00:00'],
    ]);

    $um = app(OrcamentoParadoFonte::class)->candidatas(cvfCtx(1));

    expect(cvfChaves($um))->toBe(['orcamento_venda:'.$doUm]);
    expect($um[0]->explicacao['dias_parado'])->toBe(7);
    expect(cvfChaves($um))->not->toContain('orcamento_venda:'.$doDois)->not->toContain('orcamento:801');
    expect(implode(' ', array_map(fn ($x) => $x->titulo, $um)))->not->toContain('Cliente da Outra');
});

// ── Vendas · cliente parado ─────────────────────────────────────────────────

it('UC-MOTOR-16 · cliente que comprava e parou há mais de 180 dias vira reativação, pelo ticket médio, top N', function () {
    cvfVenda(1, 10, 1000.00, '2026-03-01 10:00:00');
    $ultima = cvfVenda(1, 10, 3000.00, '2026-04-01 10:00:00');
    cvfVenda(1, 10, 8000.00, '2026-11-20 10:00:00', ['cancelled_at' => '2026-11-21 10:00:00']); // cancelada: não conta
    cvfVenda(1, 10, 6000.00, '2026-12-01 10:00:00', ['status' => 'draft']);                    // rascunho: não conta
    cvfVenda(1, 11, 900.00, '2025-01-01 10:00:00');
    cvfVenda(1, 11, 500.00, '2026-11-01 10:00:00');   // ativo: fora
    cvfVenda(1, 12, 10000.00, '2025-01-01 10:00:00'); // balcão: fora
    cvfVenda(1, 13, 5000.00, '2023-12-01 10:00:00');  // antes dos 12 meses da base: fora do ticket
    cvfVenda(1, 13, 600.00, '2024-03-10 10:00:00');
    cvfVenda(1, 13, 400.00, '2025-02-10 10:00:00');

    $c = app(ClienteParadoFonte::class)->candidatas(cvfCtx(1));

    expect(cvfChaves($c))->toBe(['cliente:10', 'cliente:13']);
    expect($c[0]->acaoTipo)->toBe('reativar_cliente');
    expect($c[0]->rsEmJogo)->toBe(2000.0);
    expect($c[0]->explicacao['ultima_venda_id'])->toBe($ultima);
    expect($c[0]->explicacao['dias_sem_comprar'])->toBe(255);
    expect($c[0]->titulo)->toContain('Gráfica Alfa')->toContain('2.000,00');
    expect($c[1]->rsEmJogo)->toBe(500.0);

    $top1 = app(ClienteParadoFonte::class)->candidatas(cvfCtx(1, 50000.0, ['reativar_top_n' => 1]));
    expect(cvfChaves($top1))->toBe(['cliente:10']);
});

it('UC-MOTOR-17 · venda da empresa 2 nunca reativa nem esconde cliente da empresa 1', function () {
    cvfVenda(1, 10, 3000.00, '2026-04-01 10:00:00');
    cvfVenda(2, 10, 7000.00, '2026-12-01 10:00:00');  // mesmo contact_id, outra empresa: não torna o 10 ativo
    cvfVenda(2, 20, 50000.00, '2025-01-01 10:00:00'); // parado da empresa 2

    $um = app(ClienteParadoFonte::class)->candidatas(cvfCtx(1));

    expect(cvfChaves($um))->toBe(['cliente:10']);
    expect($um[0]->rsEmJogo)->toBe(3000.0);
    expect(implode(' ', array_map(fn ($x) => $x->titulo, $um)))->not->toContain('Cliente da Outra');
});

// ── Vendas · abaixo da meta ─────────────────────────────────────────────────

it('UC-MOTOR-18 · faturamento do mês no vermelho contra a meta vira uma revisão de vendas', function () {
    DB::table('jana_metas')->insert(['id' => 1, 'business_id' => 1, 'slug' => 'faturamento_mensal', 'nome' => 'Faturamento mensal', 'unidade' => 'R$', 'ativo' => true]);
    DB::table('jana_meta_periodos')->insert(['meta_id' => 1, 'tipo_periodo' => 'mes', 'data_ini' => '2026-12-01', 'data_fim' => '2026-12-31', 'valor_alvo' => 31000.00]);
    cvfVenda(1, 10, 3000.00, '2026-12-03 10:00:00');
    cvfVenda(1, 11, 2000.00, '2026-12-10 10:00:00');
    cvfVenda(1, 11, 10000.00, '2026-12-12 04:00:00'); // hoje: o dia ainda não fechou

    $ctx = cvfCtx(1);
    $c = app(VendasAbaixoDaMetaFonte::class)->candidatas($ctx);

    expect(cvfChaves($c))->toBe(['empresa']);
    expect($c[0]->acaoTipo)->toBe('revisar_vendas_mes');
    expect($c[0]->semControle)->toBeTrue(); // UC-MOTOR-528
    expect($c[0]->explicacao['regua'])->toBe('meta');
    expect($c[0]->explicacao['esperado'])->toBe(11000.0); // 31 mil × 11/31 dias
    expect($c[0]->explicacao['farol'])->toBe('vermelho');
    expect($c[0]->rsEmJogo)->toBe(6000.0);
    expect($c[0]->titulo)->toContain('5.000,00')->toContain('11.000,00');
    expect($ctx->sinal('vendas_mes')['valor'])->toBe(5000.0);
});

it('UC-MOTOR-19 · meta e vendas da empresa 2 nunca entram na régua da empresa 1 (sem meta: média de 3 meses)', function () {
    DB::table('jana_metas')->insert(['id' => 2, 'business_id' => 2, 'slug' => 'faturamento_mensal', 'nome' => 'Faturamento mensal', 'unidade' => 'R$', 'ativo' => true]);
    DB::table('jana_meta_periodos')->insert(['meta_id' => 2, 'tipo_periodo' => 'mes', 'data_ini' => '2026-12-01', 'data_fim' => '2026-12-31', 'valor_alvo' => 9000000.00]);
    foreach (['2026-09-05', '2026-10-05', '2026-11-05'] as $d) {
        cvfVenda(1, 10, 9000.00, $d.' 10:00:00');
    }
    cvfVenda(1, 10, 3000.00, '2026-12-05 10:00:00');
    cvfVenda(2, 20, 500000.00, '2026-12-05 10:00:00');
    cvfVenda(2, 20, 500000.00, '2026-11-05 10:00:00');

    $um = app(VendasAbaixoDaMetaFonte::class)->candidatas(cvfCtx(1));

    expect($um)->toHaveCount(1);
    expect($um[0]->explicacao['regua'])->toBe('media_3_meses');
    expect($um[0]->explicacao['meta_id'])->toBeNull();
    expect($um[0]->explicacao['realizado'])->toBe(3000.0);
    expect($um[0]->explicacao['esperado'])->toBe(9000.0);
    expect($um[0]->rsEmJogo)->toBe(6000.0);
});
