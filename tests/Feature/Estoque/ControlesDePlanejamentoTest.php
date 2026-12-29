<?php

declare(strict_types=1);

use App\Services\Suprimentos\MercadoriaPresa;
use App\Services\Suprimentos\PlanoDeEstoque;
use App\Services\Suprimentos\PrevisaoDeVenda;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Ai\Tools\Compra\EstoqueAcabandoTool;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\FabricacaoFixture as F;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * O que comprar e fabricar, limites por filial, previsão e plano da semana pela tela /suprimentos (US-ESTOQUE-012).
 *
 * @covers-us US-ESTOQUE-012
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->quem = S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price', 'manufacturing.access_production', 'superadmin']);
    $this->local = S::local();
});

it('UC-SUPRI-20 · o plano desce a receita até o último insumo, desconta o que já vem e não pede duas vezes', function () {
    Painel::ligar('plano_de_compra_e_producao');
    // Caixa leva 2 chapas; chapa leva 3 de resina. Faltam 10 caixas; há 5 chapas e 12 de resina, e mais 8 em pedido.
    $caixa = F::alerta(S::produtoComSaldo($this->local, 0), 10);
    $chapa = S::produtoComSaldo($this->local, 5);
    $resina = F::custo(S::produtoComSaldo($this->local, 12), 4);
    F::receita($caixa, [$chapa->variationId() => 2]);
    F::receita($chapa, [$resina->variationId() => 3], 2, 5);
    $pedido = (int) DB::table('transactions')->insertGetId(['business_id' => S::BIZ, 'location_id' => $this->local, 'type' => 'purchase_order', 'status' => 'ordered', 'payment_status' => 'due', 'transaction_date' => now(), 'final_total' => 0, 'total_before_tax' => 0,
        'created_by' => $this->quem->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('purchase_lines')->insert(['transaction_id' => $pedido, 'product_id' => $resina->productId, 'variation_id' => $resina->variationId(), 'quantity' => 10, 'po_quantity_purchased' => 2, 'purchase_price' => 4, 'purchase_price_inc_tax' => 4, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);

    $falta = fn () => array_map(fn ($l) => [$l['o_que'][0], (float) $l['falta']], Painel::linhas($this, 'planejamento/plano'));
    $id = fn ($p) => "{$this->local}-{$p->variationId()}";
    // Chapas: 20 − 5 = 15. Resina: 45 − 12 − 8 = 25.
    expect($falta())->toBe([$id($caixa) => ['Fabricar', 10.0], $id($chapa) => ['Fabricar', 15.0], $id($resina) => ['Comprar', 25.0]]);

    Painel::gravar($this, 'planejamento/plano', ['local' => $this->local, 'o_que' => 'tudo'])->assertOk();
    $ordens = DB::table('transactions as t')->join('purchase_lines as l', 'l.transaction_id', '=', 't.id')->where('t.business_id', S::BIZ)->where('t.type', 'production_purchase')->where('t.location_id', $this->local)->pluck('t.status', 'l.quantity')->all();
    $gasta = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.type', 'production_sell')->where('t.status', 'draft')->where('t.location_id', $this->local)->orderBy('l.id')->pluck('l.quantity')->map(fn ($q) => (float) $q)->all();
    $requisicao = DB::table('transactions as t')->join('purchase_lines as l', 'l.transaction_id', '=', 't.id')->where('t.business_id', S::BIZ)->where('t.type', 'purchase_requisition')->where('t.location_id', $this->local)->value('l.quantity');
    expect($ordens)->toBe(['10.0000' => 'pending', '15.0000' => 'pending'])->and($gasta)->toBe([20.0, 45.0])->and((float) $requisicao)->toBe(25.0)
        ->and(S::saldo($resina, $this->local))->toBe(12.0)->and($falta())->toBe([]);
    // O custo da ordem é o da tela: 45 de resina a 4, mais 5 de custo fixo.
    expect((float) DB::table('transactions as t')->join('purchase_lines as l', 'l.transaction_id', '=', 't.id')->where('t.type', 'production_purchase')->where('l.variation_id', $chapa->variationId())->value('t.final_total'))->toBe(185.0);
    Painel::gravar($this, 'planejamento/plano', ['local' => $this->local, 'o_que' => 'tudo'])->assertStatus(422);
});

it('UC-SUPRI-20 · receita em círculo não trava a conta, e a filial de outra empresa é recusada', function () {
    Painel::ligar('plano_de_compra_e_producao');
    $a = F::alerta(S::produtoComSaldo($this->local, 0), 1);
    $b = S::produtoComSaldo($this->local, 0);
    F::receita($a, [$b->variationId() => 1]);
    F::receita($b, [$a->variationId() => 1]);
    expect(Painel::linhas($this, 'planejamento/plano'))->toHaveCount(2);
    Painel::agir($this, 'planejamento/plano', S::local(S::VIZINHA).'-'.$a->variationId(), 'fabricar', ['quantidade' => 1])->assertStatus(422);
});

it('UC-SUPRI-21 · o limite da filial vale no lugar do alerta do cadastro, só nela', function () {
    Painel::ligar('plano_de_compra_e_producao', 'limites_por_filial');
    $outra = S::local();
    $p = F::alerta(S::produtoComSaldo($this->local, 10), 2);
    EstoqueFixture::setStock($p, 0, $outra, 10);
    $dados = ['produto' => $p->variationId(), 'local' => $this->local, 'minimo' => 5, 'ponto' => 10, 'maximo' => 40];
    Painel::gravar($this, 'planejamento/limites', ['maximo' => 8] + $dados)->assertStatus(422);
    Painel::gravar($this, 'planejamento/limites', $dados)->assertOk();
    Painel::gravar($this, 'planejamento/limites', ['maximo' => 41] + $dados)->assertStatus(422);
    // Chegou ao ponto: repõe até 40. A outra filial, com o alerta 2 do cadastro, não pede nada.
    expect(array_map(fn ($l) => (float) $l['falta'], Painel::linhas($this, 'planejamento/plano')))->toBe(["{$this->local}-{$p->variationId()}" => 30.0]);
    $id = array_key_first(Painel::linhas($this, 'planejamento/limites'));
    expect(Painel::linhas($this, 'planejamento/limites')[$id]['situacao'][0])->toBe('Hora de pedir');
    Painel::agir($this, 'planejamento/limites', $id, 'tirar')->assertOk();
    expect(Painel::linhas($this, 'planejamento/plano'))->toBe([]);
});

it('UC-SUPRI-22 · a previsão usa a conta que menos errou e mostra o acerto medido, não prometido', function () {
    // Venda constante: qualquer conta acerta tudo. Venda que cresce 1 por semana: só a tendência acerta.
    expect(PrevisaoDeVenda::prever(array_fill(0, 26, 7.0)))->toMatchArray(['semana' => 7.0, 'dias30' => 30.0, 'acerto' => 100.0])
        ->and(PrevisaoDeVenda::prever(array_map('floatval', range(1, 26))))->toMatchArray(['semana' => 27.0, 'acerto' => 100.0, 'conta' => 'tendência de 13 semanas']);
    // Semana sim, semana não: 10 e 0. Nenhuma conta passa de meio acerto, e a tela diz isso.
    expect(PrevisaoDeVenda::prever(array_map(fn ($i) => $i % 2 ? 10.0 : 0.0, range(0, 25)))['acerto'])->toBeLessThan(50.0);
});

it('UC-SUPRI-22 · pede para 30 dias mais o prazo do fornecedor, e produto novo fica sem previsão', function () {
    Painel::ligar('previsao_de_venda');
    $p = S::produtoComSaldo($this->local, 20);
    $novo = S::produtoComSaldo($this->local, 20);
    for ($s = 1; $s <= 15; $s++) {
        F::venda($p, $this->local, 14, now()->startOfWeek()->subWeeks($s)->addDays(2));
        $s > 5 || F::venda($novo, $this->local, 14, now()->startOfWeek()->subWeeks($s)->addDays(2));
    }
    DB::table('compras_prazo_fornecedor')->insert(['business_id' => S::BIZ, 'product_id' => $p->productId, 'contact_id' => S::fornecedor(), 'dias' => 5, 'created_at' => now(), 'updated_at' => now()]);
    $linhas = Painel::linhas($this, 'planejamento/previsao');
    $id = "{$this->local}-{$p->variationId()}";
    // 2 por dia × 35 dias − 20 em estoque = 50.
    expect($linhas)->toHaveCount(1)->and($linhas[$id])->toMatchArray(['semana' => 14, 'acerto' => 100, 'pedir' => 50, 'dura' => now()->addDays(10)->toDateString()]);
    Painel::agir($this, 'planejamento/previsao', $id, 'pedir', ['quantidade' => 50])->assertOk();
    expect((float) DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.type', 'purchase_requisition')->where('l.variation_id', $p->variationId())->value('l.quantity'))->toBe(50.0);
});

it('UC-SUPRI-23 · a filial que sobra cede sem ficar abaixo do que ela precisa, e o saldo só muda ao concluir', function () {
    Painel::ligar('reposicao_entre_filiais', 'limites_por_filial');
    $cede = S::local();
    $p = S::produtoComSaldo($cede, 100);
    EstoqueFixture::setStock($p, 0, $this->local, 0);
    foreach ([[$cede, 10, 20, 70], [$this->local, 10, 20, 50]] as [$l, $min, $ponto, $max]) {
        Painel::gravar($this, 'planejamento/limites', ['produto' => $p->variationId(), 'local' => $l, 'minimo' => $min, 'ponto' => $ponto, 'maximo' => $max])->assertOk();
    }
    $id = "{$cede}-{$this->local}-{$p->variationId()}";
    expect(Painel::linhas($this, 'planejamento/entre-filiais')[$id])->toMatchArray(['falta' => 50, 'quantidade' => 30]);
    Painel::agir($this, 'planejamento/entre-filiais', $id, 'transferir', ['quantidade' => 31])->assertStatus(422);
    Painel::agir($this, 'planejamento/entre-filiais', $id, 'transferir', ['quantidade' => 30])->assertOk();
    expect(S::saldo($p, $cede))->toBe(100.0)->and(Painel::linhas($this, 'planejamento/entre-filiais'))->toBe([])
        ->and((string) DB::table('transactions')->where('type', 'sell_transfer')->where('location_id', $cede)->value('status'))->toBe('pending');
});

it('UC-SUPRI-24 · o cumprimento conta cada produto até 100% e só as semanas terminadas; semana que passou não muda', function () {
    Painel::ligar('plano_da_semana');
    $a = EstoqueFixture::singleProduct(S::BIZ);
    $b = EstoqueFixture::singleProduct(S::BIZ);
    $passada = now()->startOfWeek()->subWeek();
    foreach ([[$a, 10], [$b, 10]] as [$p, $q]) {
        DB::table('mfg_plano_semanas')->insert(['business_id' => S::BIZ, 'variation_id' => $p->variationId(), 'semana' => $passada->toDateString(), 'quantidade' => $q, 'created_by' => $this->quem->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    foreach ([[$a, 30], [$b, 4]] as [$p, $q]) {
        $l = S::lote($p, $this->local, $q);
        DB::table('transactions')->where('id', DB::table('purchase_lines')->where('id', $l)->value('transaction_id'))->update(['type' => 'production_purchase', 'transaction_date' => $passada->copy()->addDays(3)]);
    }
    Painel::gravar($this, 'planejamento/semana', ['produto' => $a->variationId(), 'semana' => now()->startOfWeek()->toDateString(), 'quantidade' => 5])->assertOk();
    // A fez o triplo e B só 4 de 10: (10 + 4) ÷ 20 = 70%, não 170%.
    expect(Painel::pagina($this, 'planejamento/semana')['numeros'][0]['valor'])->toEqual(70);
    $velha = (int) DB::table('mfg_plano_semanas')->where('business_id', S::BIZ)->where('semana', $passada->toDateString())->value('id');
    Painel::agir($this, 'planejamento/semana', $velha, 'mudar', ['quantidade' => 1])->assertStatus(422);
});

it('UC-SUPRI-44 · a assistente diz o que está acabando, só a quem vê compras e só das filiais dela', function () {
    Painel::ligar('plano_de_compra_e_producao');
    $some = S::produtoComSaldo($this->local, 10);
    for ($s = 1; $s <= 15; $s++) {
        F::venda($some, $this->local, 14, now()->startOfWeek()->subWeeks($s)->addDays(2));
    }
    $abaixo = F::alerta(S::produtoComSaldo($this->local, 3), 8);
    S::produtoComSaldo($this->local, 500);
    $outra = S::local();
    F::alerta(S::produtoComSaldo($outra, 1), 5);
    $quem = S::entrar($this, ['purchase.view'], [$this->local]);
    $r = (new EstoqueAcabandoTool(S::BIZ, $quem->id))->responder(7);
    // 2 por dia: 10 duram 5 dias. O outro está abaixo do mínimo de 8. O da outra filial não aparece.
    expect($r['total'])->toBe(2)->and($r['produtos'][0])->toMatchArray(['saldo' => 10.0, 'dura_ate' => now()->addDays(5)->format('d/m/Y'), 'como_repor' => 'comprar'])
        ->and($r['produtos'][1])->toMatchArray(['saldo' => 3.0, 'falta' => 5.0, 'dura_ate' => null])->and(json_encode($r))->not->toContain('custo');
    $agente = fn (int $user) => count(array_filter(iterator_to_array((new \Modules\Jana\Ai\Agents\ChatCopilotoAgent(new \Modules\Jana\Entities\Conversa(['business_id' => S::BIZ, 'user_id' => $user])))->tools(), false), fn ($t) => $t instanceof EstoqueAcabandoTool));
    expect($agente($quem->id))->toBe(1);
    $sem = S::entrar($this, ['sell.view']);
    expect($agente($sem->id))->toBe(0)->and((new EstoqueAcabandoTool(S::BIZ, $sem->id))->responder(7)['ok'])->toBeFalse()
        ->and((new EstoqueAcabandoTool(S::VIZINHA, $quem->id))->responder(7)['ok'])->toBeFalse();
});

/** Guarda `$qtd` do produto num endereço da filial, bloqueado se não disser outra coisa, sem passar pela tela. */
function cpPrender(EstoqueProduto $p, int $local, float $qtd, int $empresa = S::BIZ, string $situacao = 'bloqueado'): void
{
    EstoqueFixture::guardarEm($empresa, $local, $p->variationId(), $qtd, $situacao);
}

/** O previsto do plano, em número. */
function cpPrevisto(EstoqueProduto $p, int $local, int $empresa = S::BIZ): float
{
    return app(PlanoDeEstoque::class)->calcular($empresa, [$local])["{$local}-{$p->variationId()}"]->previsto;
}

it('UC-SUPRI-70 · saldo 10 com 4 bloqueadas dá 6 livres: o plano manda comprar, e com a regra desligada nada muda', function () {
    expect((int) $this->seededTenant()->id)->toBe(S::BIZ);
    Painel::ligar('plano_de_compra_e_producao');
    $p = F::alerta(S::produtoComSaldo($this->local, 10), 8);
    cpPrender($p, $this->local, 4);
    // Regra desligada: 10 passa do mínimo de 8, nada a comprar.
    expect(cpPrevisto($p, $this->local))->toBe(10.0)->and(Painel::linhas($this, 'planejamento/plano'))->toBe([]);

    Painel::ligar('enderecos_do_estoque');
    $linha = Painel::linhas($this, 'planejamento/plano')["{$this->local}-{$p->variationId()}"] ?? null;
    // 10 − 4 = 6; faltam 2 para o mínimo. O saldo mostrado segue o físico.
    expect($linha)->toMatchArray(['falta' => 2, 'saldo' => 10, 'motivo' => 'abaixo do mínimo (4 do saldo não pode sair)'])
        ->and(cpPrevisto($p, $this->local))->toBe(6.0)
        ->and(app(MercadoriaPresa::class)->livre(S::BIZ, $this->local, $p->variationId()))->toBe(6.0) // segundo caminho: a trava da saída
        ->and(S::saldo($p, $this->local))->toBe(10.0)
        ->and((new EstoqueAcabandoTool(S::BIZ, $this->quem->id))->responder(7)['produtos'][0] ?? null)->toMatchArray(['saldo' => 10.0, 'falta' => 2.0, 'bloqueado_sem_poder_sair' => 4.0]);
});

it('UC-SUPRI-70 · a filial só cede o que pode sair dela, sem contar o preso nem o que ainda vai chegar', function (float $presa, float $chega, ?int $cede, string $situacao = 'bloqueado') {
    Painel::ligar('reposicao_entre_filiais', 'limites_por_filial', 'enderecos_do_estoque');
    $de = S::local();
    $p = S::produtoComSaldo($de, 100);
    EstoqueFixture::setStock($p, 0, $this->local, 0);
    foreach ([[$de, 70], [$this->local, 50]] as [$l, $max]) {
        Painel::gravar($this, 'planejamento/limites', ['produto' => $p->variationId(), 'local' => $l, 'minimo' => 10, 'ponto' => 20, 'maximo' => $max])->assertOk();
    }
    $presa > 0 && cpPrender($p, $de, $presa, S::BIZ, $situacao);
    if ($chega > 0) {
        $compra = DB::table('purchase_lines')->where('id', S::lote($p, $de, $chega))->value('transaction_id');
        DB::table('transactions')->where('id', $compra)->update(['status' => 'ordered']);
    }
    $id = "{$de}-{$this->local}-{$p->variationId()}";
    $linhas = Painel::linhas($this, 'planejamento/entre-filiais');
    expect(isset($linhas[$id]) ? (int) $linhas[$id]['quantidade'] : null)->toBe($cede);
    if ($cede !== null) {
        Painel::agir($this, 'planejamento/entre-filiais', $id, 'transferir', ['quantidade' => $cede + 1])->assertStatus(422);
        Painel::agir($this, 'planejamento/entre-filiais', $id, 'transferir', ['quantidade' => $cede])->assertOk();
    }
})->with([
    'nada preso: 100 − 70' => [0, 0, 30],
    '20 bloqueadas: 80 − 70' => [20, 0, 10],
    '20 em inspeção: também só 80 podem sair' => [20, 0, 10, 'inspecao'],
    '40 bloqueadas: 60 não chega a 70' => [40, 0, null],
    '40 bloqueadas e 40 a chegar: o que vem não sai hoje' => [40, 40, null],
]);

it('UC-SUPRI-70 · a previsão de venda pede também o que está bloqueado', function () {
    Painel::ligar('previsao_de_venda', 'enderecos_do_estoque');
    $p = S::produtoComSaldo($this->local, 20);
    for ($s = 1; $s <= 15; $s++) {
        F::venda($p, $this->local, 14, now()->startOfWeek()->subWeeks($s)->addDays(2));
    }
    cpPrender($p, $this->local, 5);
    // 2 por dia × 30 dias − 15 livres = 45.
    expect(Painel::linhas($this, 'planejamento/previsao')["{$this->local}-{$p->variationId()}"])->toMatchArray(['previsto' => 15, 'pedir' => 45]);
});

it('UC-SUPRI-70 · a mesma peça não é descontada duas vezes, e o desconto nunca passa do saldo', function () {
    Painel::ligar('enderecos_do_estoque');
    $reservar = fn (EstoqueProduto $p, float $q) => DB::table('stock_reservations')->insert(['business_id' => S::BIZ, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'location_id' => $this->local, 'qty_reserved' => $q, 'status' => 'active']);

    // A reserva sai do que está livre: 10 − 4 bloqueadas − 3 reservadas.
    $a = S::produtoComSaldo($this->local, 10);
    cpPrender($a, $this->local, 4);
    $reservar($a, 3);
    expect(cpPrevisto($a, $this->local))->toBe(3.0);

    // Reserva maior do que o livre: há 2 para entregar 5, faltam 3.
    $b = S::produtoComSaldo($this->local, 10);
    cpPrender($b, $this->local, 8);
    $reservar($b, 5);
    expect(app(PlanoDeEstoque::class)->calcular(S::BIZ, [$this->local])["{$this->local}-{$b->variationId()}"])->toMatchObject(['bloqueada' => 8.0, 'previsto' => -3.0, 'falta' => 3.0]);

    // O endereço ainda guarda 12, mas a perda deixou o saldo em 10: o livre para no zero.
    $c = S::produtoComSaldo($this->local, 10);
    cpPrender($c, $this->local, 12);
    expect(cpPrevisto($c, $this->local))->toBe(0.0);

    // As 4 que chegaram hoje sem conferência são as mesmas 4 do endereço de inspeção: só 6 saem agora, mas as 10 são nossas.
    $d = S::produtoComSaldo($this->local, 6);
    S::lote($d, $this->local, 4, 10, [], 0);
    EstoqueFixture::setStock($d, 0, $this->local, 10);
    cpPrender($d, $this->local, 4, S::BIZ, 'inspecao');
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'bloquear_ate_conferir', (int) now()->format('Ymd'));
    expect(cpPrevisto($d, $this->local))->toBe(10.0)->and(app(MercadoriaPresa::class)->livre(S::BIZ, $this->local, $d->variationId()))->toBe(6.0);
});

it('UC-SUPRI-70 · o que só espera não é comprado de novo, mas a filial cede só sobre o que pode sair', function (string $espera) {
    Painel::ligar('plano_de_compra_e_producao', 'reposicao_entre_filiais', 'limites_por_filial');
    $outra = S::local();
    $p = F::alerta(S::produtoComSaldo($this->local, 6), 8);
    S::lote($p, $this->local, 4, 10, [], 0);
    EstoqueFixture::setStock($p, 0, $this->local, 10);
    EstoqueFixture::setStock($p, 0, $outra, 0);
    match ($espera) {
        'conferência' => app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'bloquear_ate_conferir', (int) now()->format('Ymd')),
        'inspeção' => [Painel::ligar('enderecos_do_estoque'), cpPrender($p, $this->local, 4, S::BIZ, 'inspecao')],
        'terceiro' => [Painel::ligar('material_com_terceiro'), DB::table('estoque_com_terceiros')->insert(['business_id' => S::BIZ, 'contact_id' => S::fornecedor(), 'location_id' => $this->local, 'variation_id' => $p->variationId(), 'quantidade' => 5, 'voltou' => 1,
            'saiu_em' => now()->toDateString(), 'created_by' => $this->quem->id, 'created_at' => now(), 'updated_at' => now()])],
    };
    $plano = app(PlanoDeEstoque::class)->calcular(S::BIZ, null);
    // Para comprar, 10 passam do mínimo de 8. A trava da saída só libera 6.
    expect($plano["{$this->local}-{$p->variationId()}"])->toMatchObject(['saldo' => 10.0, 'presa' => 4.0, 'bloqueada' => 0.0, 'previsto' => 10.0, 'falta' => 0.0])
        ->and(app(MercadoriaPresa::class)->livre(S::BIZ, $this->local, $p->variationId()))->toBe(6.0)
        ->and(Painel::linhas($this, 'planejamento/plano'))->not->toHaveKey("{$this->local}-{$p->variationId()}");

    // A outra filial precisa de 8 e esta guarda 1: cede 6 − 1 = 5, não os 8 que o saldo de 10 daria.
    foreach ([[$this->local, 1], [$outra, 8]] as [$l, $q]) {
        Painel::gravar($this, 'planejamento/limites', ['produto' => $p->variationId(), 'local' => $l, 'minimo' => $q, 'ponto' => $q, 'maximo' => $q])->assertOk();
    }
    expect(Painel::linhas($this, 'planejamento/entre-filiais')["{$this->local}-{$outra}-{$p->variationId()}"])->toMatchArray(['falta' => 8, 'quantidade' => 5]);
})->with(['conferência', 'inspeção', 'terceiro']);

it('UC-SUPRI-70 · o bloqueio de uma empresa não entra na conta da outra', function () {
    $regras = app(RegrasDeSuprimentos::class);
    $regras->definir(S::VIZINHA, 'enderecos_do_estoque', true);
    $nosso = S::produtoComSaldo($this->local, 10);
    $la = S::local(S::VIZINHA);
    $deles = S::produtoComSaldo($la, 10, 10, S::VIZINHA);
    cpPrender($deles, $la, 4, S::VIZINHA);
    cpPrender($nosso, $this->local, 4); // só a vizinha ligou a regra
    expect(cpPrevisto($nosso, $this->local))->toBe(10.0)->and(cpPrevisto($deles, $la, S::VIZINHA))->toBe(6.0);

    // As duas ligadas, e um registro da vizinha apontando para a nossa filial e o nosso produto: não conta.
    Painel::ligar('enderecos_do_estoque');
    cpPrender($nosso, $this->local, 5, S::VIZINHA);
    expect(cpPrevisto($nosso, $this->local))->toBe(6.0)->and(cpPrevisto($deles, $la, S::VIZINHA))->toBe(6.0);
});
