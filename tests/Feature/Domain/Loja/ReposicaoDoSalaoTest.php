<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Tamanho que está no depósito da loja e não no salão (chave `reposicao_do_salao`, 2 de cada).
 *
 * CONTA À MÃO: a loja tem 5 P e 1 M. Nada exposto: repor 2 P e 1 M (o M só tem 1).
 *   levou 2 P            salão 2 · depósito 3 · repor 0
 *   vendeu 1 P           saldo 4 · salão 1 · depósito 3 · repor 1
 *   vendeu mais 2 P      saldo 2 · salão 0 (não fica negativo) · depósito 2 · repor 2
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    Queue::fake();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-SAL-'.uniqid());
    $this->outra = EstoqueFixture::locationId($this->biz, '-SAL-O-'.uniqid());
    $this->grade = EstoqueFixture::variableProduct($this->biz, 2);
    [$this->p, $this->m] = array_column($this->grade->variations, 'variation_id');
    Lojas::abastecer($this->grade, 0, $this->loja, 5);
    Lojas::abastecer($this->grade, 1, $this->loja, 1);
    app(RegrasDaLoja::class)->definir($this->biz, 'reposicao_do_salao', 2);
    $this->vendedora = Lojas::daLoja($this->usuarioComPermissoes(['sell.create', 'direct_sell.access', 'sell.payments'], $this->empresa), [$this->loja]);
    $this->cliente = Lojas::contato($this->biz, (int) $this->vendedora->id, 'customer');
    Lojas::entrar($this, $this->vendedora);
    /** [saldo, salão, depósito, repor] por variação. */
    $this->ver = function (string $mais = '&todas=1'): array {
        $pecas = [];
        $this->get("/loja/salao?loja={$this->loja}{$mais}")->assertOk()->assertInertia(function ($p) use (&$pecas) {
            $pecas = $p->component('Loja/Salao/Index')->toArray()['props']['pecas'];
        });

        return array_map(fn (array $x) => array_map('floatval', [$x['saldo'], $x['salao'], $x['deposito'], $x['repor']]), array_column($pecas, null, 'variation_id'));
    };
    $this->levar = fn (int $v, float $q, ?int $loja = null) => $this->postJson("/loja/salao/{$v}/levar", ['loja' => $loja ?? $this->loja, 'quantidade' => $q]);
    $this->vender = function (float $q): void {
        $this->post('/pos', Lojas::venda($this->grade, 0, $this->loja, $this->cliente, $q));
        expect(session('status.success'))->toBe(1);
    };
});

it('UC-VLOJ-445 · lista o que falta no salão e tem no depósito; levar e vender atualizam a conta sozinhos, sem mexer no estoque', function () {
    expect(($this->ver)(''))->toBe([$this->p => [5.0, 0.0, 5.0, 2.0], $this->m => [1.0, 0.0, 1.0, 1.0]]);
    ($this->levar)($this->p, 2)->assertOk();
    expect(($this->ver)()[$this->p])->toBe([5.0, 2.0, 3.0, 0.0])->and(array_keys(($this->ver)('')))->toBe([$this->m]);
    ($this->vender)(1);
    expect(($this->ver)()[$this->p])->toBe([4.0, 1.0, 3.0, 1.0]);
    ($this->vender)(2);
    expect(($this->ver)()[$this->p])->toBe([2.0, 0.0, 2.0, 2.0]);
    ($this->levar)($this->p, 2)->assertOk();
    expect(($this->ver)()[$this->p])->toBe([2.0, 2.0, 0.0, 0.0])->and(EstoqueFixture::currentStock($this->grade, 0, $this->loja))->toBe(2.0); // 5 − 3 vendidas
});

it('UC-VLOJ-446 · contar o salão corrige a conta e guarda o ideal da peça; não aceita mais do que a loja tem', function () {
    ($this->levar)($this->p, 6)->assertStatus(422);
    $contar = fn (int $v, float $q, ?int $ideal) => $this->postJson("/loja/salao/{$v}/contar", ['loja' => $this->loja, 'no_salao' => $q, 'ideal' => $ideal]);
    $contar($this->p, 6, null)->assertStatus(422);
    $contar($this->p, 3, 4)->assertOk();
    expect(($this->ver)()[$this->p])->toBe([5.0, 3.0, 2.0, 1.0]);
    $contar($this->m, 0, 0)->assertOk(); // este tamanho não vai para o salão
    expect(array_keys(($this->ver)('')))->toBe([$this->p]);
});

it('UC-VLOJ-447 · [T0] loja e peça de fora são recusadas, e a chave desligada responde 404', function () {
    ($this->levar)($this->p, 1, $this->outra)->assertStatus(422);
    $vizinha = $this->seededSupportClientTenant();
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'reposicao_do_salao', true);
    $lojaVizinha = EstoqueFixture::locationId((int) $vizinha->id, '-SAL-X');
    Lojas::entrar($this, Lojas::daLoja($this->usuarioComPermissoes(['sell.create'], $vizinha), [$lojaVizinha]));
    ($this->levar)($this->p, 1, $lojaVizinha)->assertNotFound();
    ($this->levar)($this->p, 1)->assertStatus(422);
    expect(DB::table('loja_salao')->where('variation_id', $this->p)->exists())->toBeFalse();
    Lojas::entrar($this, $this->vendedora);
    app(RegrasDaLoja::class)->definir($this->biz, 'reposicao_do_salao', false);
    $this->get('/loja/salao')->assertNotFound();
});
