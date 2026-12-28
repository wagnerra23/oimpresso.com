<?php

declare(strict_types=1);
// Cobre UC-VLOJ-560 e 561 (caso M30: link do catálogo por vendedora).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/** CONTA À MÃO: 2 P a 80,00 pelo link da Ana = venda de 160,00 com Ana na comissão, mesmo quem concluiu sendo a gerente. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    config(['sells.consignacao.ligada' => false]);
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    DB::table('business')->where('id', $this->biz)->update(['common_settings' => null, 'sales_cmsn_agnt' => 'user']);
    app(RegrasDaLoja::class)->definir($this->biz, 'pedido_online', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-LNK-A');
    DB::table('business_locations')->where('id', $this->loja)->update(['mobile' => '(48) 98888-0000']);
    $this->gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete', 'customer.create', 'commission_agent.manage'], $this->empresa);
    $this->ana = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->empresa);
    DB::table('users')->where('id', $this->ana->id)->update(['first_name' => 'Anabela', 'last_name' => 'Fictícia']);
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 5.0]);
    $this->p = (int) $this->peca->variations[0]['variation_id'];
    $this->sku = (string) DB::table('variations')->where('id', $this->p)->value('sub_sku');
    $this->ler = fn (string $fim) => $this->postJson('/loja/pedidos/ler-mensagem', ['location_id' => $this->loja, 'texto' => "Oi! Quero fazer este pedido do catálogo:\n- 2 x Camisa P (cód. {$this->sku})\n{$fim}"])->assertOk();
});

it('UC-VLOJ-560 · o pedido que vem pelo link da vendedora vira venda com ela na comissão, e o catálogo não diz quem ela é', function () {
    $codigo = (string) $this->postJson("/loja/pedidos/links/{$this->ana->id}")->assertOk()->json('codigo');
    expect($codigo)->toMatch('/^[A-HJ-NP-Z2-9]{8}$/')->and(collect($this->getJson('/loja/pedidos/links')->json('vendedoras'))->firstWhere('id', $this->ana->id)['codigo'])->toBe($codigo);

    $pagina = (string) $this->get("/catalogue/{$this->biz}/{$this->loja}?v={$codigo}")->assertOk()->assertSee('data-atendimento="'.$codigo.'"', false)->getContent();
    expect($pagina)->not->toContain('Anabela');
    $this->get("/catalogue/{$this->biz}/{$this->loja}?v=".urlencode('"><script>'))->assertOk()->assertSee('data-atendimento=""', false);
    $this->get("/catalogue/{$this->biz}/{$this->loja}?v[]=x")->assertOk();

    CaixaDaLoja::entrar($this, $this->gerente);
    $lida = ($this->ler)("Atendimento: {$codigo}");
    expect($lida->json('vendedora_id'))->toBe((int) $this->ana->id)->and($lida->json('pecas'))->toHaveCount(1);
    $id = (int) $this->postJson('/loja/pedidos', ['chave' => uniqid('res-'), 'contact_id' => CaixaDaLoja::cliente($this->biz), 'location_id' => $this->loja, 'origem' => 'catalogo', 'devolver_ate' => now()->addDays(7)->toDateString(),
        'entrega' => 'retirada', 'vendedora_id' => $lida->json('vendedora_id'), 'itens' => [['variation_id' => $this->p, 'quantidade' => 2, 'preco_unitario' => 80]]])->assertOk()->json('id');
    $venda = (int) $this->postJson("/loja/pedidos/{$id}/concluir", ['forma' => 'dinheiro'])->assertOk()->json('venda_id');
    $t = DB::table('transactions')->where('id', $venda)->first();
    expect([(float) $t->final_total, (int) $t->commission_agent])->toBe([160.0, (int) $this->ana->id])
        ->and(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(3.0); // 5 − 2, uma vez só
});

it('UC-VLOJ-561 · [T0] trocar ou desligar mata o link antigo; cada vendedora só mexe no dela; vizinha e chave desligada ficam de fora', function () {
    $url = "/loja/pedidos/links/{$this->ana->id}";
    $velho = (string) $this->postJson($url)->json('codigo');
    $novo = (string) $this->postJson($url)->json('codigo');
    expect($novo)->not->toBe($velho)->and(($this->ler)("Atendimento: {$velho}")->json('vendedora_id'))->toBeNull()
        ->and(($this->ler)('Atendimento: '.strtolower($novo))->json('vendedora_id'))->toBe((int) $this->ana->id);

    $vizinha = $this->seededSupportClientTenant();
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'pedido_online', true);
    $lojaVizinha = EstoqueFixture::locationId((int) $vizinha->id, '-LNK-X');
    $this->get("/catalogue/{$vizinha->id}/{$lojaVizinha}?v={$novo}")->assertOk()->assertDontSee($novo);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'commission_agent.manage'], $vizinha));
    $this->postJson($url)->assertStatus(422);

    CaixaDaLoja::entrar($this, $this->ana);
    expect(array_column($this->getJson('/loja/pedidos/links')->assertOk()->json('vendedoras'), 'id'))->toBe([(int) $this->ana->id]);
    $this->postJson("/loja/pedidos/links/{$this->gerente->id}")->assertForbidden();
    $this->postJson("{$url}/desligar")->assertOk();
    expect(($this->ler)("Atendimento: {$novo}")->json('vendedora_id'))->toBeNull();

    app(RegrasDaLoja::class)->definir($this->biz, 'pedido_online', false);
    $this->getJson('/loja/pedidos/links')->assertNotFound();
});
