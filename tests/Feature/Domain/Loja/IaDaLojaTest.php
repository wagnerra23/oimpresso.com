<?php

declare(strict_types=1);
// Cobre UC-VLOJ-455 a UC-VLOJ-459 (IA paga da loja: texto da peça, peça e compra pela foto, resposta sugerida, limite).

use App\Contracts\Ia\LimiteDeIa;
use App\Services\Loja\Ia\NotaDaCompraAgent;
use App\Services\Loja\Ia\PecaPelaFotoAgent;
use App\Services\Loja\Ia\RespostaParaClienteAgent;
use App\Services\Loja\Ia\TextoDaPecaAgent;
use App\Services\Loja\MenuDaLoja;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Services\LimiteDeIa\LimiteDeIaDaJana;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;
use Tests\Support\IaFalsa;

/** Limite e agente são dublês: nenhuma chamada real (preventStrayPrompts derruba o teste se houver). */
uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    foreach ([TextoDaPecaAgent::class, PecaPelaFotoAgent::class, NotaDaCompraAgent::class, RespostaParaClienteAgent::class] as $agente) {
        $agente::fake()->preventStrayPrompts();
    }
    $this->limite = IaFalsa::ligar();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-IA'.uniqid());
    $this->pessoa = $this->usuarioComPermissoes(['sell.create', 'product.view', 'product.create', 'product.update', 'purchase.create', 'access_all_locations'], $empresa);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P/Preto', 'M/Preto', 'G/Preto'], 129.9, [$this->loja => 0.0]);
    DB::table('products')->where('id', $this->peca->productId)->update(['name' => 'Vestido Aurora', 'sku' => 'AUR-'.$this->peca->productId, 'type' => 'variable']);
    EstoqueFixture::setStock($this->peca, 1, $this->loja, 3.0);
    $this->daVizinha = CaixaDaLoja::peca($this->viz, ['P'], 10.0, []);
    $this->ligar = function (string ...$chaves) {
        foreach ($chaves as $c) {
            app(RegrasDaLoja::class)->definir($this->biz, $c, true);
        }
        CaixaDaLoja::entrar($this, $this->pessoa);
    };
    $this->foto = fn () => UploadedFile::fake()->image('foto.jpg', 60, 80);
    $this->fornecedor = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'supplier', 'name' => 'Confecção Fictícia '.uniqid(), 'mobile' => '48900000000', 'contact_id' => 'F-'.uniqid(),
        'created_by' => $this->pessoa->id, 'created_at' => now(), 'updated_at' => now()]);
});

it('UC-VLOJ-455 · desligada, a rota não existe; sem a permissão do trabalho, 403; cada aba só com a sua chave', function () {
    CaixaDaLoja::entrar($this, $this->pessoa);
    foreach (['texto', 'compra', 'resposta', 'peca'] as $rota) {
        $this->postJson("/loja/ia/{$rota}", [])->assertNotFound();
    }
    $this->get('/loja/ia')->assertNotFound();
    ($this->ligar)('resposta_sugerida', 'compra_pela_foto');
    expect($this->get('/loja/ia')->assertOk()->viewData('page')['props']['abas'])->toBe(['compra', 'resposta'])
        ->and(array_column(app(MenuDaLoja::class)->itens($this->pessoa), 'url'))->toContain('/loja/ia');
    $vendedora = $this->usuarioComPermissoes(['sell.create'], $this->seededTenant());
    CaixaDaLoja::entrar($this, $vendedora);
    expect($this->get('/loja/ia')->assertOk()->viewData('page')['props'])->toMatchArray(['abas' => ['resposta'], 'fornecedores' => []]);
    $this->postJson('/loja/ia/compra', [])->assertForbidden();
    $this->postJson('/loja/ia/compra/gravar', [])->assertForbidden();
    expect($this->limite->usos)->toBe([]);
});

it('UC-VLOJ-456 · escreve descrição e legenda da peça e só grava a descrição que a pessoa aprovou, sem HTML dela', function () {
    ($this->ligar)('texto_da_peca_com_ia');
    TextoDaPecaAgent::fake([['descricao' => 'Vestido preto.', 'legenda' => 'Chegou! #loja']])->preventStrayPrompts();
    $id = $this->peca->productId;
    $this->postJson('/loja/ia/texto', ['product_id' => $id])->assertOk()->assertJson(['descricao' => 'Vestido preto.', 'legenda' => 'Chegou! #loja', 'com_foto' => false]);
    TextoDaPecaAgent::assertPrompted(fn ($p) => str_contains($p->prompt, 'Vestido Aurora') && str_contains($p->prompt, 'Tamanhos: P, M, G') && str_contains($p->prompt, 'Cores: Preto'));
    expect($this->limite->usos)->toBe([['empresa' => $this->biz, 'funcao' => 'loja.texto_da_peca', 'user' => (int) $this->pessoa->id]])
        ->and((string) DB::table('products')->where('id', $id)->value('product_description'))->toBe('');

    $this->postJson('/loja/ia/texto/salvar', ['product_id' => $id, 'descricao' => "Vestido <script>x</script>\n\nUse com tênis."])->assertOk();
    expect(DB::table('products')->where('id', $id)->value('product_description'))->toBe('<p>Vestido &lt;script&gt;x&lt;/script&gt;</p><p>Use com tênis.</p>');
    // [T0] peça da vizinha: não existe, e a IA não é chamada.
    $this->postJson('/loja/ia/texto', ['product_id' => $this->daVizinha->productId])->assertNotFound();
    $this->postJson('/loja/ia/texto/salvar', ['product_id' => $this->daVizinha->productId, 'descricao' => 'x'])->assertNotFound();
    expect($this->limite->usos)->toHaveCount(1);
});

it('UC-VLOJ-457 · sugere a peça nova pela foto, só com categoria que a empresa tem', function () {
    ($this->ligar)('peca_pela_foto');
    $cat = fn (int $biz, string $n) => (int) DB::table('categories')->insertGetId(['name' => $n, 'business_id' => $biz, 'parent_id' => 0, 'category_type' => 'product', 'created_by' => $this->pessoa->id, 'created_at' => now(), 'updated_at' => now()]);
    $vestidos = $cat($this->biz, 'Vestidos IA');
    $cat($this->viz, 'Só da vizinha');
    PecaPelaFotoAgent::fake([
        ['nome' => 'Vestido midi floral', 'categoria' => 'vestidos ia', 'cores' => ['Azul'], 'descricao' => 'Vestido midi.'],
        ['nome' => 'Blusa', 'categoria' => 'Só da vizinha', 'cores' => [], 'descricao' => null],
        ['nome' => null, 'categoria' => null, 'cores' => [], 'descricao' => null],
    ])->preventStrayPrompts();
    $mandar = fn () => $this->post('/loja/ia/peca', ['foto' => ($this->foto)()], ['Accept' => 'application/json']);
    $mandar()->assertOk()->assertExactJson(['nome' => 'Vestido midi floral', 'category_id' => $vestidos, 'categoria' => 'Vestidos IA', 'cores' => ['Azul'], 'descricao' => 'Vestido midi.']);
    $mandar()->assertOk()->assertJson(['nome' => 'Blusa', 'category_id' => null, 'categoria' => null]);
    $mandar()->assertStatus(422)->assertJsonPath('message', 'Não reconheci uma peça de roupa nesta foto. Tente outra, de frente e com luz.');
    PecaPelaFotoAgent::assertPrompted(fn ($p) => str_contains($p->prompt, 'Vestidos IA') && ! str_contains($p->prompt, 'Só da vizinha'));
    $this->post('/loja/ia/peca', ['foto' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertStatus(422);
});

it('UC-VLOJ-458 · lê a nota do fornecedor, casa o que tem certeza e grava a compra pendente sem mexer no estoque', function () {
    ($this->ligar)('compra_pela_foto');
    $sku = 'AUR-'.$this->peca->productId;
    $ean = '789'.random_int(1000000000, 9999999999);
    DB::table('variations')->where('id', $this->peca->variations[2]['variation_id'])->update(['sub_sku' => $ean]);
    $nome = (string) DB::table('contacts')->where('id', $this->fornecedor)->value('name');
    $linha = ['referencia' => null, 'codigo_barras' => null, 'tamanho' => null, 'cor' => null, 'quantidade' => 2, 'custo_unitario' => 40.5];
    NotaDaCompraAgent::fake([['fornecedor' => $nome, 'numero' => 'NF-77', 'total' => 283.5, 'itens' => [
        ['descricao' => 'VEST AURORA', 'referencia' => $sku, 'tamanho' => 'm', 'cor' => 'preto'] + $linha,
        ['descricao' => 'Qualquer', 'codigo_barras' => $ean, 'quantidade' => 5] + $linha,
        ['descricao' => 'Vestido Aurora', 'tamanho' => 'GG'] + $linha,     // tamanho que não existe
        ['descricao' => 'Vestido Aurora'] + $linha,                        // sem tamanho: três peças possíveis
    ]]])->preventStrayPrompts();
    $r = $this->post('/loja/ia/compra', ['foto' => ($this->foto)()], ['Accept' => 'application/json'])->assertOk()->json();
    [$p, $m, $g] = array_column($this->peca->variations, 'variation_id');
    expect($r['contact_id'])->toBe($this->fornecedor)->and($r['numero'])->toBe('NF-77')
        ->and(array_map(fn ($i) => $i['peca']['variation_id'] ?? null, $r['itens']))->toBe([$m, $g, null, null]);

    // 2 × 40,50 + 5 × 40,50 = 81,00 + 202,50 = 283,50.
    $corpo = ['contact_id' => $this->fornecedor, 'location_id' => $this->loja, 'numero' => 'NF-77', 'itens' => [
        ['variation_id' => $m, 'quantidade' => 2, 'custo' => 40.5], ['variation_id' => $g, 'quantidade' => 5, 'custo' => 40.5]]];
    $antes = EstoqueFixture::currentStock($this->peca, 1, $this->loja);
    $id = $this->postJson('/loja/ia/compra/gravar', $corpo)->assertOk()->assertJson(['numero' => 'NF-77', 'total' => 283.5])->json('id');
    $c = DB::table('transactions')->where('id', $id)->first();
    expect($c->status)->toBe('pending')->and((float) $c->final_total)->toBe(283.5)->and((int) $c->business_id)->toBe($this->biz)
        ->and((float) DB::table('purchase_lines')->where('transaction_id', $id)->sum(DB::raw('quantity * purchase_price')))->toBe(283.5)
        ->and(EstoqueFixture::currentStock($this->peca, 1, $this->loja))->toBe($antes);
    $this->postJson('/loja/ia/compra/gravar', $corpo)->assertStatus(422)->assertJsonPath('message', 'A compra NF-77 deste fornecedor já foi lançada.');
    // [T0] peça e loja da vizinha são recusadas.
    $this->postJson('/loja/ia/compra/gravar', ['numero' => 'X1', 'itens' => [['variation_id' => $this->daVizinha->variations[0]['variation_id'], 'quantidade' => 1, 'custo' => 1]]] + $corpo)->assertStatus(422);
    $this->postJson('/loja/ia/compra/gravar', ['numero' => 'X2', 'location_id' => EstoqueFixture::locationId($this->viz)] + $corpo)->assertStatus(422);
    expect(DB::table('transactions')->where('business_id', $this->biz)->where('contact_id', $this->fornecedor)->count())->toBe(1);
});

it('UC-VLOJ-459 · sugere a resposta com o que tem e o que acabou, sem mandar dado pessoal; no limite a IA não é chamada', function () {
    ($this->ligar)('resposta_sugerida');
    RespostaParaClienteAgent::fake([['resposta' => 'Oi! Tenho o M.']])->preventStrayPrompts();
    $corpo = ['pergunta' => 'Tem P? meu cpf é 123.456.789-09 e o zap (48) 99999-1234', 'product_id' => $this->peca->productId]; // pii-allowlist (documento fictício)
    $this->postJson('/loja/ia/resposta', $corpo)->assertOk()->assertExactJson(['resposta' => 'Oi! Tenho o M.']);
    RespostaParaClienteAgent::assertPrompted(fn ($p) => str_contains($p->prompt, 'Tem agora: M/Preto (R$ 129,90)') && str_contains($p->prompt, 'Acabou: P/Preto, G/Preto')
        && ! str_contains($p->prompt, '123.456') && ! str_contains($p->prompt, '99999-1234'));
    expect($this->limite->usos)->toHaveCount(1);

    foreach ([1 => 'chegou no limite de IA', null => 'ainda não tem limite de IA'] as $franquia => $texto) {
        $this->limite->franquia = $franquia === '' ? null : $franquia;
        expect($this->postJson('/loja/ia/resposta', $corpo)->assertStatus(429)->json('message'))->toContain($texto);
    }
    // A IA caiu: mensagem clara e nenhum uso contado.
    $this->limite->franquia = 1000;
    RespostaParaClienteAgent::fake(fn () => throw new RuntimeException('fora'));
    $this->postJson('/loja/ia/resposta', $corpo)->assertStatus(422)->assertJsonPath('message', 'A IA não respondeu agora. Tente de novo daqui a pouco; nada foi gravado.');
    expect($this->limite->usos)->toHaveCount(1);
});

it('UC-VLOJ-544 · o gasto de cada função de IA fica na conta da empresa, e não some', function () {
    ($this->ligar)('texto_da_peca_com_ia', 'peca_pela_foto', 'compra_pela_foto', 'resposta_sugerida');
    // O limite de verdade: é ele quem guarda o gasto de cada chamada e soma para o teto em reais.
    config(['copiloto.limite_ia.respostas_sem_pro' => 100, 'copiloto.limite_ia.gasto_maximo_brl' => null]);
    app()->instance(LimiteDeIa::class, app(LimiteDeIaDaJana::class));
    TextoDaPecaAgent::fake([['descricao' => 'Vestido.', 'legenda' => 'Chegou!']]);
    PecaPelaFotoAgent::fake([['nome' => 'Vestido', 'categoria' => null, 'cores' => [], 'descricao' => 'x']]);
    NotaDaCompraAgent::fake([['fornecedor' => null, 'numero' => null, 'total' => null, 'itens' => [['descricao' => 'Vestido']]]]);
    RespostaParaClienteAgent::fake([['resposta' => 'Oi!']]);
    $gasto = fn (?int $biz) => DB::table('ai_usage_log')->where('operation', LimiteDeIaDaJana::CHAMADA_INTERNA)->when($biz, fn ($q) => $q->where('business_id', $biz))->pluck('feature')->sort()->values()->all();
    DB::table('ai_usage_log')->delete();

    $this->postJson('/loja/ia/texto', ['product_id' => $this->peca->productId])->assertOk();
    $this->post('/loja/ia/peca', ['foto' => ($this->foto)()], ['Accept' => 'application/json'])->assertOk();
    $this->post('/loja/ia/compra', ['foto' => ($this->foto)()], ['Accept' => 'application/json'])->assertOk();
    $this->postJson('/loja/ia/resposta', ['pergunta' => 'Tem M?', 'product_id' => $this->peca->productId])->assertOk();
    $todas = ['agente.NotaDaCompraAgent', 'agente.PecaPelaFotoAgent', 'agente.RespostaParaClienteAgent', 'agente.TextoDaPecaAgent'];
    expect($gasto($this->biz))->toBe($todas)->and($gasto(null))->toBe($todas);
    // 4 usos e 4 gastos; o gasto não conta como uso.
    expect(app(LimiteDeIa::class)->estado($this->biz)['respostas'])->toBe(4)->and($gasto($this->viz))->toBe([]);
});

it('UC-VLOJ-535 · foto sem número: o clique repetido grava uma compra só; outra foto grava outra', function () {
    ($this->ligar)('compra_pela_foto');
    $corpo = ['contact_id' => $this->fornecedor, 'location_id' => $this->loja, 'numero' => '', 'chave' => 'foto-'.uniqid(),
        'itens' => [['variation_id' => $this->peca->variations[1]['variation_id'], 'quantidade' => 2, 'custo' => 40.5]]];
    $id = $this->postJson('/loja/ia/compra/gravar', $corpo)->assertOk()->json('id');
    expect($this->postJson('/loja/ia/compra/gravar', $corpo)->assertOk()->json('id'))->toBe($id);
    $compras = fn () => DB::table('transactions')->where('business_id', $this->biz)->where('contact_id', $this->fornecedor)->where('type', 'purchase')->pluck('final_total')->map(fn ($v) => (float) $v)->all();
    expect($compras())->toBe([81.0]);
    expect($this->postJson('/loja/ia/compra/gravar', ['chave' => 'foto-'.uniqid()] + $corpo)->assertOk()->json('id'))->not->toBe($id);
    expect($compras())->toBe([81.0, 81.0]);
});
