<?php

declare(strict_types=1);
// @covers-us US-SELL-090
// Cobre UC-VLOJ-825 a UC-VLOJ-831 (US-SELL-090, a frente de caixa). O que é da tela está em tests/js/sells-frente-de-caixa.test.tsx.

use App\Services\Loja\LojaException;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * CONTA À MÃO: camiseta a 80,00 com 10% na peça = 72,00 cada; calça a 150,00; 4,00 de desconto na venda.
 *   2 × 72,00 + 1 × 150,00 − 4,00 = 290,00, em 200,00 de dinheiro e 90,00 de cartão. Camiseta 5 → 3, calça 5 → 4.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    Cache::flush();
    $empresa = $this->seededTenant();
    $vizinha = $this->seededSupportClientTenant();
    $this->biz = (int) $empresa->id;
    $this->viz = (int) $vizinha->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->viz])->update(['pos_settings' => json_encode(['allow_overselling' => 0]), 'common_settings' => null]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'frente_de_caixa', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-FRENTE-A');
    $this->outraLoja = EstoqueFixture::locationId($this->biz, '-FRENTE-B');
    $this->caixa = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $empresa);
    $this->daVizinha = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $vizinha);
    $this->semVenda = $this->usuarioComPermissoes(['sell.view'], $empresa);
    // Só alcança a outra loja.
    Permission::findOrCreate('location.'.$this->outraLoja, 'web');
    $daOutra = $this->usuarioComPermissoes(['sell.create'], $empresa);
    $daOutra->givePermissionTo('location.'.$this->outraLoja);
    $this->daOutraLoja = $daOutra->fresh();
    foreach ([[$this->biz, $this->loja, $this->caixa], [$this->biz, $this->outraLoja, $this->daOutraLoja]] as [$biz, $loja, $quem]) {
        DB::table('cash_registers')->insert(['business_id' => $biz, 'location_id' => $loja, 'user_id' => $quem->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    }
    $this->camiseta = CaixaDaLoja::peca($this->biz, ['P / Preto', 'M / Preto', 'P / Azul'], 80.0, [$this->loja => 5.0]);
    $this->calca = CaixaDaLoja::peca($this->biz, ['38'], 150.0, [$this->loja => 5.0]);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->entra = fn (object $quem) => CaixaDaLoja::entrar($this, $quem);
    $this->lista = function (array $filtro = []) {
        $r = $this->getJson('/loja/frente-de-caixa/produtos?'.http_build_query($filtro + ['location_id' => $this->loja]))->assertOk()->json('produtos');

        return array_column($r, null, 'id');
    };
    $this->saldo = fn (object $p, int $i = 0) => EstoqueFixture::currentStock($p, $i, $this->loja);
    /** O mesmo corpo de `pedidoDaVenda` (carrinho.ts). */
    $this->vender = fn (array $mais = []) => CaixaDaLoja::vender($this, $this->loja, $this->cliente,
        [CaixaDaLoja::linha($this->camiseta, 0, 2, 80, 8), CaixaDaLoja::linha($this->calca, 0, 1, 150)], 290, ['cash' => 200, 'card' => 90],
        $mais + ['origem_tela' => 'frente_de_caixa', 'discount_type' => 'fixed', 'discount_amount' => 4]);
    $this->carrinho = fn (): array => ['itens' => [['variation_id' => $this->camiseta->variations[0]['variation_id'], 'quantidade' => 2, 'desconto' => 10]], 'desconto' => 400, 'vendedora' => null];
    $this->suspender = fn (array $mais = []) => $this->postJson('/loja/frente-de-caixa/suspensas', $mais + ['location_id' => $this->loja, 'contact_id' => $this->cliente,
        'nome' => 'Provador 2', 'total' => 140, 'pecas' => 2, 'carrinho' => ($this->carrinho)()]);
});

it('UC-VLOJ-825 · ligada, Nova venda abre na frente de caixa; desligada ou com parâmetro no link, na venda completa; a regra é de cada empresa', function () {
    ($this->entra)($this->caixa);
    $tela = $this->get('/pos/create')->assertOk()->viewData('page');
    expect($tela['component'])->toBe('Sells/Pos/FrenteDeCaixa')->and($tela['props']['lojaInicial'])->toBe($this->loja)->and($tela['props']['vendaSalva'])->toBeNull()
        ->and($tela['props']['permissoes']['receber'])->toBeTrue()->and($tela['props']['permissoes']['despesa'])->toBeFalse()->and($tela['props']['vendeSemSaldo'])->toBeFalse()
        ->and(array_column($tela['props']['lojas'], 'id'))->toContain($this->loja);
    expect($this->get('/pos/create?completa=1')->assertOk()->viewData('page')['component'])->toBe('Sells/Create');

    CaixaDaLoja::desligar($this->biz, 'frente_de_caixa');
    expect($this->get('/pos/create')->assertOk()->viewData('page')['component'])->toBe('Sells/Create');
    foreach (['produtos?location_id='.$this->loja, 'turno', 'recentes', 'clientes/'.$this->cliente, 'suspensas?location_id='.$this->loja] as $rota) {
        $this->getJson('/loja/frente-de-caixa/'.$rota)->assertNotFound();
    }
    ($this->suspender)()->assertNotFound();

    // Ligada aqui de novo, a vizinha continua sem; e quem não vende não lê nada.
    $this->regras->definir($this->biz, 'frente_de_caixa', true);
    ($this->entra)($this->daVizinha);
    $this->getJson('/loja/frente-de-caixa/recentes')->assertNotFound();
    ($this->entra)($this->semVenda);
    $this->getJson('/loja/frente-de-caixa/recentes')->assertForbidden();
});

it('UC-VLOJ-826 · os produtos vêm com foto, cor, tamanho, preço e saldo da loja; o código acha a peça; produto de outra empresa não aparece', function () {
    ($this->entra)($this->caixa);
    $pretaP = $this->camiseta->variations[0]['variation_id'];
    $sku = (string) DB::table('variations')->where('id', $pretaP)->value('sub_sku');
    $p = ($this->lista)(['codigo' => $sku])[$this->camiseta->productId];
    expect($p['pecas'])->toHaveCount(3)->and($p['controla_estoque'])->toBeTrue()
        ->and($p['pecas'][0])->toMatchArray(['id' => $pretaP, 'tamanho' => 'P', 'cor' => 'Preto', 'sku' => $sku, 'preco' => 80.0, 'cheio' => null, 'saldo' => 5.0])
        ->and($p['pecas'][2])->toMatchArray(['tamanho' => 'P', 'cor' => 'Azul']);
    expect(($this->lista)(['codigo' => 'NAO-EXISTE-'.uniqid()]))->toBe([]);

    // Promoção da loja: o preço já vem com ela, e o cheio ao lado.
    $this->regras->definir($this->biz, 'promocao_no_caixa', true);
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 25, [], [$pretaP]);
    $p = ($this->lista)(['variacoes' => [$pretaP]])[$this->camiseta->productId];
    expect($p['pecas'][0]['preco'])->toEqual(60)->and($p['pecas'][0]['cheio'])->toEqual(80)->and($p['pecas'][1]['preco'])->toEqual(80);

    $lojaVizinha = EstoqueFixture::locationId($this->viz, '-FRENTE-V');
    $alheia = CaixaDaLoja::peca($this->viz, ['P'], 10.0, [$lojaVizinha => 5.0]);
    $variacaoAlheia = $alheia->variations[0]['variation_id'];
    expect(($this->lista)(['variacoes' => [$variacaoAlheia]]))->toBe([])
        ->and(($this->lista)(['codigo' => (string) DB::table('variations')->where('id', $variacaoAlheia)->value('sub_sku')]))->not->toHaveKey($alheia->productId);
    // Loja da vizinha, e loja que não é da pessoa.
    $this->getJson('/loja/frente-de-caixa/produtos?location_id='.$lojaVizinha)->assertStatus(422);
    ($this->entra)($this->daOutraLoja);
    $this->getJson('/loja/frente-de-caixa/produtos?location_id='.$this->loja)->assertStatus(422);
});

it('UC-VLOJ-827 · o cliente traz o preço dele: tabela própria, tabela do grupo ou o percentual do grupo; e a venda grava por esse preço', function () {
    ($this->entra)($this->caixa);
    $v = $this->calca->variations[0]['variation_id'];
    $daCliente = CaixaDaLoja::tabela($this->biz, [$v => 120.0]);
    $doGrupo = CaixaDaLoja::tabela($this->biz, [$v => 130.0]);
    $grupo = fn (array $mais) => (int) DB::table('customer_groups')->insertGetId($mais + ['business_id' => $this->biz, 'name' => 'Grupo VLOJ', 'amount' => 0, 'created_by' => $this->caixa->id, 'created_at' => now(), 'updated_at' => now()]);
    $comTabela = CaixaDaLoja::cliente($this->biz, $grupo(['price_calculation_type' => 'selling_price_group', 'selling_price_group_id' => $doGrupo]));
    $comPercentual = CaixaDaLoja::cliente($this->biz, $grupo(['price_calculation_type' => 'percentage', 'amount' => -10]));
    DB::table('contacts')->where('id', $this->cliente)->update(['selling_price_group_id' => $daCliente]);
    $preco = function (int $cliente) use ($v) {
        $tabela = $this->getJson('/loja/frente-de-caixa/clientes/'.$cliente)->assertOk()->json('tabela');

        return [$tabela, ($this->lista)(['variacoes' => [$v], 'cliente' => $cliente, 'tabela' => $tabela])[$this->calca->productId]['pecas'][0]['preco']];
    };
    // 150,00 − 10% = 135,00. Consumidor sem nada: 150,00.
    expect($preco($this->cliente))->toEqual([$daCliente, 120])->and($preco($comTabela))->toEqual([$doGrupo, 130])->and($preco($comPercentual))->toEqual([null, 135])
        ->and($preco(CaixaDaLoja::cliente($this->biz)))->toEqual([null, 150]);

    foreach ([[$this->cliente, $daCliente, 120.0], [$comTabela, $doGrupo, 130.0], [$comPercentual, null, 135.0]] as [$cliente, $tabela, $p]) {
        $venda = CaixaDaLoja::vender($this, $this->loja, $cliente, [CaixaDaLoja::linha($this->calca, 0, 1, $p)], $p, ['cash' => $p],
            ['origem_tela' => 'frente_de_caixa', 'price_group' => $tabela, 'default_price_group' => $tabela]);
        expect($venda)->toBeGreaterThan(0, 'recusou: '.CaixaDaLoja::recusa())->and((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toEqual($p);
    }
    // A tabela de outra cliente continua fora do alcance de quem não a tem.
    expect(CaixaDaLoja::vender($this, $this->loja, $comPercentual, [CaixaDaLoja::linha($this->calca, 0, 1, 120)], 120, ['cash' => 120],
        ['origem_tela' => 'frente_de_caixa', 'price_group' => $daCliente, 'default_price_group' => $daCliente]))->toBe(0);
    // Cliente da vizinha não abre.
    $this->getJson('/loja/frente-de-caixa/clientes/'.CaixaDaLoja::cliente($this->viz))->assertNotFound();
});

it('UC-VLOJ-828 · a venda grava, volta para a frente de caixa com o número, guarda o CPF, e o mesmo envio repetido não grava de novo', function () {
    ($this->entra)($this->caixa);
    $uuid = (string) \Illuminate\Support\Str::uuid();
    $cpf = '52998224725'; // pii-allowlist (documento fictício)
    expect(($this->vender)(['envio_uuid' => $uuid, 'cpf_nota' => '11111111111']))->toBe(0); // pii-allowlist (documento fictício)
    expect(session('errors')->first('cpf_nota'))->not->toBe('')->and(($this->saldo)($this->camiseta))->toEqual(5);

    $venda = ($this->vender)(['envio_uuid' => $uuid, 'cpf_nota' => $cpf]);
    expect($venda)->toBeGreaterThan(0, 'recusou: '.CaixaDaLoja::recusa());
    $salva = $this->get('/pos/create')->assertOk()->viewData('page')['props']['vendaSalva'];
    $t = DB::table('transactions')->where('id', $venda)->first();
    expect($salva['id'])->toBe($venda)->and($salva['numero'])->toBe((string) $t->invoice_no)->and($salva['total'])->toEqual(290)->and($salva['orcamento'])->toBeFalse()
        ->and((float) $t->final_total)->toEqual(290)->and($t->payment_status)->toBe('paid')->and($t->cpf_nota)->toBe($cpf)
        ->and((float) DB::table('transaction_payments')->where('transaction_id', $venda)->where('is_return', 0)->sum('amount'))->toEqual(290)
        ->and(($this->saldo)($this->camiseta))->toEqual(3)->and(($this->saldo)($this->calca))->toEqual(4);
    // Recarregar não mostra a conclusão de novo.
    expect($this->get('/pos/create')->viewData('page')['props']['vendaSalva'])->toBeNull();

    // A rede caiu depois de gravar: a mesma venda de novo devolve a que já existe.
    expect(($this->vender)(['envio_uuid' => $uuid, 'cpf_nota' => $cpf]))->toBe(0)
        ->and($this->get('/pos/create')->viewData('page')['props']['vendaSalva']['id'])->toBe($venda)
        ->and(($this->saldo)($this->camiseta))->toEqual(3);

    // Com a regra desligada a marca da tela não muda nada: a venda segue o caminho de antes.
    CaixaDaLoja::desligar($this->biz, 'frente_de_caixa');
    session()->forget('venda_salva');
    expect(($this->vender)())->toBeGreaterThan(0, 'recusou: '.CaixaDaLoja::recusa())->and(session('venda_salva'))->toBeNull();
});

it('UC-VLOJ-829 · suspender não mexe em estoque nem caixa; retomar devolve o carrinho uma vez só, e só para quem é da loja', function () {
    ($this->entra)($this->caixa);
    $vendas = fn () => DB::table('transactions')->where('business_id', $this->biz)->count();
    $antes = $vendas();
    $id = ($this->suspender)()->assertOk()->json('id');
    expect($vendas())->toBe($antes)->and(($this->saldo)($this->camiseta))->toEqual(5);
    $lista = $this->getJson('/loja/frente-de-caixa/suspensas?location_id='.$this->loja)->assertOk()->json('vendas');
    expect(array_column($lista, null, 'id')[$id])->toMatchArray(['nome' => 'Provador 2', 'pecas' => 2])
        ->and($this->getJson('/loja/frente-de-caixa/suspensas?location_id='.$this->outraLoja)->assertOk()->json('vendas'))->toBe([]);
    // Cliente de outra empresa e carrinho vazio são recusados.
    ($this->suspender)(['contact_id' => CaixaDaLoja::cliente($this->viz)])->assertStatus(422);
    ($this->suspender)(['carrinho' => ['itens' => []]])->assertStatus(422);

    $retomar = fn () => $this->postJson("/loja/frente-de-caixa/suspensas/{$id}/retomar");
    $this->regras->definir($this->viz, 'frente_de_caixa', true);
    foreach ([[$this->daVizinha, 422], [$this->daOutraLoja, 422], [$this->semVenda, 403]] as [$quem, $status]) {
        ($this->entra)($quem);
        $retomar()->assertStatus($status);
    }
    ($this->entra)($this->semVenda);
    ($this->suspender)()->assertForbidden();

    ($this->entra)($this->caixa);
    // Com venda suspensa a regra não desliga: o carrinho ficaria sem tela para voltar.
    expect(fn () => $this->regras->definir($this->biz, 'frente_de_caixa', false))->toThrow(LojaException::class);
    $r = $retomar()->assertOk();
    expect($r->json('carrinho'))->toEqual(($this->carrinho)())->and($r->json('contact_id'))->toBe($this->cliente)->and($r->json('location_id'))->toBe($this->loja);
    $retomar()->assertStatus(422)->assertJsonFragment(['Esta venda já foi retomada em outro caixa.']);
    expect($this->getJson('/loja/frente-de-caixa/suspensas?location_id='.$this->loja)->json('vendas'))->toBe([]);
    $this->regras->definir($this->biz, 'frente_de_caixa', false);
    expect($this->regras->ligada($this->biz, 'frente_de_caixa'))->toBeFalse();
});

it('UC-VLOJ-830 · na troca a peça volta ao estoque, vira crédito do cliente pelo valor pago, e o crédito paga a peça nova', function () {
    ($this->entra)($this->caixa);
    $this->caixa->givePermissionTo(Permission::findOrCreate('sell_return.credito', 'web'));
    $venda = ($this->vender)();
    expect($venda)->toBeGreaterThan(0, 'recusou: '.CaixaDaLoja::recusa());
    $pecas = $this->getJson("/vendas/devolucoes/venda/{$venda}/pecas")->assertOk()->json();
    $linha = array_column($pecas['linhas'], null, 'sell_line_id')[(int) CaixaDaLoja::gravada($venda, $this->calca->variations[0]['variation_id'])->id];
    expect($pecas['paga'])->toBeTrue()->and($pecas['aceita_vale'])->toBeTrue()->and($pecas['contact_id'])->toBe($this->cliente)->and($linha['saldo'])->toEqual(1);

    // A calça saiu por 150,00 menos a parte dela nos 4,00: 150 × 290 ÷ 294 = 147,96.
    $corpo = ['itens' => [['sell_line_id' => $linha['sell_line_id'], 'quantidade' => 1, 'resolucao' => 'devolver', 'motivo' => 'desistencia', 'causa' => null]],
        'desconto_tipo' => $pecas['desconto']['tipo'], 'desconto_valor' => $pecas['desconto']['valor'], 'receber_agora' => true, 'financeiro' => ['opcao' => 'vale']];
    $previa = $this->postJson("/vendas/devolucoes/venda/{$venda}/previa", $corpo)->assertOk()->json('ocorrencia_total');
    $gravada = $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", $corpo)->assertOk()->json('ocorrencia');
    $credito = (float) DB::table('contacts')->where('id', $this->cliente)->value('balance');
    expect($previa)->toEqual($gravada['total'])->and($credito)->toEqual($previa)->and(round(150 * 290 / 294, 2))->toEqual(147.96)->and(round($credito, 2))->toEqual(147.96)
        ->and(($this->saldo)($this->calca))->toEqual(5);

    // A peça nova custa 80,00 e sai inteira do crédito: sobram 67,96.
    $nova = CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->camiseta, 1, 1, 80)], 80, ['advance' => 80], ['origem_tela' => 'frente_de_caixa']);
    expect($nova)->toBeGreaterThan(0, 'recusou: '.CaixaDaLoja::recusa())->and(DB::table('transactions')->where('id', $nova)->value('payment_status'))->toBe('paid')
        ->and(round((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'), 2))->toEqual(67.96);

    // A venda de outra empresa não abre, e sem a permissão de troca a rota recusa.
    ($this->entra)($this->daVizinha);
    $this->getJson("/vendas/devolucoes/venda/{$venda}/pecas")->assertNotFound();
    ($this->entra)($this->semVenda);
    $this->getJson("/vendas/devolucoes/venda/{$venda}/pecas")->assertForbidden();
});

it('UC-VLOJ-831 · vendas recentes só das lojas da pessoa, e o caixa do dia com o dinheiro que deve estar na gaveta', function () {
    ($this->entra)($this->caixa);
    $venda = ($this->vender)();
    expect($venda)->toBeGreaterThan(0, 'recusou: '.CaixaDaLoja::recusa());
    $numero = (string) DB::table('transactions')->where('id', $venda)->value('invoice_no');
    $achou = fn (string $q = '') => array_column($this->getJson('/loja/frente-de-caixa/recentes?q='.urlencode($q))->assertOk()->json('vendas'), null, 'id');
    expect($achou($numero)[$venda]['total'])->toEqual(290)->and($achou('ninguem-'.uniqid()))->toBe([]);
    // 200,00 em dinheiro entraram na gaveta; os 90,00 do cartão não.
    $turno = $this->getJson('/loja/frente-de-caixa/turno')->assertOk()->json('turno');
    expect($turno['esperado'])->toEqual(200)->and(array_sum(array_column($turno['formas'], 'vendas')))->toEqual(290)->and($turno['user_id'])->toBe((int) $this->caixa->id);

    ($this->entra)($this->daOutraLoja);
    expect($achou($numero))->not->toHaveKey($venda);
    $this->regras->definir($this->viz, 'frente_de_caixa', true);
    ($this->entra)($this->daVizinha);
    expect($achou($numero))->not->toHaveKey($venda);
});
