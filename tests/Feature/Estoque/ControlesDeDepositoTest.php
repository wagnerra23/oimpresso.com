<?php

declare(strict_types=1);

use App\Services\Estoque\ContagemInventarioService;
use App\Services\Suprimentos\EnderecosDoEstoque;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * Endereço, separação, série, contagem cíclica e movimento entre filiais pela tela /suprimentos (US-ESTOQUE-012).
 *
 * @covers-us US-ESTOQUE-012
 */
uses(DatabaseTransactions::class);

const CD_PERMISSOES = ['purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price', 'access_shipping', 'superadmin'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->quem = S::entrar($this, CD_PERMISSOES);
    $this->local = S::local();
});

/** Venda gravada com uma linha. */
function cdVenda(EstoqueProduto $p, int $local, float $qtd, array $extra = []): array
{
    $t = (int) DB::table('transactions')->insertGetId(array_merge(['business_id' => S::BIZ, 'location_id' => $local, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid', 'invoice_no' => 'V'.uniqid(), 'transaction_date' => now(),
        'final_total' => $qtd * 20, 'total_before_tax' => $qtd * 20, 'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()], $extra));
    $l = (int) DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $t, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => $qtd, 'unit_price' => 20, 'unit_price_inc_tax' => 20, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);

    return [$t, $l, (string) DB::table('transactions')->where('id', $t)->value('invoice_no')];
}

function cdEndereco(object $t, string $codigo, array $extra = []): string
{
    Painel::gravar($t, 'deposito/enderecos', $extra + ['local' => $t->local, 'codigo' => $codigo, 'situacao' => 'disponivel'])->assertOk();

    return (string) DB::table('estoque_enderecos')->where('business_id', S::BIZ)->where('codigo', $codigo)->value('id');
}

it('UC-SUPRI-10 · guarda onde a regra sugere, respeita o que cabe, move, e o saldo da filial não muda', function () {
    Painel::ligar('enderecos_do_estoque');
    $p = S::produtoComSaldo($this->local, 100);
    $categoria = (int) DB::table('categories')->insertGetId(['business_id' => S::BIZ, 'name' => 'Lonas', 'category_type' => 'product', 'parent_id' => 0, 'created_by' => $this->quem->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('products')->where('id', $p->productId)->update(['category_id' => $categoria]);
    cdEndereco($this, 'A-01');
    $daCategoria = cdEndereco($this, 'Z-99', ['categoria' => $categoria, 'capacidade' => 60]);
    $solto = "s-{$this->local}-{$p->variationId()}";
    expect(Painel::linhas($this, 'deposito/guardar')[$solto])->toMatchArray(['endereco' => 'sugestão: Z-99', 'quantidade' => 100]);

    Painel::agir($this, 'deposito/guardar', $solto, 'guardar', ['endereco' => $daCategoria, 'quantidade' => 61])->assertStatus(422);
    Painel::agir($this, 'deposito/guardar', $solto, 'guardar', ['endereco' => $daCategoria, 'quantidade' => 60])->assertOk();
    $linhas = Painel::linhas($this, 'deposito/guardar');
    expect($linhas[$solto])->toMatchArray(['endereco' => 'sugestão: A-01', 'quantidade' => 40]);
    $guardado = collect($linhas)->keys()->first(fn ($k) => str_starts_with((string) $k, 'g-'));
    Painel::agir($this, 'deposito/guardar', $guardado, 'mover', ['endereco' => DB::table('estoque_enderecos')->where('codigo', 'A-01')->where('business_id', S::BIZ)->value('id'), 'quantidade' => 25])->assertOk();
    Painel::agir($this, 'deposito/guardar', $guardado, 'mover', ['endereco' => $daCategoria, 'quantidade' => 1])->assertStatus(422);
    expect(DB::table('estoque_por_endereco')->where('business_id', S::BIZ)->orderBy('id')->pluck('quantidade')->map(fn ($q) => (float) $q)->all())->toBe([35.0, 25.0])
        ->and(S::saldo($p, $this->local))->toBe(100.0);
});

it('UC-SUPRI-11 · o que está bloqueado ou em inspeção não sai na venda; a perda sai, e a venda do livre esvazia o endereço', function () {
    Painel::ligar('enderecos_do_estoque');
    $p = S::produtoComSaldo($this->local, 10);
    $livre = cdEndereco($this, 'L-1');
    $preso = cdEndereco($this, 'Q-1', ['situacao' => 'inspecao']);
    $enderecos = app(EnderecosDoEstoque::class);
    $enderecos->por(S::BIZ, (int) $livre, $p->variationId(), 6, 1);
    $enderecos->por(S::BIZ, (int) $preso, $p->variationId(), 4, 1);
    $linha = [(object) ['variation_id' => $p->variationId()]];

    DB::table('variation_location_details')->where('variation_id', $p->variationId())->where('location_id', $this->local)->update(['qty_available' => 4]); // vendeu 6
    app(App\Services\Suprimentos\MercadoriaPresa::class)->exigirLivre(S::BIZ, $this->local, $linha);
    DB::table('variation_location_details')->where('variation_id', $p->variationId())->where('location_id', $this->local)->update(['qty_available' => 3]); // venderia 7
    expect(fn () => app(App\Services\Suprimentos\MercadoriaPresa::class)->exigirLivre(S::BIZ, $this->local, $linha))->toThrow(App\Exceptions\PurchaseSellMismatch::class, 'bloqueado ou em inspeção');
    Painel::linhas($this, 'deposito/guardar');
    $fica = DB::table('estoque_por_endereco')->where('business_id', S::BIZ)->pluck('quantidade', 'endereco_id')->map(fn ($q) => (float) $q)->all();
    expect($fica)->toBe([(int) $livre => 0.0, (int) $preso => 3.0]);
});

it('UC-SUPRI-12 · a transferência de mercadoria em inspeção é recusada pela tela de transferências', function () {
    Painel::ligar('enderecos_do_estoque');
    $p = S::produtoComSaldo($this->local, 10);
    app(EnderecosDoEstoque::class)->por(S::BIZ, (int) cdEndereco($this, 'Q-1', ['situacao' => 'bloqueado']), $p->variationId(), 8, 1);
    $destino = S::local();
    $this->post('/stock-transfers', S::transferencia($this->local, $destino, $p, '5'));
    expect(S::saldo($p, $this->local))->toBe(10.0)->and(S::saldo($p, $destino))->toBe(0.0);
    $this->post('/stock-transfers', S::transferencia($this->local, $destino, $p, '2'));
    expect(S::saldo($p, $this->local))->toBe(8.0)->and(S::saldo($p, $destino))->toBe(2.0);
});

it('UC-SUPRI-13 · separa várias vendas numa lista, recusa peça de fora, e só embala a venda completa', function () {
    Painel::ligar('separacao_em_lote');
    $a = S::produtoComSaldo($this->local, 50);
    $b = S::produtoComSaldo($this->local, 50);
    [$v1] = cdVenda($a, $this->local, 3, ['shipping_status' => 'ordered']);
    [$v2] = cdVenda($a, $this->local, 2, ['shipping_status' => 'ordered']);
    cdVenda($b, $this->local, 9); // venda de balcão não é separada
    Painel::gravar($this, 'deposito/separacao', ['local' => $this->local, 'quantas' => 10])->assertOk();
    Painel::gravar($this, 'deposito/separacao', ['local' => $this->local, 'quantas' => 10])->assertStatus(422);
    $linhas = Painel::linhas($this, 'deposito/separacao');
    expect($linhas)->toHaveCount(1)->and(array_values($linhas)[0])->toMatchArray(['quantidade' => 5, 'conferida' => 0]);
    $id = array_key_first($linhas);
    $sku = fn ($p) => DB::table('variations')->where('id', $p->variationId())->value('sub_sku');
    Painel::agir($this, 'deposito/separacao', $id, 'bipar', ['codigo' => $sku($b), 'quantidade' => 1])->assertStatus(422);
    Painel::agir($this, 'deposito/separacao', $id, 'bipar', ['codigo' => $sku($a), 'quantidade' => 6])->assertStatus(422);
    Painel::agir($this, 'deposito/separacao', $id, 'bipar', ['codigo' => $sku($a), 'quantidade' => 4])->assertOk();
    Painel::agir($this, 'deposito/separacao', $id, 'terminar')->assertOk();
    $envio = DB::table('transactions')->whereIn('id', [$v1, $v2])->pluck('shipping_status', 'id')->all();
    expect($envio)->toBe([$v1 => 'packed', $v2 => 'ordered']);
    Painel::gravar($this, 'deposito/separacao', ['local' => $this->local, 'quantas' => 10])->assertOk(); // a que faltou entra na próxima
});

it('UC-SUPRI-14 · contagem cíclica: a curva A vence antes, abre a lista do dia e mede o acerto', function () {
    Painel::ligar('contagem_ciclica');
    $caro = S::produtoComSaldo($this->local, 10);
    $barato = S::produtoComSaldo($this->local, 10);
    DB::table('variations')->where('id', $caro->variationId())->update(['default_purchase_price' => 100]);
    DB::table('variations')->where('id', $barato->variationId())->update(['default_purchase_price' => 1]);
    cdVenda($caro, $this->local, 9);
    cdVenda($barato, $this->local, 1);
    Painel::linhas($this, 'deposito/ciclica');
    $contagem = app(ContagemInventarioService::class);
    $id = $contagem->abrir(S::BIZ, $this->local, (int) $this->quem->id);
    $contagem->registrar(S::BIZ, $id, $caro->variationId(), '10', (int) $this->quem->id);
    $contagem->registrar(S::BIZ, $id, $barato->variationId(), '7', (int) $this->quem->id);
    $contagem->fechar(S::BIZ, $id, (int) $this->quem->id);
    $contagem->aprovar(S::BIZ, $id, (int) $this->quem->id);
    $daFilial = fn () => array_filter(Painel::linhas($this, 'deposito/ciclica'), fn ($k) => str_starts_with((string) $k, $this->local.'-'), ARRAY_FILTER_USE_KEY);
    expect($daFilial())->toBe([]);
    $this->travel(31)->days();
    expect(array_keys($daFilial()))->toBe(["{$this->local}-{$caro->variationId()}"]);
    $nova = S::produtoComSaldo($this->local, 5);
    Painel::gravar($this, 'deposito/ciclica', ['local' => $this->local, 'quantos' => 30])->assertOk();
    $aberta = DB::table('estoque_contagens')->where('location_id', $this->local)->where('status', 'aberta')->value('id');
    $tela = app(App\Services\Estoque\ContagemDaLoja::class);
    $faltam = $tela->listaDeFaltantes(S::BIZ, $tela->buscar(S::BIZ, (int) $aberta));
    expect(array_column($faltam, 'variation_id'))->toEqualCanonicalizing([$caro->variationId(), $nova->variationId()]);
    $this->travelBack();
});

it('UC-SUPRI-15 · a filial pede, só quem é da outra atende, em partes, e a transferência nasce pendente', function () {
    Painel::ligar('pedido_entre_filiais');
    $p = S::produtoComSaldo($this->local, 30);
    $loja = S::local();
    S::entrar($this, CD_PERMISSOES, [$loja]);
    Painel::gravar($this, 'deposito/pedidos-das-filiais', ['para' => $loja, 'de' => $this->local, 'itens' => [['produto' => $p->variationId(), 'quantidade' => 10]]])->assertOk();
    $linhas = Painel::linhas($this, 'deposito/pedidos-das-filiais');
    $id = array_key_first($linhas);
    expect($linhas[$id]['acoes'])->toBe([]);
    Painel::agir($this, 'deposito/pedidos-das-filiais', $id, 'atender', ['quantidade' => 10])->assertStatus(422);

    S::entrar($this, CD_PERMISSOES, [$this->local]);
    Painel::agir($this, 'deposito/pedidos-das-filiais', $id, 'atender', ['quantidade' => 11])->assertStatus(422);
    Painel::agir($this, 'deposito/pedidos-das-filiais', $id, 'atender', ['quantidade' => 4])->assertOk();
    Painel::agir($this, 'deposito/pedidos-das-filiais', $id, 'atender', ['quantidade' => 6])->assertOk();
    Painel::agir($this, 'deposito/pedidos-das-filiais', $id, 'recusar', ['motivo' => 'x'])->assertStatus(422);
    $saidas = DB::table('transactions')->where('business_id', S::BIZ)->where('type', 'sell_transfer')->where('location_id', $this->local)->get();
    expect($saidas->pluck('status')->all())->toBe(['pending', 'pending'])->and(S::saldo($p, $this->local))->toBe(30.0);
});

it('UC-SUPRI-16 · receber menos: a perda sai do destino e o que ficou volta à origem, com os lotes fechando', function (string $falta, float $origem, float $destino) {
    Painel::ligar('conferir_transferencia');
    $p = S::produtoComSaldo($this->local, 10);
    $loja = S::local();
    $this->post('/stock-transfers', S::transferencia($this->local, $loja, $p, '6', 'in_transit'));
    $id = array_key_first(Painel::linhas($this, 'deposito/receber'));
    $itens = fn ($q) => ['itens' => [['produto' => $p->variationId(), 'chegou' => $q]], 'falta' => $falta];
    Painel::agir($this, 'deposito/receber', $id, 'receber', ['itens' => [], 'falta' => $falta])->assertStatus(422);
    Painel::agir($this, 'deposito/receber', $id, 'receber', $itens(7))->assertStatus(422);
    Painel::agir($this, 'deposito/receber', $id, 'receber', $itens(4))->assertOk();
    Painel::agir($this, 'deposito/receber', $id, 'receber', $itens(4))->assertStatus(422);
    expect(S::saldo($p, $this->local))->toBe($origem)->and(S::saldo($p, $loja))->toBe($destino);
    $lotes = fn (int $l) => (float) DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.location_id', $l)->where('l.variation_id', $p->variationId())
        ->sum(DB::raw('l.quantity - l.quantity_sold - l.quantity_adjusted - l.quantity_returned - l.mfg_quantity_used'));
    expect($lotes($this->local))->toBe($origem)->and($lotes($loja))->toBe($destino);
})->with([['perdida', 4.0, 4.0], ['origem', 6.0, 4.0]]);

it('UC-SUPRI-17 · a compra da matriz é dividida com o custo dela, não passa do que chegou e atende o pedido aberto', function () {
    Painel::ligar('compra_para_filiais', 'pedido_entre_filiais');
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $loja = S::local();
    Painel::gravar($this, 'deposito/pedidos-das-filiais', ['para' => $loja, 'de' => $this->local, 'itens' => [['produto' => $p->variationId(), 'quantidade' => 30]]])->assertOk();
    $compra = S::comprar($this, $this->local, S::fornecedor(), [S::item($p, '100', '7')], '700');
    $id = "{$compra->id}-{$p->variationId()}";
    Painel::agir($this, 'deposito/dividir', $id, 'dividir', ['partes' => [['filial' => $loja, 'quantidade' => 101]]])->assertStatus(422);
    Painel::agir($this, 'deposito/dividir', $id, 'dividir', ['partes' => [['filial' => $loja, 'quantidade' => 30], ['filial' => S::local(), 'quantidade' => 20]]])->assertOk();
    expect(Painel::linhas($this, 'deposito/dividir')[$id])->toMatchArray(['dividida' => 50, 'fica' => 50])
        ->and(DB::table('transactions')->where('business_id', S::BIZ)->where('type', 'sell_transfer')->where('location_id', $this->local)->pluck('final_total')->map(fn ($x) => (float) $x)->sort()->values()->all())->toBe([140.0, 210.0])
        ->and(DB::table('estoque_pedidos_filial')->where('business_id', S::BIZ)->whereNull('purchase_id')->value('status'))->toBe('atendido');
});

it('UC-SUPRI-263 · o que a tela responde é lido como português: envio repetido, mínimo e uma transferência só', function () {
    // Dois envios iguais ao mesmo tempo: o segundo encontra a marca do primeiro. Antes, o aviso saía em branco na tela.
    $pedido = \Illuminate\Http\Request::create('/suprimentos/deposito/series', 'POST', ['numeros' => 'X1'], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    $pedido->setUserResolver(fn () => auth()->user());
    $unico = app(\App\Http\Middleware\EnvioUnico::class);
    $segundo = null;
    $unico->handle($pedido, function () use ($unico, $pedido, &$segundo) {
        $segundo = $unico->handle($pedido, fn () => throw new RuntimeException('gravou de novo'));

        return response()->json(['mensagem' => 'Pronto']);
    });
    expect($segundo->getData(true)['mensagem'])->toContain('já foi enviado');

    Painel::ligar('compra_para_filiais', 'pedido_entre_filiais');
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $loja = S::local();
    expect(Painel::gravar($this, 'deposito/pedidos-das-filiais', ['para' => $loja, 'de' => $this->local, 'itens' => [['produto' => $p->variationId(), 'quantidade' => 0]]])->assertStatus(422)->json('message'))->toContain('a partir de 0,0001');
    $compra = S::comprar($this, $this->local, S::fornecedor(), [S::item($p, '10', '7')], '70');
    expect(Painel::agir($this, 'deposito/dividir', "{$compra->id}-{$p->variationId()}", 'dividir', ['partes' => [['filial' => $loja, 'quantidade' => 3]]])->assertOk()->json('mensagem'))->toBe('1 transferência criada, pendente.');
});

it('UC-SUPRI-18 · número de série liga compra, venda e garantia, sem repetir nem passar da quantidade', function () {
    Painel::ligar('numero_de_serie');
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $garantia = DB::table('warranties')->insertGetId(['business_id' => S::BIZ, 'name' => '1 ano', 'duration' => 12, 'duration_type' => 'months', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('products')->where('id', $p->productId)->update(['warranty_id' => $garantia]);
    $compra = S::comprar($this, $this->local, S::fornecedor(), [S::item($p, '2', '50')], '100');
    $novo = ['produto' => $p->variationId(), 'compra' => $compra->id, 'local' => $this->local];
    Painel::gravar($this, 'deposito/series', ['numeros' => "A1\nA2\nA3"] + $novo)->assertStatus(422);
    Painel::gravar($this, 'deposito/series', ['numeros' => "A1\r\n A2 \n\nA1"] + $novo)->assertOk();
    Painel::gravar($this, 'deposito/series', ['numeros' => 'A2'] + $novo)->assertStatus(422);
    // Saldo 2 e já há 2 números: o terceiro, sem compra, entra com aviso e não é recusado.
    expect(Painel::gravar($this, 'deposito/series', ['numeros' => 'A9', 'compra' => null] + $novo)->assertOk()->json('mensagem'))->toContain('são 3 números livres para 2 em estoque');
    DB::table('estoque_series')->where('business_id', S::BIZ)->where('numero', 'A9')->delete();
    [, , $fatura] = cdVenda($p, $this->local, 1, ['transaction_date' => now()->subMonths(2)]);
    $ids = array_flip(array_map(fn ($l) => $l['numero'], Painel::linhas($this, 'deposito/series')));
    Painel::agir($this, 'deposito/series', $ids['A1'], 'vender', ['venda' => $fatura])->assertOk();
    Painel::agir($this, 'deposito/series', $ids['A2'], 'vender', ['venda' => $fatura])->assertStatus(422);
    expect(Painel::linhas($this, 'deposito/series?busca=A1')[$ids['A1']])->toMatchArray(['garantia' => now()->subMonths(2)->addMonths(12)->toDateString(), 'situacao' => ['Na garantia', 'success']]);
    Painel::agir($this, 'deposito/series', $ids['A1'], 'voltar')->assertOk();
    Painel::agir($this, 'deposito/series', $ids['A2'], 'vender', ['venda' => $fatura])->assertOk();
});

it('UC-SUPRI-19 · material de terceiro fica fora do nosso saldo e não devolve mais do que chegou', function () {
    Painel::ligar('mercadoria_de_terceiros');
    $dono = S::fornecedor();
    $antes = (float) DB::table('variation_location_details')->sum('qty_available');
    Painel::gravar($this, 'deposito/de-terceiros', ['dono' => $dono, 'descricao' => 'Camisetas do cliente', 'local' => $this->local, 'quantidade' => 50, 'entrou' => now()->subDays(20)->toDateString(), 'devolver_ate' => now()->subDay()->toDateString()])->assertOk();
    $id = array_key_first(Painel::linhas($this, 'deposito/de-terceiros'));
    expect(Painel::linhas($this, 'deposito/de-terceiros')[$id]['situacao'][0])->toBe('Devolução atrasada');
    Painel::agir($this, 'deposito/de-terceiros', $id, 'usar', ['quantidade' => 2])->assertOk();
    Painel::agir($this, 'deposito/de-terceiros', $id, 'devolver', ['quantidade' => 49])->assertStatus(422);
    Painel::agir($this, 'deposito/de-terceiros', $id, 'devolver', ['quantidade' => 48])->assertOk();
    expect(Painel::linhas($this, 'deposito/de-terceiros')[$id]['situacao'][0])->toBe('Encerrado')->and((float) DB::table('variation_location_details')->sum('qty_available'))->toBe($antes);
    Painel::gravar($this, 'deposito/de-terceiros', ['dono' => S::fornecedor(S::VIZINHA), 'descricao' => 'x', 'local' => $this->local, 'quantidade' => 1, 'entrou' => now()->toDateString()])->assertStatus(422);
});

it('UC-SUPRI-71 · a perda sai primeiro do endereço bloqueado, e excluir o ajuste devolve ao mesmo lugar uma vez só', function (float $perda, float $saldo, float $bloqueado, float $falta) {
    S::entrar($this, [...CD_PERMISSOES, 'purchase.delete']);
    Painel::ligar('enderecos_do_estoque');
    $p = S::produtoComSaldo($this->local, 10);
    DB::table('products')->where('id', $p->productId)->update(['alert_quantity' => 8]);
    EstoqueFixture::guardarEm(S::BIZ, $this->local, $p->variationId(), 6, 'disponivel');
    EstoqueFixture::guardarEm(S::BIZ, $this->local, $p->variationId(), 4);
    EstoqueFixture::guardarEm(S::VIZINHA, $this->local, $p->variationId(), 5); // dado sujo da 99: ninguém mexe
    $noBloqueado = fn (int $biz = S::BIZ): float => (float) DB::table('estoque_por_endereco as q')->join('estoque_enderecos as e', 'e.id', '=', 'q.endereco_id')
        ->where('q.business_id', $biz)->where('e.situacao', 'bloqueado')->where('q.variation_id', $p->variationId())->sum('q.quantidade');
    $falta_ = fn (): float => app(App\Services\Suprimentos\PlanoDeEstoque::class)->calcular(S::BIZ, [$this->local])["{$this->local}-{$p->variationId()}"]->falta;
    expect($falta_())->toBe(2.0); // 8 − (10 − 4)

    $this->post('/stock-adjustments', S::ajuste($this->local, $p, (string) $perda));
    expect(S::saldo($p, $this->local))->toBe($saldo)->and($noBloqueado())->toBe($bloqueado)
        ->and($falta_())->toBe($falta)->toBe(max(0.0, 8 - ($saldo - $bloqueado))); // à mão e refeito do saldo e do endereço
    Painel::linhas($this, 'deposito/guardar'); // o acerto da leitura tira o resto dos livres
    expect($noBloqueado())->toBe($bloqueado);

    $id = (int) DB::table('transactions')->where('business_id', S::BIZ)->where('location_id', $this->local)->where('type', 'stock_adjustment')->value('id');
    $excluir = fn () => $this->delete("/stock-adjustments/{$id}", [], ['X-Requested-With' => 'XMLHttpRequest']);
    $excluir()->assertOk()->assertJson(['success' => 1]);
    $excluir()->assertNotFound();
    expect(S::saldo($p, $this->local))->toBe(10.0)->and($noBloqueado())->toBe(4.0)->and($falta_())->toBe(2.0)
        ->and($noBloqueado(S::VIZINHA))->toBe(5.0)
        ->and(DB::table('estoque_baixas_por_endereco')->where('transaction_id', $id)->count())->toBe(0);
})->with([
    'perde as 4 bloqueadas' => [4, 6.0, 0.0, 2.0],
    'perde 1: seguem 3 bloqueadas' => [1, 9.0, 3.0, 2.0],
    'perde 6: 2 saem das livres' => [6, 4.0, 0.0, 4.0],
]);

it('UC-SUPRI-71 · com a regra de endereços desligada, a perda e a exclusão não mexem em endereço', function () {
    S::entrar($this, [...CD_PERMISSOES, 'purchase.delete']);
    $p = S::produtoComSaldo($this->local, 10);
    EstoqueFixture::guardarEm(S::BIZ, $this->local, $p->variationId(), 4);
    $guardado = fn (): float => (float) DB::table('estoque_por_endereco')->where('business_id', S::BIZ)->where('variation_id', $p->variationId())->sum('quantidade');

    $this->post('/stock-adjustments', S::ajuste($this->local, $p, '4'));
    $id = (int) DB::table('transactions')->where('business_id', S::BIZ)->where('location_id', $this->local)->where('type', 'stock_adjustment')->value('id');
    expect(S::saldo($p, $this->local))->toBe(6.0)->and($guardado())->toBe(4.0)->and(DB::table('estoque_baixas_por_endereco')->where('transaction_id', $id)->count())->toBe(0);
    $this->delete("/stock-adjustments/{$id}", [], ['X-Requested-With' => 'XMLHttpRequest'])->assertJson(['success' => 1]);
    expect(S::saldo($p, $this->local))->toBe(10.0)->and($guardado())->toBe(4.0);
});

it('UC-SUPRI-71 · a falta aprovada na contagem também sai primeiro do endereço bloqueado, uma vez só', function (bool $ligada, float $bloqueado, float $falta) {
    app(App\Services\Loja\RegrasDaLoja::class)->definir(S::BIZ, 'contagem_de_estoque', true);
    if ($ligada) {
        Painel::ligar('enderecos_do_estoque');
    }
    $p = S::produtoComSaldo($this->local, 10);
    DB::table('products')->where('id', $p->productId)->update(['alert_quantity' => 8]);
    EstoqueFixture::guardarEm(S::BIZ, $this->local, $p->variationId(), 6, 'disponivel');
    EstoqueFixture::guardarEm(S::BIZ, $this->local, $p->variationId(), 4);
    EstoqueFixture::guardarEm(S::VIZINHA, $this->local, $p->variationId(), 5); // dado sujo da 99: ninguém mexe
    $noBloqueado = fn (int $biz = S::BIZ): float => (float) DB::table('estoque_por_endereco as q')->join('estoque_enderecos as e', 'e.id', '=', 'q.endereco_id')
        ->where('q.business_id', $biz)->where('e.situacao', 'bloqueado')->where('q.variation_id', $p->variationId())->sum('q.quantidade');
    $contagem = app(ContagemInventarioService::class);
    $id = $contagem->abrir(S::BIZ, $this->local, (int) $this->quem->id);
    $contagem->registrar(S::BIZ, $id, $p->variationId(), '6', (int) $this->quem->id);
    $contagem->fechar(S::BIZ, $id, (int) $this->quem->id);

    // Pela rota da tela, e por outra pessoa: quem contou não aprova.
    S::entrar($this, [...CD_PERMISSOES, 'purchase.delete', 'estoque.aprovar_contagem']);
    $ajuste = $this->postJson("/estoque/contagens/{$id}/aprovar")->assertOk()->json('ajuste.ajuste_transaction_id');
    $this->postJson("/estoque/contagens/{$id}/aprovar")->assertStatus(422);
    $plano = app(App\Services\Suprimentos\PlanoDeEstoque::class)->calcular(S::BIZ, [$this->local])["{$this->local}-{$p->variationId()}"]->falta;
    expect(S::saldo($p, $this->local))->toBe(6.0)->and($noBloqueado())->toBe($bloqueado)
        ->and($plano)->toBe($falta)->toBe(8 - (6.0 - ($ligada ? $bloqueado : 0.0))); // à mão e refeito do saldo e do endereço

    $this->delete("/stock-adjustments/{$ajuste}", [], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJson(['success' => 1]);
    expect(S::saldo($p, $this->local))->toBe(10.0)->and($noBloqueado())->toBe(4.0)->and($noBloqueado(S::VIZINHA))->toBe(5.0);
})->with([
    'endereços ligados: pede 2, não 6' => [true, 0.0, 2.0],
    'endereços desligados: nada muda' => [false, 4.0, 2.0],
]);

it('UC-SUPRI-71 · descartar o lote vencido também sai primeiro do endereço bloqueado', function () {
    S::entrar($this, [...CD_PERMISSOES, 'purchase.delete']);
    Painel::ligar('enderecos_do_estoque');
    $p = EstoqueFixture::singleProduct(S::BIZ);
    S::lote($p, $this->local, 6);
    $vencido = S::lote($p, $this->local, 4);
    EstoqueFixture::setStock($p, 0, $this->local, 10);
    EstoqueFixture::guardarEm(S::BIZ, $this->local, $p->variationId(), 4);

    $this->get("/stock-adjustments/remove-expired-stock/{$vencido}")->assertOk()->assertJson(['success' => 1]);

    expect(S::saldo($p, $this->local))->toBe(6.0)
        ->and((float) DB::table('estoque_por_endereco')->where('business_id', S::BIZ)->where('variation_id', $p->variationId())->sum('quantidade'))->toBe(0.0);
});
