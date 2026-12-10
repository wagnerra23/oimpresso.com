<?php

declare(strict_types=1);

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Domain\Devolucao\Services\BackfillOcorrenciasLegado;
use App\Domain\Devolucao\Services\DestinoDaDevolucao;
use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use App\Exceptions\SellReturnExceedsSold;
use App\Scopes\ScopeByBusiness;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * ADR 0465, onda 1, passo 2b — destino da mercadoria devolvida (decisão 6): linhas 6 e 7 da
 * tabela antes→depois. REGRA MESTRE, dupla prova: a conta à mão abaixo + a leitura do banco.
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4.
 *
 * CONTA À MÃO:
 *
 *   tenant 98 · local L (venda) e local A ("avarias") · produto P, custo cadastrado 6,00
 *   lote de compra em L: 10 un, 5 já vendidas (casadas com a venda) · estoque L 5 · A 0
 *   venda de 5 un × 10,00 = 50,00 · título 50,00 em aberto
 *
 *   linha 7  devolve 2 com destino A:
 *            entra em L (5 + 2 = 7), o lote volta a ter 3 vendidas (5 − 2)
 *            transferência L → A de 2 × 6,00 = 12,00: L 7 − 2 = 5 · A 0 + 2 = 2
 *            o lote casa a saída da transferência: vendidas 3 + 2 = 5 · entrada em A: 2 un, nada usado
 *            devolvido 2 · sell_return 20,00 · título 50,00 − 20,00 = 30,00
 *   cancela → a transferência some (L 5 + 2 = 7, A 0, lote 5 − 2 = 3) e a devolução sai de L
 *            (7 − 2 = 5, lote 3 + 2 = 5) · devolvido 0 · sem sell_return · título 50,00
 *            = exatamente o ANTES
 *   cancela com a mercadoria já usada em A → recusado, nada muda
 *
 *   linha 6  devolve 3 com motivo "personalizado" (padrão: perdas):
 *            rascunho e aguardando: nada muda; ao receber:
 *            entra em L (5 + 3 = 8), lote 5 − 3 = 2 vendidas
 *            ajuste ANORMAL em L de 3 × 6,00 = 18,00: L 8 − 3 = 5 · lote 3 ajustadas
 *            devolvido 3 · sell_return 30,00 · título 20,00
 *   cancela → o ajuste some (L 5 + 3 = 8, lote 0 ajustadas) e a devolução sai de L
 *            (8 − 3 = 5, lote 2 + 3 = 5 vendidas) · devolvido 0 · título 50,00 = o ANTES
 *
 *   motivo → depósito: "defeito" sem regra volta a L (1 un: L 6, A 0, sem transferência).
 *            Com a regra "defeito → A", mais 1 un: entra em L e vai para A (L 6, A 1).
 *
 *   tenant 99 · venda V 3 un × 40,00, estoque 9 · local da 99 como destino é recusado; nada do
 *   98 toca o 99.
 *
 * Depois de cada gravação, R2 e R3 conferem sem divergência para a venda do teste.
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

function ddvServico(): OcorrenciaDevolucaoVenda
{
    return app(OcorrenciaDevolucaoVenda::class);
}

function ddvAbertoDoTitulo(int $vendaId): ?float
{
    if (! Schema::hasTable('fin_titulos')) {
        return null;
    }
    $v = DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $vendaId)->whereNull('parcela_numero')->value('valor_aberto');

    return $v === null ? null : round((float) $v, 2);
}

/** Retrato do que a REGRA MESTRE vigia, mais os dois locais, o lote e os movimentos gerados. */
function ddvRetrato(object $t): array
{
    $dev = DB::table('transactions')->where('business_id', $t->bizId)->where('type', 'sell_return')
        ->where('return_parent_id', $t->venda['transaction_id']);
    $lote = DB::table('purchase_lines')->where('id', $t->loteId)->first();
    $nota = 'Devolução DV-%';

    return [
        'estoque_venda' => EstoqueFixture::currentStock($t->p, 0, $t->loc),
        'estoque_avarias' => EstoqueFixture::currentStock($t->p, 0, $t->locAvarias),
        'devolvido' => round((float) DB::table('transaction_sell_lines')->where('id', $t->venda['sell_line_id'])->value('quantity_returned'), 4),
        'lote_vendido' => round((float) $lote->quantity_sold, 4),
        'lote_ajustado' => round((float) $lote->quantity_adjusted, 4),
        'sell_return_total' => ($v = (clone $dev)->value('final_total')) === null ? null : round((float) $v, 2),
        'titulo_aberto' => ddvAbertoDoTitulo($t->venda['transaction_id']),
        'transferencias' => DB::table('transactions')->where('business_id', $t->bizId)->where('type', 'sell_transfer')->where('additional_notes', 'like', $nota)->count(),
        'ajustes' => DB::table('transactions')->where('business_id', $t->bizId)->where('type', 'stock_adjustment')->where('additional_notes', 'like', $nota)->count(),
    ];
}

function ddvRetratoVitima(object $t): array
{
    return [
        'estoque' => EstoqueFixture::currentStock($t->r, 0, $t->locOutro),
        'devolvido' => (float) DB::table('transaction_sell_lines')->where('id', $t->vendaOutro['sell_line_id'])->value('quantity_returned'),
        'transacoes' => DB::table('transactions')->where('business_id', $t->outroBizId)->count(),
        'ocorrencias' => DB::table('devolucao_ocorrencias')->where('business_id', $t->outroBizId)->count(),
    ];
}

function ddvSemDivergencia(int $bizId, int $vendaId): void
{
    $divergencias = array_values(array_filter(
        app(BackfillOcorrenciasLegado::class)->verificar($bizId),
        fn ($d) => $d['venda_id'] === $vendaId
    ));
    expect($divergencias)->toBe([]);
}

function ddvItem(int $bizId, DevolucaoOcorrencia $oc): DevolucaoOcorrenciaItem
{
    return DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
        ->where('business_id', $bizId)
        ->where('ocorrencia_id', $oc->id)
        ->orderBy('id')
        ->firstOrFail();
}

beforeEach(function () {
    // Regime das devoluções gravadas ANTES de 2026-12-10: abatem a parcela da venda. A regra nova
    // (sem escolha vira parcela a pagar, decisão do Luiz) está em DevolucaoSemEscolhaAPagarContratoTest.
    config(['financeiro.devolucao_a_pagar_desde' => '2999-01-01']);
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['devolucao_ocorrencias', 'devolucao_ocorrencia_itens', 'devolucao_motivo_destinos'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    expect($this->outroBizId)->not->toBe($this->bizId);
    $this->userId = EstoqueFixture::userId($this->bizId);

    // ── tenant 98 ──
    $this->loc = EstoqueFixture::locationId($this->bizId);
    $this->locAvarias = EstoqueFixture::locationId($this->bizId, '-AVARIAS');
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    $variacao = $this->p->variations[0]['variation_id'];
    DB::table('variations')->where('id', $variacao)->update(['default_purchase_price' => 6.00]);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 5.0);
    EstoqueFixture::setStock($this->p, 0, $this->locAvarias, 0.0);

    // Lote de compra em L: 10 un, das quais 5 casadas com a venda (o que a venda real grava).
    $compraId = (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'purchase', 'status' => 'received',
        'location_id' => $this->loc, 'payment_status' => 'paid', 'transaction_date' => now()->subDays(2),
        'total_before_tax' => 60, 'final_total' => 60, 'created_by' => $this->userId,
        'essentials_duration' => 0, 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2),
    ]);
    $this->loteId = (int) DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $compraId, 'product_id' => $this->p->productId, 'variation_id' => $variacao,
        'quantity' => 10, 'quantity_sold' => 5, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 6, 'purchase_price_inc_tax' => 6, 'item_tax' => 0,
        'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2),
    ]);
    $this->venda = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 5.0, 10.00);
    DB::table('transaction_sell_lines_purchase_lines')->insert([
        'sell_line_id' => $this->venda['sell_line_id'], 'purchase_line_id' => $this->loteId,
        'quantity' => 5, 'qty_returned' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $venda = \App\Transaction::findOrFail($this->venda['transaction_id']);
    $venda->final_total = 50.00;
    $venda->payment_status = 'due';
    $venda->save();

    // ── tenant 99 (vítima) ──
    $this->locOutro = EstoqueFixture::locationId($this->outroBizId);
    $this->r = EstoqueFixture::singleProduct($this->outroBizId);
    EstoqueFixture::setStock($this->r, 0, $this->locOutro, 9.0);
    $this->vendaOutro = EstoqueFixture::saleWithLine($this->r, 0, $this->locOutro, 3.0, 40.00);

    $this->devolver = fn (float $qtd, array $extra = []) => ddvServico()->registrar(
        $this->bizId,
        $this->venda['transaction_id'],
        [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => $qtd] + $extra],
        ['created_by' => $this->userId]
    );

    // ANTES — medido, não assumido.
    $this->antes = [
        'estoque_venda' => 5.0, 'estoque_avarias' => 0.0, 'devolvido' => 0.0,
        'lote_vendido' => 5.0, 'lote_ajustado' => 0.0, 'sell_return_total' => null,
        'titulo_aberto' => Schema::hasTable('fin_titulos') ? 50.0 : null,
        'transferencias' => 0, 'ajustes' => 0,
    ];
    expect(ddvRetrato($this))->toBe($this->antes);
    $this->vitima = ddvRetratoVitima($this);
});

it('[V0][E0] linha 7 · destino em outro local: entra no local da venda e é transferido; cancelar desfaz tudo', function () {
    $oc = ($this->devolver)(2.0, ['destino_location_id' => $this->locAvarias]);

    $titulo = Schema::hasTable('fin_titulos') ? 30.0 : null;
    expect(ddvRetrato($this))->toBe([
        'estoque_venda' => 5.0, 'estoque_avarias' => 2.0, 'devolvido' => 2.0,
        'lote_vendido' => 5.0, 'lote_ajustado' => 0.0, 'sell_return_total' => 20.0,
        'titulo_aberto' => $titulo, 'transferencias' => 1, 'ajustes' => 0,
    ]);

    $item = ddvItem($this->bizId, $oc);
    expect($item->destino_tipo)->toBe(DevolucaoOcorrenciaItem::DESTINO_ESTOQUE)
        ->and((int) $item->destino_location_id)->toBe($this->locAvarias)
        ->and($item->movimento_transaction_id)->not->toBeNull();

    $saida = DB::table('transactions')->where('id', $item->movimento_transaction_id)->first();
    $entrada = DB::table('transactions')->where('transfer_parent_id', $saida->id)->where('type', 'purchase_transfer')->first();
    expect($saida->type)->toBe('sell_transfer')
        ->and((int) $saida->business_id)->toBe($this->bizId)
        ->and((int) $saida->location_id)->toBe($this->loc)
        ->and($saida->status)->toBe('final')
        ->and(round((float) $saida->final_total, 2))->toBe(12.0)
        ->and((int) $entrada->location_id)->toBe($this->locAvarias)
        ->and($entrada->status)->toBe('received');
    $loteEntrada = DB::table('purchase_lines')->where('transaction_id', $entrada->id)->first();
    expect(round((float) $loteEntrada->quantity, 4))->toBe(2.0)
        ->and(round((float) $loteEntrada->purchase_price, 2))->toBe(6.0)
        ->and(round((float) $loteEntrada->quantity_sold, 4))->toBe(0.0);
    ddvSemDivergencia($this->bizId, $this->venda['transaction_id']);

    ddvServico()->cancelar($this->bizId, (int) $oc->id, 'Lançada no local errado');

    expect(ddvRetrato($this))->toBe($this->antes)
        ->and(DB::table('transactions')->whereIn('id', [$saida->id, $entrada->id])->count())->toBe(0)
        ->and(ddvItem($this->bizId, $oc)->movimento_transaction_id)->toBeNull()
        ->and(ddvRetratoVitima($this))->toBe($this->vitima);
    ddvSemDivergencia($this->bizId, $this->venda['transaction_id']);
});

it('[E0] linha 7 · com a mercadoria já usada no outro local, o cancelamento é recusado e nada muda', function () {
    $oc = ($this->devolver)(2.0, ['destino_location_id' => $this->locAvarias]);
    $saidaId = (int) ddvItem($this->bizId, $oc)->movimento_transaction_id;
    $entradaId = (int) DB::table('transactions')->where('transfer_parent_id', $saidaId)->value('id');
    // Simula 1 un vendida em A a partir do lote que a transferência criou.
    DB::table('purchase_lines')->where('transaction_id', $entradaId)->update(['quantity_sold' => 1]);
    $depois = ddvRetrato($this);

    expect(fn () => ddvServico()->cancelar($this->bizId, (int) $oc->id, 'Teste'))
        ->toThrow(SellReturnExceedsSold::class, 'já foi usada');

    expect(ddvRetrato($this))->toBe($depois)
        ->and(DB::table('devolucao_ocorrencias')->where('id', $oc->id)->value('estado'))->toBe(DevolucaoOcorrencia::ESTADO_CONCLUIDA);
});

it('[V0][E0] linha 6 · motivo "personalizado" vai para perdas: ajuste anormal só ao receber; cancelar desfaz tudo', function () {
    $oc = ddvServico()->criarRascunho($this->bizId, $this->venda['transaction_id'], [
        ['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 3, 'motivo' => 'personalizado'],
    ], ['created_by' => $this->userId]);
    $item = ddvItem($this->bizId, $oc);
    expect($item->destino_tipo)->toBe(DevolucaoOcorrenciaItem::DESTINO_PERDA)
        ->and((int) $item->destino_location_id)->toBe($this->loc)
        ->and(ddvRetrato($this))->toBe($this->antes);

    ddvServico()->confirmar($this->bizId, (int) $oc->id);
    expect(ddvRetrato($this))->toBe($this->antes);

    ddvServico()->receber($this->bizId, (int) $oc->id);

    $titulo = Schema::hasTable('fin_titulos') ? 20.0 : null;
    expect(ddvRetrato($this))->toBe([
        'estoque_venda' => 5.0, 'estoque_avarias' => 0.0, 'devolvido' => 3.0,
        'lote_vendido' => 2.0, 'lote_ajustado' => 3.0, 'sell_return_total' => 30.0,
        'titulo_aberto' => $titulo, 'transferencias' => 0, 'ajustes' => 1,
    ]);
    $ajuste = DB::table('transactions')->where('id', ddvItem($this->bizId, $oc)->movimento_transaction_id)->first();
    $linhaAjuste = DB::table('stock_adjustment_lines')->where('transaction_id', $ajuste->id)->first();
    expect($ajuste->type)->toBe('stock_adjustment')
        ->and($ajuste->adjustment_type)->toBe('abnormal')
        ->and((int) $ajuste->business_id)->toBe($this->bizId)
        ->and((int) $ajuste->location_id)->toBe($this->loc)
        ->and(round((float) $ajuste->final_total, 2))->toBe(18.0)
        ->and(round((float) $ajuste->total_amount_recovered, 2))->toBe(0.0)
        ->and(round((float) $linhaAjuste->quantity, 4))->toBe(3.0)
        ->and(round((float) $linhaAjuste->unit_price, 2))->toBe(6.0);
    ddvSemDivergencia($this->bizId, $this->venda['transaction_id']);

    ddvServico()->cancelar($this->bizId, (int) $oc->id, 'Cliente levou de volta');

    expect(ddvRetrato($this))->toBe($this->antes)
        ->and(DB::table('transactions')->where('id', $ajuste->id)->count())->toBe(0)
        ->and(ddvRetratoVitima($this))->toBe($this->vitima);
    ddvSemDivergencia($this->bizId, $this->venda['transaction_id']);
});

it('[V0][E0] motivo → depósito: sem regra o defeito volta ao local da venda; com a regra vai para avarias', function () {
    ($this->devolver)(1.0, ['motivo' => 'defeito']);
    expect(ddvRetrato($this))->toMatchArray([
        'estoque_venda' => 6.0, 'estoque_avarias' => 0.0, 'devolvido' => 1.0, 'transferencias' => 0, 'ajustes' => 0,
    ]);

    app(DestinoDaDevolucao::class)->definirPadrao($this->bizId, 'defeito', DevolucaoOcorrenciaItem::DESTINO_ESTOQUE, $this->locAvarias);
    $oc = ($this->devolver)(1.0, ['motivo' => 'defeito']);

    expect((int) ddvItem($this->bizId, $oc)->destino_location_id)->toBe($this->locAvarias)
        ->and(ddvRetrato($this))->toMatchArray([
            'estoque_venda' => 6.0, 'estoque_avarias' => 1.0, 'devolvido' => 2.0, 'transferencias' => 1, 'ajustes' => 0,
        ])
        ->and(DB::table('devolucao_motivo_destinos')->where('business_id', $this->bizId)->where('motivo', 'defeito')->count())->toBe(1)
        ->and(DB::table('devolucao_motivo_destinos')->where('business_id', $this->outroBizId)->count())->toBe(0);
    ddvSemDivergencia($this->bizId, $this->venda['transaction_id']);
});

it('[T0][E0] destino de outra empresa, motivo desconhecido e perda em outro local são recusados e nada muda', function () {
    expect(fn () => ($this->devolver)(1.0, ['destino_location_id' => $this->locOutro]))
        ->toThrow(SellReturnExceedsSold::class, 'não é desta empresa');
    expect(fn () => app(DestinoDaDevolucao::class)->definirPadrao($this->bizId, 'defeito', DevolucaoOcorrenciaItem::DESTINO_ESTOQUE, $this->locOutro))
        ->toThrow(SellReturnExceedsSold::class, 'não é desta empresa');
    expect(fn () => ($this->devolver)(1.0, ['motivo' => 'qualquer']))
        ->toThrow(SellReturnExceedsSold::class, 'Motivo de devolução desconhecido');
    expect(fn () => ($this->devolver)(1.0, ['destino_tipo' => 'perda', 'destino_location_id' => $this->locAvarias]))
        ->toThrow(SellReturnExceedsSold::class, 'local da venda');

    expect(ddvRetrato($this))->toBe($this->antes)
        ->and(DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->where('origem_transaction_id', $this->venda['transaction_id'])->count())->toBe(0)
        ->and(DB::table('devolucao_motivo_destinos')->whereIn('business_id', [$this->bizId, $this->outroBizId])->count())->toBe(0)
        ->and(ddvRetratoVitima($this))->toBe($this->vitima);
});
