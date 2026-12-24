<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use App\Services\Loja\SaldosDaRede;
use App\Services\Sells\CancelamentoDaVenda;
use App\Utils\ProductUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Vender ou reservar a peça que está em outra loja (chave `peca_de_outra_loja`).
 *
 * CONTA À MÃO (peça de 20,00): A tem 0, B tem 3, C tem 2.
 *   venda de 1 em A, saindo de B   A 0 · B 2 · C 2   (5 viram 4: uma é da cliente)
 *   venda cancelada antes de sair  A 0 · B 3 · C 2
 *   B não achou, sai de C          A 0 · B 3 · C 1
 *   reserva de 2 em B              saldo B 3, livre B 1; vendida em A: B 1
 * Segundo caminho em cada passo: lotes livres e saldo recalculado pela movimentação.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    Queue::fake();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    foreach (['a', 'b', 'c'] as $l) {
        $this->{$l} = EstoqueFixture::locationId($this->biz, "-POL-{$l}-".uniqid());
    }
    $this->peca = EstoqueFixture::variableProduct($this->biz, 1);
    $this->var = $this->peca->variations[0]['variation_id'];
    Lojas::abastecer($this->peca, 0, $this->b, 3);
    Lojas::abastecer($this->peca, 0, $this->c, 2);
    $permissoes = ['sell.create', 'sell.view', 'sell.delete', 'sell.update', 'direct_sell.view', 'direct_sell.access', 'direct_sell.delete', 'sell.payments'];
    $this->daA = Lojas::daLoja($this->usuarioComPermissoes($permissoes, $this->empresa), [$this->a]);
    $this->daB = Lojas::daLoja($this->usuarioComPermissoes($permissoes, $this->empresa), [$this->b]);
    $this->daC = Lojas::daLoja($this->usuarioComPermissoes($permissoes, $this->empresa), [$this->c]);
    $this->cliente = Lojas::contato($this->biz, (int) $this->daA->id, 'customer');
    app(RegrasDaLoja::class)->definir($this->biz, 'peca_de_outra_loja', true);

    $this->vender = function (int $loja, float $q = 1, ?int $sai = null, array $extra = []): ?int {
        $corpo = Lojas::venda($this->peca, 0, $loja, $this->cliente, $q, $extra);
        if ($sai !== null) {
            $corpo['products'][0]['loja_saida_id'] = $sai;
        }
        $antes = (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->max('id');
        $this->post('/pos', $corpo);

        return session('status.success') === 1 ? (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->where('id', '>', $antes)->value('id') : null;
    };
    $this->mover = fn (int $id, string $acao, array $d = []) => $this->postJson("/loja/separacao/{$id}/{$acao}", $d);
    $this->conferir = function (array $esperado, string $quando): void {
        foreach (['a', 'b', 'c'] as $i => $l) {
            $loja = $this->{$l};
            expect(EstoqueFixture::currentStock($this->peca, 0, $loja))->toBe((float) $esperado[$i], "{$quando}: saldo em {$l}");
            $lotes = (float) DB::table('purchase_lines as x')->join('transactions as t', 't.id', '=', 'x.transaction_id')->where('t.location_id', $loja)->where('t.status', 'received')
                ->where('x.variation_id', $this->var)->selectRaw('COALESCE(SUM(x.quantity - x.quantity_sold - x.quantity_adjusted - x.quantity_returned), 0) as livre')->value('livre');
            expect($lotes)->toBe((float) $esperado[$i], "{$quando}: lotes em {$l}");
            $conta = app(ProductUtil::class)->getVariationStockMisMatch($this->biz, $this->var, $loja)->first();
            expect((float) ($conta->total_stock_calculated ?? 0))->toBe((float) $esperado[$i], "{$quando}: movimentação em {$l}");
        }
    };
    $this->separacao = fn (int $venda): object => DB::table('loja_separacoes')->where('transaction_id', $venda)->orderByDesc('id')->first();
});

it('UC-VLOJ-408 · vende na A a peça da B: a venda é da A, o saldo sai da B, e a B separa e entrega', function () {
    Lojas::entrar($this, $this->daA);
    $onde = $this->getJson("/loja/separacao/lojas/{$this->var}?menos={$this->a}")->assertOk()->json('lojas');
    expect(array_column($onde, 'livre', 'id'))->toEqual([$this->b => 3.0, $this->c => 2.0])->and($onde[0]['id'])->toBe($this->b);

    $venda = ($this->vender)($this->a, 1, $this->b);
    expect($venda)->not->toBeNull((string) json_encode(session('status')));
    ($this->conferir)([0, 2, 2], 'vendida em A, saindo de B');
    expect([(int) DB::table('transactions')->where('id', $venda)->value('location_id'), (float) DB::table('transactions')->where('id', $venda)->value('final_total')])->toBe([$this->a, 20.0]);

    $s = ($this->separacao)($venda);
    expect([$s->origem, $s->situacao, $s->modo, (int) $s->loja_sai, (int) $s->loja_vendeu])->toBe(['venda', 'separar', 'retirada', $this->b, $this->a]);
    // Quem vendeu acompanha, mas não entrega por lá.
    $this->get('/loja/separacao')->assertInertia(fn ($p) => $p->component('Loja/Separacao/Index')->where('fila.0.id', (int) $s->id)->where('fila.0.minha', false)->where('pedidos', null));
    ($this->mover)((int) $s->id, 'pronta')->assertNotFound();

    Lojas::entrar($this, $this->daB);
    $this->get('/loja/separacao')->assertInertia(fn ($p) => $p->where('fila.0.minha', true)->where('fila.0.itens.0.quantidade', 1));
    ($this->mover)((int) $s->id, 'entregar', ['recebido_por' => 'Ana'])->assertStatus(422); // ainda não separou
    ($this->mover)((int) $s->id, 'pronta')->assertOk();
    ($this->mover)((int) $s->id, 'entregar')->assertStatus(422); // falta dizer quem recebeu
    ($this->mover)((int) $s->id, 'entregar', ['recebido_por' => 'Ana'])->assertOk();
    ($this->conferir)([0, 2, 2], 'entregue: a baixa já tinha sido na venda');
    expect(($this->separacao)($venda)->situacao)->toBe('entregue');
});

it('UC-VLOJ-409 · não vende da outra loja mais do que ela tem livre, e a recusa não grava nada', function () {
    Lojas::entrar($this, $this->daA);
    $vendas = DB::table('transactions')->where('business_id', $this->biz)->count();
    expect(($this->vender)($this->a, 4, $this->b))->toBeNull()->and((string) session('status.msg'))->toContain('livre');
    ($this->conferir)([0, 3, 2], 'recusada');
    expect(DB::table('transactions')->where('business_id', $this->biz)->count())->toBe($vendas);
});

it('UC-VLOJ-410 · reserva na B: segura o saldo livre até o prazo, e vira venda na A ou na própria B', function (string $onde, array $final) {
    Lojas::entrar($this, $this->daA);
    $corpo = ['variation_id' => $this->var, 'quantidade' => 2, 'loja_sai' => $this->b, 'loja' => $this->a, 'prazo' => now()->addDays(3)->toDateString(), 'contact_id' => $this->cliente, 'modo' => 'retirada'];
    $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/separacao/reservas', ['contact_id' => null] + $corpo)->assertStatus(422);
    $id = $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/separacao/reservas', $corpo)->assertOk()->json('id');
    ($this->conferir)([0, 3, 2], 'reserva não baixa');
    $livre = fn (): float => app(SaldosDaRede::class)->ler($this->biz, [$this->b], 1, fn ($q) => $q->where('v.id', $this->var))[$this->var]['lojas'][$this->b]['livre'];
    expect($livre())->toBe(1.0);
    expect(($this->vender)($this->a, 2, $this->b))->toBeNull(); // só 1 livre: a reservada não vai para outra cliente
    $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/separacao/reservas', $corpo)->assertStatus(422);

    if ($onde === 'cancelada') {
        ($this->mover)($id, 'cancelar')->assertOk();
        expect($livre())->toBe(3.0);
        ($this->conferir)($final, 'cancelada');

        return;
    }
    Lojas::entrar($this, $onde === 'na A' ? $this->daA : $this->daB);
    ($this->mover)($id, 'entregar', ['recebido_por' => 'Ana'])->assertStatus($onde === 'na A' ? 404 : 422); // reserva não se entrega sem venda
    $venda = ($this->vender)($onde === 'na A' ? $this->a : $this->b, 2, null, ['origem' => "loja_separacao:{$id}"]);
    expect($venda)->not->toBeNull((string) json_encode(session('status')))->and($livre())->toBe((float) $final[1]);
    ($this->conferir)($final, "vendida {$onde}");
    expect(($this->separacao)($venda)->situacao)->toBe($onde === 'na A' ? 'separar' : 'entregue');
    expect(($this->vender)($this->a, 2, null, ['origem' => "loja_separacao:{$id}"]))->toBeNull(); // a mesma reserva não vende duas vezes
})->with(['na A' => ['na A', [0, 1, 2]], 'na B' => ['na B', [0, 1, 2]], 'cancelada' => ['cancelada', [0, 3, 2]]]);

it('UC-VLOJ-411 · venda desfeita antes da entrega devolve o saldo à loja onde a peça está', function (string $como) {
    Lojas::entrar($this, $this->daA);
    $venda = ($this->vender)($this->a, 1, $this->b, ['payment' => []]);
    ($this->conferir)([0, 2, 2], 'vendida');
    if ($como === 'excluída') {
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/pos/{$venda}")->assertJson(['success' => 1]);
    } else {
        app(CancelamentoDaVenda::class)->aplicar($this->biz, $venda, 'desistiu');
    }
    ($this->conferir)([0, 3, 2], $como);
    expect(($this->separacao)($venda)->situacao)->toBe('cancelada');
})->with(['excluída', 'cancelada']);

it('UC-VLOJ-412 · a B não achou a peça: a A é avisada e passa a sair da C', function () {
    Lojas::entrar($this, $this->daA);
    $venda = ($this->vender)($this->a, 1, $this->b, ['saida_modo' => 'entrega', 'shipping_address' => 'Rua das Flores, 10']);
    $id = (int) ($this->separacao)($venda)->id;
    expect([($this->separacao)($venda)->modo, ($this->separacao)($venda)->endereco])->toBe(['entrega', 'Rua das Flores, 10']);
    Lojas::entrar($this, $this->daB);
    ($this->mover)($id, 'nao-achei', ['problema' => 'Não está na arara'])->assertOk();
    ($this->mover)($id, 'cancelar')->assertStatus(422); // vendida: só cancelando a venda

    Lojas::entrar($this, $this->daA);
    $this->get('/loja/separacao')->assertInertia(fn ($p) => $p->where('fila.0.problema', 'Não está na arara'));
    ($this->mover)($id, 'trocar-loja', ['loja' => $this->c])->assertOk();
    ($this->conferir)([0, 3, 1], 'sai da C');
    Lojas::entrar($this, $this->daC);
    ($this->mover)($id, 'pronta')->assertOk();
    ($this->mover)($id, 'entregar', ['recebido_por' => 'Transportadora'])->assertOk();
    ($this->conferir)([0, 3, 1], 'entregue pela C');
});

it('UC-VLOJ-413 · [T0] chave desligada vende como sempre; loja, peça e separação de outra empresa não entram', function () {
    app(RegrasDaLoja::class)->definir($this->biz, 'peca_de_outra_loja', false);
    Lojas::abastecer($this->peca, 0, $this->a, 1);
    Lojas::entrar($this, $this->daA);
    $venda = ($this->vender)($this->a, 1, $this->b);
    expect($venda)->not->toBeNull()->and(EstoqueFixture::currentStock($this->peca, 0, $this->b))->toBe(3.0)->and(DB::table('loja_separacoes')->where('transaction_id', $venda)->exists())->toBeFalse();
    $this->get('/loja/separacao')->assertNotFound();

    app(RegrasDaLoja::class)->definir($this->biz, 'peca_de_outra_loja', true);
    $id = $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/separacao/reservas', ['variation_id' => $this->var, 'quantidade' => 1, 'loja_sai' => $this->b, 'loja' => $this->a, 'prazo' => now()->toDateString(),
        'contact_id' => $this->cliente, 'modo' => 'retirada'])->assertOk()->json('id');
    $vizinha = $this->seededSupportClientTenant();
    $lojaVizinha = EstoqueFixture::locationId((int) $vizinha->id, '-POL-X');
    $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/separacao/reservas', ['variation_id' => $this->var, 'quantidade' => 1, 'loja_sai' => $lojaVizinha, 'loja' => $this->a, 'prazo' => now()->toDateString(),
        'contact_id' => $this->cliente, 'modo' => 'retirada'])->assertStatus(422);
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'peca_de_outra_loja', true);
    Lojas::entrar($this, $this->usuarioComPermissoes(['sell.create', 'access_all_locations'], $vizinha));
    ($this->mover)($id, 'pronta')->assertNotFound();
    $this->getJson("/loja/separacao/lojas/{$this->var}")->assertOk()->assertJson(['lojas' => []]);
    $this->get('/loja/separacao')->assertInertia(fn ($p) => $p->where('fila', []));
});

it('UC-VLOJ-532 · a última peça guardada para uma cliente não sai no caixa da loja que guarda, nem com venda sem estoque', function (bool $semEstoque) {
    $pos = (array) json_decode((string) DB::table('business')->where('id', $this->biz)->value('pos_settings'), true);
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['allow_overselling' => $semEstoque ? 1 : 0] + $pos)]);
    Lojas::entrar($this, $this->daB);
    // CONTA À MÃO: B tem 3, guarda 2. Livre 1: a primeira venda leva 1 (B 2); a segunda é recusada; a dona da reserva leva 2 (B 0).
    $id = $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/separacao/reservas', ['variation_id' => $this->var, 'quantidade' => 2, 'loja_sai' => $this->b, 'loja' => $this->b, 'prazo' => now()->toDateString(),
        'contact_id' => $this->cliente, 'modo' => 'retirada'])->assertOk()->json('id');
    expect(($this->vender)($this->b, 1))->not->toBeNull((string) json_encode(session('status')));
    ($this->conferir)([0, 2, 2], 'a livre saiu');
    $vendas = DB::table('transactions')->where('business_id', $this->biz)->count();
    expect(($this->vender)($this->b, 1))->toBeNull()->and((string) session('status.msg'))->toContain('guardada')->toContain('livre: 0');
    ($this->conferir)([0, 2, 2], 'a guardada não saiu');
    expect(DB::table('transactions')->where('business_id', $this->biz)->count())->toBe($vendas);

    // O rascunho que vira venda também não leva a peça.
    $rascunho = ($this->vender)($this->b, 1, null, ['status' => 'draft', 'payment' => []]);
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $rascunho)->value('id');
    $corpo = Lojas::venda($this->peca, 0, $this->b, $this->cliente);
    $corpo['products'][0]['transaction_sell_lines_id'] = $linha;
    $this->put("/pos/{$rascunho}", $corpo);
    expect(session('status.success'))->toBe(0)->and((string) session('status.msg'))->toContain('guardada')
        ->and(DB::table('transactions')->where('id', $rascunho)->value('status'))->toBe('draft');
    ($this->conferir)([0, 2, 2], 'o rascunho não levou');

    expect(($this->vender)($this->b, 2, null, ['origem' => "loja_separacao:{$id}"]))->not->toBeNull((string) json_encode(session('status')));
    ($this->conferir)([0, 0, 2], 'a dona da reserva levou');
})->with(['não vende sem estoque' => [false], 'vende sem estoque' => [true]]);

it('UC-VLOJ-533 · sem peça guardada, ou com a chave desligada, o caixa vende como antes', function () {
    $pos = (array) json_decode((string) DB::table('business')->where('id', $this->biz)->value('pos_settings'), true);
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['allow_overselling' => 1] + $pos)]);
    Lojas::entrar($this, $this->daB);
    expect(($this->vender)($this->b, 4))->not->toBeNull(); // vende sem estoque e nada guardado: passa de 3
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->b))->toBe(-1.0);
    Lojas::entrar($this, $this->daC);
    DB::table('stock_reservations')->insert(['business_id' => $this->biz, 'transaction_id' => 0, 'product_id' => $this->peca->productId, 'variation_id' => $this->var, 'location_id' => $this->c,
        'qty_reserved' => 2, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    expect(($this->vender)($this->c, 1))->toBeNull();
    app(RegrasDaLoja::class)->definir($this->biz, 'peca_de_outra_loja', false);
    expect(($this->vender)($this->c, 1))->not->toBeNull()->and(EstoqueFixture::currentStock($this->peca, 0, $this->c))->toBe(1.0);
});

it('UC-VLOJ-538 · devolvida antes da entrega: ao tirar da fila, o saldo volta para a loja onde a peça ficou', function (string $caso, array $final) {
    // CONTA À MÃO: A 0, B 3, C 2. Vendida em A saindo de B: A 0, B 2. A devolução entra na A (A 1), mas a peça nunca saiu da B.
    $dona = Lojas::daLoja($this->usuarioComPermissoes(['sell.create', 'sell.view', 'direct_sell.view', 'direct_sell.access', 'access_sell_return', 'sell.payments'], $this->empresa), [$this->a, $this->b, $this->c]);
    Lojas::entrar($this, $dona);
    $venda = ($this->vender)($this->a, 1, $this->b);
    $id = (int) ($this->separacao)($venda)->id;
    ($this->mover)($id, 'cancelar')->assertStatus(422);
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id');
    $onde = ['na A' => $this->a, 'na C' => $this->c, 'na A e vendida' => $this->a][$caso];
    $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['itens' => [['sell_line_id' => $linha, 'quantidade' => 1, 'motivo' => 'desistencia', 'destino_tipo' => 'estoque', 'destino_location_id' => $onde]],
        'financeiro' => ['opcao' => 'vale']])->assertOk();
    expect((float) DB::table('transaction_sell_lines')->where('id', $linha)->value('quantity_returned'))->toBe(1.0);
    ($this->conferir)($caso === 'na C' ? [0, 2, 3] : [1, 2, 2], 'devolvida');
    if ($caso === 'na A e vendida') {
        expect(($this->vender)($this->a, 1))->not->toBeNull((string) json_encode(session('status')));
    }
    ($this->mover)($id, 'cancelar')->assertOk();
    ($this->conferir)($final, 'tirada da fila');
    $s = DB::table('loja_separacoes')->where('id', $id)->first();
    expect($s->situacao)->toBe('cancelada')->and((string) $s->problema)->toBe($caso === 'na A e vendida' ? 'Devolvida, mas o saldo ficou na loja que vendeu: transfira a peça de volta' : '');
})->with(['volta para a B' => ['na A', [0, 3, 2]], 'entrou direto em outra loja' => ['na C', [0, 2, 3]], 'a A já vendeu o saldo' => ['na A e vendida', [0, 2, 2]]]);

it('UC-VLOJ-605 · seis cliques em reservar na outra loja seguram uma peça só', function () {
    Lojas::entrar($this, $this->daA);
    $corpo = ['variation_id' => $this->var, 'quantidade' => 1, 'loja_sai' => $this->b, 'loja' => $this->a, 'prazo' => now()->addDays(3)->toDateString(), 'contact_id' => $this->cliente, 'modo' => 'retirada'];
    $ids = array_map(fn () => $this->withHeader('X-Chave-De-Envio', 'clique-reserva')->postJson('/loja/separacao/reservas', $corpo)->assertOk()->json('id'), range(1, 6));
    expect(array_unique($ids))->toHaveCount(1)->and(DB::table('loja_separacoes')->where('business_id', $this->biz)->where('loja_sai', $this->b)->count())->toBe(1);
});
