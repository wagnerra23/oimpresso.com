<?php
// @covers-us US-COMVIS-046
// @covers-us US-COMVIS-081

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\CancelarOs;
use Modules\ComunicacaoVisual\Services\EntregasDaOs;
use Modules\ComunicacaoVisual\Services\FaturaPorEntrega;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\SaldoDaOs;
use Tests\Support\EstoqueFixture;
use Tests\Support\WithSeededTenant;

/**
 * Faturar por entrega (US-COMVIS-046) · `Ordem.casos.md` UC-CVFPE-01..04, UC-CVSDO-07, 08 e 11.
 *
 * ⚠️ Eixo VALOR (regra mestre). Conta à mão, tenant 98 contra 99:
 *   Banner 3 × 1,5 × 1 × 60 = 270,00 · Adesivo 2 × 1 × 3 × 40 = 240,00 (80,00 cada)
 *   extras 30 · instalação 200 · entrega 50 · desconto 40 → total 750,00
 *   1ª entrega: Banner + 1 Adesivo = 350,00 · 2ª: 1 Adesivo = 80,00 · venda final: 750 − 430 = 320,00
 * Dois caminhos: a conta acima e a soma das vendas gravadas, que tem de dar 750,00.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_faturas_parciais') || ! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Requer MySQL com as tabelas comvis_* e o núcleo de venda migrados.');
    }
    try {
        $this->negocio = $this->seededTenant();
        $this->biz = (int) $this->negocio->id;
        $this->outra = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    EstoqueFixture::locationId($this->biz, '-CV');
    $this->contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente Lote', 'mobile' => '', 'created_by' => EstoqueFixture::userId($this->biz), 'created_at' => now(), 'updated_at' => now()]);
    $skus = [];
    foreach (['material', 'servico'] as $k) {
        $skus[$k] = 'CVF-'.strtoupper(bin2hex(random_bytes(4)));
        DB::table('products')->where('id', EstoqueFixture::singleProduct($this->biz, false)->productId)->update(['sku' => $skus[$k]]);
    }
    config(['comunicacao-visual.faturamento.ligado' => true, 'comunicacao-visual.faturamento.sku_material' => $skus['material'], 'comunicacao-visual.faturamento.sku_servico' => $skus['servico']]);
    $this->abrir = function (array $x = []) {
        $orc = app(OrcamentoGravador::class)->gravar($this->biz, app(OrcamentoCalculator::class)->calcular($x + ['data_emissao' => '2026-12-06', 'desconto' => 40, 'extras' => 30, 'custo_instalacao' => 200, 'custo_entrega' => 50,
            'itens' => [['descricao' => 'Banner', 'largura_m' => 3, 'altura_m' => 1.5, 'quantidade' => 1, 'preco_unitario_m2' => 60], ['descricao' => 'Adesivo', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 3, 'preco_unitario_m2' => 40]]], $this->biz), 'enviado');
        DB::table('comvis_orcamentos')->where('id', $orc->id)->update(['contato_id' => $this->contato, 'pedido_cliente' => 'PO-778']);
        $os = app(OrcamentoViraOs::class)->aprovar($this->biz, $orc->id)[0];
        $os->forceFill(['status_etapa' => 'entrega'])->save();

        return $os;
    };
    $this->user = $this->usuarioComPermissoes(['comvis.os.update_status', 'comvis.orcamento.create'], $this->negocio);
    $this->faturar = fn (int $id) => $this->actingAs($this->user)->withSession(['user.business_id' => $this->biz, 'business' => $this->negocio, 'user.id' => $this->user->id])->postJson("/comunicacao-visual/api/entregas/{$id}/faturar");
    $this->entregar = fn ($os, array $q) => app(EntregasDaOs::class)->registrar($this->biz, (int) $os->id, 'entrega', array_combine($os->itens->pluck('id')->all(), $q), 'Ana', 1, null, null)->id;
    $this->ligarTudo = fn () => array_map(fn ($r) => app(RecursosDaGrafica::class)->definir($this->biz, $r, true, null), ['entregas', 'faturar_partes']);
    $this->venda = fn (int $id) => DB::table('transactions')->where('id', $id)->first();
});

it('UC-CVFPE-01 [V0] a soma das vendas por entrega e da final é o total do orçamento, ao centavo', function () {
    $os = ($this->abrir)();
    $e1 = ($this->entregar)($os, [1, 1]);
    ($this->faturar)($e1)->assertNotFound(); // desligada
    ($this->ligarTudo)();
    $r1 = ($this->faturar)($e1)->assertCreated()->assertJson(['valor' => 350, 'nova' => true]);
    ($this->faturar)($e1)->assertCreated()->assertJson(['venda_id' => $r1->json('venda_id'), 'nova' => false]); // tocar de novo não cobra de novo
    $r2 = ($this->faturar)(($this->entregar)($os, [0, 1]))->assertCreated()->assertJson(['valor' => 80]);
    ($this->entregar)($os, [0, 1]);

    $os->refresh()->forceFill(['status_etapa' => 'concluida'])->save();
    $final = (int) DB::table('comvis_os')->where('id', $os->id)->value('transaction_id');
    $ids = [(int) $r1->json('venda_id'), (int) $r2->json('venda_id'), $final];
    $linhas = (float) DB::table('transaction_sell_lines')->whereIn('transaction_id', $ids)->selectRaw('SUM(quantity * unit_price_inc_tax) s')->value('s');
    $t = DB::table('transactions')->whereIn('id', $ids);
    expect((float) ($this->venda)($final)->final_total)->toBe(320.0)                       // 750 − 350 − 80
        ->and((float) (clone $t)->sum('final_total'))->toBe(750.0)                         // caminho (a): conta à mão
        ->and(round($linhas + (float) (clone $t)->sum('shipping_charges') - (float) (clone $t)->sum('discount_amount'), 2))->toBe(750.0) // caminho (b): linhas gravadas
        ->and((clone $t)->pluck('contact_id')->unique()->all())->toBe([$this->contato])
        ->and(($this->venda)($ids[0])->additional_notes)->toContain('PO-778');
});

it('UC-CVFPE-02 [V0] peça com valor que não divide: nenhum centavo a mais nem a menos', function () {
    // 100,00 em 3 peças: 33,33 + 33,33 + 33,34
    $p = [7 => ['cent' => 10000, 'quantidade' => 3]];
    expect(FaturaPorEntrega::parcela($p, [7 => 1], []))->toBe([7 => 3333])
        ->and(FaturaPorEntrega::parcela($p, [7 => 2], [7 => 3333]))->toBe([7 => 3333])
        ->and(FaturaPorEntrega::parcela($p, [7 => 3], [7 => 6666]))->toBe([7 => 3334])
        ->and(FaturaPorEntrega::parcela($p, [7 => 1], [7 => 6666]))->toBe([])      // voltou por avaria: não cobra de novo
        ->and(FaturaPorEntrega::parcela($p, [7 => 9], []))->toBe([7 => 10000]);     // nunca além do valor da peça
});

it('UC-CVFPE-03 a última parte e a OS já faturada não passam; cancelar com parte faturada também não', function () {
    ($this->ligarTudo)();
    $os = ($this->abrir)(['desconto' => 0, 'extras' => 0, 'custo_instalacao' => 0, 'custo_entrega' => 0]);
    $tudo = ($this->entregar)($os, [1, 3]);
    $r = ($this->faturar)($tudo);
    expect($r->status())->toBe(422)->and($r->json('message'))->toContain('última parte');

    $outra = ($this->abrir)();
    ($this->faturar)(($this->entregar)($outra, [1, 0]))->assertCreated();
    expect(fn () => app(CancelarOs::class)->cancelar($this->biz, (int) $outra->id, 'Desistiu', 'cliente', 0, 1))->toThrow(DomainException::class);
});

it('UC-CVFPE-04 OS sem entrega faturada segue com uma venda só, e outra empresa não fatura esta', function () {
    ($this->ligarTudo)();
    $os = ($this->abrir)();
    $e = ($this->entregar)($os, [1, 3]);
    expect(fn () => app(\Modules\ComunicacaoVisual\Services\OsViraVenda::class)->faturarEntrega($this->outra, $e))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $os->refresh()->forceFill(['status_etapa' => 'concluida'])->save();
    $v = ($this->venda)((int) DB::table('comvis_os')->where('id', $os->id)->value('transaction_id'));
    expect((float) $v->final_total)->toBe(750.0)->and($v->staff_note)->not->toContain('parte final');
    ($this->faturar)($e)->assertStatus(422);
});

it('UC-CVSDO-07 [V0] o sinal se reparte pelas entregas: cada venda leva o que cabe, e o cliente deve só o que falta', function () {
    ($this->ligarTudo)();
    app(RecursosDaGrafica::class)->definir($this->biz, 'saldo_da_os', true, null);
    $os = ($this->abrir)();
    $saldo = app(SaldoDaOs::class);
    $conta = fn () => array_intersect_key($saldo->daOs($this->biz, (int) $os->id), ['recebido' => 1, 'saldo' => 1]);
    $pago = fn (int $id) => (float) DB::table('transaction_payments')->where('transaction_id', $id)->sum('amount');
    $saldo->receber($this->biz, (int) $os->id, 500, 'cash', null, $this->user->id);
    // Conta à mão: vendas de 350, 80 e 320; o sinal de 500 paga 350 + 80 + 70, e ficam 250 a receber.
    $v1 = (int) ($this->faturar)(($this->entregar)($os, [1, 1]))->assertCreated()->json('venda_id');
    $v2 = (int) ($this->faturar)(($this->entregar)($os, [0, 1]))->assertCreated()->json('venda_id');
    expect($conta())->toBe(['recebido' => '500.00', 'saldo' => '250.00']);
    ($this->entregar)($os, [0, 1]);
    $os->refresh()->forceFill(['status_etapa' => 'concluida'])->save();
    $v3 = (int) DB::table('comvis_os')->where('id', $os->id)->value('transaction_id');
    expect([$pago($v1), $pago($v2), $pago($v3)])->toBe([350.0, 80.0, 70.0])
        ->and([($this->venda)($v1)->payment_status, ($this->venda)($v2)->payment_status, ($this->venda)($v3)->payment_status])->toBe(['paid', 'paid', 'partial'])
        ->and($conta())->toBe(['recebido' => '500.00', 'saldo' => '250.00'])
        ->and($saldo->daOs($this->biz, (int) $os->id)['recebimentos'][0]['na_venda'])->toBe('500.00');
    // O que o cliente paga direto na venda também baixa o saldo da OS.
    DB::table('transaction_payments')->insert(['business_id' => $this->biz, 'transaction_id' => $v3, 'amount' => 250, 'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->user->id, 'payment_for' => $this->contato, 'created_at' => now(), 'updated_at' => now()]);
    expect($conta())->toBe(['recebido' => '750.00', 'saldo' => '0.00']);
});

it('UC-CVSDO-11 [V0] sinal estornado pela venda deixa de contar como recebido, e volta a faltar', function () {
    ($this->ligarTudo)();
    $os = ($this->abrir)();
    $saldo = app(SaldoDaOs::class);
    $conta = fn () => array_intersect_key($saldo->daOs($this->biz, (int) $os->id), ['recebido' => 1, 'saldo' => 1, 'estornado' => 1]);
    $saldo->receber($this->biz, (int) $os->id, 500, 'cash', null, $this->user->id);
    $v1 = (int) ($this->faturar)(($this->entregar)($os, [1, 1]))->assertCreated()->json('venda_id');
    expect($conta())->toEqual(['recebido' => '500.00', 'saldo' => '250.00', 'estornado' => '0.00']);
    // Conta à mão: a venda de 350 estorna 100 → recebido 400 e faltam 350.
    DB::table('transaction_payments')->insert(['business_id' => $this->biz, 'transaction_id' => $v1, 'amount' => 100, 'is_return' => 1, 'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->user->id, 'payment_for' => $this->contato, 'created_at' => now(), 'updated_at' => now()]);
    expect($conta())->toEqual(['recebido' => '400.00', 'saldo' => '350.00', 'estornado' => '100.00']);
    // Pagamento apagado na venda: só os 150 que ainda não entraram em venda continuam recebidos.
    DB::table('transaction_payments')->where('transaction_id', $v1)->delete();
    expect($conta())->toEqual(['recebido' => '150.00', 'saldo' => '600.00', 'estornado' => '350.00']);
    // Pagou de novo na OS: a venda em aberto recebe primeiro.
    $saldo->receber($this->biz, (int) $os->id, 600, 'cash', null, $this->user->id);
    expect($conta())->toMatchArray(['recebido' => '750.00', 'saldo' => '0.00'])->and((float) DB::table('transaction_payments')->where('transaction_id', $v1)->sum('amount'))->toBe(350.0);
});

it('UC-CVSDO-08 [V0] pagou depois da entrega cobrada: a venda em aberto recebe primeiro, e o resto espera a próxima', function () {
    ($this->ligarTudo)();
    $os = ($this->abrir)();
    $saldo = app(SaldoDaOs::class);
    $v1 = (int) ($this->faturar)(($this->entregar)($os, [1, 1]))->assertCreated()->json('venda_id');
    expect(($this->venda)($v1)->payment_status)->toBe('due');
    $r = $saldo->receber($this->biz, (int) $os->id, 400, 'cash', null, $this->user->id);
    expect(($this->venda)($v1)->payment_status)->toBe('paid')->and((string) $r->na_venda)->toBe('350.00'); // sobram 50
    expect(fn () => $saldo->desfazer($this->biz, (int) $r->id))->toThrow(DomainException::class);
    $v2 = (int) ($this->faturar)(($this->entregar)($os, [0, 1]))->assertCreated()->json('venda_id');
    expect((float) DB::table('transaction_payments')->where('transaction_id', $v2)->sum('amount'))->toBe(50.0)
        ->and($saldo->daOs($this->biz, (int) $os->id)['saldo'])->toBe('350.00'); // 750 − 400
    expect(fn () => $saldo->receber($this->biz, (int) $os->id, 350.01, 'cash', null, null))->toThrow(DomainException::class);
});
