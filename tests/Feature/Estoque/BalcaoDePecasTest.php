<?php

declare(strict_types=1);

use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Suprimentos\Balcao\CascoDaVenda;
use App\Services\Suprimentos\Balcao\TelaDoBalcao;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\EstoqueMinimoFonte;
use Modules\OficinaAuto\Services\CatalogoDePecas;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;
use Tests\Support\PainelDeSuprimentos as Painel;

/**
 * Balcão de peças (UC-SUPRI-100 a 107): similar, peça pelo carro, casco e venda perdida. Empresa 98, vizinha 99.
 *
 * @covers-us US-AP-016
 * @covers-us US-AP-017
 * @covers-us US-AP-018
 * @covers-us US-AP-019
 */
uses(DatabaseTransactions::class);

const BALCAO_REGRAS = ['similares_na_venda', 'peca_pelo_carro', 'casco_na_venda', 'venda_perdida'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    CaixaDaLoja::semRede();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    $this->loja = EstoqueFixture::locationId($this->biz, '-BALCAO');
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->balconista = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->empresa);
    $this->gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete', 'product.view', 'product.update', 'purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price'], $this->empresa);
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->saldo = fn ($p) => round(EstoqueFixture::currentStock($p, 0, $this->loja), 4);
    $this->custa = function ($p, float $custo): void {
        DB::table('purchase_lines')->where('product_id', $p->productId)->update(['purchase_price' => $custo, 'purchase_price_inc_tax' => $custo]);
        DB::table('variations')->where('product_id', $p->productId)->update(['default_purchase_price' => $custo, 'dpp_inc_tax' => $custo]);
    };
    $this->vender = fn ($p, float $qtd, float $preco, array $casco = [], ?float $pago = null, array $mais = []) => CaixaDaLoja::vender($this, $this->loja, $this->cliente,
        [CaixaDaLoja::linha($p, 0, $qtd, $preco)], $qtd * $preco, $pago === 0.0 ? [] : ['cash' => $pago ?? $qtd * $preco], $mais + ($casco === [] ? [] : ['casco' => $casco]));
    $this->comCasco = function (float $preco, float $casco) {
        Painel::ligar('casco_na_venda');
        $p = CaixaDaLoja::peca($this->biz, ['Un'], $preco, [$this->loja => 20.0]);
        Painel::gravar($this, 'balcao/valor-do-casco', ['peca' => $p->variationId(), 'valor' => $casco])->assertOk();

        return $p;
    };
});

it('UC-SUPRI-100 · falta a peça: a venda oferece a similar com saldo, e só troca quem escolhe', function () {
    Painel::ligar('similares_na_venda');
    $a = CaixaDaLoja::peca($this->biz, ['Un'], 85, [$this->loja => 0.0]);
    $b = CaixaDaLoja::peca($this->biz, ['Un'], 90, [$this->loja => 6.0]);
    $c = CaixaDaLoja::peca($this->biz, ['Un'], 70, [$this->loja => 0.0]);
    ($this->custa)($b, 55);
    Painel::gravar($this, 'balcao/similares', ['peca' => $b->variationId(), 'similar' => $a->variationId()])->assertOk();
    Painel::gravar($this, 'balcao/similares', ['peca' => $a->variationId(), 'similar' => $c->variationId()])->assertOk();
    // O mesmo par ao contrário é o mesmo par; uma peça não é similar a ela mesma.
    Painel::gravar($this, 'balcao/similares', ['peca' => $a->variationId(), 'similar' => $b->variationId()])->assertStatus(422);
    Painel::gravar($this, 'balcao/similares', ['peca' => $a->variationId(), 'similar' => $a->variationId()])->assertStatus(422);

    $url = "/balcao-de-pecas/similares?loja={$this->loja}&pecas[]=";
    $ofertas = $this->getJson($url.$a->variationId())->assertOk()->json('similares.'.$a->variationId());
    expect($ofertas)->toHaveCount(1) // C não tem saldo
        ->and($ofertas[0]['variation_id'])->toBe($b->variationId())->and([(float) $ofertas[0]['saldo'], (float) $ofertas[0]['preco']])->toBe([6.0, 90.0])
        // C só foi ligada a A: não vira similar de B por tabela.
        ->and($this->getJson($url.$c->variationId())->json('similares'))->toBe([]);

    $venda = ($this->vender)($b, 2, 90);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->saldo)($b))->toBe(4.0)->and(($this->saldo)($a))->toBe(0.0);
    // Margem por dois caminhos: 180 − 110 = 70, e 2 × (90 − 55) = 70, com o custo dos lotes que saíram.
    $custo = (float) DB::table('transaction_sell_lines_purchase_lines as x')->join('transaction_sell_lines as l', 'l.id', '=', 'x.sell_line_id')->join('purchase_lines as c', 'c.id', '=', 'x.purchase_line_id')
        ->where('l.transaction_id', $venda)->selectRaw('SUM(x.quantity * c.purchase_price_inc_tax) as v')->value('v');
    expect($custo)->toBe(110.0)->and((float) DB::table('transactions')->where('id', $venda)->value('final_total') - $custo)->toBe(70.0)->and(2 * (90.0 - 55.0))->toBe(70.0);

    $linha = array_values(Painel::linhas($this, 'balcao/similares'))[0];
    expect($linha['quem'])->toBe(trim($this->gerente->first_name.' '.$this->gerente->last_name));
});

it('UC-SUPRI-101 · peça pelo carro: marca, modelo, motor e ano; carro sem cadastro avisa', function () {
    Painel::ligar('peca_pelo_carro');
    $servem = [];
    foreach ([['1.0', 2015, 2020], ['', 2010, null], ['1.0', null, null]] as [$motor, $de, $ate]) {
        $servem[] = $p = CaixaDaLoja::peca($this->biz, ['Un'], 60, [$this->loja => 3.0]);
        Painel::gravar($this, 'balcao/por-carro', ['peca' => $p->variationId(), 'marca' => 'Marca Teste', 'modelo' => 'Modelo A', 'motor' => $motor, 'ano_de' => $de, 'ano_ate' => $ate])->assertOk();
    }
    // Das 40 pastilhas, as outras 37 são de outro modelo, outro motor ou outro ano.
    for ($i = 0; $i < 37; $i++) {
        $p = EstoqueFixture::singleProduct($this->biz);
        [$modelo, $motor, $de, $ate] = [['Modelo B', '1.0', null, null], ['Modelo A', '1.6', null, null], ['Modelo A', '1.0', 2000, 2014]][$i % 3];
        app(CatalogoDePecas::class)->marcarCompativel($this->biz, $p->productId, 'Marca Teste', $modelo, $de, $ate, $motor);
    }
    $buscar = fn (string $q) => $this->getJson("/balcao-de-pecas/pelo-carro?loja={$this->loja}&{$q}")->assertOk()->json();
    $r = $buscar('marca=marca+teste&modelo=MODELO+A&motor=1.0&ano=2018');
    expect(collect($r['pecas'])->pluck('variation_id')->sort()->values()->all())->toBe(collect($servem)->map(fn ($p) => $p->variationId())->sort()->values()->all())
        ->and($r['aviso'])->toBeNull()
        // Outro modelo e carro nunca cadastrado: aviso, não lista vazia muda.
        ->and($buscar('marca=Marca+Teste&modelo=Modelo+Z'))->toMatchArray(['pecas' => []])
        ->and($buscar('marca=Marca+Teste&modelo=Modelo+Z')['aviso'])->toContain('ainda não tem peça cadastrada')
        // Sem o modelo, a tela pede o modelo: dizer que o carro não tem peça seria falso.
        ->and($buscar('marca=Marca+Teste&ano=2018')['aviso'])->toContain('Informe também o modelo')
        ->and($buscar('marca=Marca+Teste&modelo=Modelo+B&motor=3.0')['aviso'])->toContain('nenhuma para este ano e motor');
    // O mesmo catálogo aparece no painel, e tirar por lá tira da venda.
    $linhas = Painel::linhas($this, 'balcao/por-carro');
    expect($linhas)->toHaveCount(40);
    $id = (int) DB::table('oficina_pecas_compativeis')->where('product_id', $servem[0]->productId)->value('id');
    Painel::agir($this, 'balcao/por-carro', $id, 'tirar')->assertOk();
    expect($buscar('marca=Marca+Teste&modelo=Modelo+A&motor=1.0&ano=2018')['pecas'])->toHaveCount(2);
});

it('UC-SUPRI-102 · o catálogo por veículo liga por empresa, sem desligar quem usa pelo servidor', function () {
    $c = app(CatalogoDePecas::class);
    config(['oficina-auto.catalogo_pecas.enabled' => false]);
    expect($c->ligado($this->biz))->toBeFalse();
    Painel::ligar('peca_pelo_carro');
    expect($c->ligado($this->biz))->toBeTrue()->and($c->ligado((int) $this->vizinha->id))->toBeFalse();
    app(RegrasDeSuprimentos::class)->definir($this->biz, 'peca_pelo_carro', null);
    config(['oficina-auto.catalogo_pecas.enabled' => true]);
    expect($c->ligado($this->biz))->toBeTrue();
    // Ligado no servidor continua valendo só na OS: a venda não ganha botão sem a regra da empresa.
    expect(app(TelaDoBalcao::class)->props($this->biz))->toBeNull();
});

it('UC-SUPRI-103 · casco: a venda é 400, o cliente paga 500, e os 100 voltam uma vez só', function () {
    $p = ($this->comCasco)(400, 100);
    $venda = ($this->vender)($p, 1, 400, ['metodo' => 'cash', 'total' => 100]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    $casco = DB::table('cascos_cobrados')->where('transaction_id', $venda)->sole();
    $avulso = fn () => DB::table('transaction_payments')->where('transaction_no', CascoDaVenda::MARCA.$casco->id)->orderBy('id')->get();
    $daVenda = (float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount');
    // O casco fica fora do total da venda: 400 de receita + 100 de casco = 500 recebidos.
    expect((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(400.0)->and($daVenda)->toBe(400.0)
        ->and($avulso())->toHaveCount(1)->and((float) $avulso()[0]->amount)->toBe(100.0)->and($avulso()[0]->transaction_id)->toBeNull()->and($avulso()[0]->payment_type)->toBe('credit')
        ->and($daVenda + (float) $avulso()[0]->amount)->toBe(500.0)
        ->and($casco->devolver_ate)->toBe(now()->addDays(30)->toDateString());

    session()->forget('status'); // no navegador, a tela aberta depois da venda já consumiu o aviso
    $devolver = fn () => Painel::agir($this, 'balcao/cascos', $casco->id, 'devolver', ['quantidade' => 1, 'metodo' => 'cash']);
    $devolver()->assertOk();
    $devolver()->assertStatus(422);
    Painel::agir($this, 'balcao/cascos', $casco->id, 'recusar', ['quantidade' => 1, 'motivo' => 'Quebrado'])->assertStatus(422);
    // Dois caminhos: os pagamentos e o extrato do casco fecham em zero.
    expect($avulso())->toHaveCount(2)->and($avulso()[1]->payment_type)->toBe('debit')->and((float) $avulso()[1]->amount)->toBe(100.0)
        ->and((float) DB::table('casco_movimentos')->where('casco_id', $casco->id)->sum('valor'))->toBe(0.0)
        ->and((float) DB::table('cascos_cobrados')->where('id', $casco->id)->value('valor_devolvido'))->toBe(100.0)
        ->and((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(400.0);
});

it('UC-SUPRI-104 · casco em partes fecha no centavo; quebrado ou fora do prazo não devolve; quem já trouxe não paga', function () {
    $p = ($this->comCasco)(50, 33.33);
    $casco = fn (int $venda) => DB::table('cascos_cobrados')->where('transaction_id', $venda)->sole();
    // 3 × 33,33 = 99,99: devolve 1,5 (49,995, arredondado) e depois 1,5 (o resto).
    $a = $casco(($this->vender)($p, 3, 50, ['metodo' => 'cash', 'total' => 99.99]));
    session()->forget('status'); // no navegador, a tela aberta depois da venda já consumiu o aviso
    Painel::agir($this, 'balcao/cascos', $a->id, 'devolver', ['quantidade' => 1.5, 'metodo' => 'cash'])->assertOk();
    Painel::agir($this, 'balcao/cascos', $a->id, 'devolver', ['quantidade' => 2, 'metodo' => 'cash'])->assertStatus(422);
    Painel::agir($this, 'balcao/cascos', $a->id, 'devolver', ['quantidade' => 1.5, 'metodo' => 'cash'])->assertOk();
    $saidas = DB::table('casco_movimentos')->where('casco_id', $a->id)->where('tipo', 'devolvido')->orderBy('id')->pluck('valor')->map(fn ($v) => (float) $v)->all();
    expect(count($saidas))->toBe(2)->and($saidas[0])->toBe(-round(1.5 * 33.33, 2))->and(round(array_sum($saidas), 2))->toBe(-99.99)
        ->and((float) DB::table('cascos_cobrados')->where('id', $a->id)->value('valor_devolvido'))->toBe(99.99)->and((float) DB::table('casco_movimentos')->where('casco_id', $a->id)->sum('valor'))->toBe(0.0);

    // Vendeu 2, o cliente já trouxe 1: cobra 1.
    $venda = ($this->vender)($p, 2, 50, ['metodo' => 'cash', 'total' => 33.33, 'trouxe' => [$p->variationId() => 1]]);
    $b = $casco($venda);
    expect([(float) $b->quantidade, (float) $b->valor_total])->toBe([1.0, 33.33]);
    Painel::agir($this, 'balcao/cascos', $b->id, 'recusar', ['quantidade' => 1, 'motivo' => 'Carcaça trincada'])->assertOk();
    expect(DB::table('transaction_payments')->where('transaction_no', CascoDaVenda::MARCA.$b->id)->where('payment_type', 'debit')->count())->toBe(0);

    $c = $casco(($this->vender)($p, 1, 50, ['metodo' => 'cash', 'total' => 33.33]));
    $this->travel(31)->days();
    Painel::agir($this, 'balcao/cascos', $c->id, 'devolver', ['quantidade' => 1, 'metodo' => 'cash'])->assertStatus(422)->assertJsonFragment(['message' => 'O prazo para trazer a peça velha terminou em '.date('d/m/Y', strtotime($c->devolver_ate)).'. O casco não é devolvido.']);
    $this->travelBack();
});

it('UC-SUPRI-105 · a tela e o servidor precisam mostrar o mesmo casco; cancelar a venda devolve uma vez', function () {
    $p = ($this->comCasco)(400, 100);
    // Alguém mudou o casco, ou a forma não existe: a venda inteira não grava.
    foreach ([['metodo' => 'cash', 'total' => 90], ['metodo' => 'inventado', 'total' => 100], ['metodo' => 'advance', 'total' => 100]] as $ruim) {
        expect(($this->vender)($p, 1, 400, $ruim))->toBe(0);
    }
    expect(DB::table('cascos_cobrados')->where('business_id', $this->biz)->count())->toBe(0)->and(($this->saldo)($p))->toBe(20.0);
    // Orçamento não cobra casco.
    CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($p, 0, 1, 400)], 400, [], ['status' => 'quotation', 'casco' => ['metodo' => 'cash', 'total' => 100]]);
    expect(DB::table('cascos_cobrados')->where('business_id', $this->biz)->count())->toBe(0);

    $venda = ($this->vender)($p, 2, 400, ['metodo' => 'cash', 'total' => 200], 0.0);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    $id = (int) DB::table('cascos_cobrados')->where('transaction_id', $venda)->value('id');
    Painel::agir($this, 'balcao/cascos', $id, 'devolver', ['quantidade' => 1, 'metodo' => 'cash'])->assertOk();
    app(CancelamentoDaVenda::class)->aplicar($this->biz, $venda, 'desistiu');
    app(CancelamentoDaVenda::class)->aplicar($this->biz, $venda, 'desistiu');
    $pagos = fn (string $sentido) => (float) DB::table('transaction_payments')->where('transaction_no', CascoDaVenda::MARCA.$id)->where('payment_type', $sentido)->sum('amount');
    expect([$pagos('credit'), $pagos('debit')])->toBe([200.0, 200.0])->and((float) DB::table('casco_movimentos')->where('casco_id', $id)->sum('valor'))->toBe(0.0)
        ->and(DB::table('casco_movimentos')->where('casco_id', $id)->where('tipo', 'desfeito')->count())->toBe(1);
});

it('UC-SUPRI-106 · venda perdida: 8 pedidos × 35 = 280; compra 6, vende 6 e recupera 210', function () {
    Painel::ligar('venda_perdida');
    $p = CaixaDaLoja::peca($this->biz, ['Un'], 90, [$this->loja => 0.0]);
    ($this->custa)($p, 55);
    $anotar = fn (?int $cliente, array $mais = []) => $this->withHeader('X-Chave-De-Envio', uniqid('env-'))
        ->postJson('/balcao-de-pecas/venda-perdida', $mais + ['loja' => $this->loja, 'peca' => $p->variationId(), 'quantidade' => 1, 'cliente' => $cliente]);
    foreach (range(1, 8) as $_) {
        $anotar(CaixaDaLoja::cliente($this->biz))->assertOk()->assertJson(['novo' => true]);
    }
    // O nono cliente pergunta três vezes: conta uma. Depois ele sai da conta, para ficar nos 8 do caso.
    $anotar($this->cliente)->assertJson(['novo' => true]);
    $anotar($this->cliente)->assertJson(['novo' => false]);
    $anotar($this->cliente)->assertJson(['novo' => false]);
    $dele = DB::table('vendas_perdidas')->where('contact_id', $this->cliente);
    expect($dele->count())->toBe(1)->and((int) $dele->value('vezes'))->toBe(3)->and((float) $dele->value('quantidade'))->toBe(1.0);
    $dele->delete();

    $id = $this->loja.'-'.$p->variationId();
    $l = Painel::linhas($this, 'balcao/perdidas')[$id];
    expect([(float) $l['pedidos'], (float) $l['margem'], (float) $l['venda']])->toBe([8.0, 280.0, 720.0])->and(8 * (90.0 - 55.0))->toBe(280.0);

    // A sugestão de compra enxerga a peça, que nem tem mínimo no cadastro.
    $itens = fn () => collect(app(EstoqueMinimoFonte::class)->candidatas(new ContextoDoCiclo($this->biz, CarbonImmutable::now(), (array) config('projectmgmt.motor', []), null, 1000000.0)))
        ->flatMap(fn ($c) => $c->explicacao['itens'])->firstWhere('variation_id', $p->variationId());
    expect([(float) $itens()['minimo'], (float) $itens()['falta'], (float) $itens()['perdida']])->toBe([8.0, 8.0, 8.0]);

    Painel::agir($this, 'balcao/perdidas', $id, 'requisitar', ['quantidade' => 6])->assertOk();
    Painel::agir($this, 'balcao/perdidas', $id, 'requisitar', ['quantidade' => 6])->assertStatus(422);
    $req = DB::table('vendas_perdidas')->where('variation_id', $p->variationId())->distinct()->pluck('requisicao_id');
    expect($req)->toHaveCount(1)->and((float) DB::table('purchase_lines')->where('transaction_id', $req[0])->sum('quantity'))->toBe(6.0)
        ->and($itens())->toBeNull(); // já pedida: não sugere de novo

    \Tests\Support\SuprimentosFixture::lote($p, $this->loja, 6, 55, [], 0);
    EstoqueFixture::setStock($p, 0, $this->loja, 6);
    $this->travel(5)->minutes();
    expect(($this->vender)($p, 6, 90))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    $l = Painel::linhas($this, 'balcao/perdidas')[$id];
    expect([(float) $l['vendeu'], (float) $l['recuperado']])->toBe([6.0, 210.0])->and(280.0 - 2 * 35.0)->toBe(210.0);

    // Peça que nem está no cadastro também se anota; sem dizer o quê, não.
    $anotar(null, ['peca' => null, 'descricao' => 'Bomba de modelo raro'])->assertOk();
    $anotar(null, ['peca' => null, 'descricao' => ' '])->assertStatus(422);
});

it('UC-SUPRI-107 · desligado nada muda, a vizinha não enxerga e quem não pode é recusado na rota', function () {
    $p = CaixaDaLoja::peca($this->biz, ['Un'], 90, [$this->loja => 5.0]);
    $rotas = ["similares?loja={$this->loja}&pecas[]={$p->variationId()}", "pelo-carro?loja={$this->loja}", "cascos?pecas[]={$p->variationId()}"];
    $anotar = ['loja' => $this->loja, 'peca' => $p->variationId(), 'quantidade' => 1];

    // Desligado: endereço não existe, a tela não recebe nada, e o campo do casco na venda não cobra.
    foreach ($rotas as $r) {
        $this->getJson("/balcao-de-pecas/{$r}")->assertNotFound();
    }
    $this->postJson('/balcao-de-pecas/venda-perdida', $anotar)->assertNotFound();
    foreach (['similares', 'por-carro', 'cascos', 'valor-do-casco', 'perdidas'] as $a) {
        $this->get("/suprimentos/balcao/{$a}")->assertNotFound();
    }
    expect(app(TelaDoBalcao::class)->props($this->biz))->toBeNull();
    DB::table('cascos_das_pecas')->insert(['business_id' => $this->biz, 'variation_id' => $p->variationId(), 'valor' => 100, 'created_at' => now(), 'updated_at' => now()]);
    expect(($this->vender)($p, 1, 90, ['metodo' => 'cash', 'total' => 100]))->toBeGreaterThan(0)->and(DB::table('cascos_cobrados')->where('business_id', $this->biz)->count())->toBe(0);

    Painel::ligar(...BALCAO_REGRAS);
    expect(app(TelaDoBalcao::class)->props($this->biz))->toBe(['similares' => true, 'carro' => true, 'perdida' => true, 'casco' => true]);
    $venda = ($this->vender)($p, 1, 90, ['metodo' => 'cash', 'total' => 100]);
    $casco = (int) DB::table('cascos_cobrados')->where('transaction_id', $venda)->value('id');
    expect($casco)->toBeGreaterThan(0, CaixaDaLoja::recusa());

    // Balconista vende e anota, mas não devolve dinheiro nem mexe no cadastro.
    CaixaDaLoja::entrar($this, $this->balconista);
    foreach ($rotas as $r) {
        $this->getJson("/balcao-de-pecas/{$r}")->assertOk();
    }
    Painel::agir($this, 'balcao/cascos', $casco, 'devolver', ['quantidade' => 1, 'metodo' => 'cash'])->assertForbidden();
    Painel::gravar($this, 'balcao/valor-do-casco', ['peca' => $p->variationId(), 'valor' => 1])->assertNotFound(); // nem enxerga o cadastro
    // Quem não vende não consulta nem anota.
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['product.view', 'access_all_locations'], $this->empresa));
    foreach ($rotas as $r) {
        $this->getJson("/balcao-de-pecas/{$r}")->assertForbidden();
    }
    $this->postJson('/balcao-de-pecas/venda-perdida', $anotar)->assertForbidden();

    // A vizinha, com tudo ligado, não alcança loja, peça nem casco desta empresa.
    foreach (BALCAO_REGRAS as $r) {
        app(RegrasDeSuprimentos::class)->definir((int) $this->vizinha->id, $r, true);
    }
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete', 'product.view', 'product.update'], $this->vizinha));
    $dela = EstoqueFixture::locationId((int) $this->vizinha->id, '-BALCAO');
    $this->getJson("/balcao-de-pecas/{$rotas[0]}")->assertForbidden();
    expect($this->getJson("/balcao-de-pecas/{$rotas[2]}")->assertOk()->json('valores'))->toBe([]);
    $this->postJson('/balcao-de-pecas/venda-perdida', ['loja' => $dela] + $anotar)->assertStatus(422);
    Painel::agir($this, 'balcao/cascos', $casco, 'devolver', ['quantidade' => 1, 'metodo' => 'cash'])->assertStatus(422);
    Painel::gravar($this, 'balcao/similares', ['peca' => $p->variationId(), 'similar' => $p->variationId()])->assertStatus(422);
    expect((float) DB::table('cascos_cobrados')->where('id', $casco)->value('valor_devolvido'))->toBe(0.0);
});

it('UC-S19 · o casco não oferece a vaga 3 sem nome, mas a venda feita sem internet com ela ainda é gravada', function () {
    DB::table('business')->where('id', $this->biz)->update(['custom_labels' => null]);
    $p = ($this->comCasco)(400, 100);
    expect(array_keys(app(\App\Services\Suprimentos\Balcao\CascoDaVenda::class)->formas($this->biz)))->toContain('cash', 'custom_pay_4')->not->toContain('custom_pay_3');
    $venda = ($this->vender)($p, 1, 400, ['metodo' => 'custom_pay_3', 'total' => 100]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
});
