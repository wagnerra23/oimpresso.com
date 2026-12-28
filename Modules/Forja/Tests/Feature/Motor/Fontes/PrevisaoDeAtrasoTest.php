<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\Coletores\TitulosVencidosColetor;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\AtrasoPrevistoFonte;
use Modules\Forja\Services\Motor\Fontes\CobrancaVencidosFonte;
use Modules\Forja\Services\Motor\Fontes\TituloGrandeVencendoFonte;
use Modules\Forja\Services\Motor\PrevisaoDeAtraso;
use Modules\Forja\Services\Motor\Regras;

uses(Tests\TestCase::class);

/**
 * Previsão de atraso por cliente (PrevisaoDeAtraso) e a fonte preventiva
 * "lembrar antes do vencimento" (AtrasoPrevistoFonte) do motor de decisão (ADR 0496).
 *
 * Regra pura, sem IA: (atrasados + k · p_empresa) ÷ (n + k), k = 4; menos de 3 títulos
 * pagos = sem histórico, vale a média da empresa. Empresas 1 e 2 apenas (nunca a 4,
 * produção), com o mesmo id de cliente nas duas de propósito (ADR 0093 Tier 0).
 * Tabelas de origem sintéticas com só as colunas lidas; só roda no sqlite :memory:.
 * Hoje fixo: 2026-12-12.
 */
function pdaHoje(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-12');
}

function pdaDerrubar(): void
{
    foreach (['fin_titulo_baixas', 'fin_titulos', 'contacts'] as $t) {
        Schema::dropIfExists($t);
    }
}

function pdaMontar(): void
{
    pdaDerrubar();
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
    Schema::create('fin_titulo_baixas', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('titulo_id');
        $t->decimal('valor_baixa', 14, 2);
        $t->date('data_baixa');
        $t->unsignedBigInteger('estorno_de_id')->nullable();
    });
    Schema::create('contacts', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
    });
}

/** Título quitado: vence em `$venc`, baixa em `$pagoEm`. Devolve o id do título. */
function pdaPago(int $biz, int $cliente, string $venc, string $pagoEm, float $valor = 100.0): int
{
    $id = (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $biz, 'tipo' => 'receber', 'status' => 'quitado', 'cliente_id' => $cliente,
        'valor_aberto' => 0, 'vencimento' => $venc,
    ]);
    pdaBaixa($biz, $id, $valor, $pagoEm);

    return $id;
}

function pdaBaixa(int $biz, int $titulo, float $valor, string $data, ?int $estornoDe = null): int
{
    return (int) DB::table('fin_titulo_baixas')->insertGetId([
        'business_id' => $biz, 'titulo_id' => $titulo, 'valor_baixa' => $valor, 'data_baixa' => $data, 'estorno_de_id' => $estornoDe,
    ]);
}

function pdaAberto(int $biz, ?int $cliente, float $valor, string $venc): int
{
    return (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $biz, 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => $cliente,
        'valor_aberto' => $valor, 'vencimento' => $venc,
    ]);
}

/** Paga `$quantos` títulos do cliente, cada um com `$atraso` dias de atraso, em meses recentes. */
function pdaHistorico(int $biz, int $cliente, int $quantos, int $atraso): void
{
    for ($i = 1; $i <= $quantos; $i++) {
        $venc = pdaHoje()->subMonths($i)->startOfMonth()->addDays(9);
        pdaPago($biz, $cliente, $venc->toDateString(), $venc->addDays($atraso)->toDateString());
    }
}

/** @param  array<string, mixed>  $cfg */
function pdaCtx(int $biz, array $cfg = []): ContextoDoCiclo
{
    return new ContextoDoCiclo($biz, pdaHoje(), array_merge((array) config('projectmgmt.motor', []), $cfg), null, 50000.0);
}

/**
 * Cenário base da empresa 1:
 *  - cliente 10 pagou 4 títulos, todos com 10 dias de atraso;
 *  - cliente 11 pagou 4 títulos em dia;
 *  - cliente 13 pagou 2 títulos atrasados (sem histórico próprio).
 * Média da empresa: 6 atrasados em 10 = 0,6. Cliente 10: (4 + 4·0,6) ÷ 8 = 0,8.
 * Na empresa 2 o MESMO id 10 paga em dia — não pode contaminar a empresa 1.
 */
function pdaCenario(): void
{
    pdaHistorico(1, 10, 4, 10);
    pdaHistorico(1, 11, 4, 0);
    pdaHistorico(1, 13, 2, 15);
    pdaHistorico(2, 10, 6, 0);
    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 1, 'name' => 'Gráfica Alfa'],
        ['id' => 11, 'business_id' => 1, 'name' => 'Loja Beta'],
        ['id' => 13, 'business_id' => 1, 'name' => 'Papelaria Gama'],
        ['id' => 20, 'business_id' => 2, 'name' => 'Cliente da Outra'],
    ]);
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    pdaMontar();
});

afterEach(function () {
    if (config('database.default') !== 'sqlite') {
        return;
    }
    pdaDerrubar();
});

it('suaviza pela média da empresa com k = 4', function () {
    expect(PrevisaoDeAtraso::suavizar(3, 5, 0.25, 4))->toEqualWithDelta(4 / 9, 1e-9)
        ->and(PrevisaoDeAtraso::suavizar(0, 0, 0.3, 4))->toEqualWithDelta(0.3, 1e-9)   // sem dado: a própria média
        ->and(PrevisaoDeAtraso::suavizar(10, 10, 0.0, 0))->toEqualWithDelta(1.0, 1e-9) // k = 0: só o cliente
        ->and(PrevisaoDeAtraso::suavizar(9, 3, 0.5, 4))->toEqualWithDelta(5 / 7, 1e-9); // atrasados nunca passam de n
});

it('calcula n, % atrasados, média, mediana e chance por cliente sem banco', function () {
    $pagos = [
        ['cliente_id' => 10, 'atraso_dias' => 0],
        ['cliente_id' => 10, 'atraso_dias' => 5],
        ['cliente_id' => 10, 'atraso_dias' => 10],
        ['cliente_id' => 10, 'atraso_dias' => 20],
        ['cliente_id' => 11, 'atraso_dias' => 0],
        ['cliente_id' => 11, 'atraso_dias' => 0],
        ['cliente_id' => 11, 'atraso_dias' => -3], // pagou adiantado conta como em dia
        ['cliente_id' => 11, 'atraso_dias' => 0],
    ];
    $r = PrevisaoDeAtraso::calcular($pagos, [11, 10, 12, 10], 4, 3);

    expect($r['empresa'])->toMatchArray(['n' => 8, 'atrasados' => 3, 'pct_atrasados' => 0.375, 'prob_atraso' => 0.375, 'sem_historico' => false])
        ->and(array_keys($r['clientes']))->toBe([10, 11, 12]) // ordem estável, sem repetir
        ->and($r['clientes'][10])->toMatchArray([
            'n' => 4, 'atrasados' => 3, 'pct_atrasados' => 0.75, 'atraso_medio_dias' => 8.8,
            'atraso_mediano_dias' => 7.5, 'prob_atraso' => 0.5625, 'base' => 'cliente', 'sem_historico' => false,
        ])
        ->and($r['clientes'][11])->toMatchArray(['n' => 4, 'atrasados' => 0, 'prob_atraso' => 0.1875, 'base' => 'cliente'])
        ->and($r['clientes'][12])->toMatchArray(['n' => 0, 'prob_atraso' => 0.375, 'base' => 'empresa', 'sem_historico' => true]);

    // Determinística: mesma entrada, mesma saída.
    expect(PrevisaoDeAtraso::calcular($pagos, [10, 11, 12], 4, 3))->toBe($r);
});

it('com menos de 3 títulos pagos diz sem histórico e usa a média da empresa', function () {
    pdaCenario();
    $r = (new PrevisaoDeAtraso)->prever(1, [13, 99], pdaHoje());

    expect($r['empresa'])->toMatchArray(['n' => 10, 'atrasados' => 6, 'prob_atraso' => 0.6, 'sem_historico' => false])
        ->and($r['clientes'][13])->toMatchArray(['n' => 2, 'atrasados' => 2, 'prob_atraso' => 0.6, 'base' => 'empresa', 'sem_historico' => true])
        ->and($r['clientes'][99])->toMatchArray(['n' => 0, 'prob_atraso' => 0.6, 'base' => 'empresa', 'sem_historico' => true]);

    // Empresa sem nenhum título pago: média neutra, marcada sem histórico.
    $vazia = (new PrevisaoDeAtraso)->prever(3, [10], pdaHoje());
    expect($vazia['empresa'])->toMatchArray(['n' => 0, 'prob_atraso' => 0.5, 'sem_historico' => true])
        ->and($vazia['clientes'][10]['base'])->toBe('empresa');
});

it('lê o histórico do banco: atraso pela última baixa válida, sem estorno e só 12 meses', function () {
    pdaCenario();
    $r = (new PrevisaoDeAtraso)->prever(1, [10, 11], pdaHoje());
    expect($r['clientes'][10])->toMatchArray(['n' => 4, 'atrasados' => 4, 'atraso_medio_dias' => 10.0, 'prob_atraso' => 0.8, 'base' => 'cliente'])
        ->and($r['clientes'][11])->toMatchArray(['n' => 4, 'atrasados' => 0, 'prob_atraso' => 0.3, 'base' => 'cliente']);

    // Cliente 11: baixa 30 dias atrasada foi estornada e o título pago de novo no vencimento → em dia.
    $t = (int) DB::table('fin_titulos')->insertGetId(['business_id' => 1, 'tipo' => 'receber', 'status' => 'quitado', 'cliente_id' => 11, 'valor_aberto' => 0, 'vencimento' => '2026-11-20']);
    $errada = pdaBaixa(1, $t, 100.0, '2026-12-10');
    pdaBaixa(1, $t, -100.0, '2026-12-11', $errada);
    pdaBaixa(1, $t, 100.0, '2026-11-20');
    // Pago há mais de 12 meses e título apagado: fora.
    pdaPago(1, 11, '2025-10-01', '2025-11-01');
    DB::table('fin_titulos')->where('id', pdaPago(1, 11, '2026-10-01', '2026-11-01'))->update(['deleted_at' => '2026-11-02 00:00:00']);
    // Título em aberto e título a pagar: fora.
    pdaAberto(1, 11, 100.0, '2026-11-01');
    DB::table('fin_titulos')->insert(['business_id' => 1, 'tipo' => 'pagar', 'status' => 'quitado', 'cliente_id' => 11, 'valor_aberto' => 0, 'vencimento' => '2026-11-01']);

    $depois = (new PrevisaoDeAtraso)->prever(1, [11], pdaHoje());
    expect($depois['clientes'][11])->toMatchArray(['n' => 5, 'atrasados' => 0, 'base' => 'cliente']);
});

it('isola as empresas: o mesmo id de cliente na outra empresa não entra na conta', function () {
    pdaCenario();
    $um = (new PrevisaoDeAtraso)->prever(1, [10], pdaHoje());
    $dois = (new PrevisaoDeAtraso)->prever(2, [10], pdaHoje());

    expect($um['clientes'][10])->toMatchArray(['n' => 4, 'atrasados' => 4])
        ->and($um['empresa']['n'])->toBe(10)
        ->and($dois['clientes'][10])->toMatchArray(['n' => 6, 'atrasados' => 0, 'prob_atraso' => 0.0])
        ->and($dois['empresa'])->toMatchArray(['n' => 6, 'atrasados' => 0]);

    // Baixa gravada com a empresa errada não paga título da empresa 1.
    $t = (int) DB::table('fin_titulos')->insertGetId(['business_id' => 1, 'tipo' => 'receber', 'status' => 'quitado', 'cliente_id' => 10, 'valor_aberto' => 0, 'vencimento' => '2026-11-01']);
    pdaBaixa(2, $t, 100.0, '2026-11-30');
    expect((new PrevisaoDeAtraso)->prever(1, [10], pdaHoje())['clientes'][10]['n'])->toBe(4);
});

it('faz uma consulta só para muitos clientes (sem N+1)', function () {
    for ($c = 1; $c <= 30; $c++) {
        pdaHistorico(1, 100 + $c, 3, $c % 2 === 0 ? 0 : 7);
    }
    $previsao = new PrevisaoDeAtraso;
    $previsao->prever(1, [101], pdaHoje()); // aquece a checagem de tabelas/colunas desta instância

    DB::flushQueryLog();
    DB::enableQueryLog();
    $um = $previsao->prever(1, [101], pdaHoje());
    $poucos = count(DB::getQueryLog());
    DB::flushQueryLog();
    $todos = $previsao->prever(1, range(101, 130), pdaHoje());
    $muitos = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($poucos)->toBe(1)
        ->and($muitos)->toBe(1)
        ->and($todos['clientes'])->toHaveCount(30)
        ->and($todos['clientes'][101])->toBe($um['clientes'][101]);
});

it('propõe lembrar antes do vencimento só acima do limiar e com histórico próprio', function () {
    pdaCenario();
    $alfa = pdaAberto(1, 10, 1000.0, '2026-12-15');  // chance 0,8 → entra
    pdaAberto(1, 10, 500.0, '2026-12-20');           // vence em 8 dias: fora da janela
    pdaAberto(1, 11, 2000.0, '2026-12-14');          // chance 0,3 → abaixo do limiar
    pdaAberto(1, 13, 3000.0, '2026-12-13');          // só 2 pagos → sem histórico
    pdaAberto(1, null, 900.0, '2026-12-13');         // avulso: sem histórico
    pdaAberto(2, 10, 7000.0, '2026-12-13');          // outra empresa
    $ctx = pdaCtx(1);

    $c = app(AtrasoPrevistoFonte::class)->candidatas($ctx);

    expect($c)->toHaveCount(1)
        ->and($c[0])->toBeInstanceOf(Candidata::class)
        ->and($c[0]->acaoTipo)->toBe('lembrar_antes_vencimento')
        ->and($c[0]->chave)->toBe('cliente:10')
        ->and($c[0]->assunto())->toBe('cliente:10')
        ->and($c[0]->rsEmJogo)->toBe(800.0)  // R$ 1.000 × 0,8
        ->and($c[0]->urgencia)->toBe(1.2)    // vence em 3 dias
        ->and($c[0]->titulo)->toContain('Gráfica Alfa')
        ->and(array_map('intval', array_keys($c[0]->explicacao['titulos'])))->toBe([$alfa])
        ->and($c[0]->explicacao['previsao'])->toMatchArray([
            'prob_atraso' => 0.8, 'atraso_medio_dias' => 10.0, 'n' => 4, 'base' => 'cliente', 'sem_historico' => false,
        ])
        ->and($c[0]->explicacao['previsao']['frase'])->toContain('10 dias de atraso')
        ->and($ctx->contador('atraso_previsto_abaixo_limiar'))->toBe(1)
        ->and($ctx->contador('atraso_previsto_sem_historico'))->toBe(1);

    // Limiar acima da chance do cliente: nenhum cartão.
    expect(app(AtrasoPrevistoFonte::class)->candidatas(pdaCtx(1, ['previsao_atraso_limiar' => 0.85])))->toBe([]);

    // Empresa 2: o id 10 de lá paga em dia, nada a lembrar.
    expect(app(AtrasoPrevistoFonte::class)->candidatas(pdaCtx(2)))->toBe([]);
});

it('não dá dois cartões ao mesmo cliente: quem já deve vencido fica só na cobrança', function () {
    pdaCenario();
    pdaAberto(1, 10, 1000.0, '2026-12-15'); // vence em 3 dias
    pdaAberto(1, 10, 400.0, '2026-12-01');  // já vencido
    $ctx = pdaCtx(1);

    $cobranca = (new CobrancaVencidosFonte(new TitulosVencidosColetor, new PrevisaoDeAtraso))->candidatas($ctx);
    $preventiva = app(AtrasoPrevistoFonte::class)->candidatas($ctx);
    expect($cobranca)->toHaveCount(1)->and($preventiva)->toHaveCount(1);

    // A cobrança mostra a previsão no cartão, sem mudar a nota (o ciclo calcula a nota).
    expect($cobranca[0]->explicacao['previsao'])->toMatchArray(['prob_atraso' => 0.8, 'atraso_medio_dias' => 10.0, 'n' => 4, 'base' => 'cliente'])
        ->and($cobranca[0]->rsEmJogo)->toBe(400.0);

    [$ficam, $caidas] = Regras::resolverConflitos(array_merge($cobranca, $preventiva), (array) config('projectmgmt.motor.conflitos', []));
    expect(array_map(fn (Candidata $x) => $x->acaoTipo, $ficam))->toBe(['cobrar_cliente'])
        ->and($caidas)->toBe([['acao' => 'lembrar_antes_vencimento', 'assunto' => 'cliente:10', 'por' => 'cobrar_cliente']]);
});

it('mede no banco: rendeu se o cliente pagou até o vencimento', function () {
    $emDia = pdaAberto(1, 10, 600.0, '2026-12-15');
    $atrasado = pdaAberto(1, 10, 400.0, '2026-12-16');
    pdaBaixa(1, $emDia, 600.0, '2026-12-15');      // no dia: conta
    pdaBaixa(1, $atrasado, 400.0, '2026-12-18');   // depois do vencimento: não conta
    pdaBaixa(2, $atrasado, 400.0, '2026-12-14');   // baixa de outra empresa: não conta

    $tarefa = new Tarefa([
        'business_id' => 1, 'ciclo_data' => '2026-12-12', 'acao_tipo' => 'lembrar_antes_vencimento', 'rs_em_jogo' => 800.0,
        'explicacao' => [
            'titulos' => [$emDia => 600.0, $atrasado => 400.0],
            'vencimentos' => [$emDia => '2026-12-15', $atrasado => '2026-12-16'],
        ],
    ]);
    $m = app(AtrasoPrevistoFonte::class)->medir(1, $tarefa, CarbonImmutable::parse('2026-12-19'));

    expect($m)->not->toBeNull()
        ->and($m['rs_recuperado'])->toBe(600.0)
        ->and($m['sucesso'])->toBeTrue() // 600 de 1.000 ≥ 50%
        ->and($m['dados']['recebido_ate_vencimento'])->toBe(600.0);
});

it('UC-MOTOR-539 · cobrança só conta como recebido o que entrou por baixa', function () {
    Schema::table('fin_titulo_baixas', fn ($t) => $t->string('meio_pagamento')->nullable());
    $pago = pdaAberto(98, 10, 1000.0, '2026-11-01');
    $cancelado = pdaAberto(98, 10, 700.0, '2026-11-01');
    $estornado = pdaAberto(98, 10, 500.0, '2026-11-01');
    $perda = pdaAberto(98, 10, 300.0, '2026-11-01');
    pdaBaixa(98, $pago, 1200.0, '2026-12-15');         // com juros: conta até o que estava em aberto
    pdaBaixa(98, $pago, 50.0, '2026-12-01');           // antes da proposta: fora
    $b = pdaBaixa(98, $estornado, 500.0, '2026-12-15');
    pdaBaixa(98, $estornado, -500.0, '2026-12-16', $b);
    DB::table('fin_titulo_baixas')->where('id', pdaBaixa(98, $perda, 300.0, '2026-12-15'))->update(['meio_pagamento' => TituloBaixa::MEIOS_NAO_RECEBIDOS[0]]);
    pdaBaixa(99, $cancelado, 700.0, '2026-12-15');     // baixa de outra empresa: fora
    DB::table('fin_titulos')->whereIn('id', [$pago, $perda])->update(['status' => 'quitado', 'valor_aberto' => 0]);
    DB::table('fin_titulos')->where('id', $cancelado)->update(['status' => 'cancelado']);

    $tarefa = new Tarefa(['ciclo_data' => '2026-12-12', 'explicacao' => ['titulos' => [$pago => 1000.0, $cancelado => 700.0, $estornado => 500.0, $perda => 300.0]]]);
    // Antes: 2.500 na proposta − 500 em aberto = 2.000 "recuperados" e sucesso. Entraram 1.000 (40%).
    foreach ([CobrancaVencidosFonte::class, TituloGrandeVencendoFonte::class] as $fonte) {
        expect(app($fonte)->medir(98, $tarefa, CarbonImmutable::parse('2026-12-26')))
            ->toMatchArray(['sucesso' => false, 'rs_recuperado' => 1000.0]);
    }
});
