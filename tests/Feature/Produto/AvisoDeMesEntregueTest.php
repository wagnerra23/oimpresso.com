<?php

declare(strict_types=1);
// @covers-us US-ESTOQUE-096 — UC-PIDX-62 (Produto/Index.casos.md) e UC-PIMP-11 (Produto/Importacao/Index.casos.md).

use App\Http\Middleware\AvisoDeMesEntregue;
use App\Services\Suprimentos\AntesDeLigarRegra;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;

/** Empresas fictícias 98 e 99. Hoje é 10/12/2026; o ano começa em 01/01; o arquivo de 10/2026 está guardado. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: estoque vem do schema real.');
    }
    $this->travelTo('2026-12-10 10:00:00');
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    DB::table('fiscal_sped_entregues')->whereIn('business_id', [$this->biz, $this->outra])->delete();
    $this->local = EstoqueFixture::locationId($this->biz, '-AME-'.uniqid());
    $this->regras = app(RegrasDeSuprimentos::class);
    $this->actingAs($this->usuarioComPermissoes(['product.opening_stock', 'product.create', 'access_all_locations'], $this->empresa));
    session(['user.business_id' => $this->biz, 'user.id' => auth()->id(), 'business.id' => $this->biz, 'business.default_profit_percent' => 25,
        'currency' => ['code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
        'business.date_format' => 'd/m/Y', 'business.time_format' => 24, 'business.enable_lot_number' => 1, 'business.enable_product_expiry' => 0,
        'financial_year' => ['start' => '2026-01-01', 'end' => '2026-12-31']]);
    ameEntregar($this->biz, '2026-10-01');
    $this->peca = EstoqueFixture::singleProduct($this->biz);
    DB::table('product_locations')->insert(['product_id' => $this->peca->productId, 'location_id' => $this->local]);
});

function ameEntregar(int $biz, string $mes): void
{
    DB::table('fiscal_sped_entregues')->insert(['business_id' => $biz, 'competencia' => $mes, 'sha256' => str_repeat('a', 64), 'saldos' => '{}', 'created_at' => now(), 'updated_at' => now()]);
}

/** @param list<array<string, mixed>> $linhas */
function ameJanela(object $t, array $linhas, bool $sim = false): Illuminate\Testing\TestResponse
{
    Cache::flush(); // o mesmo corpo de novo é outra tentativa, não clique duplo

    return $t->postJson('/opening-stock/salvar-da-janela', ['product_id' => $t->peca->productId, 'locais' => [['location_id' => $t->local, 'variacoes' => [[
        'variation_id' => $t->peca->variationId(), 'linhas' => $linhas]]]]] + ($sim ? [AvisoDeMesEntregue::SIM => 1] : []), ['X-Requested-With' => 'XMLHttpRequest']);
}

/** @return array{0: float, 1: int, 2: float} saldo, lançamentos e soma das linhas */
function ameRetrato(object $t): array
{
    $linhas = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->where('t.type', 'opening_stock')->where('t.opening_stock_product_id', $t->peca->productId);

    return [(float) DB::table('variation_location_details')->where('variation_id', $t->peca->variationId())->where('location_id', $t->local)->value('qty_available'),
        (clone $linhas)->count(), (float) (clone $linhas)->sum('pl.quantity')];
}

function ameLinha(string $qtd, ?string $data = null, ?int $id = null): array
{
    return ['purchase_line_id' => $id, 'quantidade' => $qtd, 'custo' => '10', 'data' => $data];
}

function ameId(object $t): int
{
    return (int) DB::table('purchase_lines')->where('product_id', $t->peca->productId)->max('id');
}

it('UC-PIDX-62 · estoque inicial em mês entregue avisa e não grava; com o sim, grava uma vez', function () {
    ameJanela($this, [ameLinha('8')])->assertOk()->assertJson(['success' => false, 'confirmar' => true])->assertJsonFragment(['msg' => 'Este lançamento muda o estoque de 10/2026, que já foi entregue à Receita. O próximo SPED vai levar uma correção. Nada foi gravado ainda.']);
    expect(ameRetrato($this))->toBe([0.0, 0, 0.0]);

    ameJanela($this, [ameLinha('8')], sim: true)->assertOk()->assertJson(['success' => true]);
    expect(ameRetrato($this))->toBe([8.0, 1, 8.0]);
});

it('UC-PIDX-62 · avisa só quando o saldo de um mês entregue muda', function () {
    // 05/11 é depois do último mês entregue.
    ameJanela($this, [ameLinha('8', '2026-11-05T08:00')])->assertJson(['success' => true]);
    $id = ameId($this);
    // Salvar igual não avisa; mudar a quantidade em novembro também não.
    ameJanela($this, [ameLinha('8', '2026-11-05T08:00', $id)])->assertJson(['success' => true]);
    ameJanela($this, [ameLinha('9', '2026-11-05T08:00', $id)])->assertJson(['success' => true]);
    expect(ameRetrato($this))->toBe([9.0, 1, 9.0]);
    // Trazer a data para outubro avisa; o último dia de outubro conta.
    ameJanela($this, [ameLinha('9', '2026-10-31T23:59', $id)])->assertJson(['confirmar' => true]);
    ameJanela($this, [ameLinha('9', '2026-10-31T23:59', $id)], sim: true)->assertJson(['success' => true]);
    // Já em outubro: igual não avisa, mudar para setembro não muda o fim de outubro, mudar a quantidade avisa.
    ameJanela($this, [ameLinha('9', '2026-10-31T23:59', $id)])->assertJson(['success' => true]);
    ameJanela($this, [ameLinha('9', '2026-09-10T08:00', $id)])->assertJson(['success' => true]);
    ameJanela($this, [ameLinha('4', '2026-09-10T08:00', $id)])->assertJson(['confirmar' => true]);
    ameJanela($this, [ameLinha('0', '2026-09-10T08:00', $id)])->assertJson(['confirmar' => true]);
    expect(ameRetrato($this))->toBe([9.0, 1, 9.0]);
    // Dois meses entregues mudam juntos.
    ameEntregar($this->biz, '2026-11-01');
    expect(ameJanela($this, [ameLinha('4', '2026-09-10T08:00', $id)])->json('msg'))->toContain('10/2026 e 11/2026, que já foram entregues');
});

it('UC-PIDX-62 · regra desligada, sem arquivo guardado ou arquivo só de outra empresa: grava direto', function (string $caso) {
    if ($caso === 'desligada') {
        expect($this->regras->ligada($this->biz, AvisoDeMesEntregue::REGRA))->toBeTrue(); // nasce ligada
        app(AntesDeLigarRegra::class)->mudar($this->biz, AvisoDeMesEntregue::REGRA, false, null);
        expect($this->regras->ligada($this->biz, AvisoDeMesEntregue::REGRA))->toBeFalse()->and($this->regras->ligada($this->outra, AvisoDeMesEntregue::REGRA))->toBeTrue();
    } else {
        DB::table('fiscal_sped_entregues')->where('business_id', $this->biz)->delete();
        if ($caso === 'outra empresa') {
            ameEntregar($this->outra, '2026-10-01');
        }
    }
    ameJanela($this, [ameLinha('8')])->assertJson(['success' => true]);
    expect(ameRetrato($this))->toBe([8.0, 1, 8.0]);
    if ($caso === 'desligada') {
        app(AntesDeLigarRegra::class)->mudar($this->biz, AvisoDeMesEntregue::REGRA, true, null);
        ameJanela($this, [ameLinha('5', null, ameId($this))])->assertJson(['confirmar' => true]);
    }
})->with(['desligada', 'sem arquivo', 'outra empresa']);

it('UC-PIDX-62 · o período fechado continua recusando, mesmo com o sim', function () {
    $this->regras->definir($this->biz, 'periodo_fechado_ate', 20261031);
    foreach ([false, true] as $sim) {
        $r = ameJanela($this, [ameLinha('8')], $sim);
        expect($r->json('confirmar'))->toBeNull()->and($r->json('success'))->toBeFalse()->and($r->json('msg'))->toContain('está fechado');
    }
    expect(ameRetrato($this))->toBe([0.0, 0, 0.0]);
});

it('UC-PIDX-62 · a tela antiga mostra a confirmação e o formulário volta inteiro', function () {
    $corpo = ['product_id' => $this->peca->productId, 'stocks' => [$this->local => [$this->peca->variationId() => [['quantity' => '8,00', 'purchase_price' => '10,00', 'lot_number' => 'L"1']]]]];
    $r = $this->post('/opening-stock/save', $corpo)->assertOk()->assertSee('10/2026')->assertSee('Lançar assim mesmo')->assertSee('Mudar a data');
    expect($r->getContent())->toContain("name=\"stocks[{$this->local}][{$this->peca->variationId()}][0][quantity]\" value=\"8,00\"")->toContain('value="L&quot;1"')
        ->and(ameRetrato($this))->toBe([0.0, 0, 0.0])->and(session('status'))->toBeNull();
    $this->post('/opening-stock/save', $corpo + [AvisoDeMesEntregue::SIM => 1])->assertRedirect('products');
    expect(ameRetrato($this))->toBe([8.0, 1, 8.0]);
});

it('UC-PIDX-62 · o cadastro rápido com estoque não deixa produto pela metade', function () {
    $nome = 'Rapido AME '.uniqid();
    $corpo = ['name' => $nome, 'sku' => '', 'unit_id' => DB::table('products')->where('id', $this->peca->productId)->value('unit_id'), 'type' => 'single', 'barcode_type' => 'C128', 'tax_type' => 'exclusive',
        'enable_stock' => 1, 'single_dpp' => '10,00', 'single_dpp_inc_tax' => '10,00', 'profit_percent' => '50,00', 'single_dsp' => '15,00', 'single_dsp_inc_tax' => '15,00',
        'product_locations' => [$this->local], 'opening_stock' => [$this->local => ['quantity' => '3', 'purchase_price' => '10,00']]];
    $feitos = fn (): int => DB::table('products')->where('business_id', $this->biz)->where('name', $nome)->count();
    $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

    $this->post('/products/save_quick_product', $corpo, $ajax)->assertJson(['success' => false, 'confirmar' => true]);
    expect($feitos())->toBe(0);
    $this->post('/products/save_quick_product', $corpo + [AvisoDeMesEntregue::SIM => 1], $ajax)->assertJson(['success' => 1]);
    expect($feitos())->toBe(1)->and((float) DB::table('variation_location_details as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.name', $nome)->sum('v.qty_available'))->toBe(3.0);
});

it('UC-PIMP-11 · a planilha avisa uma vez só e nada entra antes do sim', function () {
    $sku = 'AME-'.uniqid();
    DB::table('variations')->where('id', $this->peca->variationId())->update(['sub_sku' => $sku]);
    $local = DB::table('business_locations')->where('id', $this->local)->value('name');
    $enviar = fn (array $mais = []) => $this->from('/import-opening-stock')->post('/import-opening-stock/store', ['products_csv' => UploadedFile::fake()->createWithContent('e.csv',
        "SKU,Local,Qtd,Custo,Lote,Validade\n{$sku},{$local},4,10,L1,\n{$sku},{$local},2,10,L2,\n")] + $mais, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest']);

    $enviar(['conferir' => 1]);
    expect(session('conferencia'))->toHaveCount(2)->and(session('notification'))->toBeNull(); // conferir não pergunta
    $enviar()->assertRedirect('/import-opening-stock');
    expect(session('notification')['confirmar'])->toBeTrue()->and(session('status'))->toBeNull()->and(ameRetrato($this))->toBe([0.0, 0, 0.0]);
    $enviar([AvisoDeMesEntregue::SIM => 1]);
    expect(ameRetrato($this))->toBe([6.0, 2, 6.0]); // 4 + 2, nas duas linhas da planilha
});
