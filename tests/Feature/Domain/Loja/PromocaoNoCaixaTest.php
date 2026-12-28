<?php

declare(strict_types=1);
// Cobre UC-VLOJ-40 a UC-VLOJ-49 (promoção cadastrada em Descontos valendo no caixa React).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * A promoção cadastrada em Descontos (P59 e M24) chega ao caixa pela busca (`/products/list`) e fica registrada na venda.
 *
 * Peça de 80,00. Contas à mão: 25% → 80 × 0,75 = 60,00 · 15,00 fixo → 65,00 · 15% de 79,90 = 11,985 → 67,915 → 67,92.
 * A regra `promocao_no_caixa` nasce desligada: desligada, a resposta e a venda são as de antes.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->lojaB = EstoqueFixture::locationId($this->biz, '-VLOJ-B');
    $this->vendedora = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 5.0, $this->lojaB => 5.0]);
    $this->p = $this->peca->variations[0]['variation_id'];
    $this->m = $this->peca->variations[1]['variation_id'];
    $this->nome = (string) DB::table('products')->where('id', $this->peca->productId)->value('name');
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'promocao_no_caixa', true);
    CaixaDaLoja::entrar($this, $this->vendedora);
    // Preço de cada tamanho na busca do caixa, com o que a tela escolhe.
    $this->precos = fn (array $mais = [], ?int $loja = null): array => array_map(
        fn (array $l) => CaixaDaLoja::precoNaTela($l), CaixaDaLoja::buscar($this, $this->nome, $loja ?? $this->loja, $mais));
});

it('UC-VLOJ-40 · promoção de 25% no caixa: 80,00 sai a 60,00, a venda guarda a promoção e no fim o preço volta sozinho', function () {
    $promo = CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 25, ['name' => 'Liquida Verão'], [$this->p]);

    $linhas = CaixaDaLoja::buscar($this, $this->nome, $this->loja);
    expect(CaixaDaLoja::precoNaTela($linhas[$this->p]))->toBe(60.0)
        ->and($linhas[$this->p])->toMatchArray(['promocao_id' => $promo, 'promocao_nome' => 'Liquida Verão'])
        ->and((float) $linhas[$this->p]['preco_sem_promocao'])->toBe(80.0)
        ->and(CaixaDaLoja::precoNaTela($linhas[$this->m]))->toBe(80.0)
        ->and($linhas[$this->m])->not->toHaveKey('promocao_id');

    // Vende 2 P em promoção e 1 M sem: 2 × 60 + 80 = 200,00.
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente,
        [CaixaDaLoja::linha($this->peca, 0, 2, 60), CaixaDaLoja::linha($this->peca, 1, 1, 80)], 200, ['cash' => 200]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    // A venda aberta por link (`?product_id=`) entra pelo mesmo preço.
    $preco = fn () => app(App\Services\Sells\VendaPreenchida::class)->item($this->biz, $this->peca->productId, $this->p, 1, $this->loja, null, $this->cliente)['unit_price'];
    expect($preco())->toBe(60.0);
    expect((int) CaixaDaLoja::gravada($venda, $this->p)->discount_id)->toBe($promo)
        ->and(CaixaDaLoja::gravada($venda, $this->m)->discount_id)->toBeNull();
    // Segundo caminho: a soma das linhas é o total da venda, e o saldo é o que entrou menos o que saiu.
    expect((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->sum(DB::raw('quantity * unit_price_inc_tax')))->toBe(200.0)
        ->and((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(200.0)
        ->and(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(3.0);

    // Devolver uma das duas devolve o que a cliente pagou (60,00), e não o preço de etiqueta.
    $linha = (int) CaixaDaLoja::gravada($venda, $this->p)->id;
    $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['financeiro' => ['opcao' => 'vale'],
        'itens' => [['sell_line_id' => $linha, 'quantidade' => 1, 'motivo' => 'desistencia']]])->assertOk()->assertJsonPath('ocorrencia.total', 60);

    $this->travel(2)->days();
    expect(($this->precos)())->toEqual([$this->p => 80.0, $this->m => 80.0]);
});

it('UC-VLOJ-41 · com a regra desligada a busca e a venda são as de antes, mesmo com promoção cadastrada', function () {
    $antes = CaixaDaLoja::buscar($this, $this->nome, $this->loja);
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 25, [], [$this->p]);
    $this->regras->definir($this->biz, 'promocao_no_caixa', false);

    expect(CaixaDaLoja::buscar($this, $this->nome, $this->loja))->toBe($antes)
        ->and((float) $antes[$this->p]['selling_price'])->toBe(80.0);
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 80)], 80, ['cash' => 80]);
    expect(CaixaDaLoja::gravada($venda, $this->p)->discount_id)->toBeNull();
});

it('UC-VLOJ-42 · promoção em reais e centavos quebrados: arredonda a 2 casas e nunca fica negativa', function () {
    CaixaDaLoja::promocao($this->biz, $this->loja, 'fixed', 15, [], [$this->p]);
    expect(($this->precos)()[$this->p])->toBe(65.0);

    DB::table('variations')->where('id', $this->m)->update(['sell_price_inc_tax' => 79.90]);
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 15, [], [$this->m]);
    expect(($this->precos)()[$this->m])->toBe(67.92);

    CaixaDaLoja::promocao($this->biz, $this->loja, 'fixed', 500, ['priority' => 9], [$this->m]);
    expect(($this->precos)()[$this->m])->toBe(0.0);
});

it('UC-VLOJ-43 · vale só a de maior prioridade, sem acumular, na loja e no período dela', function () {
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 10, ['priority' => 1], [$this->p]);
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 25, ['priority' => 5], [$this->p]);
    // 25% (60,00), e não 10% (72,00), nem os dois juntos (54,00).
    expect(($this->precos)()[$this->p])->toBe(60.0);
    // A outra loja da mesma empresa não tem promoção.
    expect(($this->precos)([], $this->lojaB)[$this->p])->toBe(80.0);

    // Prioridade maior, mas ainda não começou, já acabou ou foi desativada: não conta.
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 50, ['priority' => 9, 'starts_at' => now()->addHour()], [$this->p]);
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 50, ['priority' => 9, 'ends_at' => now()->subHour()], [$this->p]);
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 50, ['priority' => 9, 'is_active' => 0], [$this->p]);
    expect(($this->precos)()[$this->p])->toBe(60.0);
});

it('UC-VLOJ-44 · por marca, por categoria e por marca com categoria: só pega a peça que casa com o que foi cadastrado', function () {
    $dono = EstoqueFixture::userId($this->biz);
    $marca = (int) DB::table('brands')->insertGetId(['business_id' => $this->biz, 'name' => 'Marca VLOJ', 'created_by' => $dono, 'created_at' => now(), 'updated_at' => now()]);
    $categoria = fn (string $n) => (int) DB::table('categories')->insertGetId(['business_id' => $this->biz, 'name' => $n, 'parent_id' => 0, 'created_by' => $dono,
        'created_at' => now(), 'updated_at' => now()]);
    [$camisas, $calcas] = [$categoria('Camisas VLOJ'), $categoria('Calças VLOJ')];
    $daPeca = fn (?int $m, ?int $c) => DB::table('products')->where('id', $this->peca->productId)->update(['brand_id' => $m, 'category_id' => $c]);
    $preco = fn () => ($this->precos)()[$this->p];

    // Marca + categoria (30%): precisa das duas. A peça sem marca da mesma categoria não entra.
    $das2 = CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 30, ['brand_id' => $marca, 'category_id' => $camisas]);
    $daPeca($marca, $camisas);
    expect($preco())->toBe(56.0);
    $daPeca(null, $camisas);
    expect($preco())->toBe(80.0);
    $daPeca($marca, $calcas);
    expect($preco())->toBe(80.0);

    // Só categoria (10%) e só marca (20%, prioridade maior).
    DB::table('discounts')->where('id', $das2)->delete();
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 10, ['category_id' => $calcas]);
    expect($preco())->toBe(72.0);
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 20, ['brand_id' => $marca, 'priority' => 2]);
    expect($preco())->toBe(64.0);

    // Promoção de outra peça não vaza para a que não tem marca nem categoria.
    $daPeca(null, null);
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 50, ['priority' => 9], [$this->m]);
    expect($preco())->toBe(80.0);
});

it('UC-VLOJ-45 · com tabela de preço o desconto sai do preço da tabela, e respeita a tabela e o grupo de cliente da promoção', function () {
    // Atacado: P a 50,00; M sem preço na tabela (vale o de loja, 80,00).
    $atacado = CaixaDaLoja::tabela($this->biz, [$this->p => 50.0]);
    $outra = CaixaDaLoja::tabela($this->biz, []);
    $geral = CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 10, [], [$this->p, $this->m]);
    // 50 − 10% = 45,00 · 80 − 10% = 72,00.
    expect(($this->precos)(['price_group' => $atacado]))->toBe([$this->p => 45.0, $this->m => 72.0]);

    // Só na tabela de atacado: não vale no varejo nem em outra tabela.
    DB::table('discounts')->where('id', $geral)->update(['spg' => (string) $atacado]);
    expect(($this->precos)(['price_group' => $atacado])[$this->p])->toBe(45.0)
        ->and(($this->precos)()[$this->p])->toBe(80.0)
        ->and(($this->precos)(['price_group' => $outra])[$this->p])->toBe(80.0);

    // Cliente com grupo próprio só entra na promoção marcada para grupo de cliente.
    DB::table('discounts')->where('id', $geral)->update(['spg' => null]);
    $grupo = (int) DB::table('customer_groups')->insertGetId(['business_id' => $this->biz, 'name' => 'Grupo VLOJ', 'amount' => 0,
        'created_by' => EstoqueFixture::userId($this->biz), 'created_at' => now(), 'updated_at' => now()]);
    $doGrupo = CaixaDaLoja::cliente($this->biz, $grupo);
    expect(($this->precos)(['contact_id' => $doGrupo])[$this->p])->toBe(80.0)
        ->and(($this->precos)(['contact_id' => $this->cliente])[$this->p])->toBe(72.0);
    DB::table('discounts')->where('id', $geral)->update(['applicable_in_cg' => 1]);
    expect(($this->precos)(['contact_id' => $doGrupo])[$this->p])->toBe(72.0);
});

it('UC-VLOJ-46 · a regra e a promoção de uma empresa não chegam à vizinha', function () {
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 25, [], [$this->p]);
    $viz = (int) $this->vizinha->id;
    $lojaViz = EstoqueFixture::locationId($viz, '-VLOJ-V');
    $daVizinha = CaixaDaLoja::peca($viz, ['P'], 80.0, [$lojaViz => 5.0]);
    $var = $daVizinha->variations[0]['variation_id'];
    $nome = (string) DB::table('products')->where('id', $daVizinha->productId)->value('name');
    // Linha torta: promoção da 98 apontando para a loja e a peça da 99. Não vale lá.
    CaixaDaLoja::promocao($this->biz, $lojaViz, 'percentage', 50, [], [$var]);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->vizinha));

    expect((float) CaixaDaLoja::buscar($this, $nome, $lojaViz)[$var]['selling_price'])->toBe(80.0);
    app(RegrasDaLoja::class)->definir($viz, 'promocao_no_caixa', true);
    expect((float) CaixaDaLoja::buscar($this, $nome, $lojaViz)[$var]['selling_price'])->toBe(80.0);
    CaixaDaLoja::promocao($viz, $lojaViz, 'percentage', 25, [], [$var]);
    expect((float) CaixaDaLoja::buscar($this, $nome, $lojaViz)[$var]['selling_price'])->toBe(60.0);
    // E a 99 não enxerga a peça da 98.
    expect(CaixaDaLoja::buscar($this, $this->nome, $this->loja))->toBe([]);
});

it('UC-VLOJ-47 · lista grande: 60 peças em promoção não fazem mais consultas que 2', function () {
    $contar = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $linhas = CaixaDaLoja::buscar($this, 'Peça VLOJ', $this->loja);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect(array_unique(array_map(fn ($l) => (float) $l['selling_price'], array_filter($linhas, fn ($l) => ! empty($l['promocao_id'])))))->toBe([$this->p => 60.0]);

        return $n;
    };
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 25, [], [$this->p]);
    $poucas = $contar();

    $cat = (int) DB::table('categories')->insertGetId(['business_id' => $this->biz, 'name' => 'Coleção VLOJ', 'parent_id' => 0,
        'created_by' => EstoqueFixture::userId($this->biz), 'created_at' => now(), 'updated_at' => now()]);
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 25, ['category_id' => $cat]);
    $contar(); // esquenta o que a sessão guarda
    for ($i = 0; $i < 60; $i++) {
        CaixaDaLoja::peca($this->biz, ['U'], 80.0, [$this->loja => 1.0], ['category_id' => $cat]);
    }
    // +1: marca e categoria das peças, uma vez só para a lista inteira.
    expect($contar())->toBeLessThanOrEqual($poucas + 1);
});

it('UC-VLOJ-48 · a promoção na venda é a que o servidor confere, não a que a tela disser', function () {
    $promo = CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 25, [], [$this->p]);
    // Vendida pelo preço cheio, ou por um preço digitado: a linha não leva a promoção, mesmo que a tela mande o id.
    foreach ([80.0, 50.0] as $preco) {
        $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente,
            [CaixaDaLoja::linha($this->peca, 0, 1, $preco) + ['discount_id' => $promo]], $preco, ['cash' => $preco]);
        expect($venda)->toBeGreaterThan(0)->and(CaixaDaLoja::gravada($venda, $this->p)->discount_id)->toBeNull();
    }
    // Na loja B a promoção não existe.
    $naB = CaixaDaLoja::vender($this, $this->lojaB, $this->cliente,
        [CaixaDaLoja::linha($this->peca, 0, 1, 60) + ['discount_id' => $promo]], 60, ['cash' => 60]);
    expect($naB)->toBeGreaterThan(0)->and(CaixaDaLoja::gravada($naB, $this->p)->discount_id)->toBeNull();
});

it('UC-VLOJ-49 · com a trava de preço ligada, a vendedora vende pelo preço da promoção e não abaixo dele', function () {
    config(['sells.alcada_preco_no_servidor' => true]);
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 25, [], [$this->p]);

    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 59)], 59, ['cash' => 59]))->toBe(0)
        ->and(CaixaDaLoja::recusa())->toContain('abaixo do preço de tabela');
    // Desconto dela em cima da promoção, sem a permissão de dar desconto no item: recusado.
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 60, 10, 'percentage')], 54, ['cash' => 54]))->toBe(0)
        ->and(CaixaDaLoja::recusa())->toContain('desconto no item');
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 60)], 60, ['cash' => 60]))->toBeGreaterThan(0);
});
