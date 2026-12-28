<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Compras\Services\NecessidadeDeCompra;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Aviso de estoque baixo pela grade (chave `alerta_por_tamanho`).
 *
 * CONTA À MÃO: alerta 5. Camiseta "furada" com P = 0 e M = 20: a soma é 20 e não avisava. "Cheia" com P = 9 e M = 20:
 * nunca avisa. "Baixa" com P = 1 e M = 2 (soma 3): avisa nas duas regras. Simples com 2 avisa e com 9 não.
 * O tamanho excluído do cadastro não conta.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-ALE-A-'.uniqid());
    $this->outra = EstoqueFixture::locationId($this->biz, '-ALE-B-'.uniqid());
    $this->grade = function (int $biz, int $loja, float $p, float $m): object {
        $g = EstoqueFixture::variableProduct($biz, 2);
        DB::table('products')->where('id', $g->productId)->update(['alert_quantity' => 5]);
        DB::table('variations')->where('id', $g->variations[0]['variation_id'])->update(['name' => 'P']);
        DB::table('variations')->where('id', $g->variations[1]['variation_id'])->update(['name' => 'M']);
        EstoqueFixture::setStock($g, 0, $loja, $p);
        EstoqueFixture::setStock($g, 1, $loja, $m);

        return $g;
    };
    $this->simples = function (float $saldo): object {
        $s = EstoqueFixture::singleProduct($this->biz);
        DB::table('products')->where('id', $s->productId)->update(['alert_quantity' => 5]);
        EstoqueFixture::setStock($s, 0, $this->loja, $saldo);

        return $s;
    };
    $this->furada = ($this->grade)($this->biz, $this->loja, 0, 20);
    $this->cheia = ($this->grade)($this->biz, $this->loja, 9, 20);
    $this->baixa = ($this->grade)($this->biz, $this->loja, 1, 2);
    $this->simplesBaixo = ($this->simples)(2);
    $this->simplesCheio = ($this->simples)(9);
    $this->gerente = $this->usuarioComPermissoes(['product.view', 'access_all_locations'], $this->empresa);

    $this->prop = function (string $prop, string $query = '') {
        Lojas::entrar($this, $this->gerente);

        return $this->get('/products'.$query, ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'Produto/Index', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Partial-Data' => $prop])->assertOk()->json('props.'.$prop);
    };
    /** Os produtos do cenário que o filtro "Abaixo do alerta" devolve; confere o indicador e as marcas no caminho. */
    $this->avisados = function (): array {
        $lista = ($this->prop)('lista', '?abaixo_do_alerta=1&per_page=-1');
        expect(($this->prop)('kpis')['abaixo_do_alerta'])->toBe($lista['total'], 'o indicador é o número de linhas do filtro');
        expect(array_filter($lista['data'], fn ($l) => $l['abaixo_do_alerta'] !== true))->toBe([]);
        $marcados = collect(($this->prop)('lista', '?per_page=-1')['data'])->where('abaixo_do_alerta', true)->pluck('id')->sort()->values()->all();
        expect(collect($lista['data'])->pluck('id')->sort()->values()->all())->toBe($marcados, 'a marca da linha é a mesma regra do filtro');

        return array_values(array_intersect([$this->furada->productId, $this->cheia->productId, $this->baixa->productId, $this->simplesBaixo->productId,
            $this->simplesCheio->productId], $marcados));
    };
});

it('UC-VLOJ-34 · chave desligada soma os tamanhos, como antes; ligada avisa do P zerado e diz qual é', function () {
    expect(($this->avisados)())->toBe([$this->baixa->productId, $this->simplesBaixo->productId]);
    $linha = fn () => collect(($this->prop)('lista', '?per_page=-1')['data'])->firstWhere('id', $this->furada->productId);
    expect($linha())->not->toHaveKey('tamanhos_no_alerta');

    app(RegrasDaLoja::class)->definir($this->biz, 'alerta_por_tamanho', true);

    expect(($this->avisados)())->toBe([$this->furada->productId, $this->baixa->productId, $this->simplesBaixo->productId]);
    expect(array_map(fn ($v) => [$v['nome'], (float) $v['saldo']], $linha()['tamanhos_no_alerta']))->toBe([['Var 1 - P', 0.0]]);
    expect((float) $linha()['estoque'])->toBe(20.0, 'a coluna Estoque segue sendo a soma');
});

it('UC-VLOJ-34 · tamanho excluído não avisa; o saldo é o das lojas do usuário; a empresa 99 não entra', function () {
    app(RegrasDaLoja::class)->definir($this->biz, 'alerta_por_tamanho', true);
    DB::table('variations')->where('id', $this->furada->variations[0]['variation_id'])->update(['deleted_at' => now()]);
    EstoqueFixture::setStock($this->cheia, 0, $this->outra, 0);
    expect(($this->avisados)())->toBe([$this->baixa->productId, $this->simplesBaixo->productId]);

    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $alheia = ($this->grade)($vizinha, EstoqueFixture::locationId($vizinha, '-ALE-X'), 0, 20);
    expect(array_column(($this->prop)('lista', '?abaixo_do_alerta=1&per_page=-1')['data'], 'id'))->not->toContain($alheia->productId);

    // Quem só tem a outra loja, onde a "cheia" tem P = 0 e nenhuma M: avisa dos dois.
    DB::table('product_locations')->insert(['product_id' => $this->cheia->productId, 'location_id' => $this->outra]);
    $this->gerente = Lojas::daLoja($this->usuarioComPermissoes(['product.view'], $this->empresa), [$this->outra]);
    $daOutra = collect(($this->prop)('lista', '?abaixo_do_alerta=1&per_page=-1')['data'])->firstWhere('id', $this->cheia->productId);
    expect(array_column($daOutra['tamanhos_no_alerta'], 'nome'))->toBe(['Var 1 - P', 'Var 2 - M']);
});

it('UC-VLOJ-35 · a necessidade de compra diz o tamanho que falta', function () {
    $nome = DB::table('products')->where('id', $this->furada->productId)->value('name');
    $linhas = collect(app(NecessidadeDeCompra::class)->listar($this->biz));

    $daFurada = $linhas->where('product_id', $this->furada->productId)->values()->all();   // P: 5 − 0 = 5; M: 20 cobre o alerta
    expect(array_map(fn ($l) => [$l['nome'], $l['necessidade']], $daFurada))->toBe([[$nome.' · P', '5.0000']]);
    $simples = $linhas->firstWhere('product_id', $this->simplesBaixo->productId);
    expect($simples['nome'])->toBe(DB::table('products')->where('id', $this->simplesBaixo->productId)->value('name'), 'produto sem grade fica como era');
});
