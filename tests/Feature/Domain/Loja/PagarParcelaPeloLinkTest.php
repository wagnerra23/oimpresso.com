<?php

declare(strict_types=1);
// Cobre UC-VLOJ-376 a UC-VLOJ-378 (parcela do crediário paga por Pix ou boleto, com baixa automática).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BancoDePix;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * CONTA À MÃO: venda de 120,00 em 3 × 40,00. A cliente paga a 2ª pelo link.
 *   depois do aviso: 2ª quitada, em aberto 40 + 0 + 40 = 80,00, venda "parcial" com 40,00 recebidos;
 *   o mesmo aviso de novo: igual. Paga a 1ª e a 3ª: venda paga, 120,00 recebidos, em aberto 0,00.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulo_links_pagamento') || ! Schema::hasTable('venda_retiradas')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro e crediário ausente.');
    }
    config(['financeiro.link_pagamento.enabled' => false, 'paymentgateway.lancar_pagamento_na_venda' => true, 'app.saas_owner_business_id' => 1]);
    $this->loja = new ClienteDaLojaFixture($this);
    $this->biz = (int) $this->loja->biz;
    $this->loja->como($this->loja->vendedora);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'crediario', true);
    $this->regras->definir($this->biz, 'link_de_pagamento', true);
    $cliente = $this->loja->cliente('Cliente Fictícia Link', ['tax_number' => '000.000.001-91', 'mobile' => '48977770000']); // pii-allowlist (documento fictício)
    $this->venda = $this->loja->vender($cliente, 120, [], ['parcelas_plano' => array_map(fn ($i) => ['valor' => '40.00', 'vencimento' => now()->addMonthsNoOverflow($i)->toDateString(), 'forma_pagamento' => 'outro'], [1, 2, 3])]);
    $this->parcelas = DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $this->venda)->where('status', '!=', 'cancelado')->orderBy('vencimento')->pluck('id')->map(fn ($i) => (int) $i)->all();
    expect($this->parcelas)->toHaveCount(3);
    $this->financeiro = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'sell.view', 'access_all_locations'], $this->seededTenant());
    $this->banco = BancoDePix::ligar($this->biz, (int) $this->financeiro->id);
    $this->link = function (int $titulo) {
        $this->loja->como($this->financeiro);

        return $this->postJson("/financeiro/unificado/{$titulo}/link-pagamento");
    };
    $this->abertos = fn () => array_map(fn (int $id) => (float) DB::table('fin_titulos')->where('id', $id)->value('valor_aberto'), $this->parcelas);
    $this->recebido = fn () => (float) DB::table('transaction_payments')->where('transaction_id', $this->venda)->sum('amount');
    $this->ultima = fn () => (int) DB::table('cobrancas')->where('business_id', $this->biz)->max('id');
});

it('UC-VLOJ-376 · a 2ª parcela é paga pelo Pix do link e a venda é atualizada, uma vez só', function () {
    $r = ($this->link)($this->parcelas[1])->assertOk();
    expect($r->json('mensagem'))->toContain('Oi, Cliente!')->toContain('R$ 40,00')->toContain($r->json('url'))->and($r->json('celular'))->toBe('48977770000');
    $caminho = (string) parse_url((string) $r->json('url'), PHP_URL_PATH);
    auth()->logout();
    $this->flushSession();
    $this->get($caminho)->assertOk();
    $this->post($caminho.'/pix')->assertRedirect($caminho);
    $this->post($caminho.'/pix'); // clicou duas vezes: a mesma cobrança
    expect($this->banco->emitidas)->toHaveCount(1)->and($this->banco->emitidas[0]->valorCentavos)->toBe(4000);

    BancoDePix::avisar($this->biz, ($this->ultima)());
    expect(($this->abertos)())->toBe([40.0, 0.0, 40.0])->and(($this->recebido)())->toBe(40.0)->and($this->loja->situacao($this->venda))->toBe('partial');
    BancoDePix::avisar($this->biz, ($this->ultima)());
    expect(($this->abertos)())->toBe([40.0, 0.0, 40.0])->and(($this->recebido)())->toBe(40.0)
        ->and((float) DB::table('fin_titulo_baixas')->where('titulo_id', $this->parcelas[1])->sum('valor_baixa'))->toBe(40.0);
    // Paga, a parcela não gera outro link.
    ($this->link)($this->parcelas[1])->assertStatus(422)->assertJsonPath('message', 'Este título não tem valor em aberto.');
});

it('UC-VLOJ-377 · as outras parcelas, uma por boleto e outra por Pix, fecham a venda no valor certo', function () {
    foreach ([1 => 'pix', 0 => 'boleto', 2 => 'pix'] as $i => $metodo) {
        $caminho = (string) parse_url((string) ($this->link)($this->parcelas[$i])->assertOk()->json('url'), PHP_URL_PATH);
        $this->post("{$caminho}/{$metodo}")->assertRedirect($caminho);
        BancoDePix::avisar($this->biz, ($this->ultima)());
    }
    expect(($this->recebido)())->toBe(120.0)->and($this->loja->situacao($this->venda))->toBe('paid')
        ->and((float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $this->venda)->where('status', '!=', 'cancelado')->sum('valor_aberto'))->toBe(0.0)
        ->and((float) DB::table('fin_titulo_baixas')->whereIn('titulo_id', $this->parcelas)->sum('valor_baixa'))->toBe(120.0);
});

it('UC-VLOJ-378 · [T0] cada empresa liga a sua: desligada, nem a tela gera nem o link abre; a vizinha não gera o da outra', function () {
    $caminho = (string) parse_url((string) ($this->link)($this->parcelas[1])->json('url'), PHP_URL_PATH);
    $this->regras->definir($this->biz, 'link_de_pagamento', false);
    ($this->link)($this->parcelas[1])->assertNotFound();
    $this->get($caminho)->assertNotFound();

    $vizinha = (int) $this->loja->vizinha->id;
    $this->regras->definir($vizinha, 'link_de_pagamento', true);
    $this->get($caminho)->assertNotFound(); // a chave da vizinha não abre o link desta
    $this->loja->como($this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededSupportClientTenant()));
    $this->postJson("/financeiro/unificado/{$this->parcelas[0]}/link-pagamento")->assertNotFound();
});
