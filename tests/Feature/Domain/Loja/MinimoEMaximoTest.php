<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Mínimo e máximo por loja, tamanho e cor, e a reposição sugerida (chave `minimo_maximo`), pelas rotas das telas.
 *
 * CONTA À MÃO (saldo · mínimo/máximo)
 *              loja A        loja B        centro
 *   M/Preto    5 · 1/4       2 · 2/6       3 · sem regra
 *   P/Preto    1 · 2/5       0 · sem       0 · sem regra
 *   B está no mínimo: falta 6 − 2 = 4 M. A está abaixo: falta 5 − 1 = 4 P. A tem 5 − 4 = 1 M de sobra; o centro, 3 M.
 *   da loja com sobra   3 M do centro + 1 M de A para B · comprar 4 P para A
 *   do centro           3 M do centro para B · comprar 1 M para B e 4 P para A
 *   comprar             4 M para B e 4 P para A
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    foreach (['a' => 'A', 'b' => 'B', 'centro' => 'CENTRO'] as $k => $nome) {
        $this->{$k} = EstoqueFixture::locationId($this->biz, "-MIN-{$nome}-".uniqid());
    }
    $this->gerente = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.view', 'purchase.update', 'purchase_requisition.create'], $empresa);
    $this->peca = Colecao::peca($this->biz, 'Polo MIN '.uniqid(), null, ['M/Preto', 'P/Preto']);
    [$this->m, $this->p] = array_column($this->peca->variations, 'variation_id');
    foreach ([[0, $this->a, 5], [0, $this->b, 2], [0, $this->centro, 3], [1, $this->a, 1]] as [$i, $loja, $qtd]) {
        Colecao::receber($this->peca, $i, $loja, $qtd);
    }
    Colecao::ligar($this->biz, ['minimo_maximo']);
    $this->celula = fn (int $loja, int $v, ?float $min, ?float $max) => ['location_id' => $loja, 'variation_id' => $v, 'minimo' => $min, 'maximo' => $max];
    $this->gravar = fn (array ...$celulas) => $this->postJson('/loja/minimo-maximo', ['celulas' => $celulas]);
    $this->definir = function (): void {
        Lojas::entrar($this, $this->gerente);
        ($this->gravar)(($this->celula)($this->a, $this->m, 1, 4), ($this->celula)($this->b, $this->m, 2, 6), ($this->celula)($this->a, $this->p, 2, 5))->assertOk()->assertJson(['gravadas' => 3]);
    };
    // [transferências, compras] como "origem>destino:variação" => quantidade.
    $this->repor = function (string $de = 'sobra'): array {
        $r = Colecao::props($this, "/loja/minimo-maximo?de={$de}", 'Loja/MinimoMaximo/Index', 'reposicao')['reposicao'];
        $this->ultima = $r;
        $t = $c = [];
        foreach ($r['transferencias'] as $x) {
            foreach ($x['linhas'] as $l) {
                $t["{$x['origem']['id']}>{$x['destino']['id']}:{$l['grade']}"] = (float) $l['quantidade'];
            }
        }
        foreach ($r['compras'] as $x) {
            foreach ($x['linhas'] as $l) {
                $c["{$x['loja']['id']}:{$l['grade']}"] = (float) $l['quantidade'];
            }
        }

        return [$t, $c];
    };
});

it('UC-VLOJ-175 · define mínimo e máximo por loja e tamanho, em grade; recusa o que não faz sentido e o que é de outra empresa', function () {
    ($this->definir)();
    $tela = Colecao::props($this, "/loja/minimo-maximo?aba=definir&busca=Polo+MIN&produto={$this->peca->productId}", 'Loja/MinimoMaximo/Index');
    expect(collect($tela['produtos'])->firstWhere('id', $this->peca->productId)['definidos'])->toBe(3);
    $linhas = collect($tela['grade']['linhas'])->keyBy('grade');
    expect($linhas->keys()->all())->toBe(['P/Preto', 'M/Preto']);
    expect($linhas['M/Preto']['lojas'][$this->b])->toEqual(['minimo' => 2, 'maximo' => 6, 'saldo' => 2, 'vendeu' => 0])
        ->and($linhas['P/Preto']['lojas'][$this->b]['minimo'])->toBeNull();

    // Mudar grava por cima; vazio apaga só aquela loja.
    ($this->gravar)(($this->celula)($this->b, $this->m, 0, 3), ($this->celula)($this->a, $this->m, null, null))->assertOk();
    $regras = DB::table('loja_minimo_maximo')->where('business_id', $this->biz)->where('product_id', $this->peca->productId)->orderBy('id')->get(['location_id', 'variation_id', 'minimo', 'maximo']);
    expect($regras->map(fn ($r) => [(int) $r->location_id, (int) $r->variation_id, (float) $r->minimo, (float) $r->maximo])->all())
        ->toBe([[$this->b, $this->m, 0.0, 3.0], [$this->a, $this->p, 2.0, 5.0]]);

    $alheia = Colecao::peca((int) $this->vizinha->id, 'Polo da 99', null, ['M/Preto', 'P/Preto'])->variations[0]['variation_id'];
    $lojaAlheia = EstoqueFixture::locationId((int) $this->vizinha->id, '-MIN-V');
    foreach ([[$this->b, $this->m, 5, 4], [$this->b, $this->m, 5, null], [$this->b, $this->m, null, 5], [$this->b, $this->m, 0, 0], [$this->b, $this->m, -1, 4],
        [$this->b, $alheia, 1, 2], [$lojaAlheia, $this->m, 1, 2]] as $ruim) {
        // Tudo ou nada: a célula boa do mesmo pedido também não entra.
        ($this->gravar)(($this->celula)($this->centro, $this->m, 1, 9), ($this->celula)(...$ruim))->assertStatus(422);
    }
    expect(DB::table('loja_minimo_maximo')->where('business_id', $this->biz)->where('product_id', $this->peca->productId)->count())->toBe(2)
        ->and(DB::table('loja_minimo_maximo')->where('variation_id', $alheia)->exists())->toBeFalse();
});

it('UC-VLOJ-176 · completa até o máximo quando está no mínimo ou abaixo, da loja com sobra, do centro ou comprando', function () {
    ($this->definir)();
    expect(($this->repor)())->toEqual([["{$this->centro}>{$this->b}:M/Preto" => 3.0, "{$this->a}>{$this->b}:M/Preto" => 1.0], ["{$this->a}:P/Preto" => 4.0]]);
    expect(($this->repor)((string) $this->centro))->toEqual([["{$this->centro}>{$this->b}:M/Preto" => 3.0], ["{$this->b}:M/Preto" => 1.0, "{$this->a}:P/Preto" => 4.0]]);
    expect(($this->repor)('comprar'))->toEqual([[], ["{$this->b}:M/Preto" => 4.0, "{$this->a}:P/Preto" => 4.0]]);

    // Uma peça acima do mínimo: não repõe.
    Colecao::receber($this->peca, 0, $this->b, 1);
    expect(($this->repor)())->toEqual([[], ["{$this->a}:P/Preto" => 4.0]]);
});

it('UC-VLOJ-177 · gera a transferência pendente e a requisição de compra; o que já vem não é pedido de novo', function () {
    ($this->definir)();
    ($this->repor)();
    $ids = [];
    foreach ($this->ultima['transferencias'] as $t) {
        $ref = $this->postJson('/stock-transfers', Colecao::corpoDaTransferencia($t))->assertOk()->json('ref_no');
        $ids[] = (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell_transfer')->where('ref_no', $ref)->value('id');
    }
    $compra = $this->ultima['compras'][0];
    $ref = $this->postJson('/purchase-requisition', ['location_id' => $compra['loja']['id'], 'delivery_date' => '',
        'purchases' => array_map(fn ($l) => ['product_id' => $l['product_id'], 'variation_id' => $l['variation_id'], 'quantity' => (string) $l['quantidade']], $compra['linhas'])])
        ->assertOk()->assertJson(['success' => 1])->json('ref_no');
    $requisicao = DB::table('transactions as t')->join('purchase_lines as l', 'l.transaction_id', '=', 't.id')->where('t.business_id', $this->biz)
        ->where('t.type', 'purchase_requisition')->where('t.ref_no', $ref)->get(['t.location_id', 't.status', 'l.variation_id', 'l.quantity']);
    expect($requisicao->map(fn ($r) => [(int) $r->location_id, $r->status, (int) $r->variation_id, (float) $r->quantity])->all())->toBe([[$this->a, 'ordered', $this->p, 4.0]]);

    // Nada mudou de lugar, e a mesma reposição não aparece outra vez.
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->b))->toBe(2.0)->and(($this->repor)())->toBe([[], []])->and(($this->repor)('comprar'))->toBe([[], []]);

    foreach ($ids as $id) {
        $this->postJson("/stock-transfers/update-status/{$id}", ['status' => 'completed'])->assertOk()->assertJson(['success' => 1]);
    }
    // Segundo caminho: B chegou ao máximo (2 + 3 + 1 = 6), A ficou no máximo dela (4) e a rede tem as mesmas 10 M.
    expect(array_map(fn ($l) => EstoqueFixture::currentStock($this->peca, 0, $l), [$this->a, $this->b, $this->centro]))->toBe([4.0, 6.0, 0.0]);
});

it('UC-VLOJ-178 · só com a chave e a permissão; cada um mexe só nas suas lojas; a vizinha não vê nada daqui', function () {
    ($this->definir)();
    $doB = Lojas::daLoja($this->usuarioComPermissoes(['purchase.create'], $this->seededTenant()), [$this->b]);
    Lojas::entrar($this, $doB);
    expect(($this->repor)())->toEqual([[], ["{$this->b}:M/Preto" => 4.0]]);
    expect(array_column(Colecao::props($this, '/loja/minimo-maximo', 'Loja/MinimoMaximo/Index')['lojas'], 'id'))->toBe([$this->b]);
    ($this->gravar)(($this->celula)($this->a, $this->m, 1, 2))->assertStatus(422);

    Colecao::ligar((int) $this->vizinha->id, ['minimo_maximo']);
    Lojas::entrar($this, $this->usuarioComPermissoes(['purchase.create', 'access_all_locations'], $this->vizinha));
    expect(($this->repor)())->toBe([[], []]);
    expect(Colecao::props($this, "/loja/minimo-maximo?aba=definir&produto={$this->peca->productId}", 'Loja/MinimoMaximo/Index')['grade'])->toBeNull();

    Lojas::entrar($this, $this->usuarioComPermissoes(['purchase.view'], $this->seededTenant()));
    $this->get('/loja/minimo-maximo')->assertForbidden();
    Colecao::ligar($this->biz, ['minimo_maximo'], false);
    Lojas::entrar($this, $this->gerente);
    $this->get('/loja/minimo-maximo')->assertNotFound();
    ($this->gravar)(($this->celula)($this->b, $this->m, 1, 2))->assertNotFound();
});

it('UC-EST-95 · quem não vê o custo recebe a reposição sem ele, e a transferência nasce com o do servidor', function () {
    ($this->definir)();
    app(App\Services\Suprimentos\RegrasDeSuprimentos::class)->definir($this->biz, 'custo_so_para_quem_ve', true);
    ($this->repor)();
    $t = $this->ultima['transferencias'][0];
    expect(collect([...$this->ultima['transferencias'], ...$this->ultima['compras']])->pluck('linhas')->flatten(1)->pluck('custo')->unique()->values()->all())->toBe([null]);
    $ref = $this->postJson('/stock-transfers', Colecao::corpoDaTransferencia($t))->assertOk()->json('ref_no');
    expect((float) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell_transfer')->where('ref_no', $ref)->value('final_total'))->toBe(array_sum(array_column($t['linhas'], 'quantidade')) * 10.0);
});
