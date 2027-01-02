<?php
// @covers-us US-SELL-035

declare(strict_types=1);

use App\Services\Sells\SellsCockpitAggregator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDoDinheiro;

/**
 * UC-SIDX-51 — a aba Pendente, as linhas dela, o rodapé, a barra de atraso e a conta que a Jana lê dizem o mesmo "falta".
 *
 * ⚠️ Eixo VALOR — à mão, tudo a prazo e vencido há 10 dias:
 *   50,00 sem pagamento (falta 50,00) · 20,25 com 0,45 no Financeiro (falta 19,80) · 90,00 com 30,00 na venda (falta 60,00) ·
 *   100,00 juntada com a devolução de 30,00 (falta 70,00) · 40,00 paga no Financeiro (falta 0) · bonificação de 80,00 (não cobra).
 *   Falta: 50,00 + 19,80 + 60,00 + 70,00 = 199,80, em 4 vendas.
 * Empresa 98.
 */
uses(DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->prepararDinheiro();
    config(['financeiro.devolucao_a_pagar_desde' => '2999-01-01']);
    foreach (['sell.view', 'direct_sell.view', 'direct_sell.access', 'financeiro.titulo.agrupar'] as $p) {
        \Spatie\Permission\Models\Permission::findOrCreate($p, 'web');
        $this->eu->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $this->dia = '2031-06-10';
    $nova = fn (float $total, array $mais = []) => $this->transacao('sell', $total, $mais + ['transaction_date' => $this->dia.' 10:00:00', 'pay_term_number' => 20]);
    $baixar = fn ($v, string $valor) => $this->baixarTitulo((int) $this->tituloDe($v)->id, ['valor_baixa' => $valor])->assertSessionHasNoErrors();

    $nova(50.0);
    $baixar($nova(20.25), '0.45');
    $this->pagarNaOrigem($nova(90.0), '30')->assertSessionHasNoErrors();
    $juntada = $nova(100.0);
    $devolucao = DB::table('fin_titulos')->insertGetId(['business_id' => $this->biz, 'numero' => 'DEV-'.substr(uniqid(), -8), 'tipo' => 'pagar', 'status' => 'aberto',
        'valor_total' => 30, 'valor_aberto' => 30, 'moeda' => 'BRL', 'emissao' => now()->toDateString(), 'vencimento' => now()->addDays(10)->toDateString(),
        'competencia_mes' => now()->format('Y-m'), 'origem' => 'manual', 'origem_chave' => 'devolucao:'.uniqid(), 'cliente_id' => $this->contato, 'created_by' => $this->eu->id,
        'created_at' => now(), 'updated_at' => now()]);
    $this->agruparTitulos([(int) $this->tituloDe($juntada)->id, $devolucao])->assertSessionHasNoErrors();
    $baixar($nova(40.0), '40');
    $nova(80.0, ['sub_type' => 'bonificacao']);
    $this->travelTo('2031-07-10 15:00:00');
    $this->lista = fn (string $mais = ''): array => $this->como()->getJson("/sells-list-json?per_page=100&date_from={$this->dia}&date_to={$this->dia}{$mais}")->assertOk()->json();
});

it('UC-SIDX-51 · a aba Pendente traz as pagas em parte, sem a bonificação, e a soma das linhas é a do rodapé e a da barra', function () {
    $aba = ($this->lista)('&payment_status=open');
    $falta = fn (array $r): float => round(collect($r['data'])->where('bonificacao', false)->sum(fn ($v) => max(0, $v['final_total'] - $v['total_paid'])), 2);
    $todas = ($this->lista)();

    expect($aba['totals']['count'])->toBe(4)->and(count($aba['data']))->toBe(4)
        ->and(collect($aba['data'])->pluck('payment_status')->sort()->values()->all())->toBe(['due', 'partial', 'partial', 'partial'])
        ->and($falta($aba))->toBe(199.8);
    foreach ([$aba, $todas] as $r) {
        expect($r['totals']['cartoes']['abas']['pendente'])->toBe(4)
            ->and(round((float) $r['totals']['sum_due'], 2))->toBe(199.8)
            ->and($falta($r))->toBe(199.8)
            ->and(round(array_sum($r['totals']['cartoes']['por_atraso']), 2))->toBe(199.8);
    }
});

it('UC-SIDX-51 · a conta que a Jana lê soma o que falta, e não o valor cheio', function () {
    DB::table('transactions')->where('business_id', $this->biz)->whereDate('transaction_date', '!=', $this->dia)->where('type', 'sell')->update(['status' => 'draft']);
    // Esta conta vence pelo relógio do banco: as vendas vão para 30 dias atrás, com prazo de 20.
    $this->travelBack();
    DB::table('transactions')->where('business_id', $this->biz)->whereDate('transaction_date', $this->dia)->update(['transaction_date' => now()->subDays(30)]);
    $agg = app(SellsCockpitAggregator::class)->buildInsightsAggregates($this->biz);
    expect(round($agg['totalAReceber'], 2))->toBe(199.8)->and(round($agg['overdueValue'], 2))->toBe(199.8)->and(round(array_sum($agg['ageingBuckets']), 2))->toBe(199.8)
        ->and($agg['overdueCount'])->toBe(4)->and($agg['topDevedor']['total'])->toEqual(70.0);
});
