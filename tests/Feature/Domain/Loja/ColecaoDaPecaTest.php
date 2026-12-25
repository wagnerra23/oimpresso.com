<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Vestuario\Http\Controllers\RemarcacaoController;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Coleção e estação da peça (chave `colecao`): cadastro, edição, planilha e filtro da remarcação.
 * Sempre pelas rotas que as telas chamam; a empresa vizinha 99 tem peça da mesma coleção e não aparece nem muda.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-COL-'.uniqid());
    $this->nome = 'Verão '.uniqid();
    $this->gerente = $this->usuarioComPermissoes(
        ['access_all_locations', 'product.create', 'product.update', 'product.view', RemarcacaoController::PERMISSAO], $empresa);
    $this->pedido = fn (array $extra = []) => $extra + [
        'name' => 'Blusa COL '.uniqid(), 'sku' => '', 'type' => 'single', 'barcode_type' => 'C128', 'unit_id' => EstoqueFixture::unitId($this->biz),
        'brand_id' => '', 'category_id' => '', 'tax' => '', 'tax_type' => 'exclusive', 'alert_quantity' => '', 'weight' => '', 'product_description' => '',
        'enable_stock' => 1, 'single_dpp' => '10,00', 'single_dpp_inc_tax' => '10,00', 'profit_percent' => '100,00', 'single_dsp' => '20,00', 'single_dsp_inc_tax' => '20,00',
    ];
    $this->cadastrar = function (array $extra): object {
        Lojas::entrar($this, $this->gerente);
        $pedido = ($this->pedido)($extra);
        $this->post('/products', $pedido)->assertSessionHasNoErrors();

        return DB::table('products')->where('business_id', $this->biz)->where('name', $pedido['name'])->sole(['id', 'name', 'sku', 'colecao', 'estacao']);
    };
    $this->ficha = fn (int $id) => DB::table('products')->where('id', $id)->first(['colecao', 'estacao']);
});

it('UC-VLOJ-160 · coleção e estação entram no cadastro e na edição, com sugestão das já usadas na empresa', function () {
    Colecao::ligar($this->biz, ['colecao']);
    Colecao::peca($this->vizinha, 'Peça da vizinha', 'Coleção só da 99 '.uniqid(), ['P/Preto', 'M/Preto']);

    $peca = ($this->cadastrar)(['colecao' => "  {$this->nome} ", 'estacao' => 'verao']);
    expect([$peca->colecao, $peca->estacao])->toBe([$this->nome, 'verao']);

    // Escrita sem acento e em minúscula cai na mesma coleção: o relatório não parte em duas.
    $outra = ($this->cadastrar)(['colecao' => str_replace('ã', 'a', mb_strtolower($this->nome))]);
    expect($outra->colecao)->toBe($this->nome)->and($outra->estacao)->toBeNull();

    $novo = Colecao::props($this, '/products/create', 'Produto/Create')['colecaoDaPeca'];
    expect($novo['colecoes'][0])->toBe($this->nome)->and(implode('|', $novo['colecoes']))->not->toContain('só da 99');
    expect(array_column($novo['estacoes'], 'valor'))->toBe(['verao', 'inverno', 'meia', 'ano_todo']);
    expect($novo['colecao'])->toBe('');
    $copia = Colecao::props($this, "/products/create?d={$peca->id}", 'Produto/Create')['colecaoDaPeca'];
    expect([$copia['colecao'], $copia['estacao']])->toBe([$this->nome, 'verao']);
    $editar = Colecao::props($this, "/products/{$peca->id}/edit", 'Produto/Edit')['colecaoDaPeca'];
    expect([$editar['colecao'], $editar['estacao']])->toBe([$this->nome, 'verao']);

    // Editar: troca, preserva quando a tela antiga não manda, e apaga quando vem vazio.
    $salvar = fn (array $extra) => $this->put("/products/{$peca->id}", ($this->pedido)(['name' => $peca->name, 'sku' => $peca->sku] + $extra));
    $salvar(['colecao' => 'Inverno fictício', 'estacao' => 'inverno'])->assertSessionHasNoErrors();
    expect((array) ($this->ficha)($peca->id))->toBe(['colecao' => 'Inverno fictício', 'estacao' => 'inverno']);
    $salvar([])->assertSessionHasNoErrors();
    expect((array) ($this->ficha)($peca->id))->toBe(['colecao' => 'Inverno fictício', 'estacao' => 'inverno']);
    $salvar(['colecao' => '', 'estacao' => 'primavera'])->assertSessionHasErrors('estacao');
    $salvar(['colecao' => str_repeat('a', 61)])->assertSessionHasErrors('colecao');
    expect(($this->ficha)($peca->id)->colecao)->toBe('Inverno fictício');
    $salvar(['colecao' => '', 'estacao' => ''])->assertSessionHasNoErrors();
    expect((array) ($this->ficha)($peca->id))->toBe(['colecao' => null, 'estacao' => null]);
});

it('UC-VLOJ-160 · chave desligada: o cadastro não mostra nem grava coleção, e editar não apaga a que já existia', function () {
    $peca = ($this->cadastrar)(['colecao' => $this->nome, 'estacao' => 'verao']);
    expect([$peca->colecao, $peca->estacao])->toBe([null, null]);
    expect(Colecao::props($this, '/products/create', 'Produto/Create'))->not->toHaveKey('colecaoDaPeca');
    expect(Colecao::props($this, "/products/{$peca->id}/edit", 'Produto/Edit'))->not->toHaveKey('colecaoDaPeca');
    expect(Colecao::props($this, '/import-products', 'Produto/Importacao/Index'))->not->toHaveKey('colunasDaColecao');

    DB::table('products')->where('id', $peca->id)->update(['colecao' => $this->nome, 'estacao' => 'verao']);
    $this->put("/products/{$peca->id}", ($this->pedido)(['name' => $peca->name, 'sku' => $peca->sku, 'colecao' => 'x', 'estacao' => 'zzz']))->assertSessionHasNoErrors();
    expect((array) ($this->ficha)($peca->id))->toBe(['colecao' => $this->nome, 'estacao' => 'verao']);
});

it('UC-VLOJ-161 · a remarcação filtra por coleção e estação de verdade, e chega filtrada pelo relatório', function () {
    Colecao::comVestuario($this->biz, $this->vizinha);
    $a = Colecao::peca($this->biz, 'Vestido A', $this->nome, ['P/Preto', 'M/Preto'], 'verao');
    $b = Colecao::peca($this->biz, 'Vestido B', $this->nome, ['P/Azul', 'M/Azul'], 'ano_todo');
    // Tem o nome da coleção no nome da peça, mas é de outra: o filtro por nome pegava, o de coleção não pega.
    $c = Colecao::peca($this->biz, "Casaco {$this->nome}", 'Inverno '.uniqid(), ['P/Cinza', 'M/Cinza'], 'inverno');
    $alheia = Colecao::peca($this->vizinha, 'Vestido da 99', $this->nome, ['P/Preto', 'M/Preto'], 'verao');
    Lojas::entrar($this, $this->gerente);
    $previa = fn (array $filtro) => $this->postJson('/vestuario/remarcacao/previa', ['modo' => 'percentual', 'valor' => -25, 'filtro' => $filtro]);
    $produtos = fn ($r) => collect($r->assertOk()->json('linhas'))->pluck('product_id')->unique()->sort()->values()->all();

    // Desligada: a tela não recebe as opções e o filtro de coleção não existe (sem outro filtro, recusa como sempre).
    expect(Colecao::props($this, '/vestuario/remarcacao', 'Vestuario/Remarcacao/Index'))->not->toHaveKey('colecao');
    $previa(['colecao' => $this->nome])->assertStatus(422);

    Colecao::ligar($this->biz, ['colecao']);
    expect($produtos($previa(['colecao' => $this->nome])))->toBe([$a->productId, $b->productId]);
    expect($produtos($previa(['colecao' => $this->nome, 'estacao' => 'verao'])))->toBe([$a->productId]);
    expect($produtos($previa(['estacao' => 'inverno', 'nome' => $this->nome])))->toBe([$c->productId]);
    expect($produtos($previa(['colecao' => $this->nome, 'produtos' => [$b->productId, $alheia->productId]])))->toBe([$b->productId]);
    $previa(['estacao' => 'primavera'])->assertStatus(422);
    $previa([])->assertStatus(422);

    // Gravar: 20,00 − 25% = 15,00 só nas quatro variações da coleção; a vizinha e o casaco ficam em 20,00.
    $corpo = ['modo' => 'percentual', 'valor' => -25, 'filtro' => ['colecao' => $this->nome]];
    $assinatura = $previa(['colecao' => $this->nome])->json('assinatura');
    $this->postJson('/vestuario/remarcacao', $corpo + ['nome' => 'Fim da coleção', 'assinatura' => $assinatura])->assertOk();
    $preco = fn ($p) => DB::table('variations')->where('product_id', $p->productId)->pluck('sell_price_inc_tax')->map(fn ($v) => (float) $v)->all();
    expect([$preco($a), $preco($b), $preco($c), $preco($alheia)])->toBe([[15.0, 15.0], [15.0, 15.0], [20.0, 20.0], [20.0, 20.0]]);

    // Atalho do relatório: só produto da empresa chega à tela.
    $tela = Colecao::props($this, '/vestuario/remarcacao?colecao='.urlencode($this->nome)."&produtos={$a->productId},{$alheia->productId}", 'Vestuario/Remarcacao/Index')['colecao'];
    expect($tela['escolhida'])->toBe($this->nome)->and(array_column($tela['produtos'], 'id'))->toBe([$a->productId]);
});

it('UC-VLOJ-162 · a planilha aceita coleção e estação em duas colunas no fim; sem elas importa como antes', function () {
    $planilha = function (array $fim): UploadedFile {
        $v = array_fill(0, 37, '');
        [$v[0], $v[2], $v[5], $v[6], $v[7], $v[12], $v[13], $v[17], $v[18], $v[20]] = [$this->peca = 'Saia '.uniqid(), 'EST-UN', uniqid('COL'), 'C128', '1', 'exclusive', 'single', '10', '10', '20'];
        $v = array_merge($v, $fim);

        return UploadedFile::fake()->createWithContent('p.csv', implode(',', array_fill(0, count($v), 'cab'))."\n".implode(',', $v)."\n");
    };
    $enviar = function (array $fim) use ($planilha): ?object {
        EstoqueFixture::unitId($this->biz);
        Lojas::entrar($this, $this->gerente);
        $this->post('/import-products/store', ['products_csv' => $planilha($fim)])->assertRedirect();

        return DB::table('products')->where('business_id', $this->biz)->where('name', $this->peca)->first(['colecao', 'estacao']);
    };
    $gravou = fn (?object $p) => $p === null ? null : [$p->colecao, $p->estacao];

    expect($gravou($enviar([$this->nome, 'Verão'])))->toBe([null, null], 'chave desligada: a coluna a mais é ignorada');
    Colecao::ligar($this->biz, ['colecao']);
    expect(Colecao::props($this, '/import-products', 'Produto/Importacao/Index')['colunasDaColecao'])->toBeTrue();
    expect($gravou($enviar([$this->nome, 'Verão'])))->toBe([$this->nome, 'verao']);
    expect($gravou($enviar([$this->nome, 'meia-estacao'])))->toBe([$this->nome, 'meia']);
    expect($gravou($enviar([])))->toBe([null, null]);
    expect($enviar([$this->nome, 'Outono']))->toBeNull();
    expect(session('notification.msg'))->toContain('Estação inválida na linha 1');
});
