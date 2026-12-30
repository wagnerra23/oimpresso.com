<?php

declare(strict_types=1);
// Cobre UC-VLOJ-779 e UC-VLOJ-780 (a tabela de preço que a vendedora não tem, e o limite de desconto na venda pela integração).

use App\Services\Loja\RegrasDaLoja;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Permission;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * P16. Peça de 100,00, teto de 10%. Tabela Atacado: 70,00 por peça.
 *
 * CONTA À MÃO: vender a 70,00 pela tabela Atacado não é desconto de quem tem a tabela; de quem não tem, são 30%.
 *   integração: 90,00 = 10% → passa; 89,00 = 11% → recusa; 95,00 com 5% no total = 90,25 → passa; com 6% = 89,30 → recusa.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    if (! file_exists(storage_path('oauth-public.key'))) {
        \Illuminate\Support\Facades\Artisan::call('passport:keys', ['--force' => true]);
    }
    CaixaDaLoja::semRede();
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $mu);
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    DB::table('business')->where('id', $this->biz)->update(['common_settings' => null]);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->pessoa = function (array $mais = [], ?float $teto = 10.0) {
        $u = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'edit_product_discount_from_sale_screen', 'edit_product_price_from_sale_screen', 'direct_sell.access', 'direct_sell.update', 'sell.update', ...$mais], $this->empresa);
        $u->forceFill(['max_sales_discount_percent' => $teto])->save();

        return $u;
    };
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 100.0, [$this->loja => 200.0]);
    $this->v = (int) $this->peca->variations[0]['variation_id'];
    $this->atacado = CaixaDaLoja::tabela($this->biz, [$this->v => 70.0]);
    Permission::findOrCreate('selling_price_group.'.$this->atacado, 'web');
    $this->semTabela = ($this->pessoa)();
    $this->comTabela = ($this->pessoa)(['selling_price_group.'.$this->atacado]);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', true);
    $this->vender = fn (float $preco, array $mais = [], ?int $cliente = null) => CaixaDaLoja::vender($this, $this->loja, $cliente ?? $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, $preco)], $preco, ['cash' => $preco], $mais);
    $this->total = fn (int $venda) => (float) DB::table('transactions')->where('id', $venda)->value('final_total');
    /** Pela integração, sem sessão. */
    $this->api = function (string $metodo, string $rota, array $corpo, ?object $quem = null) {
        session()->flush();
        Passport::actingAs($quem ?? $this->semTabela, [], 'api');
        $r = $this->json($metodo, '/connector/api/'.$rota, $corpo);
        auth()->shouldUse('web');

        return $r;
    };
    $this->naApi = function (float $preco, array $mais = [], array $item = [], ?object $quem = null): array {
        $antes = (int) DB::table('transactions')->max('id');
        $r = ($this->api)('POST', 'sell', ['sells' => [$mais + ['location_id' => $this->loja, 'contact_id' => $this->cliente, 'status' => 'final', 'payments' => [['amount' => 1, 'method' => 'cash']],
            'products' => [$item + ['product_id' => $this->peca->productId, 'variation_id' => $this->v, 'quantity' => 1, 'unit_price' => $preco]]]]], $quem);

        return [(int) DB::table('transactions')->where('id', '>', $antes)->where('type', 'sell')->value('id'), json_encode($r->json(), JSON_UNESCAPED_UNICODE)];
    };
});

it('UC-VLOJ-779 · pedido com a tabela de preço que a vendedora não tem é recusado, na venda e na edição; quem tem usa', function (int $direta) {
    DB::table('cash_registers')->insert(array_map(fn ($u) => ['business_id' => $this->biz, 'location_id' => $this->loja, 'user_id' => $u->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()], [$this->semTabela, $this->comTabela]));
    $naTabela = ['price_group' => $this->atacado, 'default_price_group' => $this->atacado, 'is_direct_sale' => $direta];
    CaixaDaLoja::entrar($this, $this->semTabela);
    expect(($this->vender)(70, $naTabela))->toBe(0)->and(($this->vender)(70, ['default_price_group' => $this->atacado, 'price_group' => 0, 'is_direct_sale' => $direta]))->toBe(0);
    if ($direta === 1) {
        expect(CaixaDaLoja::recusa())->toContain('tabela de preço');
    }
    $cheia = ($this->vender)(100, ['is_direct_sale' => $direta, 'status' => 'draft']);
    expect($cheia)->toBeGreaterThan(0);

    CaixaDaLoja::entrar($this, $this->comTabela);
    $dela = ($this->vender)(70, $naTabela + ['status' => 'draft']);
    expect($dela)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->total)($dela))->toBe(70.0);

    // Editar: a tabela nova é recusada; a que a venda já tinha continua.
    CaixaDaLoja::entrar($this, $this->semTabela);
    $editar = function (int $venda, float $preco, ?int $tabela) use ($direta): string {
        $l = DB::table('transaction_sell_lines')->where('transaction_id', $venda)->first();
        $marca = 'ed '.uniqid();
        session()->forget('status');
        $pt = fn (float $n) => number_format($n, 2, ',', '');
        $r = $this->from("/sells/{$venda}/edit")->put("/pos/{$venda}", ['transaction_date' => now()->format('d/m/Y H:i'), 'contact_id' => $this->cliente, 'location_id' => $this->loja, 'status' => 'draft', 'discount_type' => 'percentage',
            'discount_amount' => '0,00', 'tax_rate_id' => null, 'shipping_charges' => '0,00', 'change_return' => '0,00', 'calcular_total_no_servidor' => 1, 'staff_note' => $marca, 'is_direct_sale' => $direta,
            'products' => [['transaction_sell_lines_id' => $l->id, 'product_id' => $l->product_id, 'variation_id' => $l->variation_id, 'quantity' => '1,00', 'unit_price' => $pt($preco), 'unit_price_inc_tax' => $pt($preco),
                'line_discount_amount' => '0,00', 'line_discount_type' => 'fixed', 'item_tax' => '0,00', 'tax_id' => null, 'imei_number' => '']]] + ($tabela === null ? [] : ['price_group' => $tabela]));

        return DB::table('transactions')->where('id', $venda)->value('staff_note') === $marca ? 'gravou' : (string) (session('status.msg') ?? $r->json('msg'));
    };
    expect($editar($cheia, 70, $this->atacado))->toContain('tabela de preço')->and(($this->total)($cheia))->toBe(100.0)
        ->and($editar($dela, 70, $this->atacado))->toBe('gravou')->and($editar($cheia, 100, null))->toBe('gravou');

    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', false);
    expect(($this->vender)(70, $naTabela))->toBeGreaterThan(0); // desligada, como antes
})->with([1, 0]);

it('UC-VLOJ-779 · a tabela do grupo da cliente vale para qualquer vendedora: quem escolheu foi a loja', function () {
    $grupo = (int) DB::table('customer_groups')->insertGetId(['business_id' => $this->biz, 'name' => 'Lojistas', 'amount' => 0, 'price_calculation_type' => 'selling_price_group', 'selling_price_group_id' => $this->atacado,
        'created_by' => $this->semTabela->id, 'created_at' => now(), 'updated_at' => now()]);
    CaixaDaLoja::entrar($this, $this->semTabela);
    $naTabela = ['price_group' => $this->atacado, 'default_price_group' => $this->atacado];
    expect(($this->vender)(70, $naTabela, CaixaDaLoja::cliente($this->biz, $grupo)))->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->vender)(70, $naTabela))->toBe(0);
});

it('UC-VLOJ-780 · a venda pela integração respeita o limite de desconto e a tabela; desligada, grava como antes', function () {
    foreach ([[89.0, [], []], [100.0, [], ['discount_type' => 'fixed', 'discount_amount' => 11]], [95.0, ['discount_type' => 'percentage', 'discount_amount' => 6], []]] as [$preco, $mais, $item]) {
        [$id, $texto] = ($this->naApi)($preco, $mais, $item);
        expect($id)->toBe(0)->and($texto)->toContain('limite de 10%');
    }
    [$id, $texto] = ($this->naApi)(70, ['selling_price_group_id' => $this->atacado]);
    expect($id)->toBe(0)->and($texto)->toContain('tabela de preço')->and(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(200.0);

    [$noLimite] = ($this->naApi)(90);
    [$somado] = ($this->naApi)(95, ['discount_type' => 'percentage', 'discount_amount' => 5]);
    [$daTabela] = ($this->naApi)(70, ['selling_price_group_id' => $this->atacado], [], $this->comTabela);
    expect([($this->total)($noLimite), ($this->total)($somado), ($this->total)($daTabela)])->toBe([90.0, 90.25, 70.0]);

    // Na edição, a mesma conta. Mudar só o texto da venda não mede nada.
    [$noLimite] = ($this->naApi)(90, ['status' => 'draft', 'payments' => []]); // com pagamento a API não edita
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $noLimite)->value('id');
    $r = ($this->api)('PUT', "sell/{$noLimite}", ['products' => [['sell_line_id' => $linha, 'unit_price' => 80]]]);
    expect((string) json_encode($r->json(), JSON_UNESCAPED_UNICODE))->toContain('limite de 10%')->and(($this->total)($noLimite))->toBe(90.0);
    ($this->api)('PUT', "sell/{$noLimite}", ['staff_note' => 'só o texto']);
    expect(DB::table('transactions')->where('id', $noLimite)->value('staff_note'))->toBe('só o texto');

    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', false);
    [$livre] = ($this->naApi)(50);
    expect(($this->total)($livre))->toBe(50.0);
});

it('UC-VALC-05 · pela integração, o desconto do total já dado não cresce sozinho: em reais com menos peças, em % com mais', function (bool $regraDaLoja) {
    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', $regraDaLoja);
    $orcamento = ['status' => 'draft', 'payments' => []];
    $edita = fn (int $venda, array $corpo) => (string) json_encode(($this->api)('PUT', "sell/{$venda}", $corpo)->json(), JSON_UNESCAPED_UNICODE);
    $item = fn (int $venda, float $qtd): array => ['products' => [['sell_line_id' => (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id'), 'quantity' => $qtd]]];

    // 100 × 100,00 = 10.000,00 − 1.000,00 = 10%, o limite dela.
    [$emReais] = ($this->naApi)(100, $orcamento + ['discount_type' => 'fixed', 'discount_amount' => 1000], ['quantity' => 100]);
    expect(($this->total)($emReais))->toBe(9000.0);
    expect($edita($emReais, $item($emReais, 20)))->toContain('limite de 10%')->and(($this->total)($emReais))->toBe(9000.0);
    $edita($emReais, $item($emReais, 100) + ['staff_note' => 'igual']);
    expect(DB::table('transactions')->where('id', $emReais)->value('staff_note'))->toBe('igual')->and(($this->total)($emReais))->toBe(9000.0);
    $edita($emReais, $item($emReais, 110));
    expect(($this->total)($emReais))->toBe(10000.0);
    $edita($emReais, $item($emReais, 20) + ['discount_amount' => 200]);
    expect(($this->total)($emReais))->toBe(1800.0);

    // 30% dados por quem não tem limite: 3 × 100,00 − 90,00 = 210,00.
    [$emPct] = ($this->naApi)(100, $orcamento + ['discount_type' => 'percentage', 'discount_amount' => 30], ['quantity' => 3], ($this->pessoa)([], null));
    expect(($this->total)($emPct))->toBe(210.0);
    expect($edita($emPct, $item($emPct, 30)))->toContain('limite de 10%')->and(($this->total)($emPct))->toBe(210.0);
    $edita($emPct, $item($emPct, 2));
    expect(($this->total)($emPct))->toBe(140.0);
})->with(['sem a regra da loja' => [false], 'com a regra da loja' => [true]]);
