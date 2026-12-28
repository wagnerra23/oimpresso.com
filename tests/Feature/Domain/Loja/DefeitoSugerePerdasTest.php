<?php

declare(strict_types=1);
// Cobre UC-VLOJ-808 (x18: motivo "Defeito de fabricação" sugeria devolver a peça à arara).

use App\Domain\Devolucao\Services\DestinoDaDevolucao;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    $this->loja = new ClienteDaLojaFixture($this);
    $this->biz = $this->loja->biz;
    $this->pessoa = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'direct_sell.access', 'business_settings.access'], $this->loja->empresa);
    $this->loja->como($this->pessoa);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P/Preto'], 50.0, [$this->loja->loc => 10.0]);
    $this->venda = (int) CaixaDaLoja::vender($this, $this->loja->loc, CaixaDaLoja::cliente($this->biz), [CaixaDaLoja::linha($this->peca, 0, 4, 50)], 200, ['cash' => 200]);
    $this->saldo = fn (): float => (float) DB::table('variation_location_details')->where('variation_id', $this->peca->variations[0]['variation_id'])->where('location_id', $this->loja->loc)->value('qty_available');
    $this->motivo = fn (string $url): array => collect($this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])
        ->get($url)->assertOk()->json('props.motivos'))->firstWhere('codigo', 'defeito');
    $this->devolver = fn (array $destino) => $this->flushHeaders()->postJson("/vendas/devolucoes/venda/{$this->venda}/concluir", ['financeiro' => ['opcao' => 'credito'],
        'itens' => [['sell_line_id' => (int) DB::table('transaction_sell_lines')->where('transaction_id', $this->venda)->value('id'), 'quantidade' => 1, 'motivo' => 'defeito'] + $destino]])->assertOk();
});

it('UC-VLOJ-808 · "Defeito de fabricação" sugere Perdas, a pessoa pode trocar, e a escolha gravada pela empresa vale mais', function () {
    // CONTA À MÃO: 10 peças, 4 vendidas = 6 à venda. Voltou 1 para Perdas: 6. Voltou 1 para a loja: 7.
    expect($this->venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->saldo)())->toBe(6.0);
    $url = "/vendas/devolucoes/venda/{$this->venda}";
    foreach ([$url, '/vendas/devolucoes/configuracao'] as $tela) {
        expect(($this->motivo)($tela))->toMatchArray(['destino_tipo' => 'perda', 'destino_location_id' => null, 'padrao_tipo' => 'perda']);
    }
    ($this->devolver)(['destino_tipo' => 'perda']); // o que a tela manda com a sugestão
    expect(($this->saldo)())->toBe(6.0)
        ->and((float) DB::table('stock_adjustment_lines')->where('variation_id', $this->peca->variations[0]['variation_id'])->sum('quantity'))->toBe(1.0);
    ($this->devolver)(['destino_tipo' => 'estoque', 'destino_location_id' => $this->loja->loc]); // a pessoa trocou
    expect(($this->saldo)())->toBe(7.0);

    // Pedido sem destino (não veio da tela) segue como antes: volta ao estoque.
    ($this->devolver)([]);
    expect(($this->saldo)())->toBe(8.0);

    // A escolha da vizinha não vale aqui; a desta empresa vale.
    $destinos = app(DestinoDaDevolucao::class);
    $viz = (int) $this->seededSupportClientTenant()->id;
    $destinos->definirPadrao($viz, 'defeito', 'estoque', EstoqueFixture::locationId($viz));
    expect(($this->motivo)($url)['destino_tipo'])->toBe('perda');
    $destinos->definirPadrao($this->biz, 'defeito', 'estoque', null);
    expect(($this->motivo)($url)['destino_tipo'])->toBe('estoque');
});
