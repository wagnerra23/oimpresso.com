<?php

declare(strict_types=1);
// @covers-us US-FISIO-022
// Cobre UC-FPK-11..13 (Fisio/Pacientes/Pacote.casos.md).

use App\Events\SellCreatedOrModified;
use App\Services\Sells\VendaPreenchida;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\Fisio\Entities\Pacote;
use Modules\Fisio\Entities\PacoteLancamento;
use Modules\Fisio\Listeners\LigarVendaAoPacote;
use Modules\Fisio\Services\Pacotes\SaldoDoPacote;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Vender e renovar o pacote pela venda do núcleo (US-FISIO-022). O botão leva à venda do
 * núcleo com paciente, serviço e `origem=fisio_pacote:<id>` (US-SELL-080); a venda finalizada
 * volta pelo evento real do núcleo (`SellCreatedOrModified`) e soma as sessões uma vez só.
 * O Fisio nunca grava valor nem título. Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite.
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['fisio_packages', 'fisio_package_ledger', 'transactions', 'transaction_sell_lines', 'fin_titulos'])) {
        $this->markTestSkipped($motivo);
    }
    if (! Schema::hasColumn('transactions', 'origem') || ! Schema::hasColumn('fisio_packages', 'product_id')) {
        $this->markTestSkipped('Colunas transactions.origem / fisio_packages.product_id ausentes — rode migrate.');
    }
    F::configurar();
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    F::pacote([$this->b98, $this->b99]);
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededSupportClientTenant());
    $this->pac = F::paciente($this->b98, $this->u98->id);
    $this->servico = EstoqueFixture::singleProduct($this->b98, false);
    $this->saldo = app(SaldoDoPacote::class);
});

/** Venda gravada no núcleo com a origem e uma linha do serviço; devolve o model, como o evento leva. */
function fprVenda(int $biz, int $contato, int $user, ?string $origem, ?object $servico = null, float $qtd = 1, string $status = 'final'): Transaction
{
    $id = (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'type' => 'sell', 'status' => $status, 'payment_status' => 'due',
        'contact_id' => $contato, 'created_by' => $user, 'essentials_duration' => 0,
        'transaction_date' => now(), 'final_total' => '500.00', 'total_before_tax' => '500.00',
        'origem' => $origem, 'created_at' => now(), 'updated_at' => now(),
    ]);
    if ($servico !== null) {
        DB::table('transaction_sell_lines')->insert([
            'transaction_id' => $id, 'product_id' => $servico->productId, 'variation_id' => $servico->variationId(),
            'quantity' => $qtd, 'quantity_returned' => 0, 'unit_price' => 250, 'unit_price_inc_tax' => 250,
            'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return Transaction::query()->findOrFail($id);
}

/**
 * O aviso do núcleo ao finalizar a venda, entregue ao listener do Fisio. Chamado direto para
 * não disparar os outros ouvintes do evento (NFC-e, Connector); a ligação do listener ao evento
 * é conferida no UC-FPK-12.
 */
function fprAviso(Transaction $venda): void
{
    app(LigarVendaAoPacote::class)->handle(new SellCreatedOrModified($venda));
}

it('UC-FPK-11 · "Renovar pacote" leva à venda do núcleo com o paciente, o serviço e a origem do pacote', function () {
    F::como($this, $this->u98);
    $pacote = $this->saldo->abrir($this->pac, '10 sessões', 10, null, 2, $this->u98->id, $this->servico->productId);

    $resumo = F::props($this, $this->u98, "/fisio/pacientes/{$this->pac->id}/pacote", 'Fisio/Pacientes/Pacote', 'pacote');
    expect($resumo['venda']['acao'])->toBe('vender')->and($resumo['venda']['com_servico'])->toBeTrue();

    $url = parse_url($resumo['venda']['link']);
    parse_str($url['query'] ?? '', $query);
    expect($url['path'])->toBe('/sells/create')
        ->and((int) $query['contact_id'])->toBe((int) $this->pac->contact_id)
        ->and((int) $query['product_id'])->toBe($this->servico->productId)
        ->and($query['origem'])->toBe('fisio_pacote:'.$pacote->id);

    // A tela de venda (US-SELL-080) entende o link: cliente do paciente e a origem do pacote.
    $prefill = app(VendaPreenchida::class)->paraTela($this->b98, $query, null, null);
    expect($prefill['cliente']['id'] ?? null)->toBe((int) $this->pac->contact_id)
        ->and($prefill['origem'])->toBe('fisio_pacote:'.$pacote->id);

    // Com a venda ligada, o mesmo botão passa a renovar.
    $this->saldo->ligarVenda($pacote, fprVenda($this->b98, $this->pac->contact_id, $this->u98->id, null)->id);
    expect(F::props($this, $this->u98, "/fisio/pacientes/{$this->pac->id}/pacote", 'Fisio/Pacientes/Pacote', 'pacote')['venda']['acao'])->toBe('renovar');
});

it('UC-FPK-12 · venda finalizada: liga ao pacote, a renovação soma as sessões uma vez só e não grava título', function () {
    F::como($this, $this->u98);
    $pacote = $this->saldo->abrir($this->pac, '10 sessões', 10, null, 2, $this->u98->id, $this->servico->productId);
    $this->saldo->consumir($pacote, $this->u98->id, 'agendamento:1');
    $titulos = DB::table('fin_titulos')->count();
    expect(collect(Event::getRawListeners()[SellCreatedOrModified::class] ?? [])->contains(fn ($l) => $l === [LigarVendaAoPacote::class, 'handle']))->toBeTrue();
    $origem = 'fisio_pacote:'.$pacote->id;

    // 1ª venda (vender): liga, sem crédito novo (as sessões entraram na abertura).
    $primeira = fprVenda($this->b98, $this->pac->contact_id, $this->u98->id, $origem, $this->servico);
    fprAviso($primeira);
    $p = Pacote::query()->findOrFail($pacote->id);
    expect($p->transaction_id)->toBe((int) $primeira->id)->and($this->saldo->saldo($p))->toBe(9);

    // Rascunho com a origem não conta.
    fprAviso(fprVenda($this->b98, $this->pac->contact_id, $this->u98->id, $origem, $this->servico, 1, 'draft'));
    expect($this->saldo->saldo($p))->toBe(9);

    // Renovação de 2 unidades do serviço: +20, e o mesmo aviso de novo não soma outra vez.
    $renovacao = fprVenda($this->b98, $this->pac->contact_id, $this->u98->id, $origem, $this->servico, 2);
    fprAviso($renovacao);
    fprAviso($renovacao);
    expect($this->saldo->saldo($p))->toBe(29)
        ->and($this->saldo->contratadas($p))->toBe(30)
        ->and($this->saldo->usadas($p))->toBe(1)
        ->and(PacoteLancamento::where('package_id', $p->id)->where('ref', 'venda:'.$renovacao->id)->count())->toBe(1)
        ->and($this->saldo->vendas($p))->toBe([(int) $primeira->id, (int) $renovacao->id])
        ->and(DB::table('fin_titulos')->count())->toBe($titulos);

    // Venda da renovação cancelada: sai só o que ela creditou; o pacote segue ativo.
    $renovacao->forceFill(['status' => 'cancelled'])->save();
    $p->refresh();
    expect($this->saldo->saldo($p))->toBe(9)->and($p->status)->toBe(Pacote::STATUS_ATIVO);
});

it('UC-FPK-13 · venda de outra empresa ou de outro cliente com a origem do pacote não mexe nele; a 99 não vê a tela', function () {
    F::como($this, $this->u98);
    $pacote = $this->saldo->abrir($this->pac, '4 sessões', 4, null, null, $this->u98->id);
    $origem = 'fisio_pacote:'.$pacote->id;

    fprAviso(fprVenda($this->b99, F::paciente($this->b99, $this->u99->id)->contact_id, $this->u99->id, $origem));
    fprAviso(fprVenda($this->b98, F::paciente($this->b98, $this->u98->id)->contact_id, $this->u98->id, $origem));

    $p = Pacote::query()->findOrFail($pacote->id);
    expect($p->transaction_id)->toBeNull()
        ->and($this->saldo->saldo($p))->toBe(4)
        ->and(PacoteLancamento::where('package_id', $p->id)->count())->toBe(1);

    F::como($this, $this->u99);
    $this->get("/fisio/pacientes/{$this->pac->id}/pacote")->assertNotFound();
});