<?php

declare(strict_types=1);
// Cobre UC-VLOJ-750 a 758 (passos que travavam a loja de roupa no percurso de 25/12/2026).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/** Refeito pelas rotas que as telas chamam. Loja A = a antiga, com a peça no cadastro; loja B = a nova, sem nada. Vizinha = 99. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha->id])->update(['common_settings' => null, 'pos_settings' => json_encode(['allow_overselling' => 0])]);
    $this->a = EstoqueFixture::locationId($this->biz, '-PQT-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-PQT-B-'.uniqid());
    $this->regras = app(RegrasDaLoja::class);
    $this->dona = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'direct_sell.access', 'purchase.create', 'purchase.view', 'purchase.update', 'supplier.create', 'supplier.view', 'stock_adjustment.create', 'business_settings.access'], $this->empresa);
    CaixaDaLoja::entrar($this, $this->dona);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 100.0, [$this->a => 10.0]);
    $this->var = fn (int $i): int => (int) $this->peca->variations[$i]['variation_id'];
    $this->nome = (string) DB::table('products')->where('id', $this->peca->productId)->value('name');
    $this->achadas = fn (int $loja): array => array_keys(CaixaDaLoja::buscar($this, $this->nome, $loja));
    $this->ligacoes = fn (int $loja): int => DB::table('product_locations')->where('product_id', $this->peca->productId)->where('location_id', $loja)->count();
    $this->saldos = fn (int $i = 0): array => [EstoqueFixture::currentStock($this->peca, $i, $this->a), EstoqueFixture::currentStock($this->peca, $i, $this->b)];
    $this->transferir = fn (int $i, float $q) => $this->postJson('/stock-transfers', Lojas::transferencia($this->peca, [$i => $q], $this->a, $this->b, 'completed'))->assertOk()->assertJsonPath('success', 1);
    $this->inertia = fn (string $url) => $this->flushHeaders()->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->get($url);
});

it('UC-VLOJ-750 · a peça que chega na loja nova por transferência ou compra é achada na venda de lá; com a chave desligada, tudo como antes', function () {
    // Desligada: 2 P chegam em B (A 8, B 2) e a venda de B não acha a peça, como sempre foi.
    ($this->transferir)(0, 2);
    expect(($this->saldos)())->toBe([8.0, 2.0])->and(($this->achadas)($this->b))->toBe([])->and(($this->ligacoes)($this->b))->toBe(0);

    $this->regras->definir($this->biz, 'peca_vende_onde_chegou', true);
    ($this->transferir)(0, 1);
    ($this->transferir)(0, 1); // a segunda chegada não liga de novo
    expect(($this->saldos)())->toBe([6.0, 4.0])->and(($this->ligacoes)($this->b))->toBe(1)->and(($this->ligacoes)($this->a))->toBe(1)
        ->and(($this->achadas)($this->b))->toContain(($this->var)(0));
    // E vende: B 4 − 1 = 3.
    $venda = CaixaDaLoja::vender($this, $this->b, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 100)], 100, ['cash' => 100]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->saldos)())->toBe([6.0, 3.0]);

    // Compra recebida direto numa terceira loja: liga também; a compra só pedida, não.
    $c = EstoqueFixture::locationId($this->biz, '-PQT-C-'.uniqid());
    $fornecedor = Lojas::contato($this->biz, (int) $this->dona->id, 'supplier');
    $this->flushHeaders()->post('/purchases', Lojas::compra($this->peca, 1, $c, $fornecedor, 3, ['status' => 'ordered']));
    expect(($this->ligacoes)($c))->toBe(0);
    $this->flushHeaders()->post('/purchases', Lojas::compra($this->peca, 1, $c, $fornecedor, 3));
    expect(EstoqueFixture::currentStock($this->peca, 1, $c))->toBe(3.0)->and(($this->ligacoes)($c))->toBe(1)->and(($this->achadas)($c))->toContain(($this->var)(1));
});

it('UC-VLOJ-751 · contagem aprovada com sobra e troca recebida na loja nova também ligam a peça a ela', function () {
    foreach (['peca_vende_onde_chegou', 'contagem_de_estoque'] as $chave) {
        $this->regras->definir($this->biz, $chave, true);
    }
    $contagem = app(\App\Services\Estoque\ContagemInventarioService::class);
    $id = $contagem->abrir($this->biz, $this->b, (int) $this->dona->id, 'Loja nova');
    $contagem->registrar($this->biz, $id, ($this->var)(0), '2', (int) $this->dona->id, \App\Services\Estoque\ContagemInventarioService::MODO_SOMAR);
    expect(($this->ligacoes)($this->b))->toBe(0); // contar não mexe em nada
    $contagem->fechar($this->biz, $id, (int) $this->dona->id);
    $contagem->aprovar($this->biz, $id, (int) $this->dona->id);
    expect(($this->saldos)())->toBe([10.0, 2.0])->and(($this->ligacoes)($this->b))->toBe(1);

    $outra = CaixaDaLoja::peca($this->biz, ['U'], 50.0, [$this->a => 5.0]);
    $venda = CaixaDaLoja::vender($this, $this->a, $this->cliente, [CaixaDaLoja::linha($outra, 0, 1, 50)], 50, ['cash' => 50]);
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id');
    $this->flushHeaders()->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['itens' => [['sell_line_id' => $linha, 'quantidade' => 1, 'motivo' => 'desistencia',
        'destino_tipo' => 'estoque', 'destino_location_id' => $this->b]], 'financeiro' => ['opcao' => 'vale']])->assertOk();
    expect([EstoqueFixture::currentStock($outra, 0, $this->a), EstoqueFixture::currentStock($outra, 0, $this->b)])->toBe([4.0, 1.0])
        ->and(DB::table('product_locations')->where('product_id', $outra->productId)->where('location_id', $this->b)->count())->toBe(1);
});

it('UC-VLOJ-752 · a tela da regra conta as peças que já têm saldo e não aparecem, e só liga no clique, só desta empresa', function () {
    ($this->transferir)(0, 2); // chegou antes de a chave existir
    $lojaVizinha = EstoqueFixture::locationId((int) $this->vizinha->id, '-PQT-V-'.uniqid());
    $daVizinha = EstoqueFixture::variableProduct((int) $this->vizinha->id, 1);
    EstoqueFixture::setStock($daVizinha, 0, $lojaVizinha, 7);
    $regra = fn (): array => collect(($this->inertia)('/loja/regras')->assertOk()->json('props.grupos'))->flatMap(fn ($g) => $g['regras'])->firstWhere('chave', 'peca_vende_onde_chegou');
    $devidas = fn (): int => DB::table('variation_location_details as d')->join('products as p', 'p.id', '=', 'd.product_id')->join('business_locations as l', 'l.id', '=', 'd.location_id')
        ->where('p.business_id', $this->biz)->where('l.is_active', 1)->where('p.is_inactive', 0)->where('p.not_for_selling', 0)->where('d.qty_available', '>', 0)
        ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('product_locations as pl')->whereColumn('pl.product_id', 'd.product_id')->whereColumn('pl.location_id', 'd.location_id'))
        ->selectRaw('COUNT(DISTINCT d.product_id, d.location_id) as n')->value('n');
    expect($regra()['acao'])->toBeNull();
    $this->flushHeaders()->postJson('/loja/regras/ligar-pecas')->assertNotFound(); // chave desligada: nada a fazer

    $this->regras->definir($this->biz, 'peca_vende_onde_chegou', true);
    $n = $devidas();
    expect($n)->toBeGreaterThanOrEqual(1)->and($regra()['acao']['url'])->toBe('/loja/regras/ligar-pecas')->and($regra()['acao']['texto'])->toContain((string) $n)
        ->and(($this->ligacoes)($this->b))->toBe(0); // abrir a tela não liga
    $this->flushHeaders()->postJson('/loja/regras/ligar-pecas')->assertOk()->assertJsonPath('ligadas', $n);
    expect(($this->ligacoes)($this->b))->toBe(1)->and(($this->ligacoes)($this->a))->toBe(1)->and($devidas())->toBe(0)->and($regra()['acao'])->toBeNull()
        ->and(($this->achadas)($this->b))->toContain(($this->var)(0))
        ->and(DB::table('product_locations')->where('location_id', $lojaVizinha)->count())->toBe(0);
    $this->flushHeaders()->postJson('/loja/regras/ligar-pecas')->assertOk()->assertJsonPath('ligadas', 0); // de novo, nada

    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->empresa));
    $this->postJson('/loja/regras/ligar-pecas')->assertForbidden();
});

it('UC-VLOJ-753 · quem vê todas as lojas escolhe a que recebe a troca, e a peça entra nela', function () {
    // CONTA: A 10, B 0. Vende 1 em A → 9 e 0. Recebe a troca em B → A 9, B 1.
    $this->regras->definir($this->biz, 'troca_de_outra_loja', true);
    $venda = CaixaDaLoja::vender($this, $this->a, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 100)], 100, ['cash' => 100]);
    $lojas = array_column(($this->inertia)('/loja/troca-de-outra-loja')->assertOk()->json('props.lojas'), 'id');
    expect($lojas)->toContain($this->a, $this->b);

    $tela = fn (string $mais) => ($this->inertia)("/vendas/devolucoes/venda/{$venda}{$mais}");
    expect($tela('')->json('props.venda.local_que_recebe'))->toBeNull()                       // sem escolher: a devolução de sempre
        ->and($tela("?loja={$this->b}")->json('props.venda.local_que_recebe'))->toBe($this->b)
        ->and($tela("?loja={$this->a}")->json('props.venda.local_que_recebe'))->toBeNull();    // a própria loja da venda
    // O que a tela manda ao concluir: o destino já escolhido.
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id');
    $this->flushHeaders()->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['itens' => [['sell_line_id' => $linha, 'quantidade' => 1, 'motivo' => 'desistencia',
        'destino_tipo' => 'estoque', 'destino_location_id' => $this->b]], 'financeiro' => ['opcao' => 'vale']])->assertOk();
    expect(($this->saldos)())->toBe([9.0, 1.0]);

    // Loja de outra empresa, loja que a pessoa não tem e chave desligada: recusadas.
    $alheia = EstoqueFixture::locationId((int) $this->vizinha->id, '-PQT-V-'.uniqid());
    $tela("?loja={$alheia}")->assertNotFound();
    $c = EstoqueFixture::locationId($this->biz, '-PQT-C-'.uniqid());
    $daB = Lojas::daLoja($this->usuarioComPermissoes(['sell.view', 'access_sell_return'], $this->empresa), [$this->b, $c]);
    CaixaDaLoja::entrar($this, $daB);
    $numero = (string) DB::table('transactions')->where('id', $venda)->value('invoice_no');
    $this->postJson('/loja/troca-de-outra-loja', ['numero' => $numero])->assertOk();
    $tela("?loja={$this->a}")->assertNotFound();
    expect($tela("?loja={$c}")->json('props.venda.local_que_recebe'))->toBe($c); // tem duas: entra na escolhida, e não na primeira por nome
    CaixaDaLoja::desligar($this->biz, 'troca_de_outra_loja');
    CaixaDaLoja::entrar($this, $this->dona);
    $tela("?loja={$this->b}")->assertNotFound();
});

/** Troca o que o plano diz ter, para a tela e as rotas. A rota guarda o controlador: o dublê é um só, e muda o que ele responde. @param list<string> $modulos */
function pqtPlano(object $t, array $modulos): void
{
    $t->modulos = $modulos;
    if (! app(\App\Utils\ModuleUtil::class) instanceof \Mockery\MockInterface) {
        $m = \Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
        $m->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $flag, $cb = null) => in_array($flag, $t->modulos, true));
        app()->instance(\App\Utils\ModuleUtil::class, $m);
    }
}

it('UC-VLOJ-754 · sem o módulo das faixas no plano, Metas não oferece o link que dava 403 e diz onde fica o percentual da vendedora', function () {
    $this->regras->definir($this->biz, 'metas_da_loja', true);
    $gerente = fn (array $mais = []) => $this->usuarioComPermissoes(['sell.create', 'access_all_locations', 'essentials.access_sales_target', ...$mais], $this->empresa);
    $props = fn (): array => array_intersect_key(($this->inertia)('/loja/metas')->assertOk()->json('props'), array_flip(['faixasUrl', 'semFaixas']));
    pqtPlano($this, []);
    CaixaDaLoja::entrar($this, $gerente(['user.view', 'user.update']));
    expect($props())->toBe(['faixasUrl' => null, 'semFaixas' => ['usuariosUrl' => '/users']]);
    ($this->inertia)('/hrm/sales-target')->assertForbidden(); // o link que a tela mostrava
    ($this->inertia)('/users')->assertOk();                    // o que ela mostra agora
    CaixaDaLoja::entrar($this, $gerente());
    expect($props())->toBe(['faixasUrl' => null, 'semFaixas' => ['usuariosUrl' => null]]);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['sell.create'], $this->empresa)); // a vendedora não cadastra nada: sem aviso
    expect($props())->toBe(['faixasUrl' => null, 'semFaixas' => null]);

    pqtPlano($this, ['essentials_module']);
    CaixaDaLoja::entrar($this, $gerente());
    expect($props())->toBe(['faixasUrl' => '/hrm/sales-target', 'semFaixas' => null]);
    ($this->inertia)('/hrm/sales-target')->assertOk();
});

it('UC-VLOJ-755 · a regra avisa antes de ligar que a ficha técnica é da Fabricação, pelo plano da empresa mostrada; a tela não leva a um 403', function () {
    // O plano de verdade: sem a Fabricação, e depois com ela.
    DB::table('system')->updateOrInsert(['key' => 'superadmin_version'], ['value' => '1.0']);
    $plano = fn (array $detalhes) => DB::table('subscriptions')->where('business_id', $this->biz)->where('status', 'approved')->update(['package_details' => json_encode($detalhes), 'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addMonth()->toDateString()]);
    if (DB::table('subscriptions')->where('business_id', $this->biz)->where('status', 'approved')->doesntExist()) {
        DB::table('subscriptions')->insert(['business_id' => $this->biz, 'package_id' => 1, 'package_price' => 0, 'package_details' => '{}', 'created_id' => $this->dona->id, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
    }
    $avisos = fn (string $chave): string => implode(' ', array_column(collect(($this->inertia)('/loja/regras')->assertOk()->json('props.grupos'))->flatMap(fn ($g) => $g['regras'])->firstWhere('chave', $chave)['avisos'], 'texto'));
    expect($plano(['name' => 'Loja']))->toBeGreaterThan(0);
    expect($avisos('faccao'))->toContain('módulo Fabricação, que não está no plano')->and($avisos('metas_da_loja'))->toContain('Essentials (RH), que não está no plano');
    $plano(['name' => 'Loja', 'manufacturing_module' => 1, 'essentials_module' => 1]);
    expect($avisos('faccao'))->toBe('')->and($avisos('metas_da_loja'))->not->toContain('Essentials');

    $this->regras->definir($this->biz, 'faccao', true);
    $fichas = fn () => ($this->inertia)('/loja/faccao')->assertOk()->json('props.fichas');
    pqtPlano($this, []);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['manufacturing.access_production', 'manufacturing.access_recipe', 'access_all_locations'], $this->empresa));
    expect($fichas())->toBe(['noPlano' => false, 'url' => null]);
    ($this->inertia)('/manufacturing/recipe')->assertForbidden();
    pqtPlano($this, ['manufacturing_module']);
    expect($fichas())->toBe(['noPlano' => true, 'url' => '/manufacturing/recipe']);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['manufacturing.access_production', 'access_all_locations'], $this->empresa));
    expect($fichas())->toBe(['noPlano' => true, 'url' => null]);
});

it('UC-VLOJ-756 · ordem de confecção sem ficha técnica: nada sai do estoque, as peças entram pela mão de obra e ela vira uma conta a pagar', function () {
    // CONTA À MÃO: 6 P a 8,00. Voltam 4 boas e 1 perdida: entram 4 a 8,00 = 32,00 e a pagar 4 × 8 = 32,00. Volta mais 1 boa: 8,00. Total 5 peças, 40,00.
    $this->regras->definir($this->biz, 'faccao', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['manufacturing.access_production', 'access_all_locations'], $this->empresa));
    $faccao = Lojas::contato($this->biz, (int) $this->dona->id, 'supplier');
    $criar = fn (float $mao, array $mais) => $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/faccao', $mais + ['location_id' => $this->a, 'contact_id' => $faccao, 'product_id' => $this->peca->productId,
        'grade' => [['variation_id' => ($this->var)(0), 'quantidade' => 6, 'mao_de_obra' => $mao]]]);
    $criar(8, [])->assertStatus(422)->assertJsonPath('message', 'O tamanho P não tem ficha técnica. Cadastre em Fabricação › Receitas.'); // só com a pessoa dizendo que é assim
    $criar(0, ['sem_ficha' => true])->assertStatus(422)->assertJsonPath('message', 'Diga a mão de obra por peça: sem ficha técnica, ela é o custo da peça.');
    $ordem = (int) $criar(8, ['sem_ficha' => true])->assertOk()->json('id');

    $saldo = fn (): float => EstoqueFixture::currentStock($this->peca, 0, $this->a);
    $aberta = fn () => ($this->inertia)("/loja/faccao?ver={$ordem}")->assertOk()->json('props.aberta');
    $movimentos = DB::table('transactions')->where('business_id', $this->biz)->where('type', 'production_sell')->count();
    expect($aberta()['materiais'])->toBe([])->and($saldo())->toBe(10.0);
    $this->flushHeaders()->postJson("/loja/faccao/{$ordem}/enviar", ['materiais' => []])->assertOk();
    expect($aberta()['situacao'])->toBe('na_faccao')->and($aberta()['materiais'])->toBe([])
        ->and(DB::table('transactions')->where('business_id', $this->biz)->where('type', 'production_sell')->count())->toBe($movimentos);

    $item = (int) DB::table('loja_faccao_itens')->where('ordem_id', $ordem)->value('id');
    $volta = fn (int $boas, int $perdidas) => $this->flushHeaders()->postJson("/loja/faccao/{$ordem}/retorno", ['chave' => uniqid('r', true), 'pecas' => [['item_id' => $item, 'boas' => $boas, 'perdidas' => $perdidas]]]);
    $volta(4, 1)->assertOk()->assertJson(['valor' => 32.0, 'encerrada' => false]);
    $volta(1, 0)->assertOk()->assertJson(['valor' => 8.0, 'encerrada' => true]);
    $custos = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $this->biz)->where('t.type', 'production_purchase')->where('l.variation_id', ($this->var)(0))
        ->orderBy('l.id')->get(['l.quantity', 'l.purchase_price_inc_tax'])->map(fn ($l) => [(float) $l->quantity, (float) $l->purchase_price_inc_tax])->all();
    expect($saldo())->toBe(15.0)->and($custos)->toBe([[4.0, 8.0], [1.0, 8.0]])
        ->and((float) DB::table('transactions')->where('business_id', $this->biz)->where('sub_type', 'mao_de_obra_faccao')->where('contact_id', $faccao)->sum('final_total'))->toBe(40.0);

    // Ficha cadastrada sem material continua recusada na hora de mandar, e a tela abre.
    $semMaterial = (int) $criar(8, ['sem_ficha' => true])->assertOk()->json('id');
    DB::table('mfg_recipes')->insert(['product_id' => $this->peca->productId, 'variation_id' => ($this->var)(0), 'total_quantity' => 1, 'final_price' => 0, 'created_at' => now(), 'updated_at' => now()]);
    ($this->inertia)("/loja/faccao?ver={$semMaterial}")->assertOk();
    $this->flushHeaders()->postJson("/loja/faccao/{$semMaterial}/enviar")->assertStatus(422);
});

it('UC-VLOJ-758 · a regra diz o cadastro que falta, só leva a tela que abre, e o histórico escreve "1 peça"', function () {
    $regra = fn (string $chave): array => collect(($this->inertia)('/loja/regras')->assertOk()->json('props.grupos'))->flatMap(fn ($g) => $g['regras'])->firstWhere('chave', $chave);
    // Desligada, a tela do cadastro ainda não existe: o aviso vai sem link (o link daria 404).
    expect($regra('pack_na_compra')['avisos'])->toBe([['texto' => 'Cadastre o pack: quantas peças de cada tamanho vêm na caixa.', 'url' => null, 'rotulo' => 'Depois de ligar:']]);
    $this->flushHeaders()->get('/loja/packs')->assertNotFound();
    foreach (['pack_na_compra', 'cupom', 'remarcacao_programada', 'orcamento_de_compra', 'compra_da_funcionaria', 'autoatendimento', 'grupos_de_lojas', 'franquia'] as $chave) {
        expect($regra($chave)['avisos'][0]['rotulo'] ?? null)->toBe('Depois de ligar:', $chave);
        $this->regras->definir($this->biz, $chave, true);
        expect($regra($chave)['avisos'][0]['url'] ?? null)->not->toBeNull($chave);
    }
    // Já cadastrado: o aviso some. O cadastro da vizinha não conta.
    $pack = fn (int $biz) => DB::table('loja_packs')->insert(['business_id' => $biz, 'nome' => 'Caixa', 'composicao' => '{}', 'created_by' => $this->dona->id, 'created_at' => now(), 'updated_at' => now()]);
    $pack((int) $this->vizinha->id);
    expect($regra('pack_na_compra')['avisos'])->toHaveCount(1);
    $pack($this->biz);
    expect($regra('pack_na_compra')['avisos'])->toBe([]);

    $this->flushHeaders()->postJson('/loja/regras', ['regra' => 'reposicao_do_salao', 'ligar' => true, 'numero' => 1])->assertOk();
    $this->flushHeaders()->postJson('/loja/regras', ['regra' => 'reposicao_do_salao', 'ligar' => true, 'numero' => 2])->assertOk();
    $h = ($this->inertia)('/loja/regras')->json('props.historico');
    expect([$h[0]['antes'], $h[0]['depois']])->toBe(['1 peça', '2 peças']);
});

it('UC-VLOJ-757 · fornecedor cadastrado de dentro da compra já serve para ela, e a tela só oferece a quem pode', function () {
    $pode = fn () => ($this->inertia)('/purchases/create')->assertOk()->json('props.permissions.create_supplier');
    expect($pode())->toBeTrue();
    // O mesmo pedido do cadastro rápido da venda, com o papel de fornecedor.
    $nome = 'Confecções Fictícia '.uniqid();
    $r = $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/contacts', ['type' => 'supplier', 'contact_type_radio' => 'business', 'first_name' => $nome, 'mobile' => null, 'email' => null, 'city' => null, 'cpf_cnpj' => null,
        'pay_term_number' => null, 'pay_term_type' => null, 'credit_limit' => '', 'opening_balance' => '0'])->assertOk()->assertJsonPath('success', true);
    $id = (int) $r->json('data.id');
    expect(DB::table('contacts')->where('id', $id)->first(['business_id', 'type', 'name']))->toEqual((object) ['business_id' => $this->biz, 'type' => 'supplier', 'name' => $nome]);
    $achados = json_decode((string) $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/purchases/get_suppliers?q='.urlencode($nome))->assertOk()->getContent(), true);
    expect(array_column($achados, 'id'))->toBe([$id]);
    $this->flushHeaders()->post('/purchases', Lojas::compra($this->peca, 0, $this->a, $id, 3));
    expect(($this->saldos)())->toBe([13.0, 0.0]);

    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['purchase.create', 'access_all_locations'], $this->empresa));
    expect($pode())->toBeFalse();
});
