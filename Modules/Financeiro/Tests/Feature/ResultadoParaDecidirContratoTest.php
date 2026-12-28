<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';

use App\Contracts\Financeiro\LinhasDoResultado;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Services\DreService;
use Modules\Financeiro\Services\Rotinas\ConsultaDoResultado;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-105 — o resultado que serve para decidir: devolução, desconto e transferência contam certo, a linha abre nos
 * lançamentos, a planilha é a tela, doze meses, mês fechado guardado e a conferência com o contador. Empresa 98, fictícia;
 * a vizinha é a 99. Mês de 2031, sem mais nada gravado. Valores esperados calculados à mão.
 *
 * @covers-us US-FIN-105
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->eu = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'business_settings.access', 'financeiro.relatorios.view', 'account.access',
        'financeiro.contas_receber.baixar', 'financeiro.contas_pagar.pagar', 'financeiro.lancamentos.create', 'sell.create', 'access_all_locations'], $this->seededTenant());
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
    $this->viz = (int) $this->seededSupportClientTenant()->id;
});
afterEach(fn () => $this->travelBack());

/** @return array<string, float> rótulo => valor na tela do resultado (o servidor monta de novo a cada chamada) */
function rdTela(object $t, string $mes = '2031-04', string $campo = 'v', ?int $biz = null): array
{
    app()->forgetInstance(DreService::class);

    return array_column(app(DreService::class)->montar($biz ?? $t->biz, 'mes', $mes)['linhas'], $campo, 'label');
}

function rdPlanoNaLinha(object $t, string $tipo, string $nome, string $linha): int
{
    $id = rfPlano($t, $tipo, $nome);
    DB::table('fin_planos_conta')->where('id', $id)->update(['dre_linha' => $linha]);

    return $id;
}

/** Receita de 1.000,00 e 250,00, custo de 300,00 e despesa de 120,00 em abril; receita de 800,00 em março. */
function rdMovimento(object $t): array
{
    $r = rdPlanoNaLinha($t, 'receita', 'RD Vendas', 'receita_bruta');
    $c = rdPlanoNaLinha($t, 'custo', 'RD Material', 'custos');
    $d = rdPlanoNaLinha($t, 'despesa', 'RD Aluguel', 'despesas');
    rfTitulo($t, 'receber', 1000, ['plano_conta_id' => $r, 'numero' => 'RD-1']);
    rfTitulo($t, 'receber', 250, ['plano_conta_id' => $r, 'numero' => 'RD-2']);
    rfTitulo($t, 'pagar', 300, ['plano_conta_id' => $c, 'numero' => 'RD-3']);
    rfTitulo($t, 'pagar', 120, ['plano_conta_id' => $d, 'numero' => 'RD-4']);
    rfTitulo($t, 'receber', 800, ['plano_conta_id' => $r, 'numero' => 'RD-0', 'competencia_mes' => '2031-03', 'emissao' => '2031-03-05']);

    return [$r, $c, $d];
}

function rdDif(array $antes, array $depois, string $linha): float
{
    return round((float) ($depois[$linha] ?? 0) - (float) ($antes[$linha] ?? 0), 2);
}

it('US-FIN-105 · devolução e desconto no mesmo mês diminuem a receita uma vez cada', function () {
    rdPlanoNaLinha($this, 'receita', 'RD Devoluções', 'deducoes');
    $antes = rdTela($this);
    $venda = $this->transacao('sell', 500);
    Transaction::create(['business_id' => $this->biz, 'location_id' => $this->local, 'type' => 'sell_return', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => $this->contato,
        'invoice_no' => 'RD-'.Str::random(8), 'transaction_date' => now()->toDateTimeString(), 'total_before_tax' => 100, 'final_total' => 100, 'return_parent_id' => $venda->id, 'created_by' => $this->eu->id]);
    // Desconto de 30,00 dado na baixa da mesma venda.
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $this->tituloDe($venda)->id, 'valor_baixa' => 30, 'juros' => 0, 'multa' => 0, 'desconto' => 0, 'data_baixa' => '2031-04-15',
        'meio_pagamento' => 'desconto', 'idempotency_key' => (string) Str::uuid(), 'created_by' => $this->eu->id, 'created_at' => now()]);

    $depois = rdTela($this);
    expect(rdDif($antes, $depois, 'Receita operacional bruta'))->toBe(500.0)
        // 100,00 devolvidos e 30,00 de desconto: 130,00, e não 260,00.
        ->and(rdDif($antes, $depois, '(−) Deduções'))->toBe(-130.0)
        ->and(rdDif($antes, $depois, 'Receita líquida'))->toBe(370.0)
        ->and(rdDif($antes, $depois, DreService::DESCONTOS_NOME))->toBe(-30.0);
});

it('US-FIN-105 · transferência entre contas da empresa não entra no resultado', function () {
    rdMovimento($this);
    $antes = rdTela($this);
    $contas = array_map(fn (string $n) => (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => $n, 'account_number' => '1', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]), ['RD a', 'RD b']);

    $this->como()->withSession(['business.enabled_modules' => ['account']])->post('/account/fund-transfer', ['from_account' => $contas[0], 'to_account' => $contas[1], 'amount' => '700,00', 'operation_date' => '15/04/2031 10:00']);

    // O dinheiro mudou de conta, dos dois lados, e o resultado não.
    expect(DB::table('account_transactions')->whereIn('account_id', $contas)->where('sub_type', 'fund_transfer')->pluck('amount', 'type')->map(fn ($v) => (float) $v)->all())->toEqual(['debit' => 700.0, 'credit' => 700.0])
        ->and(rdTela($this))->toEqual($antes);
});

it('US-FIN-105 · a comparação com o mês anterior mostra os valores do mês anterior', function () {
    rdMovimento($this);
    $abril = rdTela($this, '2031-04');
    $anterior = rdTela($this, '2031-04', 'prev');
    expect($abril['RD Vendas'])->toEqual(1250)->and($anterior['RD Vendas'])->toEqual(800)
        ->and($anterior['Resultado operacional'])->toEqual(rdTela($this, '2031-03')['Resultado operacional'])
        ->and($anterior['Receita operacional bruta'])->toEqual(rdTela($this, '2031-03')['Receita operacional bruta']);
    // E é o que chega na planilha: a coluna do mês anterior.
    expect(rdPlanilha($this)['RD Vendas'])->toBe(['1.250,00', '800,00']);
});

/** @return array<string, array{string, string}> linha => [mês, mês anterior], lido do arquivo baixado */
function rdPlanilha(object $t): array
{
    $csv = $t->como()->get('/financeiro/dre/export-csv?periodo=mes&anchor=2031-04')->assertOk()->streamedContent();
    $saida = [];
    foreach (array_slice(explode("\n", str_replace("\xEF\xBB\xBF", '', $csv)), 3) as $l) {
        $c = str_getcsv($l);
        if (($c[0] ?? '') === '' || $c[0] === null) {
            break;
        }
        $saida[trim($c[0])] = [$c[1], $c[3]];
    }

    return $saida;
}

it('US-FIN-105 · a planilha traz os mesmos números da tela, linha por linha', function () {
    rdMovimento($this);
    $tela = array_map(fn ($v) => number_format((float) $v, 2, ',', '.'), rdTela($this));
    $arquivo = array_map(fn (array $c) => $c[0], rdPlanilha($this));
    expect(array_keys($arquivo))->toBe(array_keys($tela))->and($arquivo)->toBe($tela);
});

it('US-FIN-105 · abrir a linha mostra os lançamentos, e a soma é o número da tela', function () {
    [$r] = rdMovimento($this);
    rfTitulo($this, 'receber', 999, ['plano_conta_id' => $r, 'numero' => 'RD-CANC', 'status' => 'cancelado']);
    DB::table('fin_titulos')->insert(['business_id' => $this->viz, 'plano_conta_id' => $r, 'numero' => 'RD-VIZ', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_descricao' => 'V', 'valor_total' => 555, 'valor_aberto' => 555,
        'emissao' => '2031-04-01', 'vencimento' => '2031-04-10', 'competencia_mes' => '2031-04', 'origem' => 'manual', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);

    rfPrevia($this, 'abrir-linha-do-resultado', ['mes' => '2031-04', 'linha' => 'receita_bruta'])->assertNotFound();
    rfLigar($this, 'abrir_linha_do_resultado');
    foreach (['receita_bruta' => 'Receita operacional bruta', 'custos' => null, 'despesas' => null] as $linha => $rotulo) {
        $p = rfPrevia($this, 'abrir-linha-do-resultado', ['mes' => '2031-04', 'linha' => $linha])->assertOk();
        $resumo = array_column($p->json('resumo'), 1, 0);
        expect($resumo['Soma'])->toBe($resumo['Número na tela do resultado'])->and($p->json('avisos'))->toBe([]);
    }
    $vendas = rfPrevia($this, 'abrir-linha-do-resultado', ['mes' => '2031-04', 'linha' => 'receita_bruta', 'plano' => $r])->assertOk();
    $numeros = array_column($vendas->json('linhas'), 1);
    expect($numeros)->toEqualCanonicalizing(['RD-1', 'RD-2'])
        ->and(array_column($vendas->json('resumo'), 1, 0)['Soma'])->toContain('1.250,00');

    // Quem não vê relatório não abre a linha.
    $sem = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'business_settings.access'], $this->seededTenant());
    expect(rfPrevia($this, 'abrir-linha-do-resultado', ['mes' => '2031-04', 'linha' => 'receita_bruta'], $sem)->status())->toBeIn([403, 404]);
});

it('US-FIN-105 · doze meses lado a lado, e cada coluna é a tela daquele mês', function () {
    rdMovimento($this);
    rfPrevia($this, 'resultado-mes-a-mes', ['mes' => '2031-04'])->assertNotFound();
    rfLigar($this, 'resultado_mes_a_mes');
    $p = rfPrevia($this, 'resultado-mes-a-mes', ['mes' => '2031-04'])->assertOk();
    $colunas = $p->json('colunas');
    expect($colunas)->toHaveCount(14)->and($colunas[1])->toBe('05/2030')->and($colunas[12])->toBe('04/2031')->and($colunas[13])->toBe('Total');
    $vendas = collect($p->json('linhas'))->first(fn (array $l) => trim($l[0]) === 'RD Vendas');
    expect($vendas[11])->toContain('800,00')->and($vendas[12])->toContain('1.250,00')->and($vendas[13])->toContain('2.050,00');
    $resultado = collect($p->json('linhas'))->first(fn (array $l) => $l[0] === 'Resultado operacional');
    expect($resultado[12])->toContain(number_format(abs(rdTela($this)['Resultado operacional']), 2, ',', '.'));
});

it('US-FIN-105 · provisão de outra área entra como despesa só na empresa que a informa', function () {
    rdMovimento($this);
    $antes = rdTela($this);
    $daVizinha = rdTela($this, '2031-04', 'v', $this->viz);
    $fonte = new class($this->biz) implements LinhasDoResultado
    {
        public function __construct(private int $empresa) {}

        public function doPeriodo(int $businessId, array $meses): array
        {
            return $businessId !== $this->empresa || ! in_array('2031-04', $meses, true) ? [] : [['mes' => '2031-04', 'nome' => 'Provisão de férias e 13º', 'linha' => 'despesas', 'centavos' => 21050]];
        }
    };
    $this->app->instance('rd.fonte', $fonte);
    $this->app->tag(['rd.fonte'], LinhasDoResultado::TAG);

    $depois = rdTela($this);
    expect($depois['Provisão de férias e 13º'])->toEqual(-210.5)
        ->and(rdDif($antes, $depois, 'Resultado operacional'))->toBe(-210.5)
        ->and(rdTela($this, '2031-06'))->not->toHaveKey('Provisão de férias e 13º')
        ->and(rdTela($this, '2031-04', 'v', $this->viz))->toEqual($daVizinha);
    // A linha aberta continua fechando com a tela.
    rfLigar($this, 'abrir_linha_do_resultado');
    $p = rfPrevia($this, 'abrir-linha-do-resultado', ['mes' => '2031-04', 'linha' => 'despesas'])->assertOk();
    expect($p->json('avisos'))->toBe([])->and(array_column($p->json('linhas'), 3))->toContain('Provisão de férias e 13º');
});

it('US-FIN-105 · mês fechado guarda os números, e o que entra depois aparece marcado', function () {
    [$r] = rdMovimento($this);
    rfLigar($this, 'fechar_mes');
    $guardado = ConsultaDoResultado::linhas($this->biz, '2031-03');
    rfFazer($this, 'fechar-mes', ['mes' => '2031-03'])->assertSessionHasNoErrors();
    // O banco avisa depois um recebimento de março: entra, porque dinheiro que entrou não é recusado.
    $this->travelTo('2031-04-16 09:00:00');
    rfTitulo($this, 'receber', 150, ['plano_conta_id' => $r, 'numero' => 'RD-TARDE', 'cliente_descricao' => 'Chegou tarde', 'competencia_mes' => '2031-03', 'emissao' => '2031-03-31']);

    $p = rfPrevia($this, 'mes-fechado-contra-agora', ['mes' => '2031-03'])->assertOk();
    $linhas = collect($p->json('linhas'));
    $vendas = $linhas->first(fn (array $l) => trim($l[0]) === 'RD Vendas');
    expect($vendas[1])->toContain('800,00')->and($vendas[2])->toContain('950,00')->and($vendas[3])->toContain('150,00')
        ->and($linhas->first(fn (array $l) => str_contains($l[0], 'RD-TARDE'))[0])->toContain('Entrou depois de fechado')
        ->and(json_decode((string) DB::table('fin_meses_fechados')->where('business_id', $this->biz)->where('mes', '2031-03')->value('numeros'), true))->toEqual($guardado);
});

it('US-FIN-105 · os números do contador contra os daqui, com a diferença de cada linha', function () {
    [$r, , $d] = rdMovimento($this);
    rfPrevia($this, 'conferir-com-contador', ['mes' => '2031-04', 'contador' => ["plano:{$r}" => '1.250,00']])->assertNotFound();
    rfLigar($this, 'conferir_com_contador');
    $p = rfPrevia($this, 'conferir-com-contador', ['mes' => '2031-04', 'contador' => ["plano:{$r}" => '1.250,00', "plano:{$d}" => '100,00', 'linha:custos' => '']])->assertOk();
    $porNome = collect($p->json('linhas'))->keyBy(fn (array $l) => str_contains($l[0], 'RD Vendas') ? 'vendas' : 'aluguel');
    expect($p->json('linhas'))->toHaveCount(2)->and($porNome['vendas'][3])->toBe('Igual')
        ->and($porNome['aluguel'][1])->toContain('120,00')->and($porNome['aluguel'][3])->toContain('20,00')
        ->and(array_column($p->json('resumo'), 1, 0)['Com diferença'])->toBe('1');
    rfPrevia($this, 'conferir-com-contador', ['mes' => '2031-04', 'contador' => ["plano:{$r}" => 'abc']])->assertStatus(422);
});
