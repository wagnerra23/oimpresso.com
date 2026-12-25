<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Grade cor × tamanho no Novo produto (chave `grade_cruzada`) e a foto repetida na cor. O pedido é o que a tela manda
 * (tests/js/produto-grade-cruzada.test.tsx confere os nomes): cada par vira uma variação "M/Preto".
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    $this->gerente = $this->usuarioComPermissoes(['access_all_locations', 'product.create', 'product.view', 'purchase.create'], $empresa);
    $this->salvar = function (array $pares, array $modelo, array $extra = []) {
        Lojas::entrar($this, $this->gerente);
        $this->nome = 'Regata GRD '.uniqid();

        return $this->post('/products', $extra + [
            'name' => $this->nome, 'sku' => '', 'type' => 'variable', 'sku_type' => 'with_out_variation', 'barcode_type' => 'C128',
            'unit_id' => EstoqueFixture::unitId($this->biz), 'tax_type' => 'exclusive', 'enable_stock' => 1,
            'product_variation' => [$modelo + ['variations' => array_map(fn ($par) => ['value' => $par, 'variation_value_id' => '', 'sub_sku' => '',
                'default_purchase_price' => '40', 'dpp_inc_tax' => '40', 'profit_percent' => '100', 'default_sell_price' => '80', 'sell_price_inc_tax' => '80'], $pares)]],
        ]);
    };
    $this->produto = fn () => (int) DB::table('products')->where('business_id', $this->biz)->where('name', $this->nome)->value('id');
});

it('UC-VLOJ-170 · as grades prontas e as cores já usadas chegam à tela só com a chave ligada', function () {
    Colecao::peca($this->biz, 'Peça', null, ['M/Preto', 'G/Verde GRD']);
    Colecao::peca($this->vizinha, 'Peça da 99', null, ['M/Roxo da 99', 'G/Roxo da 99']);
    Lojas::entrar($this, $this->gerente);
    expect(Colecao::props($this, '/products/create', 'Produto/Create'))->not->toHaveKey('gradeCruzada');

    Colecao::ligar($this->biz, ['grade_cruzada']);
    $g = Colecao::props($this, '/products/create', 'Produto/Create')['gradeCruzada'];
    $grades = collect($g['grades'])->pluck('tamanhos', 'id');
    expect($grades['adulto_basico'])->toBe(['PP', 'P', 'M', 'G', 'GG'])->and($grades['feminino_numerico'])->toBe(['36', '38', '40', '42', '44', '46', '48']);
    expect($grades['infantil_numerico'])->toBe(['2', '4', '6', '8', '10', '12', '14', '16'])->and($grades['unico'])->toBe(['Único']);
    expect($g['cores'])->toContain('Preto', 'Verde GRD')->not->toContain('Roxo da 99');
});

it('UC-VLOJ-170 · os pares gerados gravam uma variação cada, na grade de duas entradas da compra, com o modelo criado uma vez só', function () {
    Colecao::ligar($this->biz, ['grade_cruzada']);
    $pares = ['P/Preto', 'M/Preto', 'G/Preto', 'P/Azul', 'M/Azul', 'G/Azul'];
    DB::table('variation_templates')->where('business_id', $this->biz)->where('name', 'Tamanho e cor')->delete();
    ($this->salvar)($pares, ['variation_template_id' => '', 'name' => 'Tamanho e cor'])->assertSessionHasNoErrors();
    $id = ($this->produto)();
    $v = DB::table('variations')->where('product_id', $id)->orderBy('id')->get(['name', 'sub_sku', 'sell_price_inc_tax']);
    expect($v->pluck('name')->all())->toBe($pares)->and($v->pluck('sub_sku')->unique())->toHaveCount(6)->and($v->pluck('sell_price_inc_tax')->map(fn ($p) => (float) $p)->unique()->all())->toBe([80.0]);

    $grade = $this->getJson("/purchases/grade-matrix?product_id={$id}")->assertOk()->assertJsonPath('mode', '2d')->json();
    expect(array_column($grade['rows'], 'label'))->toBe(['P', 'M', 'G'])->and(array_column($grade['cols'], 'label'))->toBe(['Preto', 'Azul'])->and($grade['cellVariationMap'])->toHaveCount(6);

    ($this->salvar)($pares, ['variation_template_id' => '', 'name' => 'Tamanho e cor'])->assertSessionHasNoErrors();
    $modelos = DB::table('variation_templates')->where('business_id', $this->biz)->where('name', 'Tamanho e cor')->pluck('id');
    expect($modelos)->toHaveCount(1)->and(DB::table('variation_value_templates')->where('variation_template_id', $modelos[0])->count())->toBe(6);
});

it('UC-VLOJ-170 · chave desligada, ou outro nome no lugar do modelo: recusa como antes', function () {
    ($this->salvar)(['P/Preto'], ['variation_template_id' => '', 'name' => 'Tamanho e cor'])->assertSessionHasErrors('product_variation');
    expect(($this->produto)())->toBe(0);
    Colecao::ligar($this->biz, ['grade_cruzada']);
    ($this->salvar)(['P/Preto'], ['variation_template_id' => '', 'name' => 'Outro'])->assertSessionHasErrors('product_variation');
    ($this->salvar)(['P/Preto'], ['variation_template_id' => ''])->assertSessionHasErrors('product_variation');
});

it('UC-VLOJ-171 · a mesma foto em todos os tamanhos da cor fica gravada em cada variação, e só nelas', function () {
    Colecao::ligar($this->biz, ['grade_cruzada']);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    $foto = fn () => UploadedFile::fake()->createWithContent('preta.png', $png);
    ($this->salvar)(['P/Preto', 'M/Preto', 'P/Azul'], ['variation_template_id' => '', 'name' => 'Tamanho e cor'],
        ['variation_images_0_0' => [$foto()], 'variation_images_0_1' => [$foto()]])->assertSessionHasNoErrors();
    $fotos = DB::table('variations as v')->leftJoin('media as m', fn ($j) => $j->on('m.model_id', '=', 'v.id')->where('m.model_type', App\Variation::class))
        ->where('v.product_id', ($this->produto)())->groupBy('v.id', 'v.name')->orderBy('v.id')->get(['v.name', DB::raw('COUNT(m.id) as n'), DB::raw('MIN(m.file_name) as arquivo')]);
    expect($fotos->pluck('n', 'name')->map(fn ($n) => (int) $n)->all())->toBe(['P/Preto' => 1, 'M/Preto' => 1, 'P/Azul' => 0]);
    // Um arquivo por variação: apagar a foto de um tamanho não some com a dos outros.
    expect($fotos[0]->arquivo)->not->toBe($fotos[1]->arquivo);
    foreach ($fotos->pluck('arquivo')->filter() as $arquivo) {
        @unlink(public_path('uploads/media/'.$arquivo));
    }
});
