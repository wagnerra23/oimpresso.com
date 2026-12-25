<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Comprou na loja A, troca na loja B, com quem só tem a loja B (chave `troca_de_outra_loja`).
 *
 * CONTA À MÃO (peça de 20,00; A e B com 10): vende 1 em A → A 9; devolve em B → A 9, B 11, vale 20,00; leva outra em B
 * com o vale → B 10, vale 0,00.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    Queue::fake();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->a = EstoqueFixture::locationId($this->biz, '-TOL-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-TOL-B-'.uniqid());
    $this->peca = EstoqueFixture::variableProduct($this->biz, 1);
    Lojas::abastecer($this->peca, 0, $this->a, 10);
    Lojas::abastecer($this->peca, 0, $this->b, 10);
    $permissoes = ['sell.create', 'sell.view', 'direct_sell.view', 'direct_sell.access', 'sell.payments', 'access_sell_return'];
    $daA = Lojas::daLoja($this->usuarioComPermissoes($permissoes, $this->empresa), [$this->a]);
    $this->daB = Lojas::daLoja($this->usuarioComPermissoes($permissoes, $this->empresa), [$this->b]);
    $this->cliente = Lojas::contato($this->biz, (int) $daA->id, 'customer');
    app(RegrasDaLoja::class)->definir($this->biz, 'troca_de_outra_loja', true);
    $this->vender = function (int $loja, string $forma = 'cash'): int {
        $this->post('/pos', Lojas::venda($this->peca, 0, $loja, $this->cliente, 1, ['payment' => [['method' => $forma, 'amount' => 20, 'paid_on' => '', 'account_id' => null, 'note' => '']]]));
        expect(session('status.success'))->toBe(1);

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->where('location_id', $loja)->max('id');
    };
    Lojas::entrar($this, $daA);
    $this->venda = ($this->vender)($this->a);
    $this->numero = (string) DB::table('transactions')->where('id', $this->venda)->value('invoice_no');
    $this->outra = ($this->vender)($this->a);
    $this->saldos = fn (): array => [EstoqueFixture::currentStock($this->peca, 0, $this->a), EstoqueFixture::currentStock($this->peca, 0, $this->b)];
    $this->pedido = fn (array $item = []): array => ['itens' => [$item + ['sell_line_id' => (int) DB::table('transaction_sell_lines')->where('transaction_id', $this->venda)->value('id'),
        'quantidade' => 1, 'motivo' => 'desistencia']], 'financeiro' => ['opcao' => 'vale']];
});

it('UC-VLOJ-405 · quem só tem a loja B acha a venda da A pelo número, a peça entra na B e a cliente leva outra com o vale', function () {
    expect(($this->saldos)())->toBe([8.0, 10.0]);
    Lojas::entrar($this, $this->daB);
    $this->get("/vendas/devolucoes/venda/{$this->venda}")->assertNotFound(); // antes de achar pelo número

    $achadas = $this->postJson('/loja/troca-de-outra-loja', ['numero' => $this->numero])->assertOk()->json('vendas');
    expect(array_column($achadas, 'id'))->toContain($this->venda)->and(array_keys($achadas[0]))->toBe(['id', 'numero', 'data', 'loja']);
    $this->get("/vendas/devolucoes/venda/{$this->venda}")->assertOk()
        ->assertInertia(fn ($p) => $p->component('SellReturn/Ocorrencias/Registrar')->where('venda.local_que_recebe', $this->b));

    // Sem escolher o depósito, a peça fica na loja B, e nunca na A.
    $id = $this->postJson("/vendas/devolucoes/venda/{$this->venda}/concluir", ($this->pedido)())->assertOk()->json('ocorrencia.id');
    expect(($this->saldos)())->toBe([8.0, 11.0])->and((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'))->toBe(20.0);
    $this->get("/vendas/devolucoes?ver={$id}")->assertInertia(fn ($p) => $p->where('detalhe.id', $id));

    ($this->vender)($this->b, 'advance');
    expect(($this->saldos)())->toBe([8.0, 10.0])->and((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'))->toBe(0.0);
});

it('UC-VLOJ-406 · achar uma venda não abre as outras da loja A, nem deixa devolver no estoque da A', function () {
    Lojas::entrar($this, $this->daB);
    $this->postJson('/loja/troca-de-outra-loja', ['numero' => $this->numero])->assertOk();
    $numeros = DB::table('transactions')->whereIn('id', [$this->venda, $this->outra])->pluck('invoice_no', 'id');
    expect($numeros[$this->venda])->not->toBe($numeros[$this->outra]);
    $this->get("/vendas/devolucoes/venda/{$this->outra}")->assertNotFound();
    $this->postJson("/vendas/devolucoes/venda/{$this->venda}/concluir", ($this->pedido)(['destino_tipo' => 'estoque', 'destino_location_id' => $this->a]))->assertStatus(422);
    $this->postJson('/loja/troca-de-outra-loja', ['numero' => substr($this->numero, 0, -1)])->assertStatus(422); // número exato
    expect(($this->saldos)())->toBe([8.0, 10.0]);
});

it('UC-VLOJ-407 · [T0] chave desligada responde 404, e a empresa vizinha não acha a venda', function () {
    $vizinha = $this->seededSupportClientTenant();
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'troca_de_outra_loja', true);
    Lojas::entrar($this, $this->usuarioComPermissoes(['access_sell_return', 'access_all_locations'], $vizinha));
    $numero = 'TOL-'.uniqid();
    DB::table('transactions')->where('id', $this->venda)->update(['invoice_no' => $numero]);
    $this->postJson('/loja/troca-de-outra-loja', ['numero' => $numero])->assertStatus(422);
    $this->get("/vendas/devolucoes/venda/{$this->venda}")->assertNotFound();

    Lojas::entrar($this, $this->daB);
    $this->postJson('/loja/troca-de-outra-loja', ['numero' => $numero])->assertOk();
    app(RegrasDaLoja::class)->definir($this->biz, 'troca_de_outra_loja', false);
    $this->get('/loja/troca-de-outra-loja')->assertNotFound();
    $this->get("/vendas/devolucoes/venda/{$this->venda}")->assertNotFound(); // desligar fecha o que estava aberto
});
