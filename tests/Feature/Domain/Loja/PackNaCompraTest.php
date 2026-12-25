<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Pack de fábrica (chave `pack_na_compra`): cadastro em /loja/packs e a caixa que abre em peças na compra.
 *
 * CONTA À MÃO: caixa 1P-2M-2G-1GG = 6 peças. 2 caixas a 240,00 → 12 peças a 40,00 = 480,00 · P 2, M 4, G 4, GG 2.
 * A tela faz a abertura (abrirPack, em tests/js/loja-entrada-xml.test.tsx); aqui, com a composição que o servidor manda para ela.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-PACK');
    $this->compradora = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.view'], $empresa);
    Colecao::ligar($this->biz, ['pack_na_compra']);
    Lojas::entrar($this, $this->compradora);
    $this->nome = 'Caixa 6 '.uniqid();
    $this->caixa = [['tamanho' => 'P', 'pecas' => 1], ['tamanho' => 'M', 'pecas' => 2], ['tamanho' => 'G', 'pecas' => 2], ['tamanho' => 'GG', 'pecas' => 1]];
    $this->gravar = fn (array $composicao, ?string $nome = null, string $id = '') => $this->postJson('/loja/packs'.$id, ['nome' => $nome ?? $this->nome, 'composicao' => $composicao]);
});

it('UC-VLOJ-315 · cadastra, muda e exclui o pack; nome repetido, tamanho repetido e caixa vazia são recusados', function () {
    ($this->gravar)($this->caixa)->assertOk();
    $pack = collect(Colecao::props($this, '/loja/packs', 'Loja/Packs/Index')['packs'])->firstWhere('nome', $this->nome);
    expect($pack['pecas'])->toBe(6)->and($pack['composicao'])->toBe($this->caixa);

    ($this->gravar)($this->caixa)->assertStatus(422)->assertJsonValidationErrors('nome');
    ($this->gravar)([], 'Outro')->assertStatus(422);
    ($this->gravar)([['tamanho' => 'P', 'pecas' => 1], ['tamanho' => 'p', 'pecas' => 2]], 'Outro')->assertStatus(422);
    ($this->gravar)([['tamanho' => 'P', 'pecas' => 0]], 'Outro')->assertStatus(422);

    ($this->gravar)([['tamanho' => 'Único', 'pecas' => 12]], $this->nome, "/{$pack['id']}")->assertOk();
    expect(json_decode((string) DB::table('loja_packs')->where('id', $pack['id'])->value('composicao'), true))->toEqual([['tamanho' => 'Único', 'pecas' => 12]]);
    $this->postJson("/loja/packs/{$pack['id']}/excluir")->assertOk();
    expect(DB::table('loja_packs')->where('id', $pack['id'])->exists())->toBeFalse();
});

it('UC-VLOJ-316 · a Nova compra recebe o pack, e 2 caixas entram como 12 peças no estoque, com o custo por peça', function () {
    ($this->gravar)($this->caixa)->assertOk();
    $pack = collect(Colecao::props($this, '/purchases/create', 'Purchase/Create')['packs'])->firstWhere('nome', $this->nome);
    $peca = Colecao::peca($this->biz, 'Blusa PACK '.uniqid(), null, ['P', 'M', 'G', 'GG']);
    $variacao = array_combine(['P', 'M', 'G', 'GG'], array_column($peca->variations, 'variation_id'));
    $custo = 240 / $pack['pecas'];
    $linhas = array_map(fn ($c) => ['product_id' => $peca->productId, 'variation_id' => $variacao[$c['tamanho']], 'quantity' => (string) ($c['pecas'] * 2), 'pp_without_discount' => (string) $custo,
        'discount_percent' => '0', 'item_tax' => '0', 'tax_id' => '', 'purchase_price' => (string) $custo, 'purchase_price_inc_tax' => (string) $custo, 'purchase_line_tax_id' => ''], $pack['composicao']);
    $fornecedor = Lojas::contato($this->biz, (int) $this->compradora->id, 'supplier');
    $this->post('/purchases', Lojas::compra($peca, 0, $this->loja, $fornecedor, 1, ['purchases' => $linhas, 'total_before_tax' => '480', 'final_total' => '480']))->assertSessionHas('status.success', 1);

    expect(array_map(fn ($i) => EstoqueFixture::currentStock($peca, $i, $this->loja), [0, 1, 2, 3]))->toBe([2.0, 4.0, 4.0, 2.0]);
    $gravadas = DB::table('purchase_lines')->where('product_id', $peca->productId)->get();
    expect((float) $gravadas->sum(fn ($l) => $l->quantity * $l->purchase_price_inc_tax))->toBe(480.0)->and((float) $gravadas->sum('quantity'))->toBe(12.0);
});

it('UC-VLOJ-317 · desligada, a compra não recebe pack e a tela não existe; a vizinha não vê nem mexe', function () {
    ($this->gravar)($this->caixa)->assertOk();
    $id = (int) DB::table('loja_packs')->where('nome', $this->nome)->value('id');
    $vizinha = $this->seededSupportClientTenant();
    Colecao::ligar((int) $vizinha->id, ['pack_na_compra']);
    Lojas::entrar($this, $this->usuarioComPermissoes(['purchase.create'], $vizinha));
    expect(array_column(Colecao::props($this, '/loja/packs')['packs'], 'id'))->not->toContain($id);
    ($this->gravar)($this->caixa, 'Meu', "/{$id}")->assertNotFound();
    $this->postJson("/loja/packs/{$id}/excluir")->assertNotFound();

    Lojas::entrar($this, $this->usuarioComPermissoes(['purchase.view'], $this->seededTenant()));
    $this->get('/loja/packs')->assertForbidden();
    Colecao::ligar($this->biz, ['pack_na_compra'], false);
    Lojas::entrar($this, $this->compradora);
    $this->get('/loja/packs')->assertNotFound();
    expect(Colecao::props($this, '/purchases/create', 'Purchase/Create')['packs'])->toBe([]);
});
