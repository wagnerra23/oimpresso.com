<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/resultado_por_porte.php';

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Financeiro\Exports\DreExport;
use Modules\Financeiro\Services\DreService;
use Tests\Support\CenarioDoDinheiro;

/**
 * DRE por porte de empresa: micro (casos 1 a 3) e pequena (casos 4 e 6). O caso 5 já é o UC-DRE-09.
 * Valores do documento "DRE: casos de uso por porte de empresa", não do que o código devolve.
 *
 * @covers-us US-FIN-101
 * @covers-us US-FIN-105
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

const DRE_SUBTOTAIS = ['Receita operacional bruta', '(−) Deduções', 'Receita líquida', '(−) Custos diretos', 'Lucro bruto', '(−) Despesas operacionais', 'Resultado operacional'];

beforeEach(fn () => rpPreparar($this));
afterEach(fn () => $this->travelBack());

it('UC-DRE-12 · caso 1 · o mês deu 5.000,00 de lucro, e cada subtotal mostra o caminho', function () {
    rpNoMes($this, 'receber', 20000, rpPlano($this, 'receita', 'Vendas RP', 'receita_bruta'));
    rpNoMes($this, 'pagar', 500, rpPlano($this, 'receita', 'Devoluções RP', 'deducoes'));
    rpNoMes($this, 'pagar', 8000, rpPlano($this, 'custo', 'Material RP', 'custos'));
    rpNoMes($this, 'pagar', 6500, rpPlano($this, 'despesa', 'Aluguel RP', 'despesas'));
    // Da vizinha, no mesmo mês: não pode aparecer.
    rpNoMes($this, 'receber', 7777, rpPlano($this, 'receita', 'Vendas da vizinha', 'receita_bruta', $this->viz), '2031-04', ['business_id' => $this->viz]);

    $tela = rpTela($this);
    expect(rpValores($tela, DRE_SUBTOTAIS))->toBe(array_combine(DRE_SUBTOTAIS, [20000.0, -500.0, 19500.0, -8000.0, 11500.0, -6500.0, 5000.0]))
        ->and($tela)->not->toHaveKey('Vendas da vizinha');
    // As setas trocam o mês: março está vazio.
    expect((float) rpTela($this, '2031-03')['Resultado operacional']['v'])->toBe(0.0);
    // Sem a permissão de relatórios, a rota recusa.
    $this->como($this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant()))->get('/financeiro/dre')->assertForbidden();
});

it('UC-DRE-13 · caso 2 · tirar a compra de "Despesas (a classificar)" muda o lucro bruto e não muda o resultado', function () {
    rpNoMes($this, 'receber', 20000, rpPlano($this, 'receita', 'Vendas RP', 'receita_bruta'));
    rpNoMes($this, 'pagar', 500, rpPlano($this, 'receita', 'Devoluções RP', 'deducoes'));
    rpNoMes($this, 'pagar', 6500, rpPlano($this, 'despesa', 'Aluguel RP', 'despesas'));
    $ids = array_map(fn (float $v) => (int) $this->tituloDe($this->transacao('purchase', $v))->id, [5000.0, 3000.0]);

    $linhas = ['(−) Custos diretos', 'Lucro bruto', '(−) Despesas operacionais', 'Resultado operacional'];
    $antes = rpTela($this);
    expect((float) $antes['Despesas (a classificar)']['v'])->toBe(-8000.0)
        ->and(rpValores($antes, $linhas))->toBe(array_combine($linhas, [0.0, 19500.0, -14500.0, 5000.0]));

    $custo = rpPlano($this, 'custo', 'Mercadoria RP', 'custos');
    $trocar = fn (array $quais) => $this->como()->post('/financeiro/unificado/bulk', ['action' => 'plano_conta', 'ids' => $quais, 'payload' => ['plano_conta_id' => $custo]]);
    // Limite: 501 contas são recusadas, e nada muda.
    $trocar([...$ids, ...range(900000001, 900000499)])->assertSessionHasErrors('ids');
    expect(DB::table('fin_titulos')->whereIn('id', $ids)->where('plano_conta_id', $custo)->count())->toBe(0);

    $trocar($ids)->assertSessionHasNoErrors()->assertSessionHas('success');
    $depois = rpTela($this);
    expect(rpValores($depois, $linhas))->toBe(array_combine($linhas, [-8000.0, 11500.0, -6500.0, 5000.0]))
        ->and($depois)->not->toHaveKey('Despesas (a classificar)');
});

it('UC-FROT-09 · caso 3 · vendido 5.000,00 de lucro, recebido 1.000,00 a menos, e o empréstimo fica fora', function () {
    rfPrevia($this, 'resultado-recebido', ['mes' => '2031-04'])->assertNotFound();
    rfLigar($this, 'resultado_recebido');
    foreach ([['receber', 'receita', 'Vendas RP', 19500, 12000], ['pagar', 'custo', 'Material RP', 8000, 7500], ['pagar', 'despesa', 'Aluguel RP', 6500, 5500],
        ['receber', 'passivo', 'Empréstimo RP', 3000, 3000], ['pagar', 'ativo', 'Aplicação RP', 900, 900]] as [$lado, $tipo, $nome, $total, $dinheiro]) {
        rpBaixa($this, rpNoMes($this, $lado, $total, rfPlano($this, $tipo, $nome)), $dinheiro, '2031-04-12');
    }
    [$linhas, $resumo] = rpQuadro($this, 'resultado-recebido', ['mes' => '2031-04']);
    // À mão: 12.000 − 7.500 − 5.500 = −1.000.
    expect($linhas)->toEqual(['Vendas RP' => ['R$ 19.500,00', 'R$ 12.000,00'], 'Material RP' => ['-R$ 8.000,00', '-R$ 7.500,00'], 'Aluguel RP' => ['-R$ 6.500,00', '-R$ 5.500,00']])
        ->and($resumo)->toBe(['Resultado pelo vendido' => 'R$ 5.000,00', 'Resultado pelo recebido' => '-R$ 1.000,00']);
});

it('UC-DRE-14 · caso 4 · a variação aponta a despesa, e PDF, Excel e CSV trazem o mês da tela', function () {
    [$r, $d] = [rpPlano($this, 'receita', 'Vendas RP', 'receita_bruta'), rpPlano($this, 'despesa', 'Salários RP', 'despesas')];
    foreach (['2031-03' => [40000, 10000], '2031-04' => [42000, 13000], '2031-05' => [42000, 10000]] as $mes => [$receita, $despesa]) {
        rpNoMes($this, 'receber', $receita, $r, $mes);
        rpNoMes($this, 'pagar', $despesa, $d, $mes);
    }
    $this->travelTo('2031-06-10 09:00:00'); // o mês corrente é outro
    $tela = rpTela($this, '2031-04');
    $despesas = $tela['(−) Despesas operacionais'];
    expect([(float) $tela['Receita líquida']['prev'], (float) $tela['Receita líquida']['v'], (float) $tela['Receita líquida']['delta_pct']])->toBe([40000.0, 42000.0, 5.0])
        ->and([(float) $despesas['prev'], (float) $despesas['v']])->toBe([-10000.0, -13000.0])
        // "30% a mais" de gasto: +30, no total e na linha da conta.
        ->and([(float) $despesas['delta_pct'], (float) $tela['Salários RP']['delta_pct']])->toBe([30.0, 30.0]);

    // De 13.000 para 10.000 o gasto cai: 3.000 / 13.000 = 23,08%, com sinal negativo.
    expect((float) rpTela($this, '2031-05')['(−) Despesas operacionais']['delta_pct'])->toBe(-23.08);

    $busca = '?periodo=mes&anchor=2031-04';
    $csv = $this->como()->get('/financeiro/dre/export-csv'.$busca)->assertOk();
    $linhas = collect(explode("\n", $csv->streamedContent()))->map(fn (string $l) => str_getcsv($l, ',', '"', '\\'));
    [$linha, $gasto] = [$linhas->firstWhere(0, 'Receita líquida'), $linhas->firstWhere(0, '(−) Despesas operacionais')];
    expect([$linha[1], $linha[3], (float) $linha[4]])->toBe(['42.000,00', '40.000,00', 5.0])
        ->and([$gasto[1], $gasto[3], (float) $gasto[4]])->toBe(['-13.000,00', '-10.000,00', 30.0]);

    $noPdf = null;
    View::composer('financeiro::pdf.dre', function ($v) use (&$noPdf): void {
        $noPdf = array_column($v->getData()['linhas'], null, 'label');
    });
    $pdf = $this->como()->get('/financeiro/dre/export-pdf'.$busca)->assertOk();
    expect((string) $pdf->headers->get('Content-Disposition'))->toContain('dre_2031-04_')
        ->and([(float) $noPdf['Receita líquida']['v'], (float) $noPdf['(−) Despesas operacionais']['v']])->toBe([42000.0, -13000.0]);

    Excel::fake();
    $this->como()->get('/financeiro/dre/export-xlsx'.$busca)->assertOk();
    Excel::assertDownloaded('dre_2031-04_20310610_090000.xlsx', function (DreExport $e): bool {
        $l = collect($e->array())->firstWhere(0, '(−) Despesas operacionais');

        return (float) $l[1] === -13000.0 && (float) $l[3] === -10000.0 && (float) $l[4] === 30.0;
    });
    // No PDF, a despesa que subiu sai "+30%" em vermelho.
    $html = preg_replace('/\s+/', ' ', view('financeiro::pdf.dre', app(DreService::class)->montar($this->biz, 'mes', '2031-04'))->render());
    expect($html)->toMatch('/Despesas operacionais<\/td>.*?<td class="num neg ">\+30%<\/td>/');
});

it('UC-DRE-14 · resultado negativo, dedução dentro da receita e mês sem base', function () {
    $var = fn (float $prev, float $v, array $l = []) => DreService::variacaoPct($l + ['type' => 'subtotal', 'v' => $v, 'prev' => $prev]);
    expect($var(-1000, -1300))->toBe(-30.0) // prejuízo maior: o resultado caiu
        ->and($var(-1000, 500))->toBe(150.0)
        ->and($var(-100, -150, ['type' => 'i']))->toBe(50.0) // ICMS-ST do cliente, dentro da receita bruta
        ->and($var(-100, 0, ['type' => 'h', 'reduz' => true]))->toBe(-100.0) // a despesa zerou
        ->and($var(0, -100, ['type' => 'h', 'reduz' => true]))->toBeNull();
});

it('UC-FROT-10 · caso 6 · a linha de 1.250,00 abre em dois lançamentos, e a soma que não fecha avisa a diferença', function () {
    $r = rpPlano($this, 'receita', 'Vendas RP', 'receita_bruta');
    rpNoMes($this, 'receber', 1000, $r, '2031-04', ['numero' => 'RP-1', 'cliente_descricao' => 'Cliente A', 'emissao' => '2031-04-03']);
    rpNoMes($this, 'receber', 250, $r, '2031-04', ['numero' => 'RP-2', 'cliente_descricao' => 'Cliente B', 'emissao' => '2031-04-08']);
    rfLigar($this, 'abrir_linha_do_resultado');
    $dados = ['mes' => '2031-04', 'linha' => 'receita_bruta'];
    $p = rfPrevia($this, 'abrir-linha-do-resultado', $dados)->assertOk();
    expect($p->json('linhas'))->toBe([['03/04/2031', 'RP-1', 'Cliente A', 'Vendas RP', 'R$ 1.000,00'], ['08/04/2031', 'RP-2', 'Cliente B', 'Vendas RP', 'R$ 250,00']])
        ->and($p->json('resumo'))->toBe([['Lançamentos', '2'], ['Soma', 'R$ 1.250,00'], ['Número na tela do resultado', 'R$ 1.250,00']])
        ->and($p->json('avisos'))->toBe([]);

    // Se um lançamento faltar na lista, a tela segue em 1.250,00, a soma dá 250,00 e o aviso diz 1.000,00.
    $this->app->instance(DreService::class, new class extends DreService
    {
        public function lancamentosDaLinha(int $businessId, string $mes, string $dreLinha, ?int $planoContaId = null): array
        {
            return array_slice(parent::lancamentosDaLinha($businessId, $mes, $dreLinha, $planoContaId), 1);
        }
    });
    [, $resumo, $avisos] = rpQuadro($this, 'abrir-linha-do-resultado', $dados);
    expect($resumo['Soma'])->toBe('R$ 250,00')->and($avisos)->toHaveCount(1)->and($avisos[0])->toContain('R$ 1.000,00');
});
