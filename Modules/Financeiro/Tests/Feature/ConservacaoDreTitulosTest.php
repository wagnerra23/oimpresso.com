<?php

declare(strict_types=1);

use App\Transaction;
use App\TransactionPayment;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\DreService;
use Modules\Financeiro\Services\FluxoRealizadoService;
use Modules\Financeiro\Services\LancamentoDeTitulo;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * ADR 0482 — Onda 1: testes de CONSERVAÇÃO da DRE e dos títulos do Financeiro.
 *
 * Cada caso lança o valor pelo CAMINHO REAL (Eloquent `Transaction`/`TransactionPayment`, que
 * dispara TransactionObserver/TransactionPaymentObserver → TituloAutoService; `TransactionUtil::
 * updatePaymentStatus`, que é o que o core chama depois de cada pagamento; `LancamentoDeTitulo`,
 * que é o criador do título manual da Visão Unificada) e confere que ele chegou ao relatório onde
 * a regra da ADR diz que deve estar. Os casos afirmam a REGRA, não o comportamento de hoje: onde
 * o valor se perde, o teste fica VERMELHO de propósito, e cada um cita a linha que o derruba.
 *
 * Fixture direta (DB::table) só para cenário: local, plano de contas e — marcado em cada caso —
 * o plano gravado no título para ISOLAR uma regra da outra (sem isso, D4 derrubaria todos e o
 * teste não diria qual regra falhou).
 *
 * Tenant 98 × 99 (ADR 0358). Período 2099-06 (2099-07 para o pagamento em outro mês). O único
 * caso em data corrente é o do Fluxo realizado (UC-CONS-DRE-05): a janela do Fluxo é relativa a
 * hoje e não alcança 2099. Tudo dentro de transação desfeita (fin_titulos não aceita delete).
 *
 * Casos: UC-CONS-DRE-01..09 (ADR 0482 D1, D2, D4, D6, D7, D16/D-G5, ADR 0093).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Financeiro usa schema MySQL (fin_titulos ausente).');
    }

    $this->business = $this->seededTenant();
    $this->bizId = (int) $this->business->id;
    $this->user = $this->usuarioComPermissoes(['profit_loss_report.view', 'access_all_locations'], $this->business);
    $this->local = EstoqueFixture::locationId($this->bizId, '-CONSDRE-'.uniqid());

    $this->actingAs($this->user);
    session([
        'user.business_id' => $this->bizId,
        'user.id' => $this->user->id,
        'business.id' => $this->bizId,
    ]);
});

// ───────────────────────────── helpers ─────────────────────────────

/** Lança transação pelo Eloquent (dispara o TransactionObserver do Financeiro). */
function consDreTx(int $biz, int $local, int $userId, string $type, float $total, string $data, string $paymentStatus = 'due'): Transaction
{
    return Transaction::create([
        'business_id' => $biz,
        'location_id' => $local,
        'type' => $type,
        'status' => $type === 'purchase' ? 'received' : 'final',
        'payment_status' => $paymentStatus,
        'contact_id' => null,
        'invoice_no' => 'CONSDRE-'.Str::random(8),
        'ref_no' => 'CONSDRE-'.Str::random(8),
        'transaction_date' => $data,
        'total_before_tax' => $total,
        'final_total' => $total,
        'created_by' => $userId,
    ]);
}

/** Paga pelo caminho do core: TransactionPayment (Observer → baixa) + updatePaymentStatus (save do status). */
function consDrePagar(Transaction $tx, int $userId, float $valor, string $paidOn): void
{
    TransactionPayment::create([
        'transaction_id' => $tx->id,
        'business_id' => $tx->business_id,
        'amount' => $valor,
        'method' => 'cash',
        'paid_on' => $paidOn,
        'created_by' => $userId,
    ]);

    app(TransactionUtil::class)->updatePaymentStatus($tx->id, (float) $tx->final_total);
}

function consDreTitulo(Transaction $tx, string $origem): ?Titulo
{
    // SUPERADMIN: leitura do teste por business_id explícito (o título pode ser de outra empresa)
    return Titulo::query()
        ->withoutGlobalScope(BusinessScopeImpl::class)
        ->where('business_id', $tx->business_id)
        ->where('origem', $origem)
        ->where('origem_id', $tx->id)
        ->whereNull('parcela_numero')
        ->first();
}

/** Plano de contas de fixture (código único por teste, casando o prefixo do DRE_TEMPLATE). */
function consDrePlano(int $biz, string $prefixo, string $tipo): int
{
    return (int) DB::table('fin_planos_conta')->insertGetId([
        'business_id' => $biz,
        'codigo' => $prefixo.'C'.substr(uniqid(), -6),
        'nome' => 'Conta teste conservação '.$tipo,
        'tipo' => $tipo,
        'nivel' => 4,
        'natureza' => $tipo === 'receita' ? 'credito' : 'debito',
        'aceita_lancamento' => 1,
        'protegido' => 0,
        'ativo' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/** Fixture que ISOLA a regra testada da D4: grava o plano no título já criado pelo Observer. */
function consDreClassificar(Titulo $t, int $planoId): void
{
    DB::table('fin_titulos')->where('id', $t->id)->update(['plano_conta_id' => $planoId]);
}

/** Valor (com sinal) da linha-cabeçalho da DRE pelo rótulo. */
function consDreLinha(int $biz, string $mes, string $rotulo): float
{
    $linhas = app(DreService::class)->montar($biz, 'mes', $mes)['linhas'];
    $linha = collect($linhas)->first(fn ($l) => ($l['type'] ?? '') === 'h' && ($l['label'] ?? '') === $rotulo);

    return round((float) ($linha['v'] ?? 0.0), 2);
}

/** Maior valor visível numa linha "a classificar" da DRE (D4). Zero quando a linha não existe. */
function consDreAClassificar(int $biz, string $mes): float
{
    $linhas = app(DreService::class)->montar($biz, 'mes', $mes)['linhas'];

    return round((float) collect($linhas)
        ->filter(fn ($l) => preg_match('/classificar/i', (string) ($l['label'] ?? '')) === 1)
        ->map(fn ($l) => abs((float) ($l['v'] ?? 0.0)))
        ->max() ?? 0.0, 2);
}

/** Props da tela nova do Lucro e Prejuízo (/reports/profit-loss) — mesmo caminho do LucroPrejuizoReportPageTest. */
function consDreLucroPrejuizo($teste, array $filtros): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $teste->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => $versao, 'X-Requested-With' => 'XMLHttpRequest',
    ])->get('/reports/profit-loss?'.http_build_query(['tela' => 'nova'] + $filtros));
    $r->assertOk();

    return $r->json('props');
}

function consDreRotuloLP(array $lista, string $rotulo): float
{
    return round((float) (collect($lista)->firstWhere('rotulo', $rotulo)['valor'] ?? 0.0), 2);
}

// Rótulos das linhas-cabeçalho (DreService::DRE_TEMPLATE). Guardados: o arquivo pode ser incluído 2x.
defined('CONS_DRE_RECEITA') || define('CONS_DRE_RECEITA', 'Receita operacional bruta');
defined('CONS_DRE_CUSTOS') || define('CONS_DRE_CUSTOS', '(−) Custos diretos');
defined('CONS_DRE_DESPESAS') || define('CONS_DRE_DESPESAS', '(−) Despesas operacionais');

// ───────────────────────────── casos ─────────────────────────────

test('UC-CONS-DRE-01 ADR 0482 D2+D1 — venda a prazo quitada no mês seguinte: título QUITADO e receita na DRE do mês da venda', function () {
    // D-G6: a D2 muda valor, então é ligada por empresa. O caso mede a regra ligada na 98.
    \Modules\Financeiro\Services\RegrasDreDaEmpresa::definir($this->bizId, 'd2', true);
    $plano = consDrePlano($this->bizId, '3.1.01.', 'receita');
    $antesJun = consDreLinha($this->bizId, '2099-06', CONS_DRE_RECEITA);
    $antesJul = consDreLinha($this->bizId, '2099-07', CONS_DRE_RECEITA);

    $tx = consDreTx($this->bizId, $this->local, $this->user->id, 'sell', 100.00, '2099-06-10 10:00:00');
    $titulo = consDreTitulo($tx, 'venda');
    $this->assertNotNull($titulo, 'venda a prazo nasce com título a receber');
    consDreClassificar($titulo, $plano); // isola D2 de D4

    consDrePagar($tx, $this->user->id, 100.00, '2099-07-05 10:00:00');

    // Hoje: TituloAutoService.php:107-108 cancela ("transação quitada no caixa").
    $this->assertSame('quitado', $titulo->fresh()->status, 'D2: pagar não desfaz a venda — título fica quitado, não cancelado');
    // Hoje: DreService.php:221 ignora o título cancelado → 0.
    $this->assertEquals(100.0, consDreLinha($this->bizId, '2099-06', CONS_DRE_RECEITA) - $antesJun, 'D1: receita no mês da venda');
    $this->assertEquals(0.0, consDreLinha($this->bizId, '2099-07', CONS_DRE_RECEITA) - $antesJul, 'D1: não migra para o mês do pagamento');
});

test('UC-CONS-DRE-02 ADR 0482 D2 — compra paga no ato: título QUITADO e custo na DRE do mês', function () {
    // D-G6: a D2 muda valor, então é ligada por empresa. O caso mede a regra ligada na 98.
    \Modules\Financeiro\Services\RegrasDreDaEmpresa::definir($this->bizId, 'd2', true);
    $antesCus = consDreLinha($this->bizId, '2099-06', CONS_DRE_CUSTOS);
    $antesCls = consDreAClassificar($this->bizId, '2099-06');

    // Caminho do core para "compra paga na criação": cria, lança o pagamento integral, grava o status.
    $tx = consDreTx($this->bizId, $this->local, $this->user->id, 'purchase', 250.50, '2099-06-12 10:00:00');
    consDrePagar($tx, $this->user->id, 250.50, '2099-06-12 10:00:00');

    $titulo = consDreTitulo($tx, 'compra');
    $this->assertNotNull($titulo, 'compra paga continua tendo título');
    // Hoje: TituloAutoService.php:107-108 cancela.
    $this->assertSame('quitado', $titulo->status, 'D2: compra paga fica quitada, não cancelada');
    $this->assertEquals(250.50, (float) $titulo->valor_total, 'D2: título com o valor da compra');
    // Depois de D2 ainda cai em D4 (sem plano): o custo tem de aparecer em Custos ou em "a classificar".
    $visivel = max(
        abs(consDreLinha($this->bizId, '2099-06', CONS_DRE_CUSTOS) - $antesCus),
        consDreAClassificar($this->bizId, '2099-06') - $antesCls,
    );
    $this->assertEquals(250.50, round($visivel, 2), 'D1/D4: custo da compra visível na DRE do mês (Custos ou "a classificar")');
});

test('UC-CONS-DRE-03 ADR 0482 D4 — título automático de VENDA nasce com plano de contas e aparece na DRE', function () {
    $antesRec = consDreLinha($this->bizId, '2099-06', CONS_DRE_RECEITA);
    $antesCls = consDreAClassificar($this->bizId, '2099-06');

    $tx = consDreTx($this->bizId, $this->local, $this->user->id, 'sell', 100.00, '2099-06-15 10:00:00');
    $titulo = consDreTitulo($tx, 'venda');

    $this->assertNotNull($titulo, 'venda a prazo nasce com título');
    // Hoje: TituloAutoService não grava plano_conta_id (updateOrCreate sem a coluna).
    $this->assertNotNull($titulo->plano_conta_id, 'D4: nenhum título nasce sem plano (mapa padrão ou "a classificar")');
    // Hoje: DreService::rowPertenceALinha (:517-520) descarta código vazio → 0 nas duas.
    $visivel = max(
        consDreLinha($this->bizId, '2099-06', CONS_DRE_RECEITA) - $antesRec,
        consDreAClassificar($this->bizId, '2099-06') - $antesCls,
    );
    $this->assertEquals(100.0, $visivel, 'D4: a venda aparece na DRE (Receita ou "a classificar")');
});

test('UC-CONS-DRE-04 ADR 0482 D4 — título automático de DESPESA nasce com plano de contas e aparece na DRE', function () {
    $antesDesp = consDreLinha($this->bizId, '2099-06', CONS_DRE_DESPESAS);
    $antesCls = consDreAClassificar($this->bizId, '2099-06');

    $tx = consDreTx($this->bizId, $this->local, $this->user->id, 'expense', 100.00, '2099-06-15 10:00:00', 'paid');
    $titulo = consDreTitulo($tx, 'despesa');

    $this->assertNotNull($titulo, 'despesa paga nasce com título quitado (Fase 5.5)');
    $this->assertNotNull($titulo->plano_conta_id, 'D4: despesa nasce com plano de contas');
    $visivel = max(
        abs(consDreLinha($this->bizId, '2099-06', CONS_DRE_DESPESAS) - $antesDesp),
        consDreAClassificar($this->bizId, '2099-06') - $antesCls,
    );
    $this->assertEquals(100.0, $visivel, 'D4: a despesa aparece na DRE (Despesas ou "a classificar")');
});

test('UC-CONS-DRE-05 ADR 0482 D1 — despesa paga gera baixa e aparece no Fluxo realizado', function () {
    // Data corrente: a janela do FluxoRealizadoService é relativa a hoje (não alcança 2099).
    $hoje = Carbon::today()->setTime(10, 0)->toDateTimeString();
    $mes = Carbon::today()->format('Y-m');
    $saidasAntes = (float) collect(app(FluxoRealizadoService::class)->buscar($this->bizId, 1)['meses'])->firstWhere('mes', $mes)['saidas'];

    $tx = consDreTx($this->bizId, $this->local, $this->user->id, 'expense', 100.00, $hoje);
    consDrePagar($tx, $this->user->id, 100.00, $hoje);

    $titulo = consDreTitulo($tx, 'despesa');
    $this->assertNotNull($titulo, 'despesa tem título');
    // Hoje: registrarPagamento só aceita sell/purchase (TituloAutoService.php:314-321) → nenhuma baixa.
    $baixas = (float) DB::table('fin_titulo_baixas')->where('titulo_id', $titulo->id)->whereNull('estorno_de_id')->sum('valor_baixa');
    $this->assertEquals(100.0, $baixas, 'D1: pagamento da despesa vira baixa');

    $saidasDepois = (float) collect(app(FluxoRealizadoService::class)->buscar($this->bizId, 1)['meses'])->firstWhere('mes', $mes)['saidas'];
    $this->assertEquals(100.0, round($saidasDepois - $saidasAntes, 2), 'D1: a saída aparece no Fluxo realizado');
})->skip('PENDENTE ADR 0482 D1: despesa paga ainda não gera baixa (TituloAutoServiceExpenseTest em quarentena). Muda valor: entra com simulação por empresa (D-G6).');

test('UC-CONS-DRE-06 ADR 0482 D6 — estorno de despesa (expense_refund) reduz a despesa na DRE do mês', function () {
    $plano = consDrePlano($this->bizId, '5.', 'despesa');
    $antes = consDreLinha($this->bizId, '2099-06', CONS_DRE_DESPESAS);

    $despesa = consDreTx($this->bizId, $this->local, $this->user->id, 'expense', 250.50, '2099-06-05 10:00:00', 'paid');
    consDreClassificar(consDreTitulo($despesa, 'despesa'), $plano); // isola D6 de D4
    consDreTx($this->bizId, $this->local, $this->user->id, 'expense_refund', 50.00, '2099-06-20 10:00:00', 'paid');

    // Controle: o Lucro e Prejuízo já desconta o estorno (TransactionUtil ~:4654) → 200,50.
    $lp = consDreLucroPrejuizo($this, ['location_id' => $this->local, 'start_date' => '2099-06-01', 'end_date' => '2099-06-30']);
    $this->assertEquals(200.50, consDreRotuloLP($lp['esquerda'], 'Total de despesas'), 'controle: L&P líquido do estorno');

    // Hoje: TituloAutoService.php:77 não conhece expense_refund (match → null) → DRE fica em −250,50.
    $this->assertEquals(-200.50, round(consDreLinha($this->bizId, '2099-06', CONS_DRE_DESPESAS) - $antes, 2), 'D6: estorno reduz a própria despesa no mês do estorno');
})->skip('PENDENTE ADR 0482 D6: estorno de despesa ainda soma na despesa do mês. Muda valor: entra com simulação por empresa (D-G6).');

test('UC-CONS-DRE-07 ADR 0482 D7 — título manual do Financeiro entra na DRE (controle) e no Lucro e Prejuízo', function () {
    $plano = consDrePlano($this->bizId, '5.', 'despesa');
    $filtros = ['start_date' => '2099-06-01', 'end_date' => '2099-06-30'];
    $antesDre = consDreLinha($this->bizId, '2099-06', CONS_DRE_DESPESAS);
    $antesLp = consDreRotuloLP(consDreLucroPrejuizo($this, $filtros)['esquerda'], 'Total de despesas');

    // Caminho da Visão Unificada (UnificadoController::store → LancamentoDeTitulo::criar).
    app(LancamentoDeTitulo::class)->criar([
        'business_id' => $this->bizId,
        'tipo' => 'pagar',
        'valor_total' => 100.00,
        'emissao' => '2099-06-08',
        'vencimento' => '2099-06-30',
        'competencia_mes' => '2099-06',
        'plano_conta_id' => $plano,
        'cliente_descricao' => 'Lançamento manual teste',
        'created_by' => $this->user->id,
    ]);

    // Controle (deve PASSAR hoje): a DRE lê fin_titulos e o título manual tem plano.
    $this->assertEquals(-100.0, round(consDreLinha($this->bizId, '2099-06', CONS_DRE_DESPESAS) - $antesDre, 2), 'D7: título manual entra na DRE');
    // Hoje: getProfitLossDetails lê só transactions → o manual não existe para o L&P.
    $depoisLp = consDreRotuloLP(consDreLucroPrejuizo($this, $filtros)['esquerda'], 'Total de despesas');
    $this->assertEquals(100.0, round($depoisLp - $antesLp, 2), 'D7: o relatório que soma despesa do período considera o título manual');
})->skip('PENDENTE ADR 0482 D7: Lucro e Prejuízo ainda não soma título manual do Financeiro. Muda valor: entra com simulação por empresa (D-G6).');

test('UC-CONS-DRE-08 ADR 0482 D16/D-G5 — 1 venda: receita do Lucro e Prejuízo = receita da DRE', function () {
    $filtros = ['location_id' => $this->local, 'start_date' => '2099-06-01', 'end_date' => '2099-06-30'];
    $antesDre = consDreLinha($this->bizId, '2099-06', CONS_DRE_RECEITA);
    $antesLp = consDreRotuloLP(consDreLucroPrejuizo($this, $filtros)['direita'], 'Total de vendas (sem imposto e desconto)');

    consDreTx($this->bizId, $this->local, $this->user->id, 'sell', 100.00, '2099-06-18 10:00:00');

    $lp = round(consDreRotuloLP(consDreLucroPrejuizo($this, $filtros)['direita'], 'Total de vendas (sem imposto e desconto)') - $antesLp, 2);
    $dre = round(consDreLinha($this->bizId, '2099-06', CONS_DRE_RECEITA) - $antesDre, 2);

    $this->assertEquals(100.0, $lp, 'controle: L&P vê a venda');
    // Hoje: título sem plano → DreService:517-520 descarta → DRE 0.
    $this->assertEquals($lp, $dre, 'D16: Lucro e Prejuízo e DRE batem na receita do período');
});

test('UC-CONS-DRE-09 Tier 0 ADR 0093 + ADR 0482 D1 — venda da empresa 99 não entra na DRE da 98', function () {
    $alheio = $this->seededSupportClientTenant();
    $this->assertNotSame($this->bizId, (int) $alheio->id, 'tenants distintos');
    $planoNosso = consDrePlano($this->bizId, '3.1.01.', 'receita');
    $planoAlheio = consDrePlano((int) $alheio->id, '3.1.01.', 'receita');
    $antes = consDreLinha($this->bizId, '2099-06', CONS_DRE_RECEITA);

    $nossa = consDreTx($this->bizId, $this->local, $this->user->id, 'sell', 100.00, '2099-06-10 10:00:00');
    consDreClassificar(consDreTitulo($nossa, 'venda'), $planoNosso);

    $localAlheio = EstoqueFixture::locationId((int) $alheio->id, '-CONSDRE-'.uniqid());
    $alheia = consDreTx((int) $alheio->id, $localAlheio, EstoqueFixture::userId((int) $alheio->id), 'sell', 777.00, '2099-06-10 10:00:00');
    $tituloAlheio = consDreTitulo($alheia, 'venda');
    $this->assertNotNull($tituloAlheio, 'a venda da 99 gerou título na 99');
    consDreClassificar($tituloAlheio, $planoAlheio);

    // Deve PASSAR hoje: o isolamento existe (DreService filtra business_id + BusinessScope).
    $this->assertEquals(100.0, round(consDreLinha($this->bizId, '2099-06', CONS_DRE_RECEITA) - $antes, 2), 'Tier 0: só a venda da 98');
});
