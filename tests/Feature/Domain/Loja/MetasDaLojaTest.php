<?php

declare(strict_types=1);
// Cobre UC-VLOJ-227 a UC-VLOJ-230 (meta do mês por vendedora e por loja, ticket médio, peças por atendimento, comissão).

use App\Services\Loja\MetasDaLoja;
use App\Services\Loja\RegrasDaLoja;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * Mês de 30 dias (novembro de 2026), hoje dia 21: restam 10 dias, contando hoje.
 *
 * Ana, na loja A: 300 (3 peças) + 500 (5 peças) = 800; devolveram 200. Vendido 600,00 em 2 vendas: ticket 400,00, 4 peças por venda.
 * Bia, na loja B: 1.000 (2 peças). Sem vendedora, na loja A: 100 (1 peça).
 * Faixas da Ana: até 1.000, 1%; de 1.000,01 a 2.000, 2%; de 2.000,01 a 3.000, 3%. Meta = 2.000,01.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $this->travelTo('2026-11-21 10:00:00');
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    $this->lojaA = EstoqueFixture::locationId($this->biz, '-META-A'.uniqid());
    $this->lojaB = EstoqueFixture::locationId($this->biz, '-META-B'.uniqid());
    $nome = function ($u, string $n) {
        $u->forceFill(['first_name' => $n, 'last_name' => 'Fictícia', 'surname' => null])->save();

        return $u;
    };
    $this->ana = $nome($this->usuarioComPermissoes(['sell.create', 'access_all_locations'], $empresa), 'Ana');
    $this->bia = $nome($this->usuarioComPermissoes(['sell.create', 'access_all_locations'], $empresa), 'Bia');
    $this->gerente = $this->usuarioComPermissoes(['sell.create', 'access_all_locations', 'essentials.access_sales_target', 'essentials.view_all_payroll', 'essentials.create_payroll'], $empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P'], 100.0, [$this->lojaA => 50.0, $this->lojaB => 50.0]);
    // Venda direto no banco: aqui o que está em teste é a conta do mês, não o caixa.
    $this->venda = function (?int $de, int $loja, float $total, float $pecas, string $quando = '2026-11-10 12:00:00', array $mais = []): int {
        $id = (int) DB::table('transactions')->insertGetId($mais + ['business_id' => $this->biz, 'type' => 'sell', 'status' => 'final', 'location_id' => $loja, 'payment_status' => 'paid',
            'contact_id' => $this->cliente, 'commission_agent' => $de, 'transaction_date' => $quando, 'total_before_tax' => $total, 'final_total' => $total,
            'created_by' => $this->gerente->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('transaction_sell_lines')->insert(['transaction_id' => $id, 'product_id' => $this->peca->productId, 'variation_id' => $this->peca->variations[0]['variation_id'],
            'quantity' => $pecas, 'unit_price' => $total / $pecas, 'unit_price_inc_tax' => $total / $pecas, 'unit_price_before_discount' => $total / $pecas, 'item_tax' => 0,
            'children_type' => '', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    };
    $this->faixas = fn (int $user) => DB::table('essentials_user_sales_targets')->insert(array_map(fn ($f) => ['user_id' => $user, 'target_start' => $f[0], 'target_end' => $f[1],
        'commission_percent' => $f[2], 'created_at' => now(), 'updated_at' => now()], [[0, 1000, 1], [1000.01, 2000, 2], [2000.01, 3000, 3]]));
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'metas_da_loja', true);

    $this->montar = function () {
        ($this->faixas)((int) $this->ana->id);
        ($this->venda)((int) $this->ana->id, $this->lojaA, 300, 3);
        $v = ($this->venda)((int) $this->ana->id, $this->lojaA, 500, 5, '2026-11-01 00:00:00');
        ($this->venda)(null, $this->lojaA, 200, 2, '2026-11-15 09:00:00', ['type' => 'sell_return', 'return_parent_id' => $v]);
        ($this->venda)((int) $this->bia->id, $this->lojaB, 1000, 2, '2026-11-30 23:59:59');
        ($this->venda)(null, $this->lojaA, 100, 1);
        // Não contam: outro mês, rascunho e cancelada.
        ($this->venda)((int) $this->ana->id, $this->lojaA, 999, 1, '2026-10-31 23:59:59');
        ($this->venda)((int) $this->ana->id, $this->lojaA, 999, 1, '2026-11-10 12:00:00', ['status' => 'draft']);
        ($this->venda)((int) $this->ana->id, $this->lojaA, 999, 1, '2026-11-10 12:00:00', ['status' => 'cancelled']);
    };
    $this->painel = function ($user, string $mes = '2026-11'): array {
        CaixaDaLoja::entrar($this, $user);

        return $this->get("/loja/metas?mes={$mes}")->assertOk()->viewData('page')['props'];
    };
    $this->linha = fn (array $p, string $lista, ?int $id) => collect($p['painel'][$lista])->firstWhere('id', $id);
});

it('UC-VLOJ-227 · vendido líquido, % da meta, quanto falta por dia, ticket médio e peças por atendimento', function () {
    ($this->montar)();
    $p = ($this->painel)($this->gerente);
    $ana = ($this->linha)($p, 'vendedoras', (int) $this->ana->id);
    // 800 − 200 = 600. 600 ÷ 2.000,01 = 30,0%. Falta 1.400,01, em 10 dias: 140,00. Ticket 800 ÷ 2 = 400; peças 8 ÷ 2 = 4.
    expect($p['painel']['dias_restantes'])->toBe(10)
        ->and($ana)->toMatchArray(['nome' => 'Ana Fictícia', 'vendas' => 2, 'bruto' => 800, 'devolvido' => 200, 'vendido' => 600, 'ticket' => 400, 'pecas_por_venda' => 4,
            'meta' => 2000.01, 'pct' => 30, 'falta' => 1400.01, 'por_dia' => 140, 'comissao' => ['pct' => 1, 'valor' => 6], 'proxima' => ['pct' => 2, 'falta' => 400.01]]);
    // Bia não tem faixa: aparece sem meta e sem comissão.
    expect(($this->linha)($p, 'vendedoras', (int) $this->bia->id))->toMatchArray(['vendido' => 1000, 'meta' => null, 'pct' => null, 'comissao' => ['pct' => 0, 'valor' => 0]]);
    // Segundo caminho: a soma das linhas (com a "sem vendedora") é a soma das lojas e o que está no banco.
    $doBanco = (float) DB::table('transactions')->where('business_id', $this->biz)->whereIn('location_id', [$this->lojaA, $this->lojaB])->where('status', 'final')
        ->whereRaw("DATE_FORMAT(transaction_date, '%Y-%m') = '2026-11'")->sum(DB::raw("IF(type = 'sell', final_total, IF(type = 'sell_return', -final_total, 0))"));
    $nossas = collect($p['painel']['lojas'])->whereIn('id', [$this->lojaA, $this->lojaB]);
    expect($doBanco)->toBe(1700.0)->and((float) $nossas->sum('vendido'))->toBe($doBanco)
        ->and(round((float) collect($p['painel']['vendedoras'])->sum('vendido'), 2))->toBe(round((float) collect($p['painel']['lojas'])->sum('vendido'), 2))
        ->and((float) $p['painel']['total']['vendido'])->toBe(round((float) collect($p['painel']['lojas'])->sum('vendido'), 2));
});

it('UC-VLOJ-228 · a vendedora vê só a linha dela: nem as colegas, nem as lojas, nem mudar meta', function () {
    ($this->montar)();
    $p = ($this->painel)($this->ana);
    expect($p['gere'])->toBeFalse()->and($p['painel']['lojas'])->toBe([])->and(array_column($p['painel']['vendedoras'], 'id'))->toBe([(int) $this->ana->id])
        ->and((float) $p['painel']['total']['vendido'])->toBe(600.0)->and(json_encode($p['painel']))->not->toContain('Bia');
    $this->postJson('/loja/metas', ['location_id' => $this->lojaA, 'mes' => '2026-11', 'valor' => 1])->assertForbidden();
    // Quem ainda não vendeu vê zero, e não uma tela vazia.
    $nova = $this->usuarioComPermissoes(['sell.create'], $this->seededTenant());
    expect(($this->painel)($nova)['painel']['vendedoras'][0])->toMatchArray(['id' => (int) $nova->id, 'vendido' => 0, 'ticket' => null]);
});

it('UC-VLOJ-229 · comissão pela faixa, e a folha paga o mesmo que o painel mostra', function () {
    ($this->faixas)((int) $this->ana->id);
    $metas = app(MetasDaLoja::class);
    // Dentro da 1ª, no meio centavo entre faixas, na 2ª, e acima do fim da última (antes pagava zero).
    foreach ([[1000.0, 1.0, 10.0], [1000.005, 1.0, 10.0], [1500.0, 2.0, 30.0], [5000.0, 3.0, 150.0], [0.0, 1.0, 0.0], [-50.0, 0.0, 0.0]] as [$vendido, $pct, $valor]) {
        expect($metas->comissaoPor((int) $this->ana->id, $vendido))->toBe(['pct' => $pct, 'valor' => $valor]);
    }
    ($this->venda)((int) $this->ana->id, $this->lojaA, 1400, 7);
    $v = ($this->venda)((int) $this->ana->id, $this->lojaA, 100, 1);
    ($this->venda)(null, $this->lojaA, 100, 1, '2026-11-20 10:00:00', ['type' => 'sell_return', 'return_parent_id' => $v]);
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $mu);
    $folha = function (): array {
        CaixaDaLoja::entrar($this, $this->gerente);
        $a = $this->get('/hrm/payroll/create?'.http_build_query(['month_year' => '11/2026', 'employee_ids' => [(int) $this->ana->id], 'primary_work_location' => $this->lojaA]))
            ->assertOk()->viewData('payrolls')[(int) $this->ana->id]['allowances'] ?? [];

        return array_map('floatval', $a['allowance_amounts'] ?? []);
    };
    // 1.500 − 100 = 1.400 × 2% = 28,00, na folha e no painel. Desligada, a folha segue no bruto: 1.500 × 2% = 30,00.
    expect($folha())->toBe([28.0])->and((float) ($this->linha)(($this->painel)($this->gerente), 'vendedoras', (int) $this->ana->id)['comissao']['valor'])->toBe(28.0);
    $this->regras->definir($this->biz, 'metas_da_loja', false);
    expect($folha())->toBe([30.0]);
});

it('UC-VLOJ-230 · meta da loja: grava, troca, apaga com zero; empresa vizinha e chave desligada ficam de fora', function () {
    ($this->montar)();
    CaixaDaLoja::entrar($this, $this->gerente);
    foreach ([1000, 1200] as $valor) {
        $this->postJson('/loja/metas', ['location_id' => $this->lojaA, 'mes' => '2026-11', 'valor' => $valor])->assertOk();
    }
    expect(DB::table('loja_metas')->where('location_id', $this->lojaA)->count())->toBe(1);
    $this->flushHeaders();
    // Loja A: 600 da Ana + 100 sem vendedora = 700 de 1.200 = 58,3%. Falta 500, em 10 dias: 50,00.
    expect(($this->linha)(($this->painel)($this->gerente), 'lojas', $this->lojaA))->toMatchArray(['vendido' => 700, 'meta' => 1200, 'pct' => 58.3, 'falta' => 500, 'por_dia' => 50]);
    // No mês passado não sobra dia.
    expect(($this->painel)($this->gerente, '2026-10')['painel'])->toMatchArray(['dias_restantes' => 0]);
    $this->postJson('/loja/metas', ['location_id' => $this->lojaA, 'mes' => '2026-11', 'valor' => 0])->assertOk();
    expect(DB::table('loja_metas')->where('location_id', $this->lojaA)->count())->toBe(0);

    $daOutra = EstoqueFixture::locationId((int) $this->vizinha->id, '-META-Z');
    $this->postJson('/loja/metas', ['location_id' => $daOutra, 'mes' => '2026-11', 'valor' => 10])->assertUnprocessable();
    $this->regras->definir((int) $this->vizinha->id, 'metas_da_loja', true);
    $this->flushHeaders();
    $dela = ($this->painel)($this->usuarioComPermissoes(['essentials.access_sales_target', 'access_all_locations'], $this->vizinha));
    expect(json_encode($dela['painel']))->not->toContain('Ana Fict')->and(array_column($dela['painel']['lojas'], 'id'))->not->toContain($this->lojaA);

    $this->regras->definir($this->biz, 'metas_da_loja', false);
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->get('/loja/metas')->assertNotFound();
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['product.view'], $this->seededTenant()));
    $this->get('/loja/metas')->assertForbidden();
});
