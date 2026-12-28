<?php

declare(strict_types=1);
// Cobre UC-VLOJ-634 a UC-VLOJ-639 (o preço digitado abaixo do preço da peça é desconto da vendedora).

use App\Services\Loja\RegrasDaLoja;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * P16: com teto de 10%, digitar 50,00 numa peça de 100,00 gravava, porque a conta usava o preço digitado como valor cheio.
 *
 * Contas à mão (peça de 100,00, teto de 10%):
 *   digitar 90,00 = 10% → passa; 89,90 = 10,1% → recusa
 *   digitar 95,00 + 5% no total: 90,25 = 9,75% → passa; + 6%: 89,30 = 10,7% → recusa
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $mu);
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    DB::table('business')->where('id', $this->biz)->update(['common_settings' => null]);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->papel = [...CaixaDaLoja::VENDEDORA, 'edit_product_discount_from_sale_screen', 'direct_sell.access', 'direct_sell.update', 'sell.update'];
    $this->pessoa = function (array $mais, ?float $teto, $empresa = null) {
        $u = $this->usuarioComPermissoes([...$this->papel, ...$mais], $empresa ?? $this->empresa);
        $u->forceFill(['max_sales_discount_percent' => $teto])->save();

        return $u;
    };
    $this->vendedora = ($this->pessoa)(['edit_product_price_from_sale_screen'], 10.0);
    $this->semPreco = ($this->pessoa)([], null);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 100.0, [$this->loja => 200.0]);
    $this->v = (int) $this->peca->variations[0]['variation_id'];
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', true);
    /** Tabela de preço que a vendedora pode usar (sem a permissão, o pedido é recusado: UC-VLOJ-779). */
    $this->tabela = function (array $precos, string $tipo = 'fixed'): int {
        $id = CaixaDaLoja::tabela($this->biz, $precos, $tipo);
        $this->vendedora->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('selling_price_group.'.$id, 'web'));
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $id;
    };
    CaixaDaLoja::entrar($this, $this->vendedora);
    /** Uma peça pelo preço digitado, com desconto (%) no total. */
    $this->digitar = fn (float $preco, float $noTotal = 0, array $mais = [], float $qtd = 1, ?int $cliente = null) => CaixaDaLoja::vender($this, $this->loja, $cliente ?? $this->cliente,
        [CaixaDaLoja::linha($this->peca, 0, $qtd, $preco)], round($qtd * $preco * (100 - $noTotal) / 100, 2), ['cash' => round($qtd * $preco * (100 - $noTotal) / 100, 2)], $mais + ['discount_amount' => $noTotal]);
    $this->caixaAberto = fn ($quem) => DB::table('cash_registers')->insert(['business_id' => $this->biz, 'location_id' => $this->loja, 'user_id' => $quem->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    /** Editar mandando as linhas gravadas com o que mudou. @param array<int, array<string, mixed>> $mudou variação => campos */
    $this->editar = function (int $venda, array $mudou, array $novas = [], array $extra = []): string {
        $pt = fn ($n) => number_format((float) $n, 4, ',', '');
        $linhas = DB::table('transaction_sell_lines')->where('transaction_id', $venda)->orderBy('id')->get()->map(function ($l) use ($mudou) {
            $m = $mudou[(int) $l->variation_id] ?? [];

            return ['transaction_sell_lines_id' => $l->id, 'product_id' => $l->product_id, 'variation_id' => $l->variation_id, 'quantity' => $m['quantity'] ?? $l->quantity,
                'unit_price' => $m['preco'] ?? $l->unit_price_before_discount, 'unit_price_inc_tax' => $m['preco'] ?? $l->unit_price_inc_tax,
                'line_discount_amount' => $l->line_discount_amount, 'line_discount_type' => $l->line_discount_type];
        })->all();
        foreach ($novas as $n) {
            $linhas[] = array_intersect_key($n, array_flip(['product_id', 'variation_id', 'quantity', 'unit_price', 'unit_price_inc_tax', 'line_discount_amount', 'line_discount_type']));
        }
        $t = DB::table('transactions')->where('id', $venda)->first();
        $marca = 'edição '.uniqid();
        session()->forget('status');
        $r = $this->from("/sells/{$venda}/edit")->put("/pos/{$venda}", $extra + [
            'transaction_date' => \Carbon\Carbon::parse($t->transaction_date)->format('d/m/Y H:i'), 'contact_id' => $t->contact_id, 'location_id' => $t->location_id, 'status' => $t->status,
            'discount_type' => $t->discount_type ?: 'percentage', 'discount_amount' => $pt($t->discount_amount), 'tax_rate_id' => null, 'shipping_charges' => $pt(0), 'change_return' => $pt(0),
            'calcular_total_no_servidor' => 1, 'staff_note' => $marca,
            'products' => array_map(fn ($l) => ['item_tax' => $pt(0), 'tax_id' => null, 'imei_number' => ''] + array_map(fn ($c) => is_numeric($c) && ! is_int($c) ? $pt($c) : $c, $l), $linhas),
        ]);

        return DB::table('transactions')->where('id', $venda)->value('staff_note') === $marca ? 'gravou' : (string) (session('status.msg') ?? $r->json('msg'));
    };
    $this->total = fn (int $venda) => (float) DB::table('transactions')->where('id', $venda)->value('final_total');
});

it('UC-VLOJ-634 · 50,00 digitados numa peça de 100,00 passam do limite de 10%, na venda e no PDV; com a regra desligada, grava como antes', function (int $direta) {
    ($this->caixaAberto)($this->vendedora);
    $vender = fn (float $preco, float $noTotal = 0) => ($this->digitar)($preco, $noTotal, ['is_direct_sale' => $direta]);
    expect($vender(50))->toBe(0)->and($vender(89.90))->toBe(0)->and($vender(95, 6))->toBe(0)->and(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(200.0);
    if ($direta === 1) {
        expect(CaixaDaLoja::recusa())->toContain('limite de 10%');
    }
    $noLimite = $vender(90);
    $somado = $vender(95, 5);
    expect([$noLimite > 0, $somado > 0])->toBe([true, true])->and(($this->total)($noLimite))->toBe(90.0)->and(($this->total)($somado))->toBe(90.25)
        ->and(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(198.0);
    // Mais caro numa peça não paga o desconto da outra: 110 + 80 = 190, mas 20 de 210 cabe em 10% (9,5%); 110 + 70 não (30 de 210).
    $duas = fn (float $a, float $b) => CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, $a), CaixaDaLoja::linha($this->peca, 1, 1, $b)], $a + $b, ['cash' => $a + $b], ['is_direct_sale' => $direta]);
    expect($duas(110, 80))->toBeGreaterThan(0)->and($duas(110, 70))->toBe(0);

    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', false);
    $antes = $vender(50);
    expect($antes)->toBeGreaterThan(0)->and(($this->total)($antes))->toBe(50.0);
})->with([1, 0]);

it('UC-VLOJ-635 · na edição vale a mesma conta: nem em dois passos, nem na peça nova, nem levando mais do preço que a gerente deu', function (int $direta) {
    ($this->caixaAberto)($this->vendedora);
    $venda = ($this->digitar)(100, 0, ['status' => 'draft', 'is_direct_sale' => $direta]);
    expect($venda)->toBeGreaterThan(0)->and(($this->editar)($venda, [$this->v => ['preco' => 80]]))->toContain('limite de 10%')->and(($this->total)($venda))->toBe(100.0);
    expect(($this->editar)($venda, [$this->v => ['preco' => 92]]))->toBe('gravou')->and(($this->total)($venda))->toBe(92.0);
    // De 92 para 84 são 8,7%, mas da peça são 16%. E 92 com mais 5% no total = 87,40: 12,6%.
    expect(($this->editar)($venda, [$this->v => ['preco' => 84]]))->toContain('limite de 10%')
        ->and(($this->editar)($venda, [], [], ['discount_type' => 'percentage', 'discount_amount' => '5,00']))->toContain('limite de 10%')
        ->and(($this->editar)($venda, [], [CaixaDaLoja::linha($this->peca, 1, 1, 50)]))->toContain('limite de 10%')
        ->and(($this->total)($venda))->toBe(92.0);

    // A gerente vendeu por 60,00: a vendedora salva a venda como está, mas não leva três por esse preço.
    $gerente = ($this->pessoa)(['edit_product_price_from_sale_screen'], null);
    ($this->caixaAberto)($gerente);
    CaixaDaLoja::entrar($this, $gerente);
    $dela = ($this->digitar)(60, 0, ['status' => 'draft', 'is_direct_sale' => $direta]);
    CaixaDaLoja::entrar($this, $this->vendedora);
    expect(($this->editar)($dela, []))->toBe('gravou')->and(($this->editar)($dela, [], [CaixaDaLoja::linha($this->peca, 1, 1, 100)]))->toBe('gravou')
        ->and(($this->editar)($dela, [$this->v => ['quantity' => 3]]))->toContain('limite de 10%')->and(($this->total)($dela))->toBe(160.0);

    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', false);
    expect(($this->editar)($venda, [$this->v => ['preco' => 50]]))->toBe('gravou')->and(($this->total)($venda))->toBe(50.0);
})->with([1, 0]);

it('UC-VLOJ-636 · o preço que a própria loja baixou não é desconto dela: tabela, promoção, quantidade, grupo, funcionária e etiqueta que mudou depois', function () {
    // Cada caso: o preço da loja passa; 11% abaixo dele, não.
    $confere = function (string $caso, float $preco, array $mais = [], float $qtd = 1, ?int $cliente = null) {
        expect(($this->digitar)($preco, 0, $mais, $qtd, $cliente))->toBeGreaterThan(0, $caso.': '.CaixaDaLoja::recusa())
            ->and(($this->digitar)(round($preco * 0.89, 2), 0, $mais, $qtd, $cliente))->toBe(0, $caso);
    };
    $tabela = ($this->tabela)([$this->v => 70.0]);
    $confere('tabela', 70, ['price_group' => $tabela, 'default_price_group' => $tabela]);
    expect(($this->digitar)(70))->toBe(0); // o preço da tabela sem a venda estar nela é desconto
    $pct = ($this->tabela)([$this->v => 75.0], 'percentage');
    $confere('tabela em %', 75, ['price_group' => $pct]);

    $this->regras->definir($this->biz, 'pedido_por_grade', true);
    DB::table('loja_faixas_de_preco')->insert(['business_id' => $this->biz, 'minimo' => 12, 'desconto_pct' => 20, 'updated_by' => $this->vendedora->id, 'created_at' => now(), 'updated_at' => now()]);
    $confere('quantidade', 80, [], 12);
    expect(($this->digitar)(80, 0, [], 11))->toBe(0);

    $grupo = (int) DB::table('customer_groups')->insertGetId(['business_id' => $this->biz, 'name' => 'Grupo VLOJ', 'amount' => -15, 'price_calculation_type' => 'percentage', 'created_by' => $this->vendedora->id, 'created_at' => now(), 'updated_at' => now()]);
    $confere('grupo do cliente', 85, [], 1, CaixaDaLoja::cliente($this->biz, $grupo));

    $this->regras->definir($this->biz, 'compra_da_funcionaria', true);
    $colega = CaixaDaLoja::cliente($this->biz);
    DB::table('loja_funcionarias')->insert(['business_id' => $this->biz, 'user_id' => $this->semPreco->id, 'contact_id' => $colega, 'desconto_pct' => 30, 'limite' => 500, 'updated_by' => $this->vendedora->id, 'created_at' => now(), 'updated_at' => now()]);
    $confere('funcionária', 70, [], 1, $colega);

    // Promoção de 25% (75,00). O orçamento feito nela continua valendo depois que ela acaba.
    $this->regras->definir($this->biz, 'promocao_no_caixa', true);
    $promo = CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 25, [], [$this->v]);
    $confere('promoção', 75);
    $orcamento = ($this->digitar)(75, 0, ['status' => 'draft']);
    DB::table('discounts')->where('id', $promo)->update(['is_active' => 0]);
    expect(($this->digitar)(75))->toBe(0)->and(($this->editar)($orcamento, [], [CaixaDaLoja::linha($this->peca, 1, 1, 95)]))->toBe('gravou')->and(($this->total)($orcamento))->toBe(170.0);

    // Etiqueta que subiu de 100 para 130 depois do orçamento: o orçamento segue a 100,00; venda nova parte dos 130.
    $velho = ($this->digitar)(100, 0, ['status' => 'draft']);
    $this->travel(1)->days();
    DB::table('variations')->where('id', $this->v)->update(['default_sell_price' => 130, 'sell_price_inc_tax' => 130, 'updated_at' => now()]);
    expect(($this->editar)($velho, [], [CaixaDaLoja::linha($this->peca, 1, 1, 95)]))->toBe('gravou')->and(($this->digitar)(100))->toBe(0)->and(($this->digitar)(117))->toBeGreaterThan(0, CaixaDaLoja::recusa());
});

it('UC-VLOJ-637 · quem não pode mudar preço não tem o campo na Nova venda, e o servidor recusa; com a regra desligada, digita como antes', function () {
    CaixaDaLoja::entrar($this, $this->semPreco); // sem teto: aqui quem segura é a permissão
    ($this->caixaAberto)($this->semPreco);
    $pode = fn () => $this->get('/sells/create')->assertOk()->viewData('page')['props']['permissions']['editPrice'];
    expect($pode())->toBeFalse()->and(($this->digitar)(95))->toBe(0)->and(CaixaDaLoja::recusa())->toBe('Seu perfil não pode vender abaixo do preço de tabela.')->and(($this->digitar)(95, 0, ['is_direct_sale' => 0]))->toBe(0);
    // Mandar o preço cheio num campo e o menor no outro, ou dizer que é material por medida, também não.
    $calada = array_replace(CaixaDaLoja::linha($this->peca, 0, 1, 100), ['unit_price_inc_tax' => 60]);
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [$calada], 60, ['cash' => 60]))->toBe(0)
        ->and(($this->digitar)(50, 0, ['producao_linhas' => [['pecas' => 1, 'largura_m' => 1, 'altura_m' => 1]]]))->toBe(0);
    // O desconto declarado continua sendo da permissão de desconto, que ela tem.
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 100, 10, 'percentage')], 90, ['cash' => 90]))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    $venda = ($this->digitar)(100, 0, ['status' => 'draft']);
    expect(($this->editar)($venda, [$this->v => ['preco' => 90]]))->toBe('Seu perfil não pode vender abaixo do preço de tabela.')->and(($this->editar)($venda, []))->toBe('gravou');

    CaixaDaLoja::entrar($this, $this->vendedora);
    expect($pode())->toBeTrue();

    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', false);
    CaixaDaLoja::entrar($this, $this->semPreco);
    expect($pode())->toBeTrue()->and(($this->digitar)(95))->toBeGreaterThan(0, CaixaDaLoja::recusa());
});

it('UC-VLOJ-638 · a gerente libera o preço digitado como libera o desconto: só aquela venda, até o limite dela', function () {
    $gerente = ($this->pessoa)(['edit_product_price_from_sale_screen'], 30.0);
    $gerente->forceFill(['username' => 'ger'.uniqid(), 'password' => Hash::make('Senha-ficticia-88'), 'status' => 'active', 'allow_login' => 1])->save();
    $vender = function (float $preco, array $mais = []) {
        $id = ($this->digitar)($preco, 0, $mais);
        $this->pedido = (string) session('errors')?->first('precisa_da_gerente');

        return $id;
    };
    $liberar = fn () => $this->postJson('/sells/liberar-desconto', ['pedido' => $this->pedido, 'username' => $gerente->username, 'password' => 'Senha-ficticia-88']);
    expect($vender(60))->toBe(0); // 40%: passa também do limite dela
    $liberar()->assertUnprocessable()->assertJsonPath('message', 'O desconto passa também do limite de quem está liberando.');
    expect($vender(75))->toBe(0)->and($this->pedido)->not->toBe('');
    $liberar()->assertOk();
    expect($vender(74))->toBe(0);
    $venda = $vender(75);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->total)($venda))->toBe(75.0)->and($vender(75))->toBe(0);

    // Na tabela de 50,00 a conta parte dos 50,00: 40,00 são 20%, e a gerente vê a mesma conta.
    $tabela = ($this->tabela)([$this->v => 50.0]);
    expect($vender(40, ['price_group' => $tabela]))->toBe(0);
    $liberar()->assertOk();
    expect($vender(40, ['price_group' => $tabela]))->toBeGreaterThan(0, CaixaDaLoja::recusa());
});

it('UC-VLOJ-639 · a tabela de preço da empresa vizinha não serve de preço aqui, e a regra daqui não muda a venda de lá', function () {
    $vizinha = $this->seededSupportClientTenant();
    DB::table('business')->where('id', $vizinha->id)->update(['common_settings' => null]);
    $dela = CaixaDaLoja::tabela((int) $vizinha->id, [$this->v => 40.0]);
    expect(($this->digitar)(40, 0, ['price_group' => $dela]))->toBe(0); // a tabela de outra empresa nem passa da porta

    $lojaDela = EstoqueFixture::locationId((int) $vizinha->id, '-VLOJ-V');
    $peca = CaixaDaLoja::peca((int) $vizinha->id, ['P'], 100.0, [$lojaDela => 5.0]);
    CaixaDaLoja::entrar($this, ($this->pessoa)([], 10.0, $vizinha));
    $venda = CaixaDaLoja::vender($this, $lojaDela, CaixaDaLoja::cliente((int) $vizinha->id), [CaixaDaLoja::linha($peca, 0, 1, 50)], 50, ['cash' => 50]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(EstoqueFixture::currentStock($peca, 0, $lojaDela))->toBe(4.0);
});
