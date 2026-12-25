<?php

declare(strict_types=1);

use App\Http\Controllers\Api\App\RelatoriosController;
use App\Services\Sells\ComissaoPorCliente;
use App\Transaction;
use App\Utils\TransactionUtil;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-096 — comissão por cliente e por recebido seguem o dinheiro que entrou, pela venda ou pelo Financeiro. Empresa 98.
 *
 * @covers-us US-FIN-096
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->prepararDinheiro();
    $this->vendedor = ['commission_agent' => $this->eu->id];
    DB::table('users')->where('id', $this->eu->id)->update(['cmmsn_percent' => 10]);
});

/** @return array{aberta: float, liberada: float, vencida: float} */
function csrPorCliente(object $t): array
{
    $hoje = now()->toDateString();
    $r = app(ComissaoPorCliente::class)->doPeriodo($t->biz, $hoje, $hoje, now(), $t->eu->id)[0];
    // Segundo caminho: a soma das linhas é a dos totais.
    expect(round(array_sum(array_column($r['parcelas'], 'comissao')), 2))->toBe(round($r['aberta'] + $r['liberada'] + $r['vencida'], 2));

    return ['aberta' => $r['aberta'], 'liberada' => $r['liberada'], 'vencida' => $r['vencida']];
}

function csrVendaPorCliente(object $t, float $total): Transaction
{
    $v = $t->transacao('sell', $total, $t->vendedor);
    DB::table('transactions')->where('id', $v->id)->update(['comissao_cliente_percentual' => 10]);

    return $v;
}

function csrDevolver(object $t, Transaction $v, float $valor): Transaction
{
    return Transaction::create(['business_id' => $t->biz, 'location_id' => $t->local, 'type' => 'sell_return', 'status' => 'final', 'payment_status' => 'due',
        'contact_id' => $t->contato, 'return_parent_id' => $v->id, 'invoice_no' => 'CN'.uniqid(), 'transaction_date' => now()->toDateTimeString(),
        'total_before_tax' => $valor, 'final_total' => $valor, 'created_by' => $t->eu->id]);
}

/** Recebido do vendedor no período: a conta do computador e a do app, que têm de bater. */
function csrRecebido(object $t): float
{
    $hoje = CarbonImmutable::now();
    $t->como();
    $web = round((float) app(TransactionUtil::class)->getTotalPaymentWithCommission($t->biz, $hoje->toDateString(), $hoje->toDateString(), null, $t->eu->id)['total_payment_with_commission'], 2);
    expect(csrNoApp($t)['recebido'])->toBe($web);

    return $web;
}

/** @return array<string, mixed> a linha do vendedor no relatório do app */
function csrNoApp(object $t): array
{
    \Spatie\Permission\Models\Permission::findOrCreate('commission_agent.view', 'web');
    $t->eu->givePermissionTo('commission_agent.view');
    $hoje = CarbonImmutable::now();
    $app = (new ReflectionMethod(RelatoriosController::class, 'comissoes'))->invoke(app(RelatoriosController::class), \App\User::findOrFail($t->eu->id), $t->biz, $hoje, $hoje);

    return collect($app['vendedores'])->firstWhere('id', $t->eu->id);
}

it('US-FIN-096 · comissão por cliente libera o que foi recebido, sem sumir com o resto', function () {
    // 10% de 100. Recebe 40 no Financeiro: 4 liberados e 6 abertos. Recebe 60 na venda: 10 liberados.
    $v = csrVendaPorCliente($this, 100);
    expect(csrPorCliente($this))->toBe(['aberta' => 10.0, 'liberada' => 0.0, 'vencida' => 0.0]);
    $this->baixarTitulo((int) $this->tituloDe($v)->id, ['valor_baixa' => '40']);
    expect(csrPorCliente($this))->toBe(['aberta' => 6.0, 'liberada' => 4.0, 'vencida' => 0.0]);
    $this->pagarNaOrigem($v, '60');
    expect(csrPorCliente($this))->toBe(['aberta' => 0.0, 'liberada' => 10.0, 'vencida' => 0.0]);
});

it('US-FIN-096 · agrupar a venda não libera comissão; receber o grupo libera', function () {
    $v = csrVendaPorCliente($this, 100);
    $outra = $this->transacao('sell', 40);
    $this->agruparTitulos([(int) $this->tituloDe($v)->id, (int) $this->tituloDe($outra)->id]);
    expect(csrPorCliente($this))->toBe(['aberta' => 10.0, 'liberada' => 0.0, 'vencida' => 0.0]);
    $this->baixarTitulo((int) $this->parcelaDoGrupo((int) $this->tituloDe($v)->id)->id);
    expect(csrPorCliente($this))->toBe(['aberta' => 0.0, 'liberada' => 10.0, 'vencida' => 0.0]);
});

it('US-FIN-096 · o devolvido sai da base da comissão por cliente', function () {
    // Vendidos 100, devolvidos 50: 10% de 50. Recebidos os 100 e devolvida a metade, seguem 5.
    $v = csrVendaPorCliente($this, 100);
    csrDevolver($this, $v, 50);
    $r = csrPorCliente($this);
    expect(round(array_sum($r), 2))->toBe(5.0);
});

it('US-FIN-096 · comissão por recebido soma o que entrou pelo Financeiro uma vez só', function () {
    // 100: 30 na venda, 70 no Financeiro. Recebido 100, nunca 130 (o pagamento da venda também vira baixa no título).
    $v = $this->transacao('sell', 100, $this->vendedor);
    $this->pagarNaOrigem($v, '30');
    expect(csrRecebido($this))->toBe(30.0);
    $this->baixarTitulo((int) $this->tituloDe($v)->id);
    expect(csrRecebido($this))->toBe(100.0);
});

it('US-FIN-096 · o que falta liberar cai com o recebido no Financeiro', function () {
    // Empresa que paga comissão sobre o recebido, 10%: de 100, recebidos 30 → paga 3 e faltam 7; recebidos 100 → paga 10 e falta 0.
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['cmmsn_calculation_type' => 'payment_received'])]);
    $v = $this->transacao('sell', 100, $this->vendedor);
    $this->baixarTitulo((int) $this->tituloDe($v)->id, ['valor_baixa' => '30']);
    expect(array_intersect_key(csrNoApp($this), ['comissao' => 1, 'a_liberar' => 1]))->toBe(['comissao' => 3.0, 'a_liberar' => 7.0]);
    $this->baixarTitulo((int) $this->tituloDe($v)->id);
    expect(array_intersect_key(csrNoApp($this), ['comissao' => 1, 'a_liberar' => 1]))->toBe(['comissao' => 10.0, 'a_liberar' => 0.0]);
});

it('US-FIN-096 · recebido na parcela do agrupamento é repartido entre as vendas dele', function () {
    // Grupo de 100 com 60 do vendedor e 40 sem vendedor: a comissão dele conta 60.
    [$a, $b] = [$this->transacao('sell', 60, $this->vendedor), $this->transacao('sell', 40)];
    $this->agruparTitulos([(int) $this->tituloDe($a)->id, (int) $this->tituloDe($b)->id]);
    expect(csrRecebido($this))->toBe(0.0);
    $this->baixarTitulo((int) $this->parcelaDoGrupo((int) $this->tituloDe($a)->id)->id);
    expect(csrRecebido($this))->toBe(60.0);
});

it('US-FIN-096 · o reembolso da devolução sai do recebido', function () {
    // Recebidos 100, reembolsados 30: a base é 70.
    $v = $this->transacao('sell', 100, $this->vendedor);
    $this->pagarNaOrigem($v, '100');
    $this->pagarNaOrigem(csrDevolver($this, $v, 30), '30');
    expect(csrRecebido($this))->toBe(70.0);
});

it('US-FIN-096 · recebimento da empresa vizinha não entra na comissão daqui', function () {
    $this->transacao('sell', 100, $this->vendedor);
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $alheia = $this->transacao('sell', 100, $this->vendedor + ['business_id' => $vizinha, 'location_id' => null, 'contact_id' => null]);
    DB::table('fin_titulo_baixas')->insert(['business_id' => $vizinha, 'titulo_id' => $this->tituloDe($alheia)->id, 'valor_baixa' => 100,
        'data_baixa' => now()->toDateString(), 'meio_pagamento' => 'pix', 'idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'created_by' => $this->eu->id]);
    expect(csrRecebido($this))->toBe(0.0);
});

it('UC-COMI-14 · venda dividida e recebida no Financeiro dá a cada um a sua parte, igual no relatório, no app e no fechamento', function () {
    // Venda de 100, meio a meio, 10%. Recebe 60 no Financeiro e devolve 20 ao cliente: entram 40, 20 para cada um, 2,00 de comissão.
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['cmmsn_calculation_type' => 'payment_received'])]);
    app(\App\Services\Sells\RegrasDeComissao::class)->salvar($this->biz, ['divide' => true]);
    $outro = \App\User::factory()->create(['business_id' => $this->biz, 'cmmsn_percent' => 10]);
    $v = $this->transacao('sell', 100, $this->vendedor);
    DB::table('transactions')->where('id', $v->id)->update(['commission_split' => json_encode(['mecanico_id' => $this->eu->id, 'mecanico_pct' => 50, 'balcao_id' => $outro->id, 'balcao_pct' => 50])]);
    $this->baixarTitulo((int) $this->tituloDe($v)->id, ['valor_baixa' => '60']);
    $this->pagarNaOrigem(csrDevolver($this, $v, 20), '20');

    expect(csrRecebido($this))->toBe(20.0)
        ->and(array_intersect_key(csrNoApp($this), ['comissao' => 1, 'a_liberar' => 1]))->toBe(['comissao' => 2.0, 'a_liberar' => 2.0]);
    $mes = app(\App\Services\Gestao\ComissaoDoMes::class)->doMes($this->biz, CarbonImmutable::now()->startOfMonth());
    $linhas = collect($mes['pessoas'])->flatMap(fn ($p) => collect($p['linhas'])->map(fn ($l) => $l + ['quem' => $p['user_id']]))->where('venda_id', $v->id)->sortBy('quem')->values();
    expect($linhas->pluck('quem')->all())->toEqualCanonicalizing([$this->eu->id, $outro->id])
        ->and($linhas->map(fn ($l) => [(float) $l['base'], (float) $l['comissao']])->all())->toBe([[20.0, 2.0], [20.0, 2.0]]);
});
