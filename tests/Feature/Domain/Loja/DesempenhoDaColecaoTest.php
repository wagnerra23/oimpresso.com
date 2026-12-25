<?php

declare(strict_types=1);

use App\Services\Loja\DesempenhoDaColecao;
use App\Services\Loja\TamanhoECor;
use App\Utils\ProductUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Vestuario\Http\Controllers\RemarcacaoController;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Desempenho da coleção (chave `colecao`), pela tela /loja/colecao, com venda, devolução e transferência gravadas
 * pelas rotas de verdade.
 *
 * CONTA À MÃO (custo 10,00, venda 20,00). Peça X: P/Preto e M/Preto. Peça Y: P/Azul e M/Azul.
 *   loja A recebeu há 60 dias  X 10 P + 10 M · Y 5 P + 5 M
 *   A → B                      4 X M
 *   venda em A                 3 X P com 10% no total = 54,00; volta 1 (18,00) → ficam 2 por 36,00
 *   venda em B                 2 X M com 5,00 de desconto na linha = 35,00
 *
 *              recebido  vendido  saldo  giro    receita  custo
 *   A   X P    10        2        8      20%     36,00    20,00
 *   A   X M    10−4=6    0        6
 *   A   Y      10        0        10
 *   B   X M    4         2        2      50%     35,00    20,00
 *   total      30        4        26     13,3%   71,00    40,00   margem 31/71 = 43,7%
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    $this->a = EstoqueFixture::locationId($this->biz, '-DES-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-DES-B-'.uniqid());
    $this->colecao = 'Verão DES '.uniqid();
    $this->permissoes = ['stock_report.view', 'view_purchase_price', 'purchase.create', 'sell.create', 'sell.view', 'direct_sell.view', 'access_sell_return', 'sell.payments'];
    $this->dona = $this->usuarioComPermissoes([...$this->permissoes, 'access_all_locations'], $empresa);
    $this->cliente = Lojas::contato($this->biz, (int) $this->dona->id, 'customer');
    Colecao::ligar($this->biz, ['colecao']);

    $this->x = Colecao::peca($this->biz, 'Vestido DES', $this->colecao, ['P/Preto', 'M/Preto'], 'verao');
    $this->y = Colecao::peca($this->biz, 'Saia DES', $this->colecao, ['P/Azul', 'M/Azul'], 'verao');
    foreach ([[$this->x, 10], [$this->y, 5]] as [$peca, $qtd]) {
        Colecao::receber($peca, 0, $this->a, $qtd, 60);
        Colecao::receber($peca, 1, $this->a, $qtd, 60);
    }
    // Mesma coleção na vizinha, e peça sem coleção na empresa: não entram na conta.
    $daVizinha = Colecao::peca((int) $this->vizinha->id, 'Vestido da 99', $this->colecao, ['P/Preto', 'M/Preto']);
    Colecao::receber($daVizinha, 0, EstoqueFixture::locationId((int) $this->vizinha->id, '-DES-V'), 50, 60);
    Colecao::receber(Colecao::peca($this->biz, 'Sem coleção', null, ['P/Preto', 'M/Preto']), 0, $this->a, 7, 60);

    $this->tela = fn (string $mais = '') => Colecao::props($this, '/loja/colecao?colecao='.urlencode($this->colecao).$mais, 'Loja/Colecao/Index', 'dados')['dados'];
    $this->numeros = fn (array $r) => [$r['recebido'], $r['vendido'], $r['saldo'], $r['giro'], $r['receita'], $r['custo']];
    $this->movimentar = function (): void {
        Lojas::entrar($this, $this->dona);
        $this->post('/stock-transfers', Lojas::transferencia($this->x, [1 => 4], $this->a, $this->b, 'completed'));
        expect(session('status.success'))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE));
        $vender = function (int $indice, int $loja, float $qtd, float $total, array $extra, array $linha = []): int {
            $pedido = Lojas::venda($this->x, $indice, $loja, $this->cliente, $qtd, $extra + ['final_total' => $total]);
            $pedido['products'][0] = $linha + $pedido['products'][0];
            $pedido['payment'][0]['amount'] = $total;
            $this->post('/pos', $pedido);
            expect(session('status.success'))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE));

            return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->max('id');
        };
        $this->venda = $vender(0, $this->a, 3, 54, ['discount_type' => 'percentage', 'discount_amount' => 10]);
        $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $this->venda)->value('id');
        $this->postJson("/vendas/devolucoes/venda/{$this->venda}/concluir", ['itens' => [['sell_line_id' => $linha, 'quantidade' => 1, 'motivo' => 'desistencia']],
            'desconto_tipo' => 'percentage', 'desconto_valor' => 10])->assertSuccessful();
        $this->vendaB = $vender(1, $this->b, 2, 35, [], ['line_discount_type' => 'fixed', 'line_discount_amount' => 5]);
    };
});

it('UC-VLOJ-163 · recebido, vendido, saldo, giro, receita e margem por coleção, loja, tamanho e cor, conferidos por dois caminhos', function () {
    ($this->movimentar)();
    $d = ($this->tela)();

    expect(($this->numeros)($d['total']))->toEqual([30, 4, 26, 13.3, 71, 40])->and($d['total']['margem'])->toEqual(43.7)->and($d['total']['dias'])->toBe(60);
    expect($d['colecoes'])->toHaveCount(1)->and($d['colecoes'][0]['colecao'])->toBe($this->colecao);
    $lojas = collect($d['colecoes'][0]['lojas'])->keyBy('loja');
    expect(($this->numeros)($lojas[$this->a]))->toEqual([26, 2, 24, 7.7, 36, 20]);
    expect(($this->numeros)($lojas[$this->b]))->toEqual([4, 2, 2, 50, 35, 20])->and($lojas[$this->b]['dias'])->toBe(0);

    $por = fn (string $leitura) => array_map(fn ($l) => [$l['rotulo'], $l['recebido'], $l['vendido'], $l['saldo']], $d['grade'][$leitura]);
    expect($por('tamanho'))->toEqual([['P', 15, 2, 13], ['M', 15, 2, 13]]);
    expect($por('cor'))->toEqual([['Azul', 10, 0, 10], ['Preto', 20, 4, 16]]);
    expect($por('tamanho_cor'))->toEqual([['P / Azul', 5, 0, 5], ['P / Preto', 10, 2, 8], ['M / Azul', 5, 0, 5], ['M / Preto', 10, 2, 8]]);

    // Segundo caminho, por fora do serviço: a movimentação da tela de conferência de estoque e o que entrou no caixa.
    foreach ([[$this->x, 0, $this->a], [$this->x, 1, $this->a], [$this->x, 1, $this->b], [$this->y, 0, $this->a]] as [$peca, $i, $loja]) {
        $conta = app(ProductUtil::class)->getVariationStockMisMatch($this->biz, $peca->variations[$i]['variation_id'], $loja)->first();
        expect((float) $conta->total_stock_calculated)->toBe(EstoqueFixture::currentStock($peca, $i, $loja));
    }
    expect(EstoqueFixture::totalStock($this->x) + EstoqueFixture::totalStock($this->y))->toEqual($d['total']['saldo'])
        ->and($d['total']['recebido'] - $d['total']['vendido'])->toEqual($d['total']['saldo']);
    $vendas = (float) DB::table('transactions')->whereIn('id', [$this->venda, $this->vendaB])->sum('final_total');
    $devolvido = (float) DB::table('transactions')->where('return_parent_id', $this->venda)->where('type', 'sell_return')->sum('final_total');
    expect([$vendas, $devolvido])->toBe([89.0, 18.0])->and($d['total']['receita'])->toEqual($vendas - $devolvido);

    // Desconto geral em R$ junto com desconto no item: 2 × 20 − 5 (linha) + 0 = 35; −7,00 no total = 28,00 pagos.
    $pedido = Lojas::venda($this->x, 1, $this->b, $this->cliente, 2, ['discount_type' => 'fixed', 'discount_amount' => 7, 'final_total' => 28]);
    $pedido['products'][0] = ['line_discount_type' => 'fixed', 'line_discount_amount' => 5] + $pedido['products'][0];
    $pedido['payment'][0]['amount'] = 28;
    $this->post('/pos', $pedido);
    expect(session('status.success'))->toBe(1)->and(($this->numeros)(($this->tela)()['total']))->toEqual([30, 6, 24, 20, 99, 60]);
});

it('UC-VLOJ-164 · mais vendidos e encalhados: parada há mais de N dias com giro abaixo de X%, inclusive a que nunca vendeu', function () {
    ($this->movimentar)();
    $nomes = fn (array $lista) => array_column($lista, 'nome');

    $d = ($this->tela)('&dias=45&giro=40');
    expect($nomes($d['mais_vendidos']))->toBe(['Vestido DES']);
    expect($nomes($d['encalhados']))->toBe(['Vestido DES', 'Saia DES'])->and($d['encalhados_total'])->toBe(2);
    expect(collect($d['encalhados'])->firstWhere('nome', 'Saia DES'))->toMatchArray(['vendido' => 0, 'saldo' => 10, 'com_saldo' => 'P/Azul 5, M/Azul 5']);
    expect($nomes(($this->tela)('&dias=45&giro=20')['encalhados']))->toBe(['Saia DES'], 'giro do vestido é 20%: não está abaixo de 20%');
    expect($nomes(($this->tela)('&dias=60&giro=40')['encalhados']))->toBe([], 'entrou há 60 dias: não tem mais de 60');
    // Só na loja B o vestido entrou hoje: não é encalhado de lá.
    expect($nomes(($this->tela)("&loja={$this->b}")['encalhados']))->toBe([]);
});

it('UC-VLOJ-163 · cada um vê as suas lojas; sem permissão de custo, custo e margem não saem do servidor; chave desligada é 404', function () {
    ($this->movimentar)();
    $doB = Lojas::daLoja($this->usuarioComPermissoes(['stock_report.view'], $this->seededTenant()), [$this->b]);
    Lojas::entrar($this, $doB);
    $d = ($this->tela)("&loja={$this->a}");
    expect(($this->numeros)($d['total']))->toEqual([4, 2, 2, 50, 35, null])->and($d['total']['margem'])->toBeNull();
    expect(array_column($d['colecoes'][0]['lojas'], 'loja'))->toBe([$this->b]);

    $intrusa = $this->usuarioComPermissoes(['stock_report.view', 'access_all_locations'], $this->vizinha);
    Lojas::entrar($this, $intrusa);
    $this->get('/loja/colecao')->assertNotFound(); // a chave é da empresa 98
    Colecao::ligar((int) $this->vizinha->id, ['colecao']);
    expect(($this->tela)()['total']['recebido'])->toEqual(50);

    Lojas::entrar($this, $this->usuarioComPermissoes(['sell.view', 'access_all_locations'], $this->seededTenant()));
    $this->get('/loja/colecao')->assertForbidden();
    Colecao::ligar($this->biz, ['colecao'], false);
    Lojas::entrar($this, $this->dona);
    $this->get('/loja/colecao')->assertNotFound();
});

it('UC-VLOJ-165 · o encalhado abre a remarcação já filtrada, só para quem pode remarcar', function () {
    Lojas::entrar($this, $this->dona);
    $url = fn () => Colecao::props($this, '/loja/colecao', 'Loja/Colecao/Index')['remarcarUrl'];
    expect($url())->toBeNull();
    Colecao::comVestuario($this->biz);
    expect($url())->toBeNull('sem a permissão de remarcar');
    Lojas::entrar($this, $this->usuarioComPermissoes([...$this->permissoes, 'access_all_locations', RemarcacaoController::PERMISSAO], $this->seededTenant()));
    expect($url())->toBe('/vestuario/remarcacao');
    $tela = Colecao::props($this, '/vestuario/remarcacao?colecao='.urlencode($this->colecao).'&produtos='.$this->y->productId, 'Vestuario/Remarcacao/Index')['colecao'];
    expect([$tela['escolhida'], array_column($tela['produtos'], 'name')])->toBe([$this->colecao, ['Saia DES']]);
});

it('UC-VLOJ-163 · o nome da variação diz o tamanho e a cor, em qualquer ordem', function (string $nome, array $esperado) {
    expect(TamanhoECor::separar($nome))->toBe($esperado);
})->with([
    ['M/Preto', ['M', 'Preto']], ['Preto/M', ['M', 'Preto']], ['36 / Azul', ['36', 'Azul']], ['GG-Verde', ['GG', 'Verde']], ['Único/Preto', ['Único', 'Preto']],
    ['M', ['M', '']], ['Azul', ['', 'Azul']], ['DUMMY', ['', '']], ['Azul marinho', ['', 'Azul marinho']],
]);
