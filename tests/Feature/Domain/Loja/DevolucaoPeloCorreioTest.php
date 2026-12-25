<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\CaixaDaLoja;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Devolver pelo correio o que comprou no site (chave `devolucao_pelo_correio`).
 *
 * CONTA À MÃO: canal com 10, loja B com 5. O site vendeu 3 peças de 20,00 → canal 7.
 *   autorizada a volta de 2   canal 7 · B 5   (nada mexe)      podem voltar ainda: 1
 *   chegaram as 2 em B        canal 7 · B 7   vale de 40,00
 *   chegou só 1               canal 7 · B 6   vale de 20,00    podem voltar ainda: 2
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    Queue::fake();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->canal = EstoqueFixture::locationId($this->biz, '-COR-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-COR-B-'.uniqid());
    $this->peca = EstoqueFixture::variableProduct($this->biz, 1);
    Lojas::abastecer($this->peca, 0, $this->canal, 10);
    Lojas::abastecer($this->peca, 0, $this->b, 5);
    app(RegrasDaLoja::class)->definir($this->biz, 'devolucao_pelo_correio', true);
    $this->pessoa = Lojas::daLoja($this->usuarioComPermissoes(['sell.create', 'direct_sell.access', 'sell.payments', 'access_sell_return'], $this->empresa), [$this->canal, $this->b]);
    $this->cliente = Lojas::contato($this->biz, (int) $this->pessoa->id, 'customer');
    Lojas::entrar($this, $this->pessoa);
    $this->post('/pos', Lojas::venda($this->peca, 0, $this->canal, $this->cliente, 3));
    expect(session('status.success'))->toBe(1);
    $this->venda = (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->where('location_id', $this->canal)->max('id');
    $this->pedido = random_int(1_000_000, 9_000_000);
    DB::table('transactions')->where('id', $this->venda)->update(['woocommerce_order_id' => $this->pedido]);
    $this->linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $this->venda)->value('id');
    $this->saldos = fn (): array => [EstoqueFixture::currentStock($this->peca, 0, $this->canal), EstoqueFixture::currentStock($this->peca, 0, $this->b)];
    $this->vale = fn (): float => (float) DB::table('contacts')->where('id', $this->cliente)->value('balance');
    $this->pecas = fn (float $q): array => ['pecas' => [['linha' => $this->linha, 'quantidade' => $q]]];
    $this->autorizar = fn (float $q, array $mais = []) => $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/devolucao-pelo-correio', $mais + ($this->pecas)($q)
        + ['venda' => $this->venda, 'motivo' => 'desistencia', 'loja' => $this->b, 'postar_ate' => now()->addDays(10)->toDateString()]);
    $this->mover = fn (int $id, string $acao, array $d = []) => $this->postJson("/loja/devolucao-pelo-correio/{$id}/{$acao}", $d);
    $this->podem = fn (): float => (float) $this->postJson('/loja/devolucao-pelo-correio/achar', ['numero' => (string) $this->pedido])->assertOk()->json('compra.pecas.0.podem_voltar');
});

it('UC-VLOJ-440 · autoriza com código e prazo sem mexer em nada; a peça entra no estoque só quando o pacote chega', function () {
    expect(($this->podem)())->toBe(3.0);
    ($this->autorizar)(4)->assertStatus(422); // mais do que comprou
    ['id' => $id, 'codigo' => $codigo] = ($this->autorizar)(2)->assertOk()->json();
    expect(($this->saldos)())->toBe([7.0, 5.0])->and(($this->vale)())->toBe(0.0)->and(($this->podem)())->toBe(1.0);
    $this->get('/loja/devolucao-pelo-correio')->assertInertia(fn ($p) => $p->component('Loja/DevolucaoPeloCorreio/Index')->where('lista.0.codigo', $codigo)->where('lista.0.situacao', 'autorizada')
        ->where('lista.0.atrasada', false)->where('lista.0.aviso', fn ($a) => str_contains($a, $codigo)));
    ($this->mover)($id, 'postada')->assertStatus(422);
    ($this->mover)($id, 'postada', ['rastreio' => 'AA123456789BR'])->assertOk();
    expect(($this->saldos)())->toBe([7.0, 5.0]);

    ($this->mover)($id, 'receber', ['acerto' => 'vale'] + ($this->pecas)(2))->assertOk();
    expect(($this->saldos)())->toBe([7.0, 7.0])->and(($this->vale)())->toBe(40.0)
        ->and((float) DB::table('transaction_sell_lines')->where('id', $this->linha)->value('quantity_returned'))->toBe(2.0);
    ($this->mover)($id, 'receber', ['acerto' => 'vale'] + ($this->pecas)(2))->assertStatus(422);
    expect(($this->saldos)())->toBe([7.0, 7.0])->and(($this->vale)())->toBe(40.0);
});

it('UC-VLOJ-441 · veio menos do que o autorizado: vale o que chegou, e o resto pode voltar depois', function () {
    $id = ($this->autorizar)(2)->json('id');
    ($this->mover)($id, 'receber', ['acerto' => 'vale'] + ($this->pecas)(3))->assertStatus(422);
    ($this->mover)($id, 'receber', ['acerto' => 'vale'] + ($this->pecas)(0))->assertStatus(422);
    ($this->mover)($id, 'receber', ['acerto' => 'vale'] + ($this->pecas)(1))->assertOk();
    expect(($this->saldos)())->toBe([7.0, 6.0])->and(($this->vale)())->toBe(20.0)->and(($this->podem)())->toBe(2.0);
});

it('UC-VLOJ-442 · passou do prazo aparece atrasada e cancelar solta as peças; o reembolso no canal fica pendente até alguém fazer', function () {
    $id = ($this->autorizar)(2)->json('id');
    DB::table('loja_devolucoes_correio')->where('id', $id)->update(['postar_ate' => now()->subDay()->toDateString()]);
    $this->get('/loja/devolucao-pelo-correio')->assertInertia(fn ($p) => $p->where('lista.0.atrasada', true));
    ($this->mover)($id, 'cancelar')->assertOk();
    expect(($this->podem)())->toBe(3.0)->and(($this->saldos)())->toBe([7.0, 5.0]);

    $id = ($this->autorizar)(1)->json('id');
    ($this->mover)($id, 'receber', ['acerto' => 'reembolso'] + ($this->pecas)(1))->assertOk();
    expect(($this->saldos)())->toBe([7.0, 6.0])->and(($this->vale)())->toBe(0.0);
    $this->get('/loja/devolucao-pelo-correio')->assertInertia(fn ($p) => $p->where('lista.0.id', $id)->where('lista.0.reembolso_pendente', true)->where('lista.0.valor', 20));
    ($this->mover)($id, 'reembolsada')->assertOk();
    $this->get('/loja/devolucao-pelo-correio')->assertInertia(fn ($p) => $p->where('lista.0.reembolso_pendente', false));
});

it('UC-VLOJ-443 · [T0] compra de balcão, loja alheia, outra empresa e chave desligada ficam de fora', function () {
    $id = ($this->autorizar)(1)->json('id');
    ($this->autorizar)(1, ['loja' => EstoqueFixture::locationId($this->biz, '-COR-C-'.uniqid())])->assertStatus(422);
    // Quem só vende no canal acompanha, mas não recebe pela loja B.
    Lojas::entrar($this, Lojas::daLoja($this->usuarioComPermissoes(['access_sell_return'], $this->empresa), [$this->canal]));
    ($this->mover)($id, 'receber', ['acerto' => 'vale'] + ($this->pecas)(1))->assertNotFound();
    DB::table('transactions')->where('id', $this->venda)->update(['woocommerce_order_id' => null]);
    ($this->autorizar)(1, ['loja' => $this->canal])->assertNotFound();

    $vizinha = $this->seededSupportClientTenant();
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'devolucao_pelo_correio', true);
    Lojas::entrar($this, $this->usuarioComPermissoes(['access_sell_return', 'access_all_locations'], $vizinha));
    ($this->mover)($id, 'cancelar')->assertNotFound();
    $this->get('/loja/devolucao-pelo-correio')->assertInertia(fn ($p) => $p->where('lista', []));
    Lojas::entrar($this, $this->pessoa);
    CaixaDaLoja::desligar($this->biz, 'devolucao_pelo_correio');
    $this->get('/loja/devolucao-pelo-correio')->assertNotFound();
    expect(($this->saldos)())->toBe([7.0, 5.0]);
});

it('UC-VLOJ-605 · seis cliques em autorizar a devolução soltam um código só', function () {
    $corpo = ($this->pecas)(1) + ['venda' => $this->venda, 'motivo' => 'desistencia', 'loja' => $this->b, 'postar_ate' => now()->addDays(10)->toDateString()];
    $r = array_map(fn () => $this->withHeader('X-Chave-De-Envio', 'clique-correio')->postJson('/loja/devolucao-pelo-correio', $corpo)->assertOk()->json(), range(1, 6));
    expect(array_unique(array_map('json_encode', $r)))->toHaveCount(1)->and(DB::table('loja_devolucoes_correio')->where('transaction_id', $this->venda)->count())->toBe(1)->and(($this->podem)())->toBe(2.0);
});
