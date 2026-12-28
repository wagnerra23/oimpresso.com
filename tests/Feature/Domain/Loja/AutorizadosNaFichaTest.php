<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/** Quem pode comprar na ficha da cliente (chave `crediario`), pelas rotas da ficha e da venda. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos') || ! Schema::hasTable('contact_autorizados')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro e crediário ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Ficha');
    $this->rota = "/cliente/{$this->cliente}/autorizados";
    $this->loja->como($this->loja->gerente);
});

it('UC-VLOJ-136 · inclui com os 4 últimos dígitos e recusa o documento inteiro, sem gravar nada', function () {
    app(RegrasDaLoja::class)->definir($this->loja->biz, 'crediario', true);
    $this->postJson($this->rota, ['nome' => 'Ana Fictícia', 'parentesco' => 'filha', 'doc_final' => '00000000191'])
        ->assertStatus(422)->assertJsonValidationErrors('doc_final')->assertDontSee('00000000191');
    expect(DB::table('contact_autorizados')->where('contact_id', $this->cliente)->count())->toBe(0);

    $this->postJson($this->rota, ['nome' => 'Ana Fictícia', 'parentesco' => 'filha', 'doc_final' => '0191'])->assertOk()
        ->assertJsonPath('autorizados.0.doc_final', '0191')->assertJsonPath('pode_alterar', true);
    // A vendedora vê a lista para escolher quem retirou, mas não muda a ficha.
    $this->loja->como($this->loja->vendedora);
    $this->getJson($this->rota)->assertOk()->assertJsonPath('autorizados.0.nome', 'Ana Fictícia')->assertJsonPath('pode_alterar', false);
    $this->postJson($this->rota, ['nome' => 'Beto Fictício'])->assertForbidden();
});

it('UC-VLOJ-137 · a venda a prazo guarda quem retirou; aparece no carnê e na venda, mesmo depois de sair da ficha', function () {
    app(RegrasDaLoja::class)->definir($this->loja->biz, 'crediario', true);
    $id = (int) $this->postJson($this->rota, ['nome' => 'Ana Fictícia', 'parentesco' => 'filha', 'doc_final' => '0191'])->json('autorizados.0.id');
    $outra = $this->loja->cliente('Outra Cliente Fictícia');

    $this->loja->como($this->loja->vendedora);
    $plano = ['parcelas_plano' => [['valor' => '100.00', 'vencimento' => now()->addMonth()->toDateString(), 'forma_pagamento' => 'outro']], 'retirado_por' => $id];
    // Pessoa de outra ficha: a venda inteira é recusada.
    expect($this->loja->vender($outra, 100, [], $plano))->toBe(0);
    $venda = $this->loja->vender($this->cliente, 100, [], $plano);
    $this->get("/sells/{$venda}/carne")->assertOk()->assertSee('Ana Fictícia (filha), documento final 0191');

    $this->loja->como($this->loja->gerente);
    $this->deleteJson("{$this->rota}/{$id}")->assertOk()->assertJsonPath('autorizados', []);
    $this->loja->como($this->loja->vendedora);
    $this->getJson("/sells/{$venda}/sheet-data")->assertOk()->assertJsonPath('crediario.retirado_por', 'Ana Fictícia (filha), documento final 0191');
    expect($this->loja->vender($this->cliente, 100, [], $plano))->toBe(0); // saiu da ficha: não retira mais
});

it('UC-VLOJ-138 · [T0] chave desligada não mostra nem grava, e a vizinha não lê nem muda a ficha', function () {
    $this->getJson($this->rota)->assertOk()->assertExactJson(['ligado' => false, 'autorizados' => [], 'pode_alterar' => false]);
    $this->postJson($this->rota, ['nome' => 'Ana Fictícia'])->assertNotFound();

    app(RegrasDaLoja::class)->definir($this->loja->vizinha->id, 'crediario', true);
    $this->loja->como($this->usuarioComPermissoes(['customer.view', 'customer.update', 'sell.create'], $this->loja->vizinha));
    $this->getJson($this->rota)->assertNotFound();
    $this->postJson($this->rota, ['nome' => 'Intrusa Fictícia'])->assertNotFound();
    expect(DB::table('contact_autorizados')->where('contact_id', $this->cliente)->count())->toBe(0);
});
