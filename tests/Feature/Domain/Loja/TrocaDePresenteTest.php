<?php

declare(strict_types=1);
// Cobre UC-VLOJ-215 a UC-VLOJ-219 (cupom de presente e troca com vale para quem trouxe a peça).

use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use App\Domain\Devolucao\Services\PrazoDaTroca;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * Compradora leva 2 blusas P de 80,00 com 10% de desconto: 160 − 16 = 144,00, ou 72,00 por peça.
 * Quem ganhou troca uma: o vale dela é 72,00, e o saldo da compradora segue zero.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->vendedora = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $empresa);
    $this->compradora = CaixaDaLoja::cliente($this->biz);
    DB::table('contacts')->where('id', $this->compradora)->update(['name' => 'Compradora Secreta']);
    $this->presenteada = CaixaDaLoja::cliente($this->biz);
    DB::table('contacts')->where('id', $this->presenteada)->update(['name' => 'Presenteada Fictícia']);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 10.0]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'cupom_de_presente', true);
    CaixaDaLoja::entrar($this, $this->vendedora);
    $this->comprar = fn (?int $cliente = null, array $mais = []) => CaixaDaLoja::vender($this, $this->loja, $cliente ?? $this->compradora,
        [CaixaDaLoja::linha($this->peca, 0, 2, 80)], 144, ['cash' => 144], $mais + ['discount_amount' => 10]);
    $this->linha = fn (int $venda) => (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id');
    $this->saldo = fn (int $contato) => (float) DB::table('contacts')->where('id', $contato)->value('balance');
    $this->trocar = fn (int $venda, int $contato, float $q = 1) => $this->postJson("/vendas/troca-de-presente/{$venda}",
        ['pecas' => [['linha' => ($this->linha)($venda), 'quantidade' => $q]], 'contact_id' => $contato]);
});

it('UC-VLOJ-215 · o cupom de presente tem a peça, o número e o código de barras, e nada de preço nem de quem comprou', function () {
    $venda = ($this->comprar)();
    $numero = (string) DB::table('transactions')->where('id', $venda)->value('invoice_no');
    app(PrazoDaTroca::class)->salvar($this->biz, 30);
    foreach (['', '?papel=a4'] as $papel) {
        $html = (string) $this->get("/vendas/{$venda}/cupom-de-presente{$papel}")->assertOk()->getContent();
        $texto = preg_replace('/data:image[^"]+/', '', $html);
        expect($texto)->toContain('Cupom de presente')->toContain("Venda {$numero}")->toContain("P{$venda}")
            ->toContain('Troca até '.now()->addDays(30)->format('d/m/Y'))
            ->not->toContain('Compradora')->not->toContain('R$')->not->toContain('80,00')->not->toContain('144,00')->not->toContain('72,00');
        expect($html)->toContain('data:image/png;base64,');
    }
    // Nome de peça com marcação não vira HTML.
    DB::table('products')->where('id', $this->peca->productId)->update(['name' => '<script>x</script>']);
    expect((string) $this->get("/vendas/{$venda}/cupom-de-presente")->getContent())->not->toContain('<script>x');
    // Só as peças pedidas.
    $this->get("/vendas/{$venda}/cupom-de-presente?linhas=999999")->assertNotFound();
});

it('UC-VLOJ-216 · quem trouxe o presente recebe o vale no nome dela, pelo valor pago, e a compradora não', function () {
    $venda = ($this->comprar)();
    $antes = EstoqueFixture::currentStock($this->peca, 0, $this->loja);
    $this->postJson("/vendas/troca-de-presente/{$venda}/credito", ['pecas' => [['linha' => ($this->linha)($venda), 'quantidade' => 1]]])
        ->assertOk()->assertExactJson(['credito' => 72.0]);
    ($this->trocar)($venda, $this->presenteada)->assertOk()->assertJsonPath('credito', 72.0)->assertJsonPath('cliente', 'Presenteada Fictícia');

    expect(($this->saldo)($this->presenteada))->toBe(72.0)->and(($this->saldo)($this->compradora))->toBe(0.0)
        ->and(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe($antes + 1);
    // Segundo caminho: a devolução vale 72,00, está quitada pelo vale, e o pagamento é da presenteada.
    $dev = DB::table('transactions')->where('return_parent_id', $venda)->where('type', 'sell_return')->first();
    $pag = DB::table('transaction_payments')->where('transaction_id', $dev->id)->get();
    expect([(float) $dev->final_total, $dev->payment_status, $pag->count(), (float) $pag[0]->amount, (int) $pag[0]->payment_for])->toBe([72.0, 'paid', 1, 72.0, $this->presenteada]);

    // Ela usa o vale: compra uma peça de 80,00, abate 72,00 e paga 8,00.
    $nova = CaixaDaLoja::vender($this, $this->loja, $this->presenteada, [CaixaDaLoja::linha($this->peca, 1, 1, 80)], 80, ['advance' => 72, 'cash' => 8]);
    expect($nova)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->saldo)($this->presenteada))->toBe(0.0);
});

it('UC-VLOJ-217 · a busca responde só com as peças, sem preço nem comprador, e acha pelo código ou pelo número', function () {
    $venda = ($this->comprar)();
    $numero = (string) DB::table('transactions')->where('id', $venda)->value('invoice_no');
    foreach (["P{$venda}", "p{$venda}", " {$numero} "] as $codigo) {
        $r = $this->postJson('/vendas/troca-de-presente/achar', ['codigo' => $codigo])->assertOk()->assertJsonPath('venda.id', $venda)->assertJsonPath('pecas.0.podem_voltar', 2.0);
        expect(array_keys($r->json('pecas.0')))->toBe(['linha', 'nome', 'tamanho', 'sku', 'quantidade', 'podem_voltar'])
            ->and(array_keys($r->json()))->toBe(['venda', 'pecas'])->and(array_keys($r->json('venda')))->toBe(['id', 'numero', 'data'])
            ->and((string) $r->getContent())->not->toContain('Compradora');
    }
    $this->postJson('/vendas/troca-de-presente/achar', ['codigo' => 'NAO-TEM'])->assertUnprocessable();
    // Dois números iguais: pede o código de barras em vez de escolher por conta.
    DB::table('transactions')->where('id', ($this->comprar)())->update(['invoice_no' => $numero]);
    $this->postJson('/vendas/troca-de-presente/achar', ['codigo' => $numero])->assertUnprocessable()->assertJsonPath('message', 'Há mais de uma venda com este número. Leia o código de barras do cupom.');
    // Falhou ao trocar: o motivo não diz quem comprou nem quanto.
    expect((string) ($this->trocar)($venda, $this->presenteada, 3)->assertUnprocessable()->getContent())->not->toContain('Compradora')->not->toContain('R$');
});

it('UC-VLOJ-218 · venda no Cliente padrão também troca; o vale nunca vai para o Cliente padrão nem passa do que foi comprado', function () {
    $padrao = (int) DB::table('contacts')->where('business_id', $this->biz)->where('is_default', 1)->value('id');
    if ($padrao === 0) {
        $padrao = CaixaDaLoja::cliente($this->biz);
        DB::table('contacts')->where('id', $padrao)->update(['is_default' => 1]);
    }
    $venda = ($this->comprar)($padrao);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    ($this->trocar)($venda, $padrao)->assertUnprocessable();
    ($this->trocar)($venda, 999999999)->assertUnprocessable();
    expect(DB::table('transactions')->where('return_parent_id', $venda)->count())->toBe(0);
    ($this->trocar)($venda, $this->presenteada)->assertOk();
    ($this->trocar)($venda, $this->presenteada)->assertOk();
    ($this->trocar)($venda, $this->presenteada)->assertUnprocessable(); // eram duas
    expect(($this->saldo)($this->presenteada))->toBe(144.0);

    // Cancelar a troca tira o vale de quem recebeu, e não de outra pessoa.
    $id = (int) DB::table('devolucao_ocorrencias')->where('origem_transaction_id', $venda)->max('id');
    app(OcorrenciaDevolucaoVenda::class)->cancelar($this->biz, $id, 'teste');
    expect(($this->saldo)($this->presenteada))->toBe(72.0)->and(($this->saldo)($padrao))->toBe(0.0);
    // Fora do prazo da troca, só a administradora.
    app(PrazoDaTroca::class)->salvar($this->biz, 30);
    DB::table('transactions')->where('id', $venda)->update(['transaction_date' => now()->subDays(40)]);
    ($this->trocar)($venda, $this->presenteada)->assertUnprocessable();
});

it('UC-VLOJ-219 · chave desligada, sem permissão e empresa vizinha: a tela, o cupom e a troca não existem', function () {
    $venda = ($this->comprar)();
    $doGrupo = fn () => app(App\Services\Loja\TrocaDePresente::class)->enderecoDoCupom($this->biz, $venda);
    expect($doGrupo())->toBe("/vendas/{$venda}/cupom-de-presente");
    $this->get('/vendas/troca-de-presente?codigo=P1')->assertOk()->assertInertia(fn ($p) => $p->component('SellReturn/Presente')->where('codigo', 'P1'));

    $this->regras->definir((int) $this->vizinha->id, 'cupom_de_presente', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->vizinha));
    $this->get("/vendas/{$venda}/cupom-de-presente")->assertNotFound();
    $this->postJson('/vendas/troca-de-presente/achar', ['codigo' => "P{$venda}"])->assertUnprocessable();
    ($this->trocar)($venda, $this->presenteada)->assertNotFound();
    // Cliente de outra empresa não recebe vale.
    CaixaDaLoja::entrar($this, $this->vendedora);
    ($this->trocar)($venda, CaixaDaLoja::cliente((int) $this->vizinha->id))->assertUnprocessable();

    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['sell.create'], $this->seededTenant()));
    $this->get('/vendas/troca-de-presente')->assertForbidden();
    ($this->trocar)($venda, $this->presenteada)->assertForbidden();

    $this->regras->definir($this->biz, 'cupom_de_presente', false);
    CaixaDaLoja::entrar($this, $this->vendedora);
    foreach (["/vendas/{$venda}/cupom-de-presente", '/vendas/troca-de-presente'] as $url) {
        $this->get($url)->assertNotFound();
    }
    ($this->trocar)($venda, $this->presenteada)->assertNotFound();
    expect($doGrupo())->toBeNull()->and(DB::table('transactions')->where('return_parent_id', $venda)->count())->toBe(0);
});

it('UC-VLOJ-239 · peça com desconto na linha: o vale do presente é o que foi pago por ela, mesmo com `troca_pelo_valor_pago` desligada', function () {
    // 1 blusa de 80,00 com 20,00 de desconto na linha: pagou 60,00. Gravada como a tela grava, com o preço cheio.
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->compradora, [CaixaDaLoja::linha($this->peca, 0, 1, 80, 20)], 60, ['cash' => 60]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and($this->regras->ligada($this->biz, 'troca_pelo_valor_pago'))->toBeFalse();
    $this->postJson("/vendas/troca-de-presente/{$venda}/credito", ['pecas' => [['linha' => ($this->linha)($venda), 'quantidade' => 1]]])->assertOk()->assertExactJson(['credito' => 60.0]);
    ($this->trocar)($venda, $this->presenteada)->assertOk()->assertJsonPath('credito', 60.0);
    expect(($this->saldo)($this->presenteada))->toBe(60.0)
        ->and((float) DB::table('transactions')->where('return_parent_id', $venda)->where('type', 'sell_return')->value('final_total'))->toBe(60.0);

    // A devolução comum, com a chave desligada, segue como era: a troca de presente não muda a conta dela.
    $outra = CaixaDaLoja::vender($this, $this->loja, $this->compradora, [CaixaDaLoja::linha($this->peca, 0, 1, 80, 20)], 60, ['cash' => 60]);
    expect(app(OcorrenciaDevolucaoVenda::class)->simular($this->biz, $outra, [['sell_line_id' => ($this->linha)($outra), 'quantidade' => 1.0, 'resolucao' => 'devolver', 'motivo' => 'desistencia']])['total'])->toEqual(80.0);
});
