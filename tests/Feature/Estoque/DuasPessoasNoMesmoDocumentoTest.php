<?php

declare(strict_types=1);

use App\Domain\Fsm\SideEffects\CancelarVendaCascade;
use App\Http\Middleware\UmPorVez;
use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use App\Utils\Util;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\Support\EstoqueFixture;
use Tests\Support\FabricacaoFixture;
use Tests\Support\SuprimentosFixture as S;

/**
 * Duas pessoas no mesmo documento ao mesmo tempo (UC-EST-67 a UC-EST-70): dois processos PHP de verdade, cada um com a
 * conexão dele, soltos juntos em cima da linha de saldo. Grava de fato e limpa no fim, por isso sem DatabaseTransactions.
 *
 * @covers-us US-ESTOQUE-013
 */
const DP_PERMISSOES = ['purchase.view', 'purchase.create', 'purchase.update', 'purchase.delete', 'sell.view', 'sell.create', 'sell.update', 'sell.delete', 'direct_sell.access',
    'access_sell_return', 'purchase_order.view_all', 'purchase_order.create', 'manufacturing.access_production', 'manufacturing.access_recipe', 'superadmin'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->ultima = (int) DB::table('transactions')->max('id');
    $this->pessoa = S::entrar($this, DP_PERMISSOES);
    $this->local = S::local();
    $this->destino = S::local();
    $this->fornecedor = S::fornecedor();
    $this->peca = EstoqueFixture::singleProduct(S::BIZ);
    $this->produtos = [$this->peca];
    $this->config = [];
    $this->saldo = fn ($p = null, ?int $l = null): float => S::saldo($p ?? $this->peca, $l ?? $this->local);
    $this->comprar = fn (float $q, array $extra = []): Transaction => Transaction::findOrFail(S::comprar($this, $this->local, $this->fornecedor, [S::item($this->peca, (string) $q)], (string) ($q * 10), $extra)->id);

    /** Solta os pedidos juntos: os dois só passam da linha de saldo quando os dois já chegaram onde iam esperar. */
    $this->juntos = function (array $pedidos, string $prender = ''): array {
        $c = config('database.connections.'.config('database.default'));
        $trava = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['database']}", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $trava->beginTransaction();
        $trava->query('SELECT id FROM variation_location_details WHERE product_id IN ('.implode(',', array_map(fn ($p) => $p->productId, $this->produtos)).') FOR UPDATE')->fetchAll();
        if ($prender !== '') {
            $trava->query("SELECT id FROM {$prender} FOR UPDATE")->fetchAll();
        }
        // Parado na linha de saldo ou esperando a vez do documento: nos dois casos já não anda sozinho.
        $parados = fn (): int => (int) $trava->query("SELECT COUNT(*) FROM information_schema.processlist p LEFT JOIN information_schema.innodb_trx t ON t.trx_mysql_thread_id = p.id
            WHERE p.db = DATABASE() AND (t.trx_state = 'LOCK WAIT' OR p.state LIKE 'User lock%')")->fetchColumn();
        $processos = [];
        foreach ($pedidos as $i => [$metodo, $uri, $corpo]) {
            $processos[$i] = new Process([PHP_BINARY, base_path('tests/Support/pedido_em_outro_processo.php'), json_encode(['user' => (int) $this->pessoa->id, 'config' => $this->config, 'metodo' => $metodo, 'uri' => $uri,
                'body' => $corpo, 'server' => ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json']], JSON_THROW_ON_ERROR)], base_path(), null, null, 60);
            $processos[$i]->start();
            for ($t = 0; $t < 100 && $parados() <= $i && $processos[$i]->isRunning(); $t++) {
                usleep(150_000); // o segundo só sai quando o primeiro já parou. Abaixo de 0,1 s o MySQL repete a leitura anterior
            }
        }
        for ($t = 0; $t < 200 && $parados() < count($pedidos) && array_filter($processos, fn (Process $p) => $p->isRunning()) !== []; $t++) {
            usleep(150_000);
        }
        expect($parados())->toBe(count($pedidos), 'os pedidos não se encontraram: '.implode("\n", array_map(fn (Process $p) => $p->getOutput().$p->getErrorOutput(), $processos)));
        $trava->rollBack();

        return array_map(function (Process $p): array {
            $p->wait();
            preg_match('/^@@(.+)$/m', $p->getOutput(), $m);

            return (array) json_decode($m[1] ?? '{}', true) + ['saida' => $p->getOutput().$p->getErrorOutput()];
        }, $processos);
    };
    /** Venda de 6 das 10 da compra, já tirada do saldo e do lote. @return array{0: int, 1: int, 2: int} venda, lote e linha da venda */
    $this->vender = function (Transaction $compra, array $extra = []): array {
        $venda = (int) DB::table('transactions')->insertGetId($extra + ['business_id' => S::BIZ, 'location_id' => $this->local, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'invoice_no' => 'DP-'.uniqid(), 'contact_id' => $this->fornecedor,
            'transaction_date' => now(), 'total_before_tax' => 60, 'final_total' => 60, 'created_by' => $this->pessoa->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $linha = (int) DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $venda, 'product_id' => $this->peca->productId, 'variation_id' => $this->peca->variationId(), 'quantity' => 6,
            'unit_price' => 10, 'unit_price_before_discount' => 10, 'unit_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $lote = (int) DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('id');
        DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => $linha, 'purchase_line_id' => $lote, 'quantity' => 6, 'qty_returned' => 0]);
        DB::table('purchase_lines')->where('id', $lote)->update(['quantity_sold' => 6]);
        EstoqueFixture::setStock($this->peca, 0, $this->local, 4);

        return [$venda, $lote, $linha];
    };
    $this->excluir = fn (string $uri): array => ($this->juntos)([['DELETE', $uri, []], ['DELETE', $uri, []]]);
});

afterEach(function () {
    if (! isset($this->produtos)) {
        return;
    }
    foreach (['contrato_de_fornecimento', 'compra_para_filiais'] as $regra) {
        app(RegrasDeSuprimentos::class)->definir(S::BIZ, $regra, false);
    }
    DB::table('estoque_pedidos_filial')->where('created_by', $this->pessoa->id)->delete();
    $contratos = DB::table('compras_contratos')->where('contact_id', $this->fornecedor)->pluck('id');
    DB::table('compras_contrato_itens')->whereIn('contrato_id', $contratos)->delete();
    DB::table('compras_contratos')->whereIn('id', $contratos)->delete();
    $feitas = DB::table('transactions')->where('id', '>', $this->ultima)->whereIn('location_id', [$this->local, $this->destino])->pluck('id');
    DB::table('transaction_sell_lines_purchase_lines')->whereIn('purchase_line_id', DB::table('purchase_lines')->whereIn('transaction_id', $feitas)->pluck('id'))->delete();
    foreach (['transaction_sell_lines', 'purchase_lines', 'stock_adjustment_lines', 'transaction_payments'] as $tabela) {
        DB::table($tabela)->whereIn('transaction_id', $feitas)->delete();
    }
    $ocorrencias = DB::table('devolucao_ocorrencias')->whereIn('origem_transaction_id', $feitas)->pluck('id');
    foreach (['devolucao_ocorrencia_itens', 'devolucao_lancamentos'] as $tabela) {
        DB::table($tabela)->whereIn('ocorrencia_id', $ocorrencias)->delete();
    }
    DB::table('devolucao_ocorrencias')->whereIn('id', $ocorrencias)->delete();
    DB::table('activity_log')->where('causer_id', $this->pessoa->id)->where('causer_type', 'App\\User')->delete();
    DB::table('transactions')->whereIn('id', $feitas)->whereNotNull('transfer_parent_id')->delete();
    DB::table('transactions')->whereIn('id', $feitas)->delete();
    $produtos = array_map(fn ($p) => $p->productId, $this->produtos);
    DB::table('mfg_recipe_ingredients')->whereIn('mfg_recipe_id', DB::table('mfg_recipes')->whereIn('product_id', $produtos)->pluck('id'))->delete();
    DB::table('mfg_recipes')->whereIn('product_id', $produtos)->delete();
    foreach (['variation_location_details', 'variations', 'product_variations'] as $tabela) {
        DB::table($tabela)->whereIn('product_id', $produtos)->delete();
    }
    DB::table('products')->whereIn('id', $produtos)->delete();
    DB::table('contacts')->where('id', $this->fornecedor)->delete();
    DB::table('model_has_permissions')->where('model_id', $this->pessoa->id)->where('model_type', 'App\\User')->delete();
    DB::table('business_locations')->whereIn('id', [$this->local, $this->destino])->delete();
    if (Schema::hasTable('fin_titulos')) {
        DB::table('fin_titulos')->where('created_by', $this->pessoa->id)->delete();
    }
    DB::table('users')->where('id', $this->pessoa->id)->delete();
});

it('UC-EST-67 · a mesma compra excluída em duas telas sai do estoque uma vez', function () {
    ($this->comprar)(20);
    $compra = ($this->comprar)(10);
    ($this->excluir)("/purchases/{$compra->id}");
    expect(($this->saldo)())->toBe(20.0)->and(Transaction::find($compra->id))->toBeNull();
});

it('UC-EST-67 · o mesmo ajuste excluído em duas telas volta ao estoque uma vez', function () {
    ($this->comprar)(10);
    $this->post('/stock-adjustments', S::ajuste($this->local, $this->peca, '4'));
    expect(($this->saldo)())->toBe(6.0);
    $id = (int) DB::table('transactions')->where('location_id', $this->local)->where('type', 'stock_adjustment')->value('id');
    ($this->excluir)("/stock-adjustments/{$id}");
    expect(($this->saldo)())->toBe(10.0);
});

it('UC-EST-67 · a mesma venda excluída em duas telas volta ao estoque uma vez', function () {
    $compra = ($this->comprar)(10);
    [$venda, $lote] = ($this->vender)($compra);
    ($this->excluir)("/pos/{$venda}");
    expect(($this->saldo)())->toBe(10.0)->and((float) DB::table('purchase_lines')->where('id', $lote)->value('quantity_sold'))->toBe(0.0);
});

it('UC-EST-67 · a mesma transferência excluída em duas telas volta uma vez, nas duas filiais', function () {
    ($this->comprar)(10);
    $this->post('/stock-transfers', S::transferencia($this->local, $this->destino, $this->peca, '4'));
    expect([($this->saldo)(), ($this->saldo)(null, $this->destino)])->toBe([6.0, 4.0]);
    $id = (int) DB::table('transactions')->where('location_id', $this->local)->where('type', 'sell_transfer')->value('id');
    ($this->excluir)("/stock-transfers/{$id}");
    expect([($this->saldo)(), ($this->saldo)(null, $this->destino)])->toBe([10.0, 0.0]);
});

it('UC-EST-67 · a mesma devolução ao fornecedor excluída em duas telas volta uma vez', function () {
    $compra = ($this->comprar)(10);
    $linha = (int) DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('id');
    $this->post('/purchase-return', ['transaction_id' => $compra->id, 'returns' => [$linha => '4'], 'tax_amount' => '0']);
    expect(($this->saldo)())->toBe(6.0);
    $id = (int) DB::table('transactions')->where('return_parent_id', $compra->id)->value('id');
    ($this->excluir)("/purchase-return/{$id}");
    expect(($this->saldo)())->toBe(10.0);
});

it('UC-EST-68 · duas devoluções da mesma compra ao mesmo tempo não deixam o saldo negativo', function () {
    $compra = ($this->comprar)(10);
    $linha = (int) DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('id');
    $devolver = ['POST', '/purchase-return', ['transaction_id' => $compra->id, 'returns' => [$linha => '8'], 'tax_amount' => '0']];
    ($this->juntos)([$devolver, $devolver]);
    expect(($this->saldo)())->toBe(2.0)->and(DB::table('transactions')->where('return_parent_id', $compra->id)->count())->toBe(1);
});

it('UC-EST-69 · a mesma ordem finalizada em duas telas produz e gasta uma vez', function () {
    ($this->comprar)(100);
    $this->produtos[] = $pronto = EstoqueFixture::singleProduct(S::BIZ);
    EstoqueFixture::setStock($pronto, 0, $this->local, 0);
    FabricacaoFixture::receita($pronto, [$this->peca->variationId() => 2.0]);
    $ingrediente = (int) DB::table('mfg_recipe_ingredients')->where('variation_id', $this->peca->variationId())->value('id');
    $corpo = ['transaction_date' => now()->format('d/m/Y H:i'), 'location_id' => $this->local, 'final_total' => '1', 'variation_id' => $pronto->variationId(), 'quantity' => '10'];
    $this->post('/manufacturing/production', $corpo + ['ingredients' => [$ingrediente => ['quantity' => '20']]]);
    $ordem = (int) DB::table('transactions')->where('location_id', $this->local)->where('type', 'production_purchase')->value('id');
    $consumo = (int) DB::table('transactions')->where('mfg_parent_production_purchase_id', $ordem)->value('id');
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $consumo)->value('id');
    $finalizar = ['PUT', "/manufacturing/production/{$ordem}", $corpo + ['finalize' => 1, 'ingredients' => [$linha => ['quantity' => '20']]]];
    ($this->juntos)([$finalizar, $finalizar]);
    expect([($this->saldo)($pronto), ($this->saldo)()])->toBe([10.0, 80.0]);
});

it('UC-EST-70 · duas entradas do mesmo pedido ao mesmo tempo somam no recebido', function () {
    $pedido = (int) DB::table('transactions')->insertGetId(['business_id' => S::BIZ, 'location_id' => $this->local, 'type' => 'purchase_order', 'status' => 'ordered', 'ref_no' => 'DP-'.uniqid(), 'contact_id' => $this->fornecedor,
        'transaction_date' => now(), 'total_before_tax' => 100, 'final_total' => 100, 'created_by' => $this->pessoa->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $linha = (int) DB::table('purchase_lines')->insertGetId(['transaction_id' => $pedido, 'product_id' => $this->peca->productId, 'variation_id' => $this->peca->variationId(), 'quantity' => 10, 'purchase_price' => 10,
        'purchase_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    EstoqueFixture::setStock($this->peca, 0, $this->local, 0);
    $receber = fn (string $q): array => ['POST', '/purchases', S::compra($this->local, $this->fornecedor, [S::item($this->peca, $q, '10', ['purchase_order_line_id' => $linha])], (string) ((int) $q * 10), ['purchase_order_ids' => [$pedido]])];
    ($this->juntos)([$receber('4'), $receber('6')], "purchase_lines WHERE id = {$linha}");
    expect(($this->saldo)())->toBe(10.0)->and((float) DB::table('purchase_lines')->where('id', $linha)->value('po_quantity_purchased'))->toBe(10.0)
        ->and(DB::table('transactions')->where('id', $pedido)->value('status'))->toBe('completed');
});

it('UC-SUPRI-55 · dois pedidos juntos não passam do contrato, um pela tela do pedido e outro pelo contrato', function () {
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'contrato_de_fornecimento', true);
    app(Util::class)->setAndGetReferenceCount('purchase_order', S::BIZ);
    $this->postJson('/suprimentos/compras/contratos', ['fornecedor' => $this->fornecedor, 'numero' => 'DP-1', 'inicio' => now()->toDateString(), 'fim' => now()->addYear()->toDateString(),
        'itens' => [['produto' => $this->peca->variationId(), 'quantidade' => 100, 'preco' => 8]]])->assertOk();
    $item = DB::table('compras_contrato_itens')->where('variation_id', $this->peca->variationId())->value('id');
    $pedir = ['POST', "/suprimentos/compras/contratos/{$item}/pedir", ['quantidade' => 60, 'local' => $this->local]];
    $digitar = ['POST', '/purchase-order', array_merge(S::compra($this->local, $this->fornecedor, [S::item($this->peca, '60', '8')], '480'), ['ref_no' => '', 'transaction_date' => now()->format('d/m/Y H:i')])];
    $r = ($this->juntos)([$pedir, $digitar], "reference_counts WHERE ref_type = 'purchase_order' AND business_id = ".S::BIZ);
    expect((float) DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.type', 'purchase_order')->where('t.location_id', $this->local)->sum('l.quantity'))
        ->toBe(60.0, json_encode($r, JSON_UNESCAPED_UNICODE));
});

it('UC-SUPRI-55 · a mesma compra dividida em duas telas não reparte mais do que chegou', function () {
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'compra_para_filiais', true);
    $compra = ($this->comprar)(10);
    app(Util::class)->setAndGetReferenceCount('stock_transfer', S::BIZ);
    $dividir = ['POST', "/suprimentos/deposito/dividir/{$compra->id}-{$this->peca->variationId()}/dividir", ['partes' => [['filial' => $this->destino, 'quantidade' => 8]]]];
    ($this->juntos)([$dividir, $dividir], "reference_counts WHERE ref_type = 'stock_transfer' AND business_id = ".S::BIZ);
    expect((float) DB::table('estoque_pedidos_filial')->where('purchase_id', $compra->id)->sum('quantidade'))->toBe(8.0);
});

it('UC-EST-80 · cancelar a venda junto com excluir ou com devolver mexe no estoque uma vez', function (string $outro, bool $cancelaAntes) {
    $compra = ($this->comprar)(10);
    $agora = ['created_at' => now(), 'updated_at' => now()];
    $processo = (int) DB::table('sale_processes')->insertGetId(['business_id' => S::BIZ, 'key' => 'dp_'.uniqid(), 'name' => 'Venda do teste'] + $agora);
    $etapa = fn (string $k, bool $fim): int => (int) DB::table('sale_process_stages')->insertGetId(['process_id' => $processo, 'key' => $k, 'name' => $k, 'is_terminal' => $fim, 'is_cancelled' => $fim] + $agora);
    [$aberta, $cancelada] = [$etapa('aberta', false), $etapa('cancelada', true)];
    DB::table('sale_stage_actions')->insert(['stage_id' => $aberta, 'key' => 'cancelar_venda', 'label' => 'Cancelar', 'target_stage_id' => $cancelada, 'side_effect_class' => CancelarVendaCascade::class] + $agora);
    [$venda, $lote, $linha] = ($this->vender)($compra, ['current_stage_id' => $aberta]);
    $cancelar = ['POST', "/sells/{$venda}/fsm-action", ['action_key' => 'cancelar_venda', 'payload' => ['motivo' => 'teste']]];
    $pedidos = [$cancelar, $outro === 'excluir' ? ['DELETE', "/pos/{$venda}", []]
        : ['POST', '/sell-return', ['transaction_id' => $venda, 'invoice_no' => '', 'discount_type' => 'fixed', 'discount_amount' => '0', 'tax_id' => '', 'tax_amount' => '0', 'tax_percent' => '0', 'transaction_date' => now()->format('d/m/Y H:i'),
            'products' => [['sell_line_id' => $linha, 'quantity' => '5', 'unit_price_inc_tax' => '10']]]]];
    $r = ($this->juntos)($cancelaAntes ? $pedidos : array_reverse($pedidos));
    DB::table('sale_processes')->where('id', $processo)->delete();
    expect(($this->saldo)())->toBe(10.0, json_encode($r, JSON_UNESCAPED_UNICODE))->and((float) DB::table('purchase_lines')->where('id', $lote)->value('quantity_sold'))->toBe(0.0);
})->with(['excluir', 'devolver'])->with([true, false]);

it('UC-EST-80 · quem cancela a venda por outra porta espera a mesma fila, e ela solta quando a gravação termina', function () {
    [$venda] = ($this->vender)(($this->comprar)(10));
    config(['database.connections.outra' => config('database.connections.'.config('database.default'))]);
    $livre = fn (): int => (int) DB::connection('outra')->scalar('SELECT IS_FREE_LOCK(?)', ['documento:'.S::BIZ.':'.$venda]);
    DB::transaction(function () use ($venda, $livre): void {
        app(CancelamentoDaVenda::class)->aplicar(S::BIZ, $venda, 'teste');
        expect($livre())->toBe(0);
    });
    expect($livre())->toBe(1)->and(($this->saldo)())->toBe(10.0);
    DB::purge('outra');
});

it('UC-EST-80 · a devolução pela tela nova e pelo formulário antigo ao mesmo tempo não deixam o saldo negativo', function (bool $novaAntes) {
    $this->config = ['feature-flags.forced_on' => 'useV2ComprasDevolucoes'];
    $compra = ($this->comprar)(10);
    $linha = (int) DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('id');
    $pedidos = [['POST', "/purchase-return/compra/{$compra->id}/concluir", ['itens' => [['purchase_line_id' => $linha, 'quantidade' => 8]]]],
        ['POST', '/purchase-return', ['transaction_id' => $compra->id, 'returns' => [$linha => '8'], 'tax_amount' => '0']]];
    $r = ($this->juntos)($novaAntes ? $pedidos : array_reverse($pedidos));
    expect(($this->saldo)())->toBe(2.0, json_encode($r, JSON_UNESCAPED_UNICODE));
})->with([true, false]);

it('UC-EST-81 · as duas entradas de um pedido excluídas ao mesmo tempo devolvem tudo a ele', function () {
    $pedido = (int) DB::table('transactions')->insertGetId(['business_id' => S::BIZ, 'location_id' => $this->local, 'type' => 'purchase_order', 'status' => 'ordered', 'ref_no' => 'DP-'.uniqid(), 'contact_id' => $this->fornecedor,
        'transaction_date' => now(), 'total_before_tax' => 100, 'final_total' => 100, 'created_by' => $this->pessoa->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $linha = (int) DB::table('purchase_lines')->insertGetId(['transaction_id' => $pedido, 'product_id' => $this->peca->productId, 'variation_id' => $this->peca->variationId(), 'quantity' => 10, 'purchase_price' => 10,
        'purchase_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $entradas = array_map(fn (string $q) => S::comprar($this, $this->local, $this->fornecedor, [S::item($this->peca, $q, '10', ['purchase_order_line_id' => $linha])], (string) ((int) $q * 10), ['purchase_order_ids' => [$pedido]])->id, ['4', '6']);
    expect(DB::table('transactions')->where('id', $pedido)->value('status'))->toBe('completed');
    ($this->juntos)(array_map(fn ($id) => ['DELETE', "/purchases/{$id}", []], $entradas));
    expect(($this->saldo)())->toBe(0.0)->and((float) DB::table('purchase_lines')->where('id', $linha)->value('po_quantity_purchased'))->toBe(0.0)
        ->and(DB::table('transactions')->where('id', $pedido)->value('status'))->toBe('ordered');
});

it('UC-EST-67 · quem espera demais recebe o aviso, e outro documento não espera ninguém', function () {
    $presa = ($this->comprar)(10);
    $livre = ($this->comprar)(5);
    config(['database.connections.outra' => config('database.connections.'.config('database.default'))]);
    DB::connection('outra')->scalar('SELECT GET_LOCK(?, 0)', ['documento:'.S::BIZ.':'.$presa->id]);
    $pedir = function (int $id): mixed {
        $r = Request::create("/purchases/{$id}", 'DELETE', ['transaction_id' => $id], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $r->setUserResolver(fn () => $this->pessoa);

        return app(UmPorVez::class, ['espera' => 0])->handle($r, fn () => 'passou');
    };
    expect($pedir($livre->id))->toBe('passou')
        ->and($pedir($presa->id)->getData(true)['msg'])->toContain('Outra pessoa está gravando');
    DB::purge('outra');
    expect($pedir($presa->id))->toBe('passou')
        ->and((int) DB::scalar('SELECT IS_FREE_LOCK(?)', ['documento:'.S::BIZ.':'.$presa->id]))->toBe(1);
});

it('UC-EST-71 · o comando conta, só lendo, onde o estoque pode ter andado em dobro', function () {
    Artisan::call('estoque:conferir-dobro', ['--business' => S::BIZ, '--desde' => '2099-01-01']);
    expect(Artisan::output())->toContain('Nenhum documento com sinal');

    $compra = ($this->comprar)(10);
    $agora = now();
    $nova = fn (array $campos): int => (int) DB::table('transactions')->insertGetId($campos + ['business_id' => S::BIZ, 'location_id' => $this->local, 'status' => 'final', 'transaction_date' => $agora,
        'total_before_tax' => 80, 'final_total' => 80, 'created_by' => $this->pessoa->id, 'essentials_duration' => 0, 'created_at' => $agora, 'updated_at' => $agora]);
    // Duas devoluções iguais no mesmo minuto; uma terceira, uma hora depois, é outro gesto e não vira sinal novo.
    $nova(['type' => 'purchase_return', 'return_parent_id' => $compra->id]);
    $nova(['type' => 'purchase_return', 'return_parent_id' => $compra->id]);
    $outra = ($this->comprar)(5);
    $nova(['type' => 'purchase_return', 'return_parent_id' => $outra->id]);
    $nova(['type' => 'purchase_return', 'return_parent_id' => $outra->id, 'created_at' => $agora->copy()->addHour()]);
    // Excluída uma vez pela rota, e a marca da segunda exclusão.
    $excluida = ($this->comprar)(3);
    $this->delete("/purchases/{$excluida->id}", [], ['X-Requested-With' => 'XMLHttpRequest']);
    $marca = (array) DB::table('activity_log')->where('subject_type', Transaction::class)->where('subject_id', $excluida->id)->where('event', 'deleted')->sole();
    unset($marca['id']);
    DB::table('activity_log')->insert($marca);

    // Ordem que gastou 40 onde usou 20, e pedido que diz 4 recebidos com 10 entregues.
    $lote = (int) DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('id');
    $consumo = $nova(['type' => 'production_sell']);
    $usado = (int) DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $consumo, 'product_id' => $this->peca->productId, 'variation_id' => $this->peca->variationId(), 'quantity' => 20, 'unit_price' => 1, 'unit_price_inc_tax' => 1, 'item_tax' => 0]);
    $gasto = ['sell_line_id' => $usado, 'purchase_line_id' => $lote, 'quantity' => 20, 'qty_returned' => 0];
    DB::table('transaction_sell_lines_purchase_lines')->insert([$gasto, $gasto]);
    $pedido = $nova(['type' => 'purchase_order']);
    $item = ['product_id' => $this->peca->productId, 'variation_id' => $this->peca->variationId(), 'quantity' => 10, 'purchase_price' => 1, 'purchase_price_inc_tax' => 1, 'item_tax' => 0];
    $linha = (int) DB::table('purchase_lines')->insertGetId($item + ['transaction_id' => $pedido, 'po_quantity_purchased' => 4]);
    DB::table('purchase_lines')->insert($item + ['transaction_id' => $compra->id, 'purchase_order_line_id' => $linha]);

    $antes = DB::table('transactions')->where('business_id', S::BIZ)->count();
    expect(Artisan::call('estoque:conferir-dobro', ['--business' => S::BIZ, '--desde' => $agora->copy()->subMinute()->toDateTimeString()]))->toBe(1);
    expect($saida = Artisan::output())->toMatch('/Devolução gravada duas vezes\s+\|\s+1 .*\| '.$compra->id.' /u')->toMatch('/Excluído duas vezes\s+\|\s+1 .*\| '.$excluida->id.' /u')
        ->toMatch('/insumo em dobro\s+\|\s+1 .*\| '.$consumo.' /u')->toMatch('/recebido diferente das entradas\s+\|\s+1 .*\| '.$pedido.' /u')
        ->not->toMatch('/[ ,]'.$outra->id.'(,| +\|)/')->toContain('Nada foi alterado');
    expect(DB::table('transactions')->where('business_id', S::BIZ)->count())->toBe($antes);
});

it('UC-EST-71 · devolução em dobro que não deixou marca no documento aparece pelo saldo do produto', function () {
    $sku = DB::table('variations')->where('id', $this->peca->variationId())->value('sub_sku');
    $compra = ($this->comprar)(10);
    $linha = (int) DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('id');
    $this->post('/purchase-return', ['transaction_id' => $compra->id, 'returns' => [$linha => '8'], 'tax_amount' => '0']);
    $conferir = function (): string {
        Artisan::call('estoque:conferir-dobro', ['--business' => S::BIZ]);

        return Artisan::output();
    };
    expect(($this->saldo)())->toBe(2.0)->and($conferir())->not->toContain($sku);
    // O que a segunda devolução fazia: tirava 8 de novo, com um documento só.
    EstoqueFixture::setStock($this->peca, 0, $this->local, -6);
    expect($conferir())->toContain('Produto com saldo diferente dos documentos')->toMatch('/'.preg_quote((string) $sku, '/').' \([^)]+\): -6 no saldo, 2 pelos documentos/');
});

it('UC-EST-84 · a devolução de uma venda já cancelada não se exclui, e a conferência não acusa essa venda', function () {
    [$venda, , $linha] = ($this->vender)(($this->comprar)(10));
    $this->post('/sell-return', ['transaction_id' => $venda, 'invoice_no' => '', 'discount_type' => 'fixed', 'discount_amount' => '0', 'tax_id' => '', 'tax_amount' => '0', 'tax_percent' => '0', 'transaction_date' => now()->format('d/m/Y H:i'),
        'products' => [['sell_line_id' => $linha, 'quantity' => '2', 'unit_price_inc_tax' => '10']]]);
    $devolucao = (int) DB::table('transactions')->where('return_parent_id', $venda)->where('type', 'sell_return')->value('id');
    expect($devolucao)->toBeGreaterThan(0)->and(($this->saldo)())->toBe(6.0);
    DB::transaction(fn () => app(CancelamentoDaVenda::class)->aplicar(S::BIZ, $venda, 'teste'));
    expect(($this->saldo)())->toBe(10.0);

    $r = $this->deleteJson("/sell-return/{$devolucao}", [], ['X-Requested-With' => 'XMLHttpRequest'])->json();
    expect($r['success'])->toBe(0)->and($r['msg'])->toContain('foi cancelada depois desta devolução')
        ->and(($this->saldo)())->toBe(10.0)->and((float) DB::table('transaction_sell_lines')->where('id', $linha)->value('quantity_returned'))->toBe(2.0);

    // Comprou 10 e a venda não vale mais: os documentos dão 10, pelos dois caminhos.
    Artisan::call('estoque:conferir-dobro', ['--business' => S::BIZ]);
    expect(Artisan::output())->not->toContain((string) DB::table('variations')->where('id', $this->peca->variationId())->value('sub_sku'))
        ->and((float) collect(app(\App\Utils\ProductUtil::class)->getVariationStockHistory(S::BIZ, $this->peca->variationId(), $this->local))->sum('quantity_change'))->toBe(10.0);
});
