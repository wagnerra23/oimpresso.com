<?php

declare(strict_types=1);

use App\Services\Suprimentos\Painel\Catalogo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\FabricacaoFixture as F;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * Cadastro grande (UC-SUPRI-42): nenhuma tela de /suprimentos faz uma consulta por produto. Medido também com 50 mil produtos
 * e 200 mil itens vendidos; os tempos estão na SPEC.
 *
 * @covers-us US-ESTOQUE-012
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price', 'access_shipping', 'purchase_order.view_all', 'purchase_requisition.view_all', 'business_settings.access', 'manufacturing.access_production', 'manufacturing.add_recipe', 'stock_report.view', 'superadmin', 'sell.create', 'sell.delete', 'customer.update', 'so.view_all', 'direct_sell.access']);
    foreach (Catalogo::GRUPOS as [, , $assuntos]) {
        Painel::ligar(...array_map(fn ($a) => app($a)->regra(), array_values($assuntos)));
    }
});

it('UC-SUPRI-42 · cinco vezes mais produtos não aumenta o número de consultas de tela nenhuma', function () {
    [$loja, $deposito] = [S::local(), S::local()];
    $criar = function (int $quantos) use ($loja, $deposito): void {
        for ($i = 0; $i < $quantos; $i++) {
            $p = F::alerta(S::produtoComSaldo($loja, 5), 10);
            S::lote($p, $deposito, 100);
            EstoqueFixture::setStock($p, 0, $deposito, 100);
            F::venda($p, $loja, 3, now()->startOfWeek()->subWeeks(14));
            F::venda($p, $loja, 3, now()->startOfWeek()->subWeeks(2));
            F::receita(F::alerta(S::produtoComSaldo($loja, 0), 2), [$p->variationId() => 2]);
        }
    };
    $contar = function (): array {
        $n = [];
        foreach (array_keys(Catalogo::GRUPOS) as $g) {
            foreach (array_keys(app(Catalogo::class)->doGrupo(S::BIZ, $g, auth()->user())) as $a) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                expect([$a, $this->get("/suprimentos/{$g}/{$a}")->status()])->toBe([$a, 200]);
                $n["{$g}/{$a}"] = count(DB::getQueryLog());
            }
        }

        return $n;
    };
    $criar(3);
    $contar(); // aquece o que a sessão guarda
    $poucos = $contar();
    $criar(12);
    $muitos = $contar();
    expect(array_filter($muitos, fn ($n, $k) => $n > $poucos[$k] + 1, ARRAY_FILTER_USE_BOTH))->toBe([])->and(count($muitos))->toBeGreaterThan(30);
});
