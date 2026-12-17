<?php

declare(strict_types=1);

use App\Services\Jana\CompraNovaDaJana;
use App\Services\Jana\RascunhosAoLado;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Jana\Services\Modulos\FichasAoLado;
use Tests\Support\EstoqueFixture;

/**
 * A compra nova que a Jana preenche pela conversa (UC-JUNICA-36: estoque): só fornecedor, produto e quantidade,
 * nenhum valor; o custo e o total são os da tela, e o Salvar de sempre fecha o rascunho.
 * ⛔ Tenant fictício 98 (ADR 0358) e a empresa 99 para o cruzamento. Nunca biz=4.
 * ⚠️ SKIP sem o schema UltimatePOS: leia assertions, não "0 failed" (LC-13).
 */
uses(DatabaseTransactions::class, \Tests\Support\WithSeededTenant::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('jana_rascunhos')) {
        $this->markTestSkipped('Schema UltimatePOS/Jana ausente — roda na lane MySQL.');
    }
    $this->bizId = EstoqueFixture::businessId(); // 98
    $this->biz = \App\Business::findOrFail($this->bizId);
    $this->quem = $this->usuarioComPermissoes(['purchase.create', 'access_all_locations'], $this->biz);
});

/** Um fornecedor na empresa dada. */
function cnjFornecedor(int $bizId, string $nome, string $tipo = 'supplier'): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $bizId, 'type' => $tipo, 'name' => $nome, 'supplier_business_name' => $nome,
        'contact_id' => 'CNJ'.random_int(10000, 99999), 'created_by' => EstoqueFixture::userId($bizId),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('UC-JUNICA-36 [T0] · a compra da Jana entra na tela só com o que é da empresa e segue a regra da busca', function () {
    $lona = EstoqueFixture::singleProduct($this->bizId);
    $servico = EstoqueFixture::singleProduct($this->bizId, false);
    $outra = $this->seededSupportClientTenant();
    $alheio = EstoqueFixture::singleProduct((int) $outra->id);
    $fornecedor = cnjFornecedor($this->bizId, 'Lonas CNJ');
    $id = app(CompraNovaDaJana::class)->guardar($this->bizId, $this->quem->id, $fornecedor, [
        ['product_id' => $lona->productId, 'quantidade' => 2],
        ['product_id' => $servico->productId, 'quantidade' => 1],
        ['product_id' => $alheio->productId, 'quantidade' => 1],
        ['product_id' => $lona->productId, 'quantidade' => 0],
    ], 'Pedido na conversa');
    $deFora = app(CompraNovaDaJana::class)->guardar((int) $outra->id, $this->quem->id, cnjFornecedor((int) $outra->id, 'Alheio CNJ'), [], null);

    $tela = app(CompraNovaDaJana::class)->paraTela($this->bizId, $this->quem->id, $id);
    $nome = (string) DB::table('products')->where('id', $lona->productId)->value('name');
    $campos = DB::table('jana_rascunhos')->where('id', $id)->value('campos');

    expect($tela)->toMatchArray([
        'id' => $id,
        'fornecedor' => ['id' => $fornecedor, 'nome' => 'Lonas CNJ'],
        'itens' => [['product_id' => $lona->productId, 'label' => $nome, 'quantidade' => 2.0]],
    ])
        // Nenhum valor no rascunho: o custo é o da tela.
        ->and((string) $campos)->not->toContain('preco')->not->toContain('custo')
        // O rascunho de outra empresa, o de outra pessoa e o fornecedor alheio não entram.
        ->and(app(CompraNovaDaJana::class)->paraTela($this->bizId, $this->quem->id, $deFora))->toBeNull()
        ->and(app(CompraNovaDaJana::class)->paraTela($this->bizId, $this->quem->id + 1, $id))->toBeNull();
    $comAlheio = app(CompraNovaDaJana::class)->guardar($this->bizId, $this->quem->id, cnjFornecedor((int) $outra->id, 'Outro CNJ'), [], null);
    expect(app(CompraNovaDaJana::class)->paraTela($this->bizId, $this->quem->id, $comAlheio)['fornecedor'])->toBeNull();
});

it('UC-JUNICA-36 [T0] · a ficha ao lado abre só para quem cria compra e só o rascunho da pessoa', function () {
    $lona = EstoqueFixture::singleProduct($this->bizId);
    $id = app(CompraNovaDaJana::class)->guardar($this->bizId, $this->quem->id, cnjFornecedor($this->bizId, 'Lonas CNJ'), [
        ['product_id' => $lona->productId, 'quantidade' => 2.5],
    ], null);
    $fichas = app(FichasAoLado::class);
    $semPermissao = $this->usuarioComPermissoes(['access_all_locations'], $this->biz);
    $colega = $this->usuarioComPermissoes(['purchase.create', 'access_all_locations'], $this->biz);

    $ficha = $fichas->abrir($this->quem, $this->bizId, CompraNovaDaJana::TIPO, $id);

    expect($ficha)->not->toBeNull()
        ->and($ficha->href)->toBe("/purchases/create?rascunho={$id}")
        ->and(collect($ficha->campos)->firstWhere('chave', 'item')['valor'] ?? null)->toStartWith('2,5 × ')
        ->and($fichas->abrir($semPermissao, $this->bizId, CompraNovaDaJana::TIPO, $id))->toBeNull()
        ->and($fichas->abrir($colega, $this->bizId, CompraNovaDaJana::TIPO, $id))->toBeNull();
});

it('UC-JUNICA-36 [T0] · a tela de compra recebe o rascunho da pessoa e o Salvar de sempre o fecha', function () {
    $lona = EstoqueFixture::singleProduct($this->bizId);
    $fornecedor = cnjFornecedor($this->bizId, 'Lonas CNJ');
    $id = app(CompraNovaDaJana::class)->guardar($this->bizId, $this->quem->id, $fornecedor, [
        ['product_id' => $lona->productId, 'quantidade' => 2],
    ], null);
    $colega = $this->usuarioComPermissoes(['purchase.create', 'access_all_locations'], $this->biz);

    $this->actingAs($this->quem)->get("/purchases/create?rascunho={$id}")->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Purchase/Create', false)
            ->where('rascunho_jana.id', $id)
            ->where('rascunho_jana.fornecedor.id', $fornecedor)
            ->where('rascunho_jana.itens.0.product_id', $lona->productId));
    $this->actingAs($colega)->get("/purchases/create?rascunho={$id}")->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('rascunho_jana', null));

    // O Salvar é o mesmo POST da tela (como o `enviar()` do Create.tsx, UC-PURCRE-10); o valor é o que ela mandou.
    $this->actingAs($this->quem)->post('/purchases', [
        'ref_no' => 'CNJ-'.uniqid(), 'status' => 'received', 'contact_id' => $fornecedor,
        'transaction_date' => now()->format('Y-m-d H:i'), 'location_id' => EstoqueFixture::locationId($this->bizId),
        'discount_type' => 'fixed', 'discount_amount' => '0', 'tax_id' => '', 'tax_amount' => '0',
        'shipping_charges' => '0', 'additional_notes' => '', 'exchange_rate' => '1',
        'total_before_tax' => '45', 'final_total' => '45', 'rascunho' => $id,
        'purchases' => [[
            'product_name' => 'Lona', 'product_id' => $lona->productId, 'variation_id' => $lona->variationId(),
            'unit_id' => '', 'unit_name' => 'un', 'quantity' => '2', 'pp_without_discount' => '22.5',
            'discount_percent' => '0', 'item_tax' => '0', 'tax_id' => '', 'purchase_price' => '22.5',
            'purchase_price_inc_tax' => '22.5', 'purchase_line_tax_id' => '',
        ]],
    ])->assertRedirect('/purchases');

    expect((int) data_get(session('status'), 'success', 0))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE))
        ->and(DB::table('jana_rascunhos')->where('id', $id)->value('estado'))->toBe('salvo')
        ->and(app(RascunhosAoLado::class)->aberto($this->bizId, $this->quem->id, CompraNovaDaJana::TIPO, 0))->toBeNull();
});

it('UC-JUNICA-36 [T0] · a compra pedida na conversa acha os nomes na empresa e abre ao lado, sem preço', function () {
    $l440 = EstoqueFixture::singleProduct($this->bizId);
    $l280 = EstoqueFixture::singleProduct($this->bizId);
    $outra = $this->seededSupportClientTenant();
    $alheio = EstoqueFixture::singleProduct((int) $outra->id);
    DB::table('products')->where('id', $l440->productId)->update(['name' => 'Lona CNJ 440g']);
    DB::table('products')->where('id', $l280->productId)->update(['name' => 'Lona CNJ 280g']);
    DB::table('products')->where('id', $alheio->productId)->update(['name' => 'Tinta CNJ alheia']);
    $fornecedor = cnjFornecedor($this->bizId, 'Lonas CNJ do Sul');
    cnjFornecedor((int) $outra->id, 'Tintas CNJ alheias');
    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return (int) ($attrs['business_id'] ?? 0) === 98;
        }
    });
    $tool = new \Modules\Jana\Ai\Tools\Compra\CompraPelaConversaTool($this->bizId, $this->quem->id);

    $r = $tool->pedir($this->quem, 'lonas cnj do sul', [['produto' => 'Lona CNJ 440g', 'quantidade' => 2, 'preco' => 1]]);
    $rascunho = $r['abrir']['id'] ?? 0;

    expect($r)->toMatchArray(['ok' => true, 'fornecedor' => 'Lonas CNJ do Sul', 'itens' => ['2 × Lona CNJ 440g'],
        'abrir' => ['tipo' => 'compra_nova', 'id' => $rascunho]])
        ->and(app(\App\Services\Jana\CompraNovaDaJana::class)->paraTela($this->bizId, $this->quem->id, $rascunho))->toMatchArray([
            'fornecedor' => ['id' => $fornecedor, 'nome' => 'Lonas CNJ do Sul'],
            'itens' => [['product_id' => $l440->productId, 'label' => 'Lona CNJ 440g', 'quantidade' => 2.0]],
        ])
        // O preço que o LLM mandou não entra.
        ->and((string) DB::table('jana_rascunhos')->where('id', $rascunho)->value('campos'))->not->toContain('preco')
        // Dois parecidos = pergunta com os nomes; o produto e o fornecedor da empresa 99 não existem aqui.
        ->and($tool->pedir($this->quem, '', [['produto' => 'Lona CNJ', 'quantidade' => 1]]))
        ->toBe(['ok' => false, 'pergunta' => 'Achei 2 com "Lona CNJ": Lona CNJ 280g, Lona CNJ 440g. Qual deles?'])
        ->and($tool->pedir($this->quem, '', [['produto' => 'Tinta CNJ alheia', 'quantidade' => 1]])['pergunta'])->toStartWith('Não achei o produto')
        ->and($tool->pedir($this->quem, 'Tintas CNJ alheias', [['produto' => 'Lona CNJ 440g', 'quantidade' => 1]])['pergunta'])->toStartWith('Não achei o fornecedor')
        // Quem não cria compra não preenche; e a ferramenta só existe para quem cria.
        ->and($tool->pedir($this->usuarioComPermissoes(['access_all_locations'], $this->biz), '', [['produto' => 'Lona CNJ 440g']]))
        ->toBe(['ok' => false, 'pergunta' => 'Você não tem permissão para criar compra nesta empresa.']);

    $agente = fn (int $user) => array_values(array_filter(
        iterator_to_array((new \Modules\Jana\Ai\Agents\ChatCopilotoAgent(new \Modules\Jana\Entities\Conversa(['business_id' => $this->bizId, 'user_id' => $user])))->tools(), false),
        static fn ($t): bool => $t instanceof \Modules\Jana\Ai\Tools\Compra\CompraPelaConversaTool,
    ));
    expect($agente($this->quem->id))->toHaveCount(1)
        ->and($agente($this->usuarioComPermissoes(['access_all_locations'], $this->biz)->id))->toBe([]);
});
