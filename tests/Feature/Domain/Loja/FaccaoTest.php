<?php

declare(strict_types=1);
// Cobre UC-VLOJ-572 a 576 (caso G21: grade inteira, tecido na facção, retorno com perda e mão de obra a pagar).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * CONTA À MÃO: malha a 10,00 o metro, 40 m em casa; facção cobra 8,00 por peça boa.
 *   ordem: 10 M (1,5 m = 15 m) e 5 GG (2 m = 10 m). Mandou: malha 40 − 25 = 15; 250,00 de tecido com ela.
 *   1º retorno: 6 M boas → 15,00 + 8,00 = 23,00 cada; 48,00 a pagar. Com ela: 4 M × 1,5 + 10 = 16 m.
 *   2º retorno: 3 M boas e 1 perdida, 5 GG → M: (3 + 1) × 15,00 ÷ 3 + 8,00 = 28,00; GG: 20,00 + 8,00 = 28,00; 64,00 a pagar.
 *   Segundo caminho: 6 × 23 + 3 × 28 + 5 × 28 = 362,00 = 250,00 de tecido + 112,00 de facção (14 boas × 8,00).
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    app(RegrasDaLoja::class)->definir($this->biz, 'faccao', true);
    $this->oficina = EstoqueFixture::locationId($this->biz, '-FAC-'.uniqid());
    $this->costura = Lojas::daLoja($this->usuarioComPermissoes(['manufacturing.access_production', 'view_purchase_price'], $this->empresa), [$this->oficina]);
    Lojas::entrar($this, $this->costura);
    $this->malha = EstoqueFixture::singleProduct($this->biz);
    DB::table('variations')->where('id', $this->malha->variationId())->update(['default_purchase_price' => 10, 'dpp_inc_tax' => 10]);
    $this->lote = Colecao::receber($this->malha, 0, $this->oficina, 40);
    $this->camiseta = Colecao::peca($this->biz, 'Camiseta FAC '.uniqid(), null, ['M', 'GG', 'XG']);
    [$this->m, $this->gg, $this->xg] = array_column($this->camiseta->variations, 'variation_id');
    foreach ([$this->m => 1.5, $this->gg => 2.0] as $v => $metros) {
        $r = DB::table('mfg_recipes')->insertGetId(['product_id' => $this->camiseta->productId, 'variation_id' => $v, 'total_quantity' => 1, 'final_price' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('mfg_recipe_ingredients')->insert(['mfg_recipe_id' => $r, 'variation_id' => $this->malha->variationId(), 'quantity' => $metros, 'created_at' => now(), 'updated_at' => now()]);
    }
    $this->faccao = Lojas::contato($this->biz, (int) $this->costura->id, 'supplier');
    $this->criar = fn (array $qtd) => $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/faccao', ['location_id' => $this->oficina, 'contact_id' => $this->faccao, 'product_id' => $this->camiseta->productId,
        'grade' => array_map(fn (int $v, int $q) => ['variation_id' => $v, 'quantidade' => $q, 'mao_de_obra' => 8], array_keys($qtd), $qtd)]);
    $this->abrir = fn (): int => (int) ($this->criar)([$this->m => 10, $this->gg => 5, $this->xg => 0])->assertOk()->json('id');
    $this->itens = fn (int $o) => DB::table('loja_faccao_itens')->where('ordem_id', $o)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
    /** @param array<int, array{int, int}> $pecas item => [boas, perdidas] */
    $this->voltar = fn (int $o, array $pecas, ?string $chave = null) => $this->postJson("/loja/faccao/{$o}/retorno", ['chave' => $chave ?? uniqid('r', true), 'vencimento' => '2027-01-10',
        'pecas' => array_map(fn (int $i, array $p) => ['item_id' => $i, 'boas' => $p[0], 'perdidas' => $p[1]], array_keys($pecas), $pecas)]);
    $this->saldos = fn () => [EstoqueFixture::currentStock($this->camiseta, 0, $this->oficina), EstoqueFixture::currentStock($this->camiseta, 1, $this->oficina), EstoqueFixture::currentStock($this->malha, 0, $this->oficina)];
    $this->contas = fn () => DB::table('transactions')->where('business_id', $this->biz)->where('sub_type', 'mao_de_obra_faccao')->where('contact_id', $this->faccao)->orderBy('id')->get();
    $this->tela = function (int $o): array {
        $p = [];
        $this->get("/loja/faccao?ver={$o}")->assertOk()->assertInertia(function ($x) use (&$p) {
            $p = $x->component('Loja/Faccao/Index')->toArray()['props'];
        });

        return $p;
    };
});

it('UC-VLOJ-572 · a ordem leva a grade inteira, em rascunho não mexe no estoque, e mandar para a facção tira o tecido do saldo e do lote', function () {
    $o = ($this->abrir)();
    expect(($this->saldos)())->toBe([0.0, 0.0, 40.0])->and((float) ($this->tela)($o)['aberta']['materiais'][0]['quantidade'])->toBe(25.0);
    $this->postJson("/loja/faccao/{$o}/enviar")->assertOk();
    $this->postJson("/loja/faccao/{$o}/enviar")->assertStatus(422); // clique duplo não tira duas vezes
    $mat = ($this->tela)($o)['aberta']['materiais'][0];
    expect(($this->saldos)())->toBe([0.0, 0.0, 15.0])->and([(float) $mat['com_a_faccao'], (float) $mat['custo']])->toBe([25.0, 250.0])
        ->and((float) DB::table('purchase_lines')->where('id', $this->lote)->value('mfg_quantity_used'))->toBe(25.0);

    ($this->criar)([$this->xg => 3])->assertStatus(422)->assertJsonPath('message', 'O tamanho XG não tem ficha técnica. Cadastre em Fabricação › Receitas.');
    $grande = (int) ($this->criar)([$this->gg => 8])->json('id'); // pede 16 m e só há 15
    $this->postJson("/loja/faccao/{$grande}/enviar")->assertStatus(422);
    expect(($this->saldos)()[2])->toBe(15.0);
});

it('UC-VLOJ-573 · o retorno parcial com perda dá entrada só nas boas, com o tecido da perdida no custo delas', function () {
    $o = ($this->abrir)();
    $this->postJson("/loja/faccao/{$o}/enviar")->assertOk();
    [$m, $gg] = ($this->itens)($o);
    ($this->voltar)($o, [$m => [6, 0]])->assertOk()->assertJsonPath('encerrada', false);
    expect(($this->saldos)())->toBe([6.0, 0.0, 15.0])->and((float) ($this->tela)($o)['aberta']['materiais'][0]['com_a_faccao'])->toBe(16.0);
    ($this->voltar)($o, [$m => [5, 0]])->assertStatus(422)->assertJsonPath('message', 'Tamanho M: só 4 ainda com a facção.');
    ($this->voltar)($o, [$m => [3, 1], $gg => [5, 0]])->assertOk()->assertJsonPath('encerrada', true);
    expect(($this->saldos)())->toBe([9.0, 5.0, 15.0]);
    $linhas = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.type', 'production_purchase')->where('t.location_id', $this->oficina)->orderBy('l.id')->get(['l.quantity', 'l.purchase_price_inc_tax']);
    expect($linhas->map(fn ($l) => [(float) $l->quantity, (float) $l->purchase_price_inc_tax])->all())->toBe([[6.0, 23.0], [3.0, 28.0], [5.0, 28.0]])
        ->and(round((float) $linhas->sum(fn ($l) => $l->quantity * $l->purchase_price_inc_tax), 2))->toBe(362.0);
});

it('UC-VLOJ-574 · a mão de obra vira uma conta a pagar por retorno, só das peças boas, e o reenvio não repete nada', function () {
    $o = ($this->abrir)();
    $this->postJson("/loja/faccao/{$o}/enviar")->assertOk();
    [$m, $gg] = ($this->itens)($o);
    ($this->voltar)($o, [$m => [6, 0]], 'volta-1-'.$o)->assertOk()->assertJsonPath('valor', 48.0);
    ($this->voltar)($o, [$m => [6, 0]], 'volta-1-'.$o)->assertOk()->assertJsonPath('valor', 48.0);
    ($this->voltar)($o, [$m => [3, 1], $gg => [5, 0]])->assertOk()->assertJsonPath('valor', 64.0);
    $contas = ($this->contas)();
    expect($contas->map(fn ($c) => [(float) $c->final_total, $c->payment_status, substr((string) $c->due_date, 0, 10)])->all())->toBe([[48.0, 'due', '2027-01-10'], [64.0, 'due', '2027-01-10']])
        ->and(($this->saldos)())->toBe([9.0, 5.0, 15.0])
        ->and(DB::table('purchase_lines')->whereIn('transaction_id', $contas->pluck('id'))->count())->toBe(0);
    // No Financeiro, um título a pagar por conta, no mesmo valor.
    $titulos = DB::table('fin_titulos')->where('business_id', $this->biz)->whereIn('origem_id', $contas->pluck('id'))->where('origem', 'compra')->pluck('valor_total')->map(fn ($v) => (float) $v)->all();
    expect($titulos)->toBe([48.0, 64.0]);
    // O custo da peça já leva a mão de obra: a Fabricação não soma de novo no resultado.
    expect((float) DB::table('transactions')->where('type', 'production_purchase')->where('location_id', $this->oficina)->sum('mfg_production_cost'))->toBe(0.0);
});

it('UC-VLOJ-575 · corte que gastou mais que a ficha, tudo perdido num retorno, e desistir com o tecido voltando para o lote', function () {
    $o = (int) ($this->criar)([$this->m => 4])->json('id');
    // A ficha pede 6 m; o corte gastou 8: 80,00 ÷ 4 = 20,00 de tecido por peça.
    $this->postJson("/loja/faccao/{$o}/enviar", ['materiais' => [['variation_id' => $this->malha->variationId(), 'quantidade' => 8]]])->assertOk();
    [$m] = ($this->itens)($o);
    ($this->voltar)($o, [$m => [0, 2]])->assertOk()->assertJsonPath('valor', 0.0);
    ($this->voltar)($o, [$m => [2, 0]])->assertOk();
    // As 2 boas carregam o tecido das 4: 80,00 ÷ 2 + 8,00 = 48,00.
    expect((float) DB::table('purchase_lines')->where('variation_id', $this->m)->value('purchase_price_inc_tax'))->toBe(48.0)->and(($this->contas)())->toHaveCount(1);

    $p = ($this->abrir)();
    $this->postJson("/loja/faccao/{$p}/enviar")->assertOk();
    expect(($this->saldos)()[2])->toBe(7.0);
    $this->postJson("/loja/faccao/{$p}/cancelar")->assertOk();
    expect(($this->saldos)()[2])->toBe(32.0)->and((float) DB::table('purchase_lines')->where('id', $this->lote)->value('mfg_quantity_used'))->toBe(8.0);
    $this->postJson("/loja/faccao/{$o}/cancelar")->assertStatus(422);
});

it('UC-VLOJ-576 · [T0] outra loja e outra empresa não mexem na ordem; com tecido na facção a chave não desliga', function () {
    $o = ($this->abrir)();
    $this->postJson("/loja/faccao/{$o}/enviar")->assertOk();
    [$m] = ($this->itens)($o);
    $vizinha = $this->seededSupportClientTenant();
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'faccao', true);
    foreach ([Lojas::daLoja($this->usuarioComPermissoes(['manufacturing.access_production'], $this->empresa), [EstoqueFixture::locationId($this->biz, '-FAC-X-'.uniqid())]),
        $this->usuarioComPermissoes(['manufacturing.access_production', 'access_all_locations'], $vizinha)] as $alheia) {
        Lojas::entrar($this, $alheia);
        ($this->voltar)($o, [$m => [1, 0]])->assertNotFound();
        $this->postJson("/loja/faccao/{$o}/cancelar")->assertNotFound();
        expect(($this->tela)($o)['aberta'])->toBeNull();
    }
    Lojas::entrar($this, $this->costura);
    expect(fn () => app(RegrasDaLoja::class)->definir($this->biz, 'faccao', false))->toThrow(App\Services\Loja\LojaException::class, 'há 1 ordem na facção');
    $this->postJson("/loja/faccao/{$o}/cancelar")->assertOk();
    app(RegrasDaLoja::class)->definir($this->biz, 'faccao', false);
    $this->get('/loja/faccao')->assertNotFound();
});

it('UC-VLOJ-605 · seis cliques em criar a ordem da facção criam uma; mandar e receber já aguentavam', function () {
    $corpo = ['location_id' => $this->oficina, 'contact_id' => $this->faccao, 'product_id' => $this->camiseta->productId, 'grade' => [['variation_id' => $this->m, 'quantidade' => 2, 'mao_de_obra' => 8]]];
    $ids = array_map(fn () => $this->withHeader('X-Chave-De-Envio', 'clique-faccao')->postJson('/loja/faccao', $corpo)->assertOk()->json('id'), range(1, 6));
    expect(array_unique($ids))->toHaveCount(1);
    $r = array_map(fn () => $this->postJson("/loja/faccao/{$ids[0]}/enviar", [])->status(), range(1, 6));
    expect($r)->toBe([200, 422, 422, 422, 422, 422])->and(($this->saldos)()[2])->toBe(37.0); // 40 m − 2 × 1,5 m
});
