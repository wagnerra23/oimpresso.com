<?php

declare(strict_types=1);
// Cobre UC-VLOJ-60 a UC-VLOJ-65 e UC-VLOJ-70 a UC-VLOJ-73 (cadastro, etiqueta, busca, perda, foto e curva por loja).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Vestuario\Http\Controllers\RemarcacaoController;
use Modules\Vestuario\Services\VestuarioSettingsResolver;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * Casos da loja de roupa que o sistema já fazia e nenhum teste provava (P02, P04, P12, P13, P15, P64, M37) e a curva de
 * compra de uma loja só (M15, `location_id` novo e opcional). Tudo pelas rotas que as telas chamam.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    // Assinatura, cota e pacote não são o que está sob teste.
    $this->partialMock(ModuleUtil::class, function ($m) {
        $m->shouldReceive('isSubscribed')->andReturn(true);
        $m->shouldReceive('isQuotaAvailable')->andReturn(true);
        $m->shouldReceive('hasThePermissionInSubscription')->byDefault()->passthru();
        $m->shouldReceive('hasThePermissionInSubscription')->withSomeOfArgs('vestuario_module')->andReturn(true);
    });
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    $this->lojaA = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->lojaB = EstoqueFixture::locationId($this->biz, '-VLOJ-B');
    EstoqueFixture::unitId($this->biz);
    $this->como = function (array $permissoes, ?App\Business $empresa = null): App\User {
        $u = $this->usuarioComPermissoes($permissoes, $empresa ?? $this->empresa);
        CaixaDaLoja::entrar($this, $u);

        return $u;
    };
    $this->nomeDe = fn (int $produto) => (string) DB::table('products')->where('id', $produto)->value('name');
});

it('UC-VLOJ-60 · planilha com 200 modelos e 5 tamanhos cria 1000 variações com código, preço e estoque certos', function () {
    ($this->como)(['product.create', 'access_all_locations']);
    session(['business.default_profit_percent' => 25, 'financial_year.start' => now()->startOfYear()->toDateString()]);
    $tag = 'VLOJ60-'.uniqid();
    $loja = (string) DB::table('business_locations')->where('id', $this->lojaA)->value('name');
    $linhas = [implode(',', array_fill(0, 37, 'col'))];
    // Modelo n: custo 40 + n/100; venda P/M = 80 + n/100, G +5, GG +10, XG +15; estoque 1, 2, 3, 4 e (n % 4) + 1.
    for ($n = 1; $n <= 200; $n++) {
        $c = array_fill(0, 37, '');
        $custo = 40 + $n / 100;
        [$c[0], $c[2], $c[5], $c[7], $c[12], $c[13]] = ["{$tag} modelo {$n}", 'EST-UN', "{$tag}-{$n}", '1', 'exclusive', 'variable'];
        [$c[14], $c[15], $c[17]] = ['Tamanho '.$tag, 'P|M|G|GG|XG', implode('|', array_fill(0, 5, $custo))];
        $c[20] = implode('|', array_map(fn ($extra) => 80 + $n / 100 + $extra, [0, 0, 5, 10, 15]));
        [$c[21], $c[22], $c[36]] = ['1|2|3|4|'.($n % 4 + 1), $loja, $loja];
        $linhas[] = implode(',', $c);
    }
    $antes99 = DB::table('products')->where('business_id', $this->vizinha->id)->count();
    $inicio = microtime(true);
    $this->post('/import-products/store', ['products_csv' => UploadedFile::fake()->createWithContent('grade.csv', implode("\n", $linhas)."\n")])->assertRedirect();
    $segundos = microtime(true) - $inicio;
    expect(session('status.success'))->toBe(1, json_encode(session('notification'), JSON_UNESCAPED_UNICODE));

    $gravadas = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
        ->join('variation_location_details as e', fn ($j) => $j->on('e.variation_id', '=', 'v.id')->where('e.location_id', $this->lojaA))
        ->where('p.business_id', $this->biz)->where('p.name', 'like', $tag.'%')->orderBy('v.id')
        ->get(['p.name as produto', 'v.name', 'v.sub_sku', 'v.sell_price_inc_tax', 'v.dpp_inc_tax', 'e.qty_available']);
    expect($gravadas)->toHaveCount(1000)->and($gravadas->pluck('sub_sku')->unique())->toHaveCount(1000);
    foreach ($gravadas->groupBy('produto') as $produto => $grade) {
        $n = (int) substr(strrchr($produto, ' '), 1);
        expect($grade->map(fn ($v) => [$v->name, round((float) $v->sell_price_inc_tax, 2), round((float) $v->dpp_inc_tax, 2), (float) $v->qty_available])->all())
            ->toBe(array_map(fn ($t, $extra, $qtd) => [$t, round(80 + $n / 100 + $extra, 2), round(40 + $n / 100, 2), (float) $qtd],
                ['P', 'M', 'G', 'GG', 'XG'], [0, 0, 5, 10, 15], [1, 2, 3, 4, $n % 4 + 1]), $produto);
    }
    // Segundo caminho: 200 × (1 + 2 + 3 + 4) + 50 × (1 + 2 + 3 + 4) = 2.500 peças, no saldo e nos lotes de entrada.
    expect((float) $gravadas->sum('qty_available'))->toBe(2500.0)
        ->and((float) DB::table('purchase_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->where('p.name', 'like', $tag.'%')->sum('l.quantity'))->toBe(2500.0)
        ->and(DB::table('products')->where('business_id', $this->vizinha->id)->count())->toBe($antes99);
    expect($segundos)->toBeLessThan(120.0);
});

it('UC-VLOJ-61 · etiqueta aberta pela compra vem com uma por peça recebida de cada tamanho', function () {
    $peca = CaixaDaLoja::peca($this->biz, ['P', 'M', 'G'], 80.0, [$this->lojaA => 0.0]);
    $compra = (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'type' => 'purchase', 'status' => 'received', 'location_id' => $this->lojaA,
        'payment_status' => 'due', 'transaction_date' => now(), 'final_total' => 720, 'created_by' => EstoqueFixture::userId($this->biz), 'created_at' => now(), 'updated_at' => now()]);
    foreach ([0 => 5, 1 => 10, 2 => 3] as $i => $qtd) {
        DB::table('purchase_lines')->insert(['transaction_id' => $compra, 'product_id' => $peca->productId, 'variation_id' => $peca->variations[$i]['variation_id'],
            'quantity' => $qtd, 'purchase_price' => 40, 'purchase_price_inc_tax' => 40, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }
    $linhas = function () use ($compra): array {
        $saida = [];
        $this->get('/labels/show?purchase_id='.$compra)->assertOk()->assertInertia(function ($p) use (&$saida) {
            $saida = $p->component('Produto/Etiquetas/Index', false)->toArray()['props']['linhas'];
        });

        return $saida;
    };
    ($this->como)(['print_labels.access', 'access_all_locations', 'access_default_selling_price']);
    $veio = $linhas();
    // 5 + 10 + 3 = 18 etiquetas, cada uma com o código do tamanho.
    expect(array_column($veio, 'qtd', 'variation_id'))->toBe([
        $peca->variations[0]['variation_id'] => 5, $peca->variations[1]['variation_id'] => 10, $peca->variations[2]['variation_id'] => 3]);
    expect(array_sum(array_column($veio, 'qtd')))->toBe(18)
        ->and(array_column($veio, 'sku'))->toBe(DB::table('variations')->where('product_id', $peca->productId)->orderBy('id')->pluck('sub_sku')->all());

    ($this->como)(['print_labels.access', 'access_all_locations'], $this->vizinha);
    expect($linhas())->toBe([]);
});

it('UC-VLOJ-62 · etiqueta do Vestuário reimpressa depois de remarcar sai com o preço novo e o mesmo código', function () {
    app(VestuarioSettingsResolver::class)->forBusiness($this->biz)->set('remarcacao.enabled', true);
    $peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 79.90, [$this->lojaA => 2.0]);
    $sku = DB::table('variations')->where('product_id', $peca->productId)->orderBy('id')->pluck('sub_sku')->all();
    ($this->como)([RemarcacaoController::PERMISSAO, 'vestuario.etiqueta.view', 'vestuario.etiqueta.create', 'product.view', 'access_all_locations']);

    // −30%: 79,90 × 0,70 = 55,93.
    $corpo = ['modo' => 'percentual', 'valor' => -30, 'filtro' => ['nome' => ($this->nomeDe)($peca->productId)]];
    $previa = $this->postJson('/vestuario/remarcacao/previa', $corpo)->assertOk()->json();
    $lote = $this->postJson('/vestuario/remarcacao', $corpo + ['nome' => 'Fim de estação', 'assinatura' => $previa['assinatura']])->assertOk()->json('lote');
    $itens = $this->getJson("/vestuario/remarcacao/{$lote}/etiquetas")->assertOk()->json('items');
    $zpl = (string) $this->postJson('/vestuario/etiquetas/lote/zpl', ['copies' => 2, 'items' => $itens])->assertOk()->getContent();

    // 2 tamanhos × 2 cópias.
    expect(substr_count($zpl, '^XA'))->toBe(4)->and($zpl)->toContain('55,93')->not->toContain('79,90');
    foreach ($sku as $codigo) {
        expect(substr_count($zpl, '^FD'.$codigo.'^FS'))->toBeGreaterThanOrEqual(2);
    }
});

it('UC-VLOJ-63 · peça sem etiqueta: a referência traz todos os tamanhos dela, e só ela', function () {
    $peca = CaixaDaLoja::peca($this->biz, ['P', 'M', 'G'], 80.0, [$this->lojaA => 2.0]);
    CaixaDaLoja::peca($this->biz, ['P', 'M'], 90.0, [$this->lojaA => 2.0]);
    $ref = 'REF'.strtoupper(bin2hex(random_bytes(4)));
    DB::table('products')->where('id', $peca->productId)->update(['sku' => $ref]);
    // Códigos dos tamanhos que não começam pela referência (código do fornecedor).
    foreach ($peca->variations as $i => $v) {
        DB::table('variations')->where('id', $v['variation_id'])->update(['sub_sku' => '789000'.$i.random_int(100000, 999999)]);
    }
    ($this->como)(CaixaDaLoja::VENDEDORA);
    $achadas = CaixaDaLoja::buscar($this, $ref, $this->lojaA, ['search_fields' => ['sku']]);
    expect(array_column($achadas, 'variation'))->toEqualCanonicalizing(['P', 'M', 'G'])
        ->and(array_unique(array_column($achadas, 'product_id')))->toBe([$peca->productId]);

    ($this->como)(CaixaDaLoja::VENDEDORA, $this->vizinha);
    expect(CaixaDaLoja::buscar($this, $ref, $this->lojaA, ['search_fields' => ['sku']]))->toBe([]);
});

it('UC-VLOJ-64 · a busca do caixa mostra o saldo de cada tamanho na loja da venda, não a soma nem o da outra', function () {
    $peca = CaixaDaLoja::peca($this->biz, ['P/Preto', 'M/Preto', 'P/Azul'], 80.0, [$this->lojaA => 0.0, $this->lojaB => 0.0]);
    $saldos = [$this->lojaA => [2.0, 0.0, 5.0], $this->lojaB => [7.0, 3.0, 0.0]];
    foreach ($saldos as $loja => $daLoja) {
        foreach ($daLoja as $i => $q) {
            EstoqueFixture::setStock($peca, $i, $loja, $q);
        }
    }
    ($this->como)(CaixaDaLoja::VENDEDORA);
    foreach ($saldos as $loja => $daLoja) {
        $linhas = CaixaDaLoja::buscar($this, ($this->nomeDe)($peca->productId), $loja);
        expect($linhas)->toHaveCount(3);
        foreach ($daLoja as $i => $q) {
            expect((float) $linhas[$peca->variations[$i]['variation_id']]['qty_available'])->toBe($q, "loja {$loja}, tamanho {$i}");
        }
    }
});

it('UC-VLOJ-65 · perda, furto e avaria: o motivo fica gravado e aparece no detalhe e na lista do ajuste', function () {
    $peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->lojaA => 10.0]);
    ($this->como)(['purchase.create', 'purchase.view', 'view_purchase_price', 'access_all_locations']);
    $saldo = 10.0;
    foreach (['Furto: provador 2' => 1, 'Avaria: rasgou na vitrine' => 2, 'Perda: não achada na contagem' => 1] as $motivo => $qtd) {
        $antes = (int) DB::table('transactions')->max('id');
        $this->post('/stock-adjustments', [
            'location_id' => $this->lojaA, 'ref_no' => '', 'transaction_date' => now()->format('Y-m-d H:i'), 'adjustment_type' => 'abnormal',
            'additional_notes' => $motivo, 'total_amount_recovered' => '0', 'final_total' => 10 * $qtd,
            'products' => [['product_id' => $peca->productId, 'variation_id' => $peca->variations[0]['variation_id'], 'enable_stock' => 1,
                'quantity' => (string) $qtd, 'unit_price' => '10,00']],
        ])->assertRedirect();
        expect(session('status.success'))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE));
        $id = (int) DB::table('transactions')->where('id', '>', $antes)->where('type', 'stock_adjustment')->value('id');
        $detalhe = $this->getJson("/stock-adjustments/{$id}")->assertOk()->json();
        expect($detalhe['additional_notes'])->toBe($motivo)->and((float) $detalhe['linhas'][0]['quantidade'])->toBe((float) $qtd);
        $saldo -= $qtd;
        expect(EstoqueFixture::currentStock($peca, 0, $this->lojaA))->toBe($saldo);
    }
    // A lista mostra o motivo de cada um (os três mais novos).
    $lista = [];
    $this->get('/stock-adjustments?location_id='.$this->lojaA)->assertOk()->assertInertia(function ($p) use (&$lista) {
        $lista = array_column($p->component('StockAdjustment/Index', false)->toArray()['props']['rows'], 'additional_notes');
    });
    expect(array_slice($lista, 0, 3))->toEqualCanonicalizing(['Furto: provador 2', 'Avaria: rasgou na vitrine', 'Perda: não achada na contagem']);
    // 10 − 1 − 2 − 1 = 6; o outro tamanho não mudou. Segundo caminho: o que o lote registrou como ajustado.
    expect($saldo)->toBe(6.0)->and(EstoqueFixture::currentStock($peca, 1, $this->lojaA))->toBe(10.0)
        ->and((float) DB::table('purchase_lines')->where('variation_id', $peca->variations[0]['variation_id'])->sum('quantity_adjusted'))->toBe(4.0);

    ($this->como)(['purchase.view', 'access_all_locations'], $this->vizinha);
    $this->getJson("/stock-adjustments/{$id}")->assertNotFound();
});

it('UC-VLOJ-70 · acrescentar GG a uma peça que já vendeu não mexe no saldo, no código nem na venda dos outros tamanhos', function () {
    $peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->lojaA => 10.0]);
    ($this->como)(CaixaDaLoja::VENDEDORA);
    $venda = CaixaDaLoja::vender($this, $this->lojaA, CaixaDaLoja::cliente($this->biz), [CaixaDaLoja::linha($peca, 1, 3, 80)], 240, ['cash' => 240]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    $retrato = fn () => DB::table('variations as v')->leftJoin('variation_location_details as e', 'e.variation_id', '=', 'v.id')
        ->whereIn('v.id', array_column($peca->variations, 'variation_id'))->orderBy('v.id')
        ->get(['v.id', 'v.name', 'v.sub_sku', 'v.sell_price_inc_tax', 'v.deleted_at', 'e.qty_available'])->map(fn ($l) => (array) $l)->all();
    $antes = $retrato();

    // A tela Editar (a clássica, que é onde se acrescenta valor) manda os valores que existem e o novo.
    ($this->como)(['product.update', 'product.view', 'access_all_locations']);
    $produto = DB::table('products')->where('id', $peca->productId)->first();
    $preco = ['default_purchase_price' => '10,00', 'dpp_inc_tax' => '10,00', 'profit_percent' => '700,00', 'default_sell_price' => '80,00', 'sell_price_inc_tax' => '80,00'];
    $grupos = [];
    foreach (DB::table('variations')->where('product_id', $peca->productId)->orderBy('id')->get() as $v) {
        $grupos[$v->product_variation_id] = ['name' => 'Tamanho', 'variations_edit' => [$v->id => ['value' => $v->name, 'sub_sku' => $v->sub_sku] + $preco]];
    }
    $primeiro = array_key_first($grupos);
    $grupos[$primeiro]['variations'] = [['value' => 'GG', 'sub_sku' => ''] + array_replace($preco, ['default_sell_price' => '90,00', 'sell_price_inc_tax' => '90,00'])];
    $this->put("/products/{$peca->productId}", ['name' => $produto->name, 'sku' => $produto->sku, 'unit_id' => $produto->unit_id, 'brand_id' => null, 'category_id' => null,
        'tax' => null, 'tax_type' => 'exclusive', 'barcode_type' => 'C128', 'alert_quantity' => '', 'weight' => '', 'product_description' => '', 'type' => 'variable',
        'sku_type' => 'with_out_variation', 'enable_stock' => 1, 'product_locations' => [$this->lojaA], 'product_variation_edit' => $grupos])->assertRedirect();
    expect(session('status.success'))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE));

    expect($retrato())->toBe($antes)->and((float) $antes[1]['qty_available'])->toBe(7.0);
    $nova = DB::table('variations')->where('product_id', $peca->productId)->whereNull('deleted_at')->where('name', 'GG')->sole();
    expect((float) $nova->sell_price_inc_tax)->toBe(90.0)->and($nova->sub_sku)->not->toBeIn(['', ...array_column($antes, 'sub_sku')])
        ->and((float) DB::table('variation_location_details')->where('variation_id', $nova->id)->sum('qty_available'))->toBe(0.0)
        ->and((int) CaixaDaLoja::gravada($venda, $peca->variations[1]['variation_id'])->quantity)->toBe(3);
    // A nova já aparece no caixa.
    ($this->como)(CaixaDaLoja::VENDEDORA);
    expect((float) CaixaDaLoja::buscar($this, ($this->nomeDe)($peca->productId), $this->lojaA)[$nova->id]['selling_price'])->toBe(90.0);
});

it('UC-VLOJ-71 · a foto de cada cor grava na cor certa e volta no detalhe do produto', function () {
    Storage::fake(config('filesystems.default'));
    ($this->como)(['product.create', 'product.view', 'access_all_locations']);
    $nome = 'Camiseta VLOJ '.uniqid();
    $valor = fn (string $n) => ['value' => $n, 'sub_sku' => '', 'default_purchase_price' => '40,00', 'dpp_inc_tax' => '40,00', 'profit_percent' => '100,00',
        'default_sell_price' => '80,00', 'sell_price_inc_tax' => '80,00'];
    $this->post('/products', ['name' => $nome, 'sku' => '', 'type' => 'variable', 'sku_type' => 'with_out_variation', 'barcode_type' => 'C128',
        'unit_id' => EstoqueFixture::unitId($this->biz), 'tax_type' => 'exclusive', 'enable_stock' => 1, 'product_locations' => [$this->lojaA],
        'product_variation' => [['variation_template_id' => (int) DB::table('variation_templates')->insertGetId(['name' => 'Cor '.uniqid(), 'business_id' => $this->biz,
            'created_at' => now(), 'updated_at' => now()]), 'variations' => array_map($valor, ['Preto', 'Azul', 'Verde'])]],
        'variation_images_0_0' => [UploadedFile::fake()->image('preto-frente.jpg'), UploadedFile::fake()->image('preto-costas.jpg')],
        'variation_images_0_1' => [UploadedFile::fake()->image('azul.jpg')],
    ])->assertSessionHasNoErrors();
    $produto = (int) DB::table('products')->where('business_id', $this->biz)->where('name', $nome)->value('id');
    expect($produto)->toBeGreaterThan(0, json_encode(session('status'), JSON_UNESCAPED_UNICODE));

    $manifesto = public_path('build-inertia/manifest.json');
    $detalhe = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1',
        'X-Inertia-Partial-Component' => 'Produto/Index', 'X-Inertia-Partial-Data' => 'detalhe'])->get('/products?ver='.$produto)->assertOk()->json('props.detalhe');
    $fotos = [];
    array_walk_recursive($detalhe, function ($v, $k) use (&$fotos) {
        if (is_string($v) && preg_match('/(preto-frente|preto-costas|azul)\.jpg$/', $v, $m)) {
            $fotos[] = $m[1];
        }
    });
    expect($fotos)->toBe(['preto-frente', 'preto-costas', 'azul']);
    $daCor = fn (string $cor) => DB::table('media as m')->join('variations as v', 'v.id', '=', 'm.model_id')->where('m.model_type', App\Variation::class)
        ->where('m.business_id', $this->biz)->where('v.product_id', $produto)->where('v.name', $cor)->count();
    expect([$daCor('Preto'), $daCor('Azul'), $daCor('Verde')])->toBe([2, 1, 0]);
});

it('UC-VLOJ-73 · a curva de compra pode ser de uma loja só; sem escolher, segue somando as que a pessoa vê', function () {
    $peca = CaixaDaLoja::peca($this->biz, ['P', 'M', 'G'], 80.0, [$this->lojaA => 0.0, $this->lojaB => 0.0]);
    // Loja A vendeu P 6 · M 2 · G 2; loja B vendeu P 0 · M 4 · G 6. Juntas: 6 · 6 · 8.
    foreach ([[$this->lojaA, [6, 2, 2]], [$this->lojaB, [0, 4, 6]]] as [$loja, $vendidas]) {
        foreach ($vendidas as $i => $q) {
            if ($q > 0) {
                EstoqueFixture::saleWithLine($peca, $i, $loja, (float) $q, 80.0);
            }
        }
    }
    $curva = fn (array $mais = []) => $this->getJson('/vestuario/curva-compra?'.http_build_query($mais + ['product_id' => $peca->productId, 'total' => 20]));
    $sugerida = fn (array $mais = []) => array_column($curva($mais)->assertOk()->json('linhas'), 'sugerida', 'nome');
    ($this->como)(['purchase.create', 'access_all_locations']);

    // 20 peças: A = 60/20/20% → 12, 4, 4 · B = 0/40/60% → 0, 8, 12 · juntas = 30/30/40% → 6, 6, 8.
    expect($sugerida(['location_id' => $this->lojaA]))->toBe(['P' => 12, 'M' => 4, 'G' => 4])
        ->and($sugerida(['location_id' => $this->lojaB]))->toBe(['P' => 0, 'M' => 8, 'G' => 12])
        ->and($sugerida())->toBe(['P' => 6, 'M' => 6, 'G' => 8])
        ->and($sugerida(['location_id' => '']))->toBe($sugerida());

    // Loja da empresa vizinha, ou loja que a pessoa não vê: a mesma recusa.
    $curva(['location_id' => EstoqueFixture::locationId((int) $this->vizinha->id, '-VLOJ-V')])->assertStatus(422);
    Spatie\Permission\Models\Permission::findOrCreate('location.'.$this->lojaA, 'web');
    $soA = $this->usuarioComPermissoes(['purchase.create'], $this->empresa);
    $soA->givePermissionTo('location.'.$this->lojaA);
    CaixaDaLoja::entrar($this, $soA->fresh());
    $curva(['location_id' => $this->lojaB])->assertStatus(422);
    expect($sugerida(['location_id' => $this->lojaA]))->toBe(['P' => 12, 'M' => 4, 'G' => 4]);
});
