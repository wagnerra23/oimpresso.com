<?php

declare(strict_types=1);

use App\Transaction;
use App\TransactionPayment;
use App\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\DevolucaoSemEscolhaAPagar;

uses(Tests\TestCase::class);

/**
 * Devolução SEM escolha financeira (API do Connector, tela antiga) — decisão do Luiz em
 * 2026-12-10 ("seguir caminho do Luiz"): a mesma regra da tela nova com "abater".
 *
 * - Venda com parcela em aberto: a parcela a receber da venda NÃO muda; nasce a parcela A PAGAR
 *   ao cliente (compensar no próximo acerto), e o Financeiro agrupa: 300,00 − 50,00 = 250,00.
 * - Venda quitada: nada é abatido; o devido vira a mesma parcela a pagar (o Financeiro paga ao
 *   cliente ou compensa no próximo acerto).
 * - Devolução antiga (gravada antes da regra, ou que já abateu) segue abatendo como antes.
 * - Tier 0: tudo na empresa da devolução; a 99 não é tocada.
 *
 * Regra mestre de valor: cada caso confere por dois caminhos — o título (receber da venda e
 * pagar da devolução) e o total a receber / a pagar do tenant, antes e depois. Tenant 98 (dono)
 * e 99 (vítima), ADR 0358; tudo dentro de transação desfeita no fim (`fin_titulos` não aceita
 * delete).
 *
 * Casos: UC-FDEV-20 · UC-FDEV-21 · UC-FDEV-22 · UC-FDEV-23 · UC-FDEV-24 · UC-DVREG-14
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Financeiro usa schema MySQL.');
    }

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    $this->userId = (int) (User::where('business_id', $this->bizId)->value('id') ?? 0);
    if ($this->userId === 0) {
        $this->markTestSkipped('Sem usuário no tenant de teste.');
    }
    $this->outroUserId = (int) (User::where('business_id', $this->outroBizId)->value('id') ?? $this->userId);
    $this->locationId = DB::table('business_locations')->where('business_id', $this->bizId)->value('id');
    $this->outroLocationId = DB::table('business_locations')->where('business_id', $this->outroBizId)->value('id');
    $this->contatoId = DB::table('contacts')->where('business_id', $this->bizId)->value('id');

    // A regra vale a partir de hoje (a data padrão da config é 2026-12-10).
    config(['financeiro.devolucao_a_pagar_desde' => '2026-12-10']);

    DB::beginTransaction();
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function dseVenda(int $biz, int $userId, ?int $locationId, ?int $contatoId, float $total): Transaction
{
    return Transaction::create([
        'business_id' => $biz,
        'location_id' => $locationId,
        'type' => 'sell',
        'status' => 'final',
        'payment_status' => 'due',
        'contact_id' => $contatoId,
        'invoice_no' => 'ZZ-DSE-'.Str::random(8),
        'transaction_date' => '2031-05-10 10:00:00',
        'total_before_tax' => $total,
        'final_total' => $total,
        'created_by' => $userId,
    ]);
}

/** Mesma forma do TransactionUtil::addSellReturn (caminho sem escolha). `$criadaEm` simula a antiga. */
function dseDevolucao(Transaction $venda, float $total, ?string $criadaEm = null): Transaction
{
    $dados = [
        'business_id' => $venda->business_id,
        'location_id' => $venda->location_id,
        'type' => 'sell_return',
        'status' => 'final',
        'payment_status' => 'due',
        'contact_id' => $venda->contact_id,
        'invoice_no' => 'ZZ-DSER-'.Str::random(8),
        'transaction_date' => '2031-05-12 10:00:00',
        'total_before_tax' => $total,
        'final_total' => $total,
        'return_parent_id' => $venda->id,
        'created_by' => $venda->created_by,
    ];
    if ($criadaEm !== null) {
        $dados['created_at'] = $criadaEm;
        $dados['updated_at'] = $criadaEm;
    }

    return Transaction::create($dados);
}

function dseTituloDaVenda(Transaction $venda): Titulo
{
    return Titulo::query()
        ->withoutGlobalScope(BusinessScopeImpl::class)
        ->where('business_id', $venda->business_id)
        ->where('origem', 'venda')
        ->where('origem_id', $venda->id)
        ->firstOrFail();
}

/** Parcelas a pagar da devolução (todas, canceladas inclusive), da mais antiga à mais nova. */
function dseAPagar(Transaction $devolucao)
{
    $base = DevolucaoSemEscolhaAPagar::chave((int) $devolucao->id);

    return Titulo::query()
        ->withoutGlobalScope(BusinessScopeImpl::class)
        ->where('business_id', $devolucao->business_id)
        ->where('tipo', 'pagar')
        ->where(fn ($q) => $q->where('origem_chave', $base)->orWhere('origem_chave', 'like', $base.'\\_v%'))
        ->orderBy('id')
        ->get();
}

/** Caminho (b): total em aberto do tenant, por tipo. */
function dseAberto(int $biz, string $tipo): float
{
    return round((float) DB::table('fin_titulos')
        ->where('business_id', $biz)
        ->where('tipo', $tipo)
        ->where('status', '!=', 'cancelado')
        ->whereNull('deleted_at')
        ->sum('valor_aberto'), 2);
}

function dseBaixasDeAbatimento(Transaction $devolucao): int
{
    return (int) DB::table('fin_titulo_baixas')
        ->where('business_id', $devolucao->business_id)
        ->where('meio_pagamento', 'compensacao')
        ->where('idempotency_key', 'like', 'dv\\_'.$devolucao->id.'%')
        ->count();
}

it('UC-FDEV-20 UC-DVREG-14 [V0] venda 300,00 em aberto, devolução 50,00 sem escolha: a parcela da venda segue 300,00 e nasce a parcela a pagar de 50,00; agrupar dá 250,00', function () {
    $venda = dseVenda($this->bizId, $this->userId, $this->locationId, $this->contatoId, 300.00);
    $receberAntes = dseAberto($this->bizId, 'receber');
    $pagarAntes = dseAberto($this->bizId, 'pagar');

    $devolucao = dseDevolucao($venda, 50.00);

    // Caminho (a): os títulos.
    $titulo = dseTituloDaVenda($venda);
    $aPagar = dseAPagar($devolucao);
    expect(round((float) $titulo->valor_aberto, 2))->toBe(300.0)
        ->and($titulo->status)->toBe('aberto')
        ->and(dseBaixasDeAbatimento($devolucao))->toBe(0)
        ->and($aPagar)->toHaveCount(1);
    $parcela = $aPagar->first();
    $meta = (array) $parcela->metadata;
    expect($parcela->tipo)->toBe('pagar')
        ->and(round((float) $parcela->valor_total, 2))->toBe(50.0)
        ->and(round((float) $parcela->valor_aberto, 2))->toBe(50.0)
        ->and((string) $parcela->forma_pagamento)->toBe('compensacao')
        ->and($parcela->vencimento->toDateString())->toBe(now()->toDateString())
        ->and((int) $parcela->cliente_id)->toBe((int) $this->contatoId)
        ->and((string) $parcela->origem_chave)->toBe('devolucao_venda_sr:'.$devolucao->id)
        ->and($meta['regra'])->toBe('sem_escolha')
        ->and($meta['agrupar_com'])->toBe([(string) $titulo->numero]);
    // Agrupando: 300,00 − 50,00 = 250,00 a receber do cliente.
    expect(round((float) $titulo->valor_aberto - (float) $parcela->valor_aberto, 2))->toBe(250.0);

    // Caminho (b): os totais do tenant — a receber não muda, a pagar sobe 50,00.
    expect(dseAberto($this->bizId, 'receber'))->toBe($receberAntes)
        ->and(round(dseAberto($this->bizId, 'pagar') - $pagarAntes, 2))->toBe(50.0);

    // Gravar de novo sem mudar o valor não duplica.
    app(\Modules\Financeiro\Services\DevolucaoVendaTituloService::class)->sincronizar($devolucao->fresh());
    expect(dseAPagar($devolucao))->toHaveCount(1);
});

it('UC-FDEV-21 [V0] venda 300,00 quitada, devolução 80,00 sem escolha: nada é abatido; nasce a parcela a pagar de 80,00 ao cliente', function () {
    $venda = dseVenda($this->bizId, $this->userId, $this->locationId, $this->contatoId, 300.00);
    TransactionPayment::create([
        'transaction_id' => $venda->id,
        'business_id' => $venda->business_id,
        'amount' => 300.00,
        'method' => 'cash',
        'paid_on' => '2031-05-11 10:00:00',
        'created_by' => $this->userId,
    ]);
    $venda->payment_status = 'paid';
    $venda->save();
    $receberAntes = dseAberto($this->bizId, 'receber');
    $pagarAntes = dseAberto($this->bizId, 'pagar');
    $abertoDaVendaAntes = round((float) DB::table('fin_titulos')->where('business_id', $this->bizId)
        ->where('origem', 'venda')->where('origem_id', $venda->id)->where('status', '!=', 'cancelado')->sum('valor_aberto'), 2);
    expect($abertoDaVendaAntes)->toBe(0.0);

    $devolucao = dseDevolucao($venda, 80.00);

    $aPagar = dseAPagar($devolucao);
    expect($aPagar)->toHaveCount(1)
        ->and(round((float) $aPagar->first()->valor_aberto, 2))->toBe(80.0)
        ->and((array) $aPagar->first()->metadata)->toHaveKey('agrupar_com', [])
        ->and(dseBaixasDeAbatimento($devolucao))->toBe(0);
    expect(dseAberto($this->bizId, 'receber'))->toBe($receberAntes)
        ->and(round(dseAberto($this->bizId, 'pagar') - $pagarAntes, 2))->toBe(80.0);
});

it('UC-FDEV-22 [V0] a devolução diminui de 50,00 para 30,00: a parcela de 50,00 é cancelada e nasce a de 30,00; excluir cancela tudo', function () {
    $venda = dseVenda($this->bizId, $this->userId, $this->locationId, $this->contatoId, 300.00);
    $pagarAntes = dseAberto($this->bizId, 'pagar');
    $devolucao = dseDevolucao($venda, 50.00);

    $devolucao->final_total = 30.00;
    $devolucao->total_before_tax = 30.00;
    $devolucao->save();

    $aPagar = dseAPagar($devolucao);
    expect($aPagar)->toHaveCount(2)
        ->and($aPagar[0]->status)->toBe('cancelado')
        ->and(round((float) $aPagar[1]->valor_total, 2))->toBe(30.0)
        ->and((string) $aPagar[1]->origem_chave)->toBe('devolucao_venda_sr:'.$devolucao->id.'_v2')
        ->and(round(dseAberto($this->bizId, 'pagar') - $pagarAntes, 2))->toBe(30.0)
        ->and(round((float) dseTituloDaVenda($venda)->valor_aberto, 2))->toBe(300.0);

    $devolucao->delete();

    expect(dseAPagar($devolucao)->every(fn ($t) => $t->status === 'cancelado'))->toBeTrue()
        ->and(dseAberto($this->bizId, 'pagar'))->toBe($pagarAntes);
});

it('UC-FDEV-23 [V0] devolução antiga segue como foi gravada: gravada antes da regra abate; a que já abateu continua abatendo; o comando não cria parcela', function () {
    // (1) Gravada antes de 2026-12-10: abate como antes (400,00 − 120,00 = 280,00), sem parcela a pagar.
    $venda = dseVenda($this->bizId, $this->userId, $this->locationId, $this->contatoId, 400.00);
    $pagarAntes = dseAberto($this->bizId, 'pagar');
    $antiga = dseDevolucao($venda, 120.00, '2026-11-20 10:00:00');
    expect(round((float) dseTituloDaVenda($venda)->valor_aberto, 2))->toBe(280.0)
        ->and(dseAPagar($antiga))->toHaveCount(0);

    // Editada depois da regra: segue abatendo por diferença (150,00 → aberto 250,00).
    $antiga->final_total = 150.00;
    $antiga->save();
    expect(round((float) dseTituloDaVenda($venda)->valor_aberto, 2))->toBe(250.0)
        ->and(dseAPagar($antiga))->toHaveCount(0);

    // (2) Gravada e abatida pelo código de antes (janela até o deploy): segue abatendo.
    config(['financeiro.devolucao_a_pagar_desde' => '2999-01-01']);
    $venda2 = dseVenda($this->bizId, $this->userId, $this->locationId, $this->contatoId, 200.00);
    $janela = dseDevolucao($venda2, 40.00);
    expect(round((float) dseTituloDaVenda($venda2)->valor_aberto, 2))->toBe(160.0);
    config(['financeiro.devolucao_a_pagar_desde' => '2026-12-10']);
    $janela->final_total = 60.00;
    $janela->save();
    expect(round((float) dseTituloDaVenda($venda2)->valor_aberto, 2))->toBe(140.0)
        ->and(dseAPagar($janela))->toHaveCount(0);

    // (3) O comando das antigas pula as novas e não cria parcela a pagar.
    $nova = dseDevolucao(dseVenda($this->bizId, $this->userId, $this->locationId, $this->contatoId, 90.00), 90.00);
    expect(Artisan::call('financeiro:devolucoes-abater', ['--business' => $this->bizId, '--apply' => true]))->toBe(0);
    expect(dseAPagar($nova))->toHaveCount(1)
        ->and(dseBaixasDeAbatimento($nova))->toBe(0)
        ->and(round(dseAberto($this->bizId, 'pagar') - $pagarAntes, 2))->toBe(90.0);
});

it('UC-FDEV-24 [T0] a parcela a pagar nasce só na empresa da devolução; a 99 não muda; devolução apontando venda de outra empresa não gera nada', function () {
    $receber99 = dseAberto($this->outroBizId, 'receber');
    $pagar99 = dseAberto($this->outroBizId, 'pagar');
    $titulos99 = (int) DB::table('fin_titulos')->where('business_id', $this->outroBizId)->count();

    // 98: devolução sem escolha → parcela a pagar no 98.
    $venda = dseVenda($this->bizId, $this->userId, $this->locationId, $this->contatoId, 300.00);
    $devolucao = dseDevolucao($venda, 50.00);
    expect(dseAPagar($devolucao))->toHaveCount(1)
        ->and((int) dseAPagar($devolucao)->first()->business_id)->toBe($this->bizId);

    // Nada no 99.
    expect(dseAberto($this->outroBizId, 'receber'))->toBe($receber99)
        ->and(dseAberto($this->outroBizId, 'pagar'))->toBe($pagar99)
        ->and((int) DB::table('fin_titulos')->where('business_id', $this->outroBizId)->count())->toBe($titulos99);

    // Devolução no 99 apontando a venda do 98 (dado torto): nenhuma parcela, em nenhuma empresa.
    $pagar98 = dseAberto($this->bizId, 'pagar');
    $torta = Transaction::create([
        'business_id' => $this->outroBizId,
        'location_id' => $this->outroLocationId ?? $venda->location_id,
        'type' => 'sell_return',
        'status' => 'final',
        'payment_status' => 'due',
        'contact_id' => null,
        'invoice_no' => 'ZZ-DSEX-'.Str::random(8),
        'transaction_date' => '2031-05-12 10:00:00',
        'total_before_tax' => 70.00,
        'final_total' => 70.00,
        'return_parent_id' => $venda->id,
        'created_by' => $this->outroUserId,
    ]);
    expect(dseAPagar($torta))->toHaveCount(0)
        ->and(dseAberto($this->outroBizId, 'pagar'))->toBe($pagar99)
        ->and(dseAberto($this->bizId, 'pagar'))->toBe($pagar98)
        ->and(round((float) dseTituloDaVenda($venda)->valor_aberto, 2))->toBe(300.0);
});
