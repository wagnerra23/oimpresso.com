<?php

declare(strict_types=1);
// Cobre UC-VLOJ-468 (contagem rotativa pela curva ABC).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;
use Tests\Support\VendaDaLoja;

/** Vendido na loja: a 800 (80%: A), b 160 (até 96%: B), c 40 (C); d não vendeu e tem saldo (C); e sem saldo e sem venda (fora). */
uses(DatabaseTransactions::class);

it('UC-VLOJ-468 · a lista do dia segue a curva ABC, começa pela mais atrasada e volta quando o prazo da classe vence', function () {
    CaixaDaLoja::semRede();
    $this->travelTo('2026-12-24 10:00:00');
    $empresa = $this->seededTenant();
    $biz = (int) $empresa->id;
    $viz = (int) $this->seededSupportClientTenant()->id;
    $loja = EstoqueFixture::locationId($biz, '-ROT'.uniqid());
    $quem = $this->usuarioComPermissoes(['estoque.contar', 'access_all_locations'], $empresa);
    $regras = app(RegrasDaLoja::class);
    $regras->definir($biz, 'contagem_de_estoque', true);
    CaixaDaLoja::entrar($this, $quem);
    $v = [];
    foreach (['a' => 5.0, 'b' => 5.0, 'c' => 5.0, 'd' => 5.0, 'e' => 0.0] as $k => $saldo) {
        $v[$k] = (int) CaixaDaLoja::peca($biz, ['U'], 80, [$loja => $saldo])->variations[0]['variation_id'];
    }
    CaixaDaLoja::peca($viz, ['U'], 80, [EstoqueFixture::locationId($viz, '-ROT-V') => 5.0]); // [T0] da vizinha
    VendaDaLoja::criar($biz, $loja, '2026-12-01 10:00:00', [[$v['a'], 8, 100], [$v['b'], 2, 80], [$v['c'], 1, 40]], CaixaDaLoja::cliente($biz));
    $contada = function (string $k, int $dias) use ($biz, $loja, $v, $quem) {
        $quando = now()->subDays($dias);
        $id = DB::table('estoque_contagens')->insertGetId(['business_id' => $biz, 'location_id' => $loja, 'status' => 'ajustada', 'aberta_por' => $quem->id, 'aberta_em' => $quando, 'created_at' => $quando, 'updated_at' => $quando]);
        DB::table('estoque_contagem_itens')->insert(['business_id' => $biz, 'contagem_id' => $id, 'product_id' => DB::table('variations')->where('id', $v[$k])->value('product_id'), 'variation_id' => $v[$k], 'qtd_contada' => 5, 'saldo_no_momento' => 5, 'contado_por' => $quem->id, 'contado_em' => $quando, 'created_at' => $quando, 'updated_at' => $quando]);
    };
    $tela = function () use ($loja) {
        return collect($this->get('/estoque/contagens')->assertOk()->viewData('page')['props']['rotativa'] ?? [])->first(fn ($r) => $r['loja']['id'] === $loja);
    };
    expect($tela())->toBeNull(); // chave desligada: a prop nem vai
    $regras->definir($biz, 'contagem_rotativa', true);

    // a há 45 dias (1,5 prazo), b há 60 (em dia), c há 200 (1,1 prazo), d nunca: d, a, c.
    $contada('a', 45);
    $contada('b', 60);
    $contada('c', 200);
    $r = $tela();
    expect($r['itens'])->toBe([$v['d'], $v['a'], $v['c']])
        ->and($r['classes'])->toBe([['classe' => 'A', 'prazo' => 30, 'total' => 1, 'em_dia' => 0, 'para_contar' => 1], ['classe' => 'B', 'prazo' => 90, 'total' => 1, 'em_dia' => 1, 'para_contar' => 0], ['classe' => 'C', 'prazo' => 180, 'total' => 2, 'em_dia' => 0, 'para_contar' => 2]]);

    // Abrir a contagem usa a mesma lista; contada a peça, ela sai de amanhã.
    $id = (int) $this->postJson('/estoque/contagens', ['location_id' => $loja, 'sugestao' => true])->assertOk()->json('contagem.id');
    $c = DB::table('estoque_contagens')->where('id', $id)->first();
    expect(json_decode($c->variacoes_alvo, true))->toBe($r['itens'])->and($c->descricao)->toBe('Contagem rotativa 24/12/2026');
    $sku = DB::table('variations')->where('id', $v['a'])->value('sub_sku');
    $this->postJson("/estoque/contagens/{$id}/leituras", ['codigo' => $sku, 'quantidade' => 5])->assertOk();
    expect($tela()['itens'])->toBe([$v['d'], $v['c']]);
});
