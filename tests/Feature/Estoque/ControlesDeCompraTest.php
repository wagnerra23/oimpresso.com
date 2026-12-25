<?php

declare(strict_types=1);

use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Services\Suprimentos\TrilhaDeCompras;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Compras\Services\AlcadaDoPedido;
use Modules\Compras\Services\CotacaoDeCompra;
use Tests\Support\EstoqueFixture;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * Controles de compra pela tela /suprimentos (US-ESTOQUE-012).
 *
 * @covers-us US-ESTOQUE-012
 */
uses(DatabaseTransactions::class);

const CC_PERMISSOES = ['purchase.view', 'purchase.create', 'purchase.update', 'purchase.delete', 'view_purchase_price', 'purchase_order.view_all', 'purchase_order.create', 'purchase_order.update',
    'purchase_requisition.view_all', 'purchase_requisition.create', 'business_settings.access', 'superadmin'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
});

/** Pedido pela tela de pedido; devolve o gravado, ou nulo se foi recusado. */
function ccPedido(object $t, int $local, int $fornecedor, array $itens, float $total, array $extra = []): ?object
{
    $antes = (int) DB::table('transactions')->max('id');
    $t->post('/purchase-order', array_merge(['ref_no' => '', 'contact_id' => $fornecedor, 'transaction_date' => now()->format('d/m/Y H:i'), 'total_before_tax' => (string) $total,
        'location_id' => $local, 'discount_type' => '', 'discount_amount' => '0', 'tax_id' => '', 'tax_amount' => '0', 'shipping_charges' => '0', 'final_total' => (string) $total, 'exchange_rate' => '1', 'purchases' => $itens], $extra));

    return DB::table('transactions')->where('id', '>', $antes)->where('type', 'purchase_order')->first();
}

function ccCentro(string $nome): int
{
    return (int) DB::table('fin_centros_custo')->insertGetId(['business_id' => S::BIZ, 'codigo' => substr(uniqid(), -8), 'nome' => $nome, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
}

it('UC-SUPRI-01 · requisição só vira pedido depois que outra pessoa aprova', function () {
    Painel::ligar('requisicao_com_aprovacao');
    $quemPede = S::entrar($this, CC_PERMISSOES);
    $local = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $this->post('/purchase-requisition', ['location_id' => $local, 'purchases' => [['variation_id' => $p->variationId(), 'product_id' => $p->productId, 'quantity' => '4']]]);
    $r = Transaction::where('business_id', S::BIZ)->where('type', 'purchase_requisition')->where('created_by', $quemPede->id)->firstOrFail();
    $linha = $r->purchase_lines()->firstOrFail();

    expect(Painel::linhas($this, 'compras/requisicoes')[$r->id]['acoes'])->toBe([]);
    Painel::agir($this, 'compras/requisicoes', $r->id, 'aprovar')->assertStatus(422);
    $item = S::item($p, '4') + ['purchase_requisition_line_id' => $linha->id];
    $f = S::fornecedor();
    expect(ccPedido($this, $local, $f, [$item], 40, ['purchase_requisition_ids' => [$r->id]]))->toBeNull();

    S::entrar($this, CC_PERMISSOES);
    expect(Painel::linhas($this, 'compras/requisicoes')[$r->id]['acoes'])->toBe(['aprovar', 'recusar']);
    Painel::agir($this, 'compras/requisicoes', $r->id, 'aprovar')->assertOk();
    Painel::agir($this, 'compras/requisicoes', $r->id, 'recusar', ['motivo' => 'x'])->assertStatus(422);
    expect(ccPedido($this, $local, $f, [$item], 40, ['purchase_requisition_ids' => [$r->id]]))->not->toBeNull();
});

it('UC-SUPRI-02 · contrato: o pedido desconta, não passa do preço nem do combinado, e encerrar para de valer', function () {
    Painel::ligar('contrato_de_fornecimento');
    S::entrar($this, CC_PERMISSOES);
    $local = S::local();
    $f = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $contrato = ['fornecedor' => $f, 'numero' => 'C-1', 'inicio' => now()->toDateString(), 'fim' => now()->addYear()->toDateString(), 'itens' => [['produto' => $p->variationId(), 'quantidade' => 100, 'preco' => 8.5]]];
    Painel::gravar($this, 'compras/contratos', $contrato)->assertOk();
    Painel::gravar($this, 'compras/contratos', $contrato)->assertStatus(422);
    $id = array_key_first(Painel::linhas($this, 'compras/contratos'));

    Painel::agir($this, 'compras/contratos', $id, 'pedir', ['quantidade' => 60, 'local' => $local])->assertOk();
    expect((float) Transaction::where('business_id', S::BIZ)->where('type', 'purchase_order')->where('contact_id', $f)->value('final_total'))->toBe(510.0);
    expect(Painel::linhas($this, 'compras/contratos')[$id])->toMatchArray(['usado' => 60, 'falta' => 40]);

    expect(ccPedido($this, $local, $f, [S::item($p, '10', '9')], 90))->toBeNull('preço acima do contrato')
        ->and(ccPedido($this, $local, $f, [S::item($p, '41', '8,5')], 348.5))->toBeNull('mais do que falta')
        ->and(ccPedido($this, $local, $f, [S::item($p, '40', '8,5')], 340))->not->toBeNull();
    expect(Painel::linhas($this, 'compras/contratos')[$id]['falta'])->toBe(0);
    Painel::agir($this, 'compras/contratos', $id, 'encerrar')->assertOk();
    expect(ccPedido($this, $local, $f, [S::item($p, '1', '9')], 9))->not->toBeNull('sem contrato valendo, o preço é livre');
});

it('UC-SUPRI-03 · orçamento: o centro sai da categoria, o pedido que estoura é recusado, e sem bloqueio só avisa', function () {
    Painel::ligar('orcamento_de_compra');
    S::entrar($this, CC_PERMISSOES);
    $local = S::local();
    $f = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $categoria = (int) DB::table('categories')->insertGetId(['business_id' => S::BIZ, 'name' => 'Lonas', 'category_type' => 'product', 'parent_id' => 0, 'created_by' => EstoqueFixture::userId(S::BIZ), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('products')->where('id', $p->productId)->update(['category_id' => $categoria]);
    $outros = ccCentro('Outros');
    $grafica = ccCentro('Impressão');
    Painel::gravar($this, 'compras/centros', ['centro' => $outros])->assertOk();
    Painel::gravar($this, 'compras/centros', ['centro' => $grafica, 'categoria' => $categoria])->assertOk();
    Painel::gravar($this, 'compras/orcamento', ['centro' => $grafica, 'mes' => now()->format('Y-m'), 'valor' => 100, 'bloqueia' => true])->assertOk();

    expect(ccPedido($this, $local, $f, [S::item($p, '7')], 70))->not->toBeNull()
        ->and(ccPedido($this, $local, $f, [S::item($p, '4')], 40))->toBeNull();
    $id = array_key_first(Painel::linhas($this, 'compras/orcamento'));
    expect(Painel::linhas($this, 'compras/orcamento')[$id])->toMatchArray(['usado' => 70, 'sobra' => 30]);
    Painel::agir($this, 'compras/orcamento', $id, 'mudar', ['valor' => 100, 'bloqueia' => false])->assertOk();
    expect(ccPedido($this, $local, $f, [S::item($p, '4')], 40))->not->toBeNull()
        ->and(Painel::linhas($this, 'compras/orcamento')[$id]['situacao'][0])->toBe('Estourou');
});

it('UC-SUPRI-04 · alçada por centro e filial, substituto só nas datas, e o pedido da cotação também espera aprovação', function () {
    Painel::ligar('alcada_por_centro');
    app(AlcadaDoPedido::class)->definir(S::BIZ, true, '1000', '5000');
    $gerente = S::entrar($this, [...CC_PERMISSOES, 'compras.alcada.gerente']);
    $comprador = S::entrar($this, CC_PERMISSOES);
    $local = S::local();
    $f = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $livre = ccPedido($this, $local, $f, [S::item($p, '49')], 490);
    expect(DB::table('compras_aprovacoes_pedido')->where('transaction_id', $livre->id)->exists())->toBeFalse();

    Painel::gravar($this, 'compras/alcadas', ['filial' => $local, 'comprador_ate' => 100, 'gerente_ate' => 900])->assertOk();
    $preso = ccPedido($this, $local, $f, [S::item($p, '50')], 500);
    expect(DB::table('compras_aprovacoes_pedido')->where('transaction_id', $preso->id)->value('nivel'))->toBe('gerente')
        ->and(Painel::linhas($this, 'compras/pedidos')[$preso->id]['acoes'])->toBe([]);
    Painel::agir($this, 'compras/pedidos', $preso->id, 'aprovar')->assertStatus(422);

    $ausencia = ['titular' => $gerente->id, 'substituto' => $comprador->id, 'de' => now()->addDay()->toDateString(), 'ate' => now()->addDays(9)->toDateString()];
    Painel::gravar($this, 'compras/substitutos', $ausencia)->assertOk();
    Painel::agir($this, 'compras/pedidos', $preso->id, 'aprovar')->assertStatus(422);
    $this->travel(2)->days();
    Painel::agir($this, 'compras/pedidos', $preso->id, 'aprovar')->assertOk();
    $this->travelBack();

    $cotacao = app(CotacaoDeCompra::class);
    $id = $cotacao->criar(S::BIZ, $local, [['variation_id' => $p->variationId(), 'quantidade' => '50']], [$f], (int) $comprador->id);
    $cotacao->responder(S::BIZ, $id, $f, [(int) DB::table('compras_cotacao_itens')->where('cotacao_id', $id)->value('id') => ['preco_unitario' => '10', 'prazo_dias' => 3]]);
    [$daCotacao] = $cotacao->fechar(S::BIZ, $id, (int) $comprador->id);
    expect(DB::table('compras_aprovacoes_pedido')->where('transaction_id', $daCotacao)->value('status'))->toBe('pendente');
});

it('UC-SUPRI-05 · frete que chega depois entra no custo do lote e do cadastro, sem mudar a conta da compra; desfazer volta', function () {
    Painel::ligar('despesa_no_custo_da_compra');
    S::entrar($this, CC_PERMISSOES);
    $local = S::local();
    $f = S::fornecedor();
    $a = EstoqueFixture::singleProduct(S::BIZ);
    $b = EstoqueFixture::singleProduct(S::BIZ);
    $compra = S::comprar($this, $local, $f, [S::item($a, '10', '30'), S::item($b, '10', '10')], '400');
    DB::table('variations')->where('id', $a->variationId())->update(['default_purchase_price' => 30, 'dpp_inc_tax' => 30, 'default_sell_price' => 66]);
    DB::table('variations')->where('id', $b->variationId())->update(['default_purchase_price' => 55]);
    $custo = fn ($p) => (float) DB::table('purchase_lines')->where('transaction_id', $compra->id)->where('variation_id', $p->variationId())->value('purchase_price_inc_tax');

    Painel::gravar($this, 'custos/despesas', ['compra' => $compra->id, 'descricao' => 'Frete', 'valor' => 80, 'base' => 'valor'])->assertOk();
    expect($custo($a))->toBe(36.0)->and($custo($b))->toBe(12.0) // 80 × 300/400 ÷ 10 = 6 e 80 × 100/400 ÷ 10 = 2
        ->and((float) DB::table('variations')->where('id', $a->variationId())->value('default_purchase_price'))->toBe(36.0)
        ->and((float) DB::table('variations')->where('id', $b->variationId())->value('default_purchase_price'))->toBe(55.0, 'cadastro que não veio desta compra não muda')
        ->and((float) DB::table('transactions')->where('id', $compra->id)->value('final_total'))->toBe(400.0);
    $this->deleteJson("/purchases/{$compra->id}")->assertStatus(422);
    $this->post('/purchase-return', ['transaction_id' => $compra->id, 'returns' => [DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('id') => '1'], 'tax_id' => '']);
    expect(DB::table('transactions')->where('return_parent_id', $compra->id)->exists())->toBeFalse('devolver com o frete no custo creditaria a mais');

    $id = array_key_first(Painel::linhas($this, 'custos/despesas'));
    Painel::agir($this, 'custos/despesas', $id, 'desfazer')->assertOk();
    Painel::agir($this, 'custos/despesas', $id, 'desfazer')->assertStatus(422);
    expect($custo($a))->toBe(30.0)->and($custo($b))->toBe(10.0)->and((float) DB::table('variations')->where('id', $a->variationId())->value('default_purchase_price'))->toBe(30.0);
    Painel::gravar($this, 'custos/despesas', ['compra' => $compra->id, 'descricao' => 'Desembaraço', 'valor' => 20, 'base' => 'quantidade'])->assertOk();
    expect($custo($a))->toBe(31.0)->and($custo($b))->toBe(11.0);
});

it('UC-SUPRI-06 · a doca não recebe duas entregas na mesma hora, e a balança acusa o peso que falta', function () {
    Painel::ligar('agenda_da_doca');
    S::entrar($this, CC_PERMISSOES);
    $local = S::local();
    $dia = now()->addDay()->toDateString();
    $entrega = ['local' => $local, 'doca' => '1', 'fornecedor' => S::fornecedor(), 'dia' => $dia, 'hora' => '08:00', 'minutos' => 60];
    Painel::gravar($this, 'compras/entregas', $entrega)->assertOk();
    Painel::gravar($this, 'compras/entregas', ['hora' => '08:30'] + $entrega)->assertStatus(422);
    Painel::gravar($this, 'compras/entregas', ['hora' => '09:00'] + $entrega)->assertOk();
    Painel::gravar($this, 'compras/entregas', ['doca' => '2'] + $entrega)->assertOk();
    $id = array_key_first(Painel::linhas($this, 'compras/entregas'));
    Painel::agir($this, 'compras/entregas', $id, 'pesar', ['peso_nota' => 1000, 'bruto' => 6000, 'tara' => 5050])->assertStatus(422);
    Painel::agir($this, 'compras/entregas', $id, 'chegou')->assertOk();
    Painel::agir($this, 'compras/entregas', $id, 'pesar', ['peso_nota' => 1000, 'bruto' => 6000, 'tara' => 5050])->assertOk();
    expect(Painel::linhas($this, 'compras/entregas')[$id])->toMatchArray(['liquido' => 950, 'situacao' => ['Peso faltando 5,0%', 'destructive']]);
});

it('UC-SUPRI-07 · a trilha guarda quem fez o quê, e acusa linha mudada ou apagada no banco', function () {
    Painel::ligar('trilha_de_compras');
    $u = S::entrar($this, CC_PERMISSOES);
    $local = S::local();
    $f = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $pedido = ccPedido($this, $local, $f, [S::item($p, '5')], 50);
    $compra = S::comprar($this, $local, $f, [S::item($p, '5')], '50');
    $this->deleteJson("/purchases/{$compra->id}", [], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    $fez = DB::table('compras_trilha')->where('business_id', S::BIZ)->orderBy('id')->get();
    expect($fez->where('transaction_id', $pedido->id)->pluck('acao')->first())->toBe('criou')
        ->and($fez->where('transaction_id', $compra->id)->pluck('acao')->all())->toContain('recebeu', 'excluiu')
        ->and($fez->pluck('created_by')->unique()->all())->toBe([(int) $u->id])
        ->and(app(TrilhaDeCompras::class)->conferir(S::BIZ))->toBeNull()
        ->and(Painel::pagina($this, 'compras/trilha')['numeros'][0]['valor'])->toBe('Inteira');

    // Apagar a última linha também aparece: a ponta da corrente fica guardada à parte.
    $ultima = (array) DB::table('compras_trilha')->where('business_id', S::BIZ)->orderByDesc('id')->first();
    DB::table('compras_trilha')->where('id', $ultima['id'])->delete();
    expect(app(TrilhaDeCompras::class)->conferir(S::BIZ))->toBe((int) $ultima['id']);
    DB::table('compras_trilha')->insert($ultima);
    expect(app(TrilhaDeCompras::class)->conferir(S::BIZ))->toBeNull();

    $segunda = $fez[1];
    DB::table('compras_trilha')->where('id', $segunda->id)->update(['created_by' => $u->id + 1]);
    expect(app(TrilhaDeCompras::class)->conferir(S::BIZ))->toBe((int) $segunda->id);
    DB::table('compras_trilha')->where('id', $segunda->id)->delete();
    expect(app(TrilhaDeCompras::class)->conferir(S::BIZ))->toBe((int) $fez[2]->id);
});

it('UC-SUPRI-56 · trocar fornecedor ou produto com o mesmo total pede aprovação de novo, e a trilha guarda a troca', function () {
    Painel::ligar('trilha_de_compras');
    app(AlcadaDoPedido::class)->definir(S::BIZ, true, '100', '5000');
    $gerente = S::entrar($this, [...CC_PERMISSOES, 'compras.alcada.gerente']);
    S::entrar($this, [...CC_PERMISSOES, 'purchase_order.update']);
    $local = S::local();
    [$f, $outroFornecedor] = [S::fornecedor(), S::fornecedor()];
    [$p, $outro] = [EstoqueFixture::singleProduct(S::BIZ), EstoqueFixture::singleProduct(S::BIZ)];
    $pedido = ccPedido($this, $local, $f, [S::item($p, '50')], 500);
    $situacao = fn () => DB::table('compras_aprovacoes_pedido')->where('transaction_id', $pedido->id)->value('status');
    $aprovar = fn () => app(AlcadaDoPedido::class)->decidir(S::BIZ, (int) $pedido->id, $gerente, true);
    $salvar = function (int $fornecedor, array $itens, array $extra = []) use ($pedido, $local): void {
        $linhas = DB::table('purchase_lines')->where('transaction_id', $pedido->id)->orderBy('id')->pluck('id');
        $this->put("/purchase-order/{$pedido->id}", array_merge(['ref_no' => $pedido->ref_no, 'contact_id' => $fornecedor, 'transaction_date' => now()->format('d/m/Y H:i'), 'total_before_tax' => '500', 'location_id' => $local, 'discount_type' => '',
            'discount_amount' => '0', 'tax_id' => '', 'tax_amount' => '0', 'shipping_charges' => '0', 'final_total' => '500', 'exchange_rate' => '1',
            'purchases' => array_map(fn ($i, $k) => $i + (isset($linhas[$k]) && $i['mesma'] ? ['purchase_line_id' => $linhas[$k]] : []), $itens, array_keys($itens))], $extra));
    };
    $mesmo = S::item($p, '50', '10', ['mesma' => true]);
    $aprovar();
    // Só a observação: o que foi aprovado continua o mesmo.
    $salvar($f, [$mesmo], ['additional_notes' => 'entregar cedo']);
    expect($situacao())->toBe('aprovado');
    $salvar($outroFornecedor, [$mesmo]);
    expect($situacao())->toBe('pendente', 'outro fornecedor');
    $aprovar();
    $salvar($outroFornecedor, [S::item($p, '25', '20', ['mesma' => true])]);
    expect($situacao())->toBe('pendente', 'metade da quantidade pelo dobro do preço');
    $aprovar();
    $salvar($outroFornecedor, [S::item($outro, '25', '20', ['mesma' => false])]);
    expect($situacao())->toBe('pendente', 'outro produto');

    $itens = DB::table('compras_trilha')->where('transaction_id', $pedido->id)->orderBy('id')->pluck('dados')->map(fn ($d) => json_decode($d, true)['itens'] ?? null)->filter()->values();
    $sku = fn ($x) => DB::table('variations')->where('id', $x->variationId())->value('sub_sku');
    expect($itens->all())->toBe([[$sku($p).': 50 x 10', $sku($p).': 25 x 20'], [$sku($p).': 25 x 20', $sku($outro).': 25 x 20']])
        ->and(app(TrilhaDeCompras::class)->conferir(S::BIZ))->toBeNull();
    expect(collect(Painel::linhas($this, 'compras/trilha'))->pluck('detalhe')->implode(' | '))->toContain('itens de '.$sku($p).': 50 x 10 para '.$sku($p).': 25 x 20');
});

it('UC-SUPRI-08 · desligado não existe, sem permissão é recusado, e dado de outra empresa ou filial não entra', function () {
    S::entrar($this, CC_PERMISSOES);
    $this->get('/suprimentos/compras')->assertNotFound();
    Painel::ligar('agenda_da_doca', 'despesa_no_custo_da_compra');
    $meu = S::local();
    $entrega = ['local' => $meu, 'doca' => '1', 'fornecedor' => S::fornecedor(), 'dia' => now()->toDateString(), 'hora' => '08:00', 'minutos' => 60];
    Painel::gravar($this, 'compras/entregas', ['fornecedor' => S::fornecedor(S::VIZINHA)] + $entrega)->assertStatus(422);
    Painel::gravar($this, 'compras/entregas', ['local' => S::local(S::VIZINHA)] + $entrega)->assertStatus(422);
    Painel::gravar($this, 'compras/entregas', ['hora' => '25:00'] + $entrega)->assertStatus(422);
    Painel::gravar($this, 'compras/entregas', ['doca' => ''] + $entrega)->assertStatus(422);
    $this->get('/suprimentos/compras/trilha')->assertNotFound();
    $deOutra = DB::table('compras_entregas')->insertGetId(['business_id' => S::VIZINHA, 'location_id' => S::local(S::VIZINHA), 'contact_id' => S::fornecedor(S::VIZINHA), 'doca' => '1', 'inicio' => now(), 'fim' => now()->addHour()]);
    Painel::agir($this, 'compras/entregas', $deOutra, 'chegou')->assertStatus(422);

    $outraFilial = S::local();
    S::entrar($this, ['purchase.view'], [$outraFilial]);
    Painel::gravar($this, 'compras/entregas', $entrega)->assertForbidden();
    $this->get('/suprimentos/custos')->assertNotFound(); // sem ver custo, o grupo não existe para a pessoa
    S::entrar($this, CC_PERMISSOES, [$outraFilial]);
    Painel::gravar($this, 'compras/entregas', $entrega)->assertStatus(422);
});

it('UC-SUPRI-04 · com a alçada valendo para a compra, a direta acima do limite e a que passa do pedido aprovado não entram', function () {
    app(AlcadaDoPedido::class)->definir(S::BIZ, true, '100', '5000');
    $gerente = S::entrar($this, [...CC_PERMISSOES, 'compras.alcada.gerente']);
    $semSuper = array_values(array_diff(CC_PERMISSOES, ['superadmin']));
    $comprador = S::entrar($this, $semSuper);
    $local = S::local();
    $f = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $comprar = function (string $qtd, string $total, array $extra = []) use ($local, $f, $p) {
        $corpo = S::compra($local, $f, [S::item($p, $qtd)], $total, $extra);
        $this->post('/purchases', $corpo);

        return S::compraGravada($corpo['ref_no']);
    };
    expect($comprar('20', '200'))->not->toBeNull('com a regra desligada, nada muda');

    Painel::ligar('compra_dentro_da_alcada');
    expect($comprar('10', '100'))->not->toBeNull()
        ->and($comprar('20', '200'))->toBeNull()
        ->and(session('status')['msg'])->toBe('Esta compra passa do seu limite. Faça o pedido de compra e receba depois de aprovado.');

    // Pedido livre de aprovação só cobre o valor dele, e uma vez.
    $livre = ccPedido($this, $local, $f, [S::item($p, '9')], 90);
    $doPedido = ['purchase_order_ids' => [(string) $livre->id]];
    expect($comprar('50', '500', $doPedido))->toBeNull();

    $pedido = ccPedido($this, $local, $f, [S::item($p, '50')], 500);
    $doPedido = ['purchase_order_ids' => [(string) $pedido->id]];
    app(AlcadaDoPedido::class)->decidir(S::BIZ, (int) $pedido->id, $gerente->fresh(), true);
    $primeira = $comprar('30', '300', $doPedido);
    expect($primeira)->not->toBeNull()
        ->and($comprar('30', '300', $doPedido))->toBeNull('já entraram 300 dos 500')
        ->and($comprar('20', '200', $doPedido))->not->toBeNull();

    // O pedido vale para o fornecedor dele, na hora e trocando depois.
    $aprovado = ccPedido($this, $local, $f, [S::item($p, '40')], 400);
    app(AlcadaDoPedido::class)->decidir(S::BIZ, (int) $aprovado->id, $gerente->fresh(), true);
    $outro = S::fornecedor();
    $corpo = S::compra($local, $outro, [S::item($p, '40')], '400', ['purchase_order_ids' => [(string) $aprovado->id]]);
    $this->post('/purchases', $corpo);
    expect(S::compraGravada($corpo['ref_no']))->toBeNull()->and(session('status')['msg'])->toBe('O pedido foi aprovado para outro fornecedor. Peça a aprovação num pedido novo.');
    expect(fn () => Transaction::findOrFail($primeira->id)->update(['contact_id' => is_object($outro) ? $outro->id : $outro]))->toThrow(Illuminate\Validation\ValidationException::class);

    // Aumentar depois também não passa; quem aprova o valor lança direto.
    expect(fn () => Transaction::findOrFail($primeira->id)->update(['final_total' => 900]))->toThrow(Illuminate\Validation\ValidationException::class);
    Transaction::findOrFail($primeira->id)->update(['additional_notes' => 'só o recado']);
    $this->actingAs($gerente->fresh());
    expect($comprar('200', '2000'))->not->toBeNull();
});
