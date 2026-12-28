<?php

declare(strict_types=1);

use App\Services\Loja\PedidoDoTerminal;
use App\Services\Loja\RegrasDaLoja;
use App\User;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\CorridaDeCaixas;
use Tests\Support\EstoqueFixture;

/**
 * Terminais, caixas e condicionais no mesmo instante, em processos e conexões MySQL de verdade: ninguém recebe erro 500 pela
 * numeração, e quem cancela o que acabou de ser pago fica sabendo.
 * Sem DatabaseTransactions: o que o teste cria sai em CorridaDeCaixas::limpar().
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Precisa do MySQL com o schema da aplicação.');
    }
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->corrida = new CorridaDeCaixas;
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['allow_overselling' => 0]), 'common_settings' => null]);
    app(RegrasDaLoja::class)->definir($this->biz, 'autoatendimento', true);
    app(RegrasDaLoja::class)->definir($this->biz, 'condicional', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-CORRIDA-'.uniqid());
    $this->caixa = $this->usuarioComPermissoes(['access_all_locations', 'sell.create', 'sell.view', 'sell.payments', 'direct_sell.access', 'direct_sell.view'], $empresa);
    $this->cliente = Lojas::contato($this->biz, (int) $this->caixa->id, 'customer');
    if (! DB::table('contacts')->where('business_id', $this->biz)->where('is_default', 1)->exists()) {
        DB::table('contacts')->insert(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Consumidor final', 'mobile' => '0', 'is_default' => 1, 'contact_id' => 'CF-'.uniqid(), 'created_by' => $this->caixa->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    $this->peca = CaixaDaLoja::peca($this->biz, ['Único'], 20.0, [$this->loja => 100.0]);
    $this->v = (int) $this->peca->variations[0]['variation_id'];
    $this->saldo = fn (): float => EstoqueFixture::currentStock($this->peca, 0, $this->loja);
    $this->preco = (float) DB::table('variations')->where('id', $this->v)->value('sell_price_inc_tax');
    $this->juntos = fn (array $pedidos, ?string $presas): array => $this->corrida->juntos((int) $this->caixa->id, $pedidos, $presas);
    /** Um terminal ligado, com `$qtd` peças já passadas. Devolve o pedido de fechar dele. */
    $this->terminal = function (int $qtd = 1): array {
        $segredo = bin2hex(random_bytes(16));
        $id = (int) DB::table('loja_terminais')->insertGetId(['business_id' => $this->biz, 'location_id' => $this->loja, 'nome' => 'T'.uniqid(), 'token_hash' => hash('sha256', $segredo), 'conferir_a_cada' => 0,
            'minutos' => 20, 'created_by' => $this->caixa->id, 'created_at' => now(), 'updated_at' => now()]);
        $pedido = (int) DB::table('loja_auto_pedidos')->insertGetId(['business_id' => $this->biz, 'terminal_id' => $id, 'location_id' => $this->loja, 'situacao' => 'montando', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('loja_auto_itens')->insert(['business_id' => $this->biz, 'pedido_id' => $pedido, 'variation_id' => $this->v, 'quantidade' => $qtd, 'tirar' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('loja_terminais')->where('id', $id)->update(['pedido_id' => $pedido]);
        $cookie = encrypt(CookieValuePrefix::create('loja_terminal', app('encrypter')->getKey()).$id.'|'.$segredo, false);

        return ['fechar' => ['/loja/autoatendimento/fechar', ['total' => $qtd * $this->preco, 'sacolas' => 0], [], ['loja_terminal' => $cookie]], 'pedido' => $pedido];
    };
    $this->http = function (array $r): array {
        $http = array_column($r, 'http');
        sort($http);

        return $http;
    };
});

afterEach(function () {
    if (isset($this->corrida)) {
        $this->corrida->limpar();
    }
});

it('UC-VLOJ-783 · quatro terminais fecham no mesmo instante: todos ganham código, cada um com o seu número', function (bool $jaHouve) {
    $presas = null;
    if ($jaHouve) {
        ($this->juntos)([($this->terminal)()['fechar']], null);
        $presas = "SELECT id FROM consignacao_remessas WHERE business_id = {$this->biz}";
    }
    $t = [($this->terminal)(), ($this->terminal)(), ($this->terminal)(), ($this->terminal)()];

    $r = ($this->juntos)(array_column($t, 'fechar'), $presas);

    expect(($this->http)($r))->toBe([200, 200, 200, 200], implode(' | ', $this->corrida->respostas));
    $feitos = DB::table('loja_auto_pedidos as p')->join('consignacao_remessas as r', 'r.id', '=', 'p.remessa_id')->whereIn('p.id', array_column($t, 'pedido'))->where('p.situacao', 'aguardando')->get(['p.codigo', 'r.sequencial']);
    expect($feitos->pluck('codigo')->unique())->toHaveCount(4)->and($feitos->pluck('sequencial')->unique())->toHaveCount(4)
        ->and(($this->saldo)())->toBe($jaHouve ? 95.0 : 96.0);
})->with([true, false]);

it('UC-VLOJ-783 · três condicionais saindo no mesmo instante também: três números, estoque certo', function () {
    $saida = fn (): array => ['/vendas/condicionais', ['contact_id' => $this->cliente, 'location_id' => $this->loja, 'devolver_ate' => now()->addDays(3)->toDateString(), 'chave' => uniqid('c-', true),
        'itens' => [['variation_id' => $this->v, 'quantidade' => 2, 'preco_unitario' => 20]]]];
    ($this->juntos)([$saida()], null);

    $r = ($this->juntos)([$saida(), $saida(), $saida()], "SELECT id FROM consignacao_remessas WHERE business_id = {$this->biz}");

    expect(($this->http)($r))->toBe([200, 200, 200], implode(' | ', $this->corrida->respostas))
        ->and(DB::table('consignacao_remessas')->where('business_id', $this->biz)->where('location_id', $this->loja)->pluck('sequencial')->unique())->toHaveCount(4)
        ->and(($this->saldo)())->toBe(92.0);
});

it('UC-VLOJ-783 · duas pessoas fechando a última peça: uma leva, a outra é avisada', function () {
    DB::table('variation_location_details')->where('variation_id', $this->v)->where('location_id', $this->loja)->update(['qty_available' => 1]);
    $r = ($this->juntos)([($this->terminal)()['fechar'], ($this->terminal)()['fechar']], "SELECT id FROM business WHERE id = {$this->biz}");
    expect(($this->http)($r))->toBe([200, 422], implode(' | ', $this->corrida->respostas))->and(($this->saldo)())->toBe(0.0);
});

it('UC-VLOJ-784 · dois caixas recebendo pedidos diferentes, outro terminal fechando e uma venda comum da mesma peça: ninguém recebe erro', function () {
    [$a, $b] = [($this->terminal)(), ($this->terminal)()];
    ($this->juntos)([$a['fechar']], null);
    ($this->juntos)([$b['fechar']], null);
    DB::table('cash_registers')->insert(['business_id' => $this->biz, 'location_id' => $this->loja, 'user_id' => $this->caixa->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    $receber = fn (array $t): array => ["/loja/autoatendimento/painel/pedidos/{$t['pedido']}/receber", ['forma' => 'dinheiro']];

    $comum = ['/pos', Lojas::venda($this->peca, 0, $this->loja, $this->cliente)]; // 1 × 20,00

    $r = ($this->juntos)([$receber($a), $receber($b), ($this->terminal)()['fechar'], $comum], "SELECT id FROM variation_location_details WHERE variation_id = {$this->v}");

    expect(array_slice(array_column($r, 'http'), 0, 3))->toBe([200, 200, 200], implode(' | ', $this->corrida->respostas))
        ->and(DB::table('transactions')->where('type', 'sell')->where('contact_id', $this->cliente)->count())->toBe(1, implode(' | ', $this->corrida->respostas))
        ->and(DB::table('loja_auto_pedidos')->whereIn('id', [$a['pedido'], $b['pedido']])->where('situacao', 'pago')->count())->toBe(2)
        ->and((float) DB::table('transactions')->where('type', 'sell')->where('location_id', $this->loja)->sum('final_total'))->toBe(60.0)
        ->and(($this->saldo)())->toBe(96.0);
});

it('UC-VLOJ-785 · cancelar no mesmo instante em que o caixa recebe responde que já foi pago', function () {
    $t = ($this->terminal)();
    ($this->juntos)([$t['fechar']], null);
    // O recebimento entra logo depois de o cancelar ler o pedido (a 2ª leitura; a 1ª é a da rota) e antes de ele gravar.
    $caixa = User::findOrFail($this->caixa->id);
    $leituras = 0;
    DB::listen(function ($q) use (&$leituras, $t, $caixa) {
        if (str_contains($q->sql, 'from `loja_pedidos`') && ++$leituras === 2) {
            app(PedidoDoTerminal::class)->receber($this->biz, $t['pedido'], 'dinheiro', $caixa);
        }
    });
    CaixaDaLoja::entrar($this, $caixa);
    $r = $this->postJson("/loja/autoatendimento/painel/pedidos/{$t['pedido']}/cancelar", ['motivo' => 'cliente desistiu']);

    expect($leituras)->toBeGreaterThan(1)->and($r->status())->toBe(422)->and($r->json('message'))->toBe('Este pedido já foi pago.')
        ->and(DB::table('loja_auto_pedidos')->where('id', $t['pedido'])->value('situacao'))->toBe('pago')->and(($this->saldo)())->toBe(99.0);
});

it('UC-VLOJ-785 · receber e cancelar juntos, em dois computadores: só um dos dois vale, e o outro é avisado', function () {
    $t = ($this->terminal)();
    ($this->juntos)([$t['fechar']], null);
    $r = ($this->juntos)([["/loja/autoatendimento/painel/pedidos/{$t['pedido']}/receber", ['forma' => 'dinheiro']], ["/loja/autoatendimento/painel/pedidos/{$t['pedido']}/cancelar", ['motivo' => 'desistiu']]],
        "SELECT id FROM loja_auto_pedidos WHERE id = {$t['pedido']}");

    $pago = DB::table('loja_auto_pedidos')->where('id', $t['pedido'])->value('situacao') === 'pago';
    expect(($this->http)($r))->toBe([200, 422], implode(' | ', $this->corrida->respostas))
        ->and($r[$pago ? 1 : 0]['corpo']['message'])->toBe($pago ? 'Este pedido já foi pago.' : 'Este pedido foi cancelado.')
        ->and(($this->saldo)())->toBe($pago ? 99.0 : 100.0);
});
