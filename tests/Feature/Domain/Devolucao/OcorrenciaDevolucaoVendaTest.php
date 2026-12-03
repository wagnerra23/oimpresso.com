<?php

declare(strict_types=1);

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\BackfillOcorrenciasLegado;
use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use App\Exceptions\SellReturnExceedsSold;
use App\Scopes\ScopeByBusiness;
use App\Utils\TransactionUtil;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * ADR 0465, onda 1, passo 2 — serviço de ocorrências de devolução de venda e o addSellReturn como
 * adaptador. Cada teste é uma linha da tabela antes→depois da ADR (REGRA MESTRE, dupla prova:
 * a conta à mão abaixo + a leitura do banco). Tenants: 98 (dono) × 99 (vítima). Nunca biz=4.
 *
 * CONTA À MÃO (a mesma venda da ADR):
 *
 *   tenant 98 · local L · venda de 5 un × 10,00, sem imposto, sem desconto → 50,00
 *   estoque de P em L depois da venda: 5 · título a receber da venda: 50,00 em aberto
 *
 *   linha 1  devolve 3            → DV-a (3 un, 30,00) · quantity_returned 3 · estoque 8
 *                                   sell_return 30,00 · título em aberto 50,00 − 30,00 = 20,00
 *   linha 2  devolve mais 2       → DV-a+1 (2 un, 20,00) · quantity_returned 5 · estoque 10
 *                                   sell_return 30,00 + 20,00 = 50,00 · título 0,00
 *   linha 3  tenta mais 1         → recusado (saldo 5 − 5 = 0) · nada muda
 *   linha 4  rascunho de 2        → nada muda (estoque 5, nenhum sell_return, título 50,00)
 *            confirmado (aguarda) → estoque 5 · reserva 2: pedir 4 é recusado (cabem 5 − 2 = 3)
 *            recebido             → quantity_returned 2 · estoque 7 · sell_return 20,00
 *   linha 5  cancela DV-a+1       → estoque 10 − 2 = 8 · quantity_returned 3 · sell_return 30,00
 *                                   título volta a 20,00
 *   linha 8  devolução antiga de 3 (sem ocorrência) e o caminho antigo pede total 5
 *                                 → ganha a ocorrência `legado` (3 un, 30,00, copiada) e uma `api`
 *                                   de 2 un, 20,00 · sell_return 50,00 · estoque 10
 *   linha 9  API pede total 3, depois total 5 → ocorrências `api` de 3 (30,00) e de 2 (20,00)
 *                                   · quantity_returned 5 · estoque 10 · sell_return 50,00 (um só)
 *   linha 10 API pede total 2 depois de 3 → recusado · nada muda
 *
 *   As linhas 6 e 7 (destino em perdas e em outro local) chegam no passo 2b: por enquanto o
 *   serviço RECUSA esses destinos e nada é gravado (teste no fim).
 *
 *   tenant 99 · venda V: 3 un × 40,00 · estoque R 9 → nada do 98 toca o 99, e vice-versa.
 *
 * Depois de cada gravação, R2 e R3 conferem sem divergência para as vendas do teste
 * (BackfillOcorrenciasLegado::verificar, filtrado pelas vendas criadas aqui).
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

function odvServico(): OcorrenciaDevolucaoVenda
{
    return app(OcorrenciaDevolucaoVenda::class);
}

/** Caminho antigo "total por linha" (API do Connector chama exatamente isto). */
function odvTotalPorLinha(int $bizId, int $vendaId, int $linhaId, float $total): \App\Transaction
{
    return app(TransactionUtil::class)->addSellReturn([
        'transaction_id' => $vendaId,
        'discount_type' => 'fixed',
        'discount_amount' => 0,
        'products' => [['sell_line_id' => $linhaId, 'quantity' => $total]],
    ], $bizId, EstoqueFixture::userId($bizId), false);
}

function odvAbertoDoTitulo(int $vendaId): ?float
{
    if (! Schema::hasTable('fin_titulos')) {
        return null;
    }
    $v = DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $vendaId)->whereNull('parcela_numero')->value('valor_aberto');

    return $v === null ? null : round((float) $v, 2);
}

/** Retrato do que a REGRA MESTRE vigia: estoque, quantidade devolvida, sell_return e título. */
function odvRetrato(object $t): array
{
    $dev = DB::table('transactions')->where('business_id', $t->bizId)->where('type', 'sell_return')
        ->where('return_parent_id', $t->venda['transaction_id']);

    return [
        'estoque' => EstoqueFixture::currentStock($t->p, 0, $t->loc),
        'devolvido' => round((float) DB::table('transaction_sell_lines')->where('id', $t->venda['sell_line_id'])->value('quantity_returned'), 4),
        'sell_returns' => (clone $dev)->count(),
        'sell_return_total' => ($v = (clone $dev)->value('final_total')) === null ? null : round((float) $v, 2),
        'titulo_aberto' => odvAbertoDoTitulo($t->venda['transaction_id']),
        'ocorrencias_ativas' => DB::table('devolucao_ocorrencias')->where('business_id', $t->bizId)
            ->where('origem_transaction_id', $t->venda['transaction_id'])->whereNull('cancelada_em')->count(),
    ];
}

/** Retrato do tenant 99: nada do que o 98 faz pode mexer aqui. */
function odvRetratoVitima(object $t): array
{
    return [
        'estoque' => EstoqueFixture::currentStock($t->r, 0, $t->locOutro),
        'devolvido' => (float) DB::table('transaction_sell_lines')->where('id', $t->vendaOutro['sell_line_id'])->value('quantity_returned'),
        'sell_returns' => DB::table('transactions')->where('business_id', $t->outroBizId)->where('type', 'sell_return')->count(),
        'ocorrencias' => DB::table('devolucao_ocorrencias')->where('business_id', $t->outroBizId)->count(),
    ];
}

/** R2 e R3 sem divergência nas vendas deste teste. */
function odvSemDivergencia(int $bizId, array $vendaIds): void
{
    $divergencias = array_values(array_filter(
        app(BackfillOcorrenciasLegado::class)->verificar($bizId),
        fn ($d) => in_array($d['venda_id'], $vendaIds, true)
    ));
    expect($divergencias)->toBe([]);
}

/** Itens da ocorrência, sem o escopo de sessão (o teste filtra o business_id à mão). */
function odvItens(int $bizId, DevolucaoOcorrencia $oc)
{
    return \App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
        ->where('business_id', $bizId)
        ->where('ocorrencia_id', $oc->id)
        ->orderBy('id')
        ->get();
}

function odvOcorrencias(int $bizId, int $vendaId)
{
    return DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
        ->where('business_id', $bizId)
        ->where('origem_transaction_id', $vendaId)
        ->orderBy('id');
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['transactions', 'transaction_sell_lines', 'devolucao_ocorrencias', 'devolucao_ocorrencia_itens'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o isolamento é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);
    $this->userId = EstoqueFixture::userId($this->bizId);

    // ── tenant 98: venda de 5 × 10,00, estoque pós-venda 5, título de 50,00 em aberto ──
    $this->loc = EstoqueFixture::locationId($this->bizId);
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 5.0);
    $this->venda = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 5.0, 10.00);
    // Eloquent, para o TransactionObserver do Financeiro abrir o título da venda.
    $venda = \App\Transaction::findOrFail($this->venda['transaction_id']);
    $venda->final_total = 50.00;
    $venda->payment_status = 'due';
    $venda->save();

    // ── tenant 99 (vítima) ──
    $this->locOutro = EstoqueFixture::locationId($this->outroBizId);
    $this->r = EstoqueFixture::singleProduct($this->outroBizId);
    EstoqueFixture::setStock($this->r, 0, $this->locOutro, 9.0);
    $this->vendaOutro = EstoqueFixture::saleWithLine($this->r, 0, $this->locOutro, 3.0, 40.00);

    $this->devolver = fn (float $qtd) => odvServico()->registrar(
        $this->bizId,
        $this->venda['transaction_id'],
        [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => $qtd]],
        ['created_by' => $this->userId]
    );

    // ANTES — medido, não assumido.
    $titulo = Schema::hasTable('fin_titulos') ? 50.0 : null;
    expect(odvRetrato($this))->toBe([
        'estoque' => 5.0, 'devolvido' => 0.0, 'sell_returns' => 0, 'sell_return_total' => null,
        'titulo_aberto' => $titulo, 'ocorrencias_ativas' => 0,
    ]);
    $this->vitima = odvRetratoVitima($this);
});

it('[V0][E0] linha 1 · primeira devolução de 3: ocorrência nova, sell_return 30,00, estoque +3 e título abatido', function () {
    $oc = ($this->devolver)(3.0);

    expect($oc->estado)->toBe(DevolucaoOcorrencia::ESTADO_CONCLUIDA)
        ->and($oc->canal)->toBe(DevolucaoOcorrencia::CANAL_TELA)
        ->and($oc->numero)->toBe(DevolucaoOcorrencia::formatarNumero('venda', (int) $oc->sequencial))
        ->and($oc->efetivada_em)->not->toBeNull()
        ->and(round((float) $oc->total, 2))->toBe(30.0)
        ->and(round((float) $oc->total_antes_imposto, 2))->toBe(30.0)
        ->and(odvItens($this->bizId, $oc))->toHaveCount(1)
        ->and(round((float) odvItens($this->bizId, $oc)[0]->quantidade, 4))->toBe(3.0)
        ->and(round((float) odvItens($this->bizId, $oc)[0]->total, 2))->toBe(30.0);

    $sellReturnId = (int) DB::table('transactions')->where('type', 'sell_return')->where('return_parent_id', $this->venda['transaction_id'])->value('id');
    expect((int) $oc->fresh()->acumulador_transaction_id)->toBe($sellReturnId);

    expect(odvRetrato($this))->toBe([
        'estoque' => 8.0, 'devolvido' => 3.0, 'sell_returns' => 1, 'sell_return_total' => 30.0,
        'titulo_aberto' => Schema::hasTable('fin_titulos') ? 20.0 : null, 'ocorrencias_ativas' => 1,
    ]);
    odvSemDivergencia($this->bizId, [$this->venda['transaction_id']]);
    expect(odvRetratoVitima($this))->toBe($this->vitima);
});

it('[V0][E0] linha 2 · depois devolve mais 2: soma no acumulado (5), sell_return 50,00 e título zerado', function () {
    $a = ($this->devolver)(3.0);
    $b = ($this->devolver)(2.0);

    expect((int) $b->sequencial)->toBe((int) $a->sequencial + 1)
        ->and(round((float) $b->total, 2))->toBe(20.0);
    expect(odvRetrato($this))->toBe([
        'estoque' => 10.0, 'devolvido' => 5.0, 'sell_returns' => 1, 'sell_return_total' => 50.0,
        'titulo_aberto' => Schema::hasTable('fin_titulos') ? 0.0 : null, 'ocorrencias_ativas' => 2,
    ]);
    // As duas ocorrências apontam para o MESMO sell_return (acumulado único).
    expect(odvOcorrencias($this->bizId, $this->venda['transaction_id'])->distinct()->pluck('acumulador_transaction_id')->all())->toHaveCount(1);
    odvSemDivergencia($this->bizId, [$this->venda['transaction_id']]);
});

it('[E0] linha 3 · tentar devolver mais 1 depois de 5 é recusado e nada muda', function () {
    ($this->devolver)(3.0);
    ($this->devolver)(2.0);
    $antes = odvRetrato($this);

    expect(fn () => ($this->devolver)(1.0))->toThrow(SellReturnExceedsSold::class, 'passa do saldo');

    expect(odvRetrato($this))->toBe($antes);
    expect(odvServico()->saldoPorLinha($this->bizId, $this->venda['transaction_id'])[$this->venda['sell_line_id']])
        ->toBe(['vendida' => 5.0, 'devolvida' => 5.0, 'reservada' => 0.0, 'saldo' => 0.0]);
});

it('[V0][E0] linha 4 · rascunho não mexe em nada; confirmado reserva o saldo; recebido efetiva', function () {
    $antes = odvRetrato($this);
    $rascunho = odvServico()->criarRascunho(
        $this->bizId,
        $this->venda['transaction_id'],
        [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 2, 'motivo' => 'Defeito']],
        ['created_by' => $this->userId, 'motivo_geral' => 'Cliente voltou com 2']
    );
    expect($rascunho->estado)->toBe(DevolucaoOcorrencia::ESTADO_RASCUNHO)
        ->and($rascunho->efetivada_em)->toBeNull()
        ->and($rascunho->acumulador_transaction_id)->toBeNull()
        ->and(round((float) $rascunho->total, 2))->toBe(20.0);
    // Rascunho: nenhum valor, estoque ou título muda (só a ocorrência existe).
    expect(odvRetrato($this))->toBe(array_merge($antes, ['ocorrencias_ativas' => 1]));

    // Confirmado: aguarda o recebimento, reserva 2 e ainda não mexe no estoque.
    $confirmada = odvServico()->confirmar($this->bizId, (int) $rascunho->id);
    expect($confirmada->estado)->toBe(DevolucaoOcorrencia::ESTADO_AGUARDANDO_RECEBIMENTO);
    expect(odvRetrato($this))->toBe(array_merge($antes, ['ocorrencias_ativas' => 1]));
    expect(odvServico()->saldoPorLinha($this->bizId, $this->venda['transaction_id'])[$this->venda['sell_line_id']])
        ->toBe(['vendida' => 5.0, 'devolvida' => 0.0, 'reservada' => 2.0, 'saldo' => 3.0]);
    // A reserva vale: pedir 4 passa do saldo (cabem 3).
    expect(fn () => ($this->devolver)(4.0))->toThrow(SellReturnExceedsSold::class, 'passa do saldo');

    // Recebido: efetiva.
    $recebida = odvServico()->receber($this->bizId, (int) $rascunho->id);
    expect($recebida->estado)->toBe(DevolucaoOcorrencia::ESTADO_CONCLUIDA)
        ->and($recebida->efetivada_em)->not->toBeNull();
    expect(odvRetrato($this))->toBe([
        'estoque' => 7.0, 'devolvido' => 2.0, 'sell_returns' => 1, 'sell_return_total' => 20.0,
        'titulo_aberto' => Schema::hasTable('fin_titulos') ? 30.0 : null, 'ocorrencias_ativas' => 1,
    ]);
    odvSemDivergencia($this->bizId, [$this->venda['transaction_id']]);

    // Só rascunho se exclui; efetivada se cancela.
    expect(fn () => odvServico()->excluirRascunho($this->bizId, (int) $rascunho->id))
        ->toThrow(SellReturnExceedsSold::class, 'Só rascunho');
    $outro = odvServico()->criarRascunho($this->bizId, $this->venda['transaction_id'], [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 1]]);
    odvServico()->excluirRascunho($this->bizId, (int) $outro->id);
    expect(odvOcorrencias($this->bizId, $this->venda['transaction_id'])->where('id', $outro->id)->exists())->toBeFalse();
    expect(DB::table('devolucao_ocorrencia_itens')->where('ocorrencia_id', $outro->id)->count())->toBe(0);
});

it('[V0][E0] linha 5 · cancelar DV de 2 desfaz exatamente o que ela fez; cancelar tudo apaga o sell_return', function () {
    $a = ($this->devolver)(3.0);
    $b = ($this->devolver)(2.0);

    $cancelada = odvServico()->cancelar($this->bizId, (int) $b->id, 'Lançada a mais');
    expect($cancelada->estado)->toBe(DevolucaoOcorrencia::ESTADO_CANCELADA)
        ->and($cancelada->cancelada_em)->not->toBeNull()
        ->and($cancelada->motivo_cancelamento)->toBe('Lançada a mais');
    expect(odvRetrato($this))->toBe([
        'estoque' => 8.0, 'devolvido' => 3.0, 'sell_returns' => 1, 'sell_return_total' => 30.0,
        'titulo_aberto' => Schema::hasTable('fin_titulos') ? 20.0 : null, 'ocorrencias_ativas' => 1,
    ]);
    odvSemDivergencia($this->bizId, [$this->venda['transaction_id']]);

    // Não se cancela duas vezes, nem sem motivo.
    expect(fn () => odvServico()->cancelar($this->bizId, (int) $b->id, 'de novo'))->toThrow(SellReturnExceedsSold::class, 'já está cancelada');
    expect(fn () => odvServico()->cancelar($this->bizId, (int) $a->id, '  '))->toThrow(SellReturnExceedsSold::class, 'motivo');

    // Cancelar a última: o acumulado zera e o sell_return sai, como a exclusão antiga fazia.
    odvServico()->cancelar($this->bizId, (int) $a->id, 'Cliente desistiu');
    expect(odvRetrato($this))->toBe([
        'estoque' => 5.0, 'devolvido' => 0.0, 'sell_returns' => 0, 'sell_return_total' => null,
        'titulo_aberto' => Schema::hasTable('fin_titulos') ? 50.0 : null, 'ocorrencias_ativas' => 0,
    ]);
    odvSemDivergencia($this->bizId, [$this->venda['transaction_id']]);
});

it('[V0][E0] exclusão antiga (destroy) cancela as ocorrências efetivadas e deixa rascunho e reserva', function () {
    ($this->devolver)(3.0);
    ($this->devolver)(1.0);
    $aguardando = odvServico()->confirmar($this->bizId, (int) odvServico()->criarRascunho(
        $this->bizId, $this->venda['transaction_id'], [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 1]]
    )->id);
    $sellReturnId = (int) DB::table('transactions')->where('type', 'sell_return')->where('return_parent_id', $this->venda['transaction_id'])->value('id');

    odvServico()->excluirDevolucao($this->bizId, $sellReturnId, 'Excluída pela tela');

    expect(odvRetrato($this))->toBe([
        'estoque' => 5.0, 'devolvido' => 0.0, 'sell_returns' => 0, 'sell_return_total' => null,
        'titulo_aberto' => Schema::hasTable('fin_titulos') ? 50.0 : null, 'ocorrencias_ativas' => 1,
    ]);
    expect($aguardando->fresh()->estado)->toBe(DevolucaoOcorrencia::ESTADO_AGUARDANDO_RECEBIMENTO);
    odvSemDivergencia($this->bizId, [$this->venda['transaction_id']]);
});

it('[V0][E0] linha 8 · devolução antiga sem ocorrência ganha a `legado` (copiada) antes do aumento pelo caminho antigo', function () {
    // A devolução que já existe hoje em produção: gravada pelo addSellReturn antigo, sem ocorrência.
    DB::table('transaction_sell_lines')->where('id', $this->venda['sell_line_id'])->update(['quantity_returned' => 3]);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 8.0);
    $antigo = (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->bizId, 'location_id' => $this->loc, 'type' => 'sell_return', 'status' => 'final',
        'payment_status' => 'due', 'return_parent_id' => $this->venda['transaction_id'], 'invoice_no' => 'ODV-' . uniqid(),
        'transaction_date' => '2001-11-05 10:00:00', 'total_before_tax' => 30, 'tax_amount' => 0,
        'discount_type' => 'fixed', 'discount_amount' => 0, 'final_total' => 30,
        'created_by' => $this->userId, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $sellReturn = odvTotalPorLinha($this->bizId, $this->venda['transaction_id'], $this->venda['sell_line_id'], 5.0);

    expect((int) $sellReturn->id)->toBe($antigo); // o mesmo sell_return, atualizado
    $ocorrencias = odvOcorrencias($this->bizId, $this->venda['transaction_id'])->get();
    expect($ocorrencias->pluck('canal')->all())->toBe([DevolucaoOcorrencia::CANAL_LEGADO, DevolucaoOcorrencia::CANAL_API]);
    // A legado é cópia do que existia: 3 un e 30,00, efetivada na data antiga.
    expect(round((float) $ocorrencias[0]->total, 2))->toBe(30.0)
        ->and(round((float) odvItens($this->bizId, $ocorrencias[0])->sum('quantidade'), 4))->toBe(3.0)
        ->and($ocorrencias[0]->efetivada_em->format('Y-m-d'))->toBe('2001-11-05')
        ->and(round((float) $ocorrencias[1]->total, 2))->toBe(20.0)
        ->and(round((float) odvItens($this->bizId, $ocorrencias[1])->sum('quantidade'), 4))->toBe(2.0);
    expect(odvRetrato($this))->toMatchArray([
        'estoque' => 10.0, 'devolvido' => 5.0, 'sell_returns' => 1, 'sell_return_total' => 50.0, 'ocorrencias_ativas' => 2,
    ]);
    odvSemDivergencia($this->bizId, [$this->venda['transaction_id']]);
});

it('[V0][E0] linha 9 · API pede total 3 e depois total 5: duas ocorrências `api` e um sell_return de 50,00', function () {
    $primeiro = odvTotalPorLinha($this->bizId, $this->venda['transaction_id'], $this->venda['sell_line_id'], 3.0);
    $segundo = odvTotalPorLinha($this->bizId, $this->venda['transaction_id'], $this->venda['sell_line_id'], 5.0);

    expect((int) $segundo->id)->toBe((int) $primeiro->id)
        ->and(round((float) $segundo->final_total, 2))->toBe(50.0);
    $ocorrencias = odvOcorrencias($this->bizId, $this->venda['transaction_id'])->get();
    expect($ocorrencias->pluck('canal')->all())->toBe([DevolucaoOcorrencia::CANAL_API, DevolucaoOcorrencia::CANAL_API])
        ->and($ocorrencias->map(fn ($o) => round((float) $o->total, 2))->all())->toBe([30.0, 20.0]);
    expect(odvRetrato($this))->toBe([
        'estoque' => 10.0, 'devolvido' => 5.0, 'sell_returns' => 1, 'sell_return_total' => 50.0,
        'titulo_aberto' => Schema::hasTable('fin_titulos') ? 0.0 : null, 'ocorrencias_ativas' => 2,
    ]);
    odvSemDivergencia($this->bizId, [$this->venda['transaction_id']]);

    // Pedir de novo o mesmo total não cria ocorrência nem muda valor.
    odvTotalPorLinha($this->bizId, $this->venda['transaction_id'], $this->venda['sell_line_id'], 5.0);
    expect(odvOcorrencias($this->bizId, $this->venda['transaction_id'])->count())->toBe(2);
    expect(odvRetrato($this)['sell_return_total'])->toBe(50.0);
});

it('[E0] linha 10 · API pede total 2 depois de 3: recusado e nada muda', function () {
    odvTotalPorLinha($this->bizId, $this->venda['transaction_id'], $this->venda['sell_line_id'], 3.0);
    $antes = odvRetrato($this);

    expect(fn () => odvTotalPorLinha($this->bizId, $this->venda['transaction_id'], $this->venda['sell_line_id'], 2.0))
        ->toThrow(SellReturnExceedsSold::class, 'não pode diminuir');

    expect(odvRetrato($this))->toBe($antes);
});

it('[T0] a empresa 99 não enxerga nem altera a venda e as ocorrências da 98, e vice-versa', function () {
    $oc98 = ($this->devolver)(3.0);
    $antes98 = odvRetrato($this);

    // 99 tentando a venda da 98, e a ocorrência da 98.
    expect(fn () => odvServico()->registrar($this->outroBizId, $this->venda['transaction_id'], [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 1]]))
        ->toThrow(ModelNotFoundException::class);
    expect(fn () => odvServico()->cancelar($this->outroBizId, (int) $oc98->id, 'invasão'))
        ->toThrow(ModelNotFoundException::class);
    expect(fn () => odvServico()->saldoPorLinha($this->outroBizId, $this->venda['transaction_id']))
        ->toThrow(ModelNotFoundException::class);
    // 98 tentando devolver a linha da venda da 99 dentro da própria venda.
    expect(fn () => odvServico()->registrar($this->bizId, $this->venda['transaction_id'], [['sell_line_id' => $this->vendaOutro['sell_line_id'], 'quantidade' => 1]]))
        ->toThrow(SellReturnExceedsSold::class, 'não pertence a esta venda');
    expect(odvRetrato($this))->toBe($antes98);
    expect(odvRetratoVitima($this))->toBe($this->vitima);

    // A 99 devolve a própria venda: numeração e acumulado dela, sem tocar a 98.
    $oc99 = odvServico()->registrar($this->outroBizId, $this->vendaOutro['transaction_id'], [['sell_line_id' => $this->vendaOutro['sell_line_id'], 'quantidade' => 1]]);
    expect((int) $oc99->business_id)->toBe($this->outroBizId)
        ->and(round((float) $oc99->total, 2))->toBe(40.0);
    expect(EstoqueFixture::currentStock($this->r, 0, $this->locOutro))->toBe(10.0);
    expect(odvRetrato($this))->toBe($antes98);
});

it('[E0] linhas 6 e 7 ainda não entram: destino em perdas ou em outro local é recusado e nada é gravado', function () {
    $antes = odvRetrato($this);
    $outroLocal = EstoqueFixture::locationId($this->bizId, 'avarias');

    expect(fn () => odvServico()->registrar($this->bizId, $this->venda['transaction_id'], [
        ['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 1, 'destino_tipo' => 'perda'],
    ]))->toThrow(SellReturnExceedsSold::class, 'próxima etapa');
    expect(fn () => odvServico()->registrar($this->bizId, $this->venda['transaction_id'], [
        ['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 1, 'destino_location_id' => $outroLocal],
    ]))->toThrow(SellReturnExceedsSold::class, 'próxima etapa');

    expect(odvRetrato($this))->toBe($antes);
});
