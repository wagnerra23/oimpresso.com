<?php

// @covers-us US-SELL-066

declare(strict_types=1);

use App\Business;
use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\ConsignacaoDaVenda;
use App\Transaction;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Onda 8 do roteiro "Devolução V3.2 em produção" — Vendas › consignação (remessa ao revendedor e acerto).
 * Chave própria VENDAS_CONSIGNACAO (desligada por padrão; ligada = como abaixo).
 *
 * Decisões do Luiz (2026-12-14): remessa sem nota por padrão (guarda "com nota", NF-e depois); o estoque
 * da loja BAIXA na remessa e a lista mostra o que está em poder do revendedor; o vendido no acerto vira
 * venda normal em nome do revendedor; crédito do revendedor = crédito do cliente (saldo do contato); vale
 * o preço da remessa; caixa fechado não se altera.
 *
 * UCs de tela: Sells/Consignacao/Index.casos.md (UC-CONS-*), Acerto.casos.md (UC-CONSAC-*) e
 * SellReturn/Create.casos.md (UC-SRCRE-12).
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4.
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   loja L do 98 com 50 un do produto P (lote de entrada de 50); depósito D com 0;
 *   revendedor R; preço combinado na remessa 35,00
 *
 *   remessa CS: 20 un saem para R
 *     estoque L 50 → 30 · lotes L 50 → 30 · em poder 0 → 20 (valor 700,00) · a receber 0
 *   acerto 1 (dinheiro): vendeu 12, volta 5 para L, ficam 3
 *     estoque L 30 + 12 + 5 − 12 (venda) = 35 · em poder 20 → 3 · venda 12 × 35 = 420,00 paga
 *     caixa aberto +420,00 · remessa continua ABERTA
 *   acerto 2 (a prazo, 30 dias): vendeu 3, volta 0
 *     estoque L 35 · em poder 3 → 0 · venda 3 × 35 = 105,00 a receber · remessa ENCERRADA
 *   cancelar o acerto 2 → volta ao ANTES dele: em poder 3, L 35, venda de 105 some, remessa aberta
 *   cancelar o acerto 1 → em poder 20, L 30, venda de 420 some (o caixa perde os 420)
 *   cancelar a remessa  → L 50, lotes 50, em poder 0, remessa cancelada
 *
 *   volta para outro depósito (D): vendeu 0, volta 20 → L 30 · D 0 → 20 · sem venda · remessa encerrada
 *   crédito do revendedor (saldo 100,00): vendeu 4 → 140,00 = 100,00 do crédito + 40,00 a receber;
 *     saldo 100 → 0; cancelar → saldo 0 → 100
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 * Prefixo `cs8` nas funções (o escopo global do Pest é compartilhado).
 */
uses(DatabaseTransactions::class);

function cs8Usuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'CS8 Consignacao',
        'username' => 'cs8_'.uniqid(),
        'password' => bcrypt('ci'),
        'business_id' => $bizId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $user = User::findOrFail($id);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
        $user->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function cs8Como(object $test, User $user): void
{
    // Como o SetSessionData: a empresa vai na sessão como objeto (a venda do acerto lê
    // `session('business')->enable_rp` nos pontos de fidelidade).
    $negocio = Business::findOrFail((int) $user->business_id);
    $negocio->forceFill([
        'date_format' => 'd/m/Y',
        'time_format' => 24,
        'currency_precision' => 2,
        'quantity_precision' => 2,
        'enabled_modules' => [],
        'ref_no_prefixes' => ['stock_transfer' => 'CS8T', 'sell_payment' => 'CS8P'],
        'enable_rp' => 0,
    ]);
    $test->actingAs($user)->withSession([
        'user' => ['id' => $user->id, 'business_id' => (int) $user->business_id],
        'business' => $negocio,
        'currency' => ['id' => 1, 'thousand_separator' => '.', 'decimal_separator' => ',', 'symbol' => 'R$', 'code' => 'BRL'],
    ]);
    request()->setLaravelSession(app('session')->driver());
    request()->session()->put('user.business_id', (int) $user->business_id);
    request()->session()->put('user.id', (int) $user->id);
}

function cs8Json(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function cs8Inertia(): array
{
    $manifest = public_path('build-inertia/manifest.json');

    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
        'X-Requested-With' => 'XMLHttpRequest',
    ];
}

/** Lote recebido num local (estoque inicial). Sem ele nenhuma saída de estoque do sistema é aceita. */
function cs8Lote(int $bizId, int $localId, int $userId, $produto, float $qtd): int
{
    $t = DB::table('transactions')->insertGetId([
        'business_id' => $bizId, 'location_id' => $localId, 'created_by' => $userId, 'type' => 'opening_stock', 'status' => 'received',
        'payment_status' => 'paid', 'ref_no' => 'CS8L-'.uniqid(), 'transaction_date' => now()->subDay(),
        'total_before_tax' => $qtd * 10, 'final_total' => $qtd * 10, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $t, 'product_id' => $produto->productId, 'variation_id' => $produto->variations[0]['variation_id'],
        'quantity' => $qtd, 'pp_without_discount' => 10, 'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function cs8NoLocal(int $productId, int $localId): void
{
    DB::table('product_locations')->updateOrInsert(['product_id' => $productId, 'location_id' => $localId], []);
}

function cs8Revendedor(int $bizId, int $userId, string $nome, float $saldo = 0.0): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $bizId, 'type' => 'customer', 'name' => $nome.' '.uniqid(),
        'contact_id' => 'CS8-'.uniqid(), 'balance' => $saldo, 'is_default' => 0,
        'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Saldo dos lotes do produto num local: o que a venda e a transferência enxergam (mapPurchaseSell). */
function cs8Lotes(object $t, int $localId): float
{
    return round((float) DB::table('purchase_lines as pl')->join('transactions as tr', 'tr.id', '=', 'pl.transaction_id')
        ->where('tr.business_id', $t->bizId)->where('tr.location_id', $localId)->where('tr.status', 'received')
        ->whereIn('tr.type', ['purchase', 'purchase_transfer', 'opening_stock'])
        ->where('pl.product_id', $t->p->productId)
        ->sum(DB::raw('pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned - pl.mfg_quantity_used')), 4);
}

function cs8EmPoder(object $t): float
{
    // Só remessa aberta conta (a mesma regra do KPI da tela): a cancelada não deixa nada com o revendedor.
    return round((float) DB::table('consignacao_remessa_itens as i')
        ->join('consignacao_remessas as r', 'r.id', '=', 'i.remessa_id')
        ->where('i.business_id', $t->bizId)->where('r.business_id', $t->bizId)
        ->where('r.estado', ConsignacaoRemessa::ESTADO_ABERTA)
        ->sum(DB::raw('i.quantidade - i.quantidade_vendida - i.quantidade_devolvida')), 4);
}

/** Vendas do revendedor (as que valem): quantidade, total, recebido e a receber. */
function cs8Vendas(object $t, ?int $contato = null): array
{
    $vendas = Transaction::where('business_id', $t->bizId)->where('type', 'sell')->where('contact_id', $contato ?? $t->rev)->get();
    $pago = (float) DB::table('transaction_payments')->whereIn('transaction_id', $vendas->pluck('id')->all() ?: [0])->sum('amount');
    $total = (float) $vendas->sum('final_total');

    return ['n' => $vendas->count(), 'total' => round($total, 2), 'recebido' => round($pago, 2), 'a_receber' => round($total - $pago, 2)];
}

function cs8Retrato(object $t): array
{
    return [
        'L' => EstoqueFixture::currentStock($t->p, 0, $t->loc),
        'L_lotes' => cs8Lotes($t, $t->loc),
        'D' => EstoqueFixture::currentStock($t->p, 0, $t->locD),
        'em_poder' => cs8EmPoder($t),
        'vendas' => cs8Vendas($t),
    ];
}

function cs8Vitima(object $t): array
{
    return [
        'estoque' => EstoqueFixture::currentStock($t->r, 0, $t->locOutro),
        'remessa' => (array) DB::table('consignacao_remessas')->where('id', $t->remessaOutro)->first(['estado', 'stock_adjustment_id']),
        'itens' => DB::table('consignacao_remessa_itens')->where('remessa_id', $t->remessaOutro)->get(['quantidade', 'quantidade_vendida', 'quantidade_devolvida'])->map(fn ($i) => (array) $i)->all(),
        'acertos' => DB::table('devolucao_ocorrencias')->where('business_id', $t->outroBizId)->where('area', DevolucaoOcorrencia::AREA_CONSIGNACAO)->count(),
        'vendas' => DB::table('transactions')->where('business_id', $t->outroBizId)->where('type', 'sell')->count(),
    ];
}

function cs8Remessa(object $t, float $qtd = 20, float $preco = 35.0, array $extra = []): \Illuminate\Testing\TestResponse
{
    return $t->withHeaders(cs8Json())->post('/vendas/consignacoes', $extra + [
        'contact_id' => $t->rev,
        'location_id' => $t->loc,
        'rota' => 'Rota Livre · Sul catarinense',
        'itens' => [['variation_id' => $t->p->variations[0]['variation_id'], 'quantidade' => $qtd, 'preco_unitario' => $preco]],
    ]);
}

function cs8Item(int $remessaId): int
{
    return (int) DB::table('consignacao_remessa_itens')->where('remessa_id', $remessaId)->value('id');
}

function cs8Acerto(object $t, int $remessaId, float $vendeu, float $volta, array $extra = []): \Illuminate\Testing\TestResponse
{
    return $t->withHeaders(cs8Json())->post("/vendas/consignacoes/{$remessaId}/acerto", $extra + [
        'itens' => [['item_id' => cs8Item($remessaId), 'vendeu' => $vendeu, 'volta' => $volta]],
        'forma' => 'dinheiro',
        'observacao' => 'Não vendido na rota',
    ]);
}

function cs8CancelarAcerto(object $t, int $ocorrenciaId): \Illuminate\Testing\TestResponse
{
    return $t->withHeaders(cs8Json())->post("/vendas/consignacoes/acertos/{$ocorrenciaId}/cancelar", ['motivo' => 'Teste da onda 8']);
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['consignacao_remessas', 'consignacao_remessa_itens', 'devolucao_ocorrencias', 'devolucao_ocorrencia_itens', 'cash_registers', 'users'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }

    config(['sells.consignacao.ligada' => true, 'sells.consignacao.business_ids' => []]);

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o [T0] é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);

    $this->usuario = cs8Usuario($this->bizId, ['sell.view', 'sell.create', 'sell.delete', 'access_all_locations', 'access_sell_return']);

    // ── tenant 98: loja L (50 un, com lote) e depósito D (0) ──
    $this->loc = EstoqueFixture::locationId($this->bizId, '-CS8');
    $this->locD = EstoqueFixture::locationId($this->bizId, '-CS8-DEPOSITO');
    expect($this->locD)->not->toBe($this->loc);
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    cs8NoLocal($this->p->productId, $this->loc);
    cs8NoLocal($this->p->productId, $this->locD);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 50.0);
    EstoqueFixture::setStock($this->p, 0, $this->locD, 0.0);
    cs8Lote($this->bizId, $this->loc, (int) $this->usuario->id, $this->p, 50.0);
    $this->rev = cs8Revendedor($this->bizId, (int) $this->usuario->id, 'Revendedor CS8');

    // ── tenant 99 (vítima): remessa aberta de 4 un (feita pelo serviço, sem sessão) ──
    $this->locOutro = EstoqueFixture::locationId($this->outroBizId, '-CS8');
    $this->r = EstoqueFixture::singleProduct($this->outroBizId);
    cs8NoLocal($this->r->productId, $this->locOutro);
    EstoqueFixture::setStock($this->r, 0, $this->locOutro, 9.0);
    cs8Lote($this->outroBizId, $this->locOutro, EstoqueFixture::userId($this->outroBizId), $this->r, 9.0);
    $this->revOutro = cs8Revendedor($this->outroBizId, EstoqueFixture::userId($this->outroBizId), 'Revendedor vitima CS8');
    $this->remessaOutro = (int) app(ConsignacaoDaVenda::class)->criarRemessa($this->outroBizId, [
        'contact_id' => $this->revOutro, 'location_id' => $this->locOutro,
        'itens' => [['variation_id' => $this->r->variations[0]['variation_id'], 'quantidade' => 4, 'preco_unitario' => 12.5]],
    ], EstoqueFixture::userId($this->outroBizId))->id;

    cs8Como($this, $this->usuario);

    // ANTES — medido, não assumido.
    $this->antes = ['L' => 50.0, 'L_lotes' => 50.0, 'D' => 0.0, 'em_poder' => 0.0, 'vendas' => ['n' => 0, 'total' => 0.0, 'recebido' => 0.0, 'a_receber' => 0.0]];
    expect(cs8Retrato($this))->toBe($this->antes);
    $this->vitima = cs8Vitima($this);
    expect($this->vitima['estoque'])->toBe(5.0)
        ->and($this->vitima['remessa']['estado'])->toBe('aberta');
});

// ── Remessa ───────────────────────────────────────────────────────────────────────────────────

it('UC-CONS-01 · [V0][E0] a remessa tira 20 un da loja e elas ficam em poder do revendedor, sem conta a receber', function () {
    $r = cs8Remessa($this)->assertOk();
    $id = (int) $r->json('remessa.id');

    // Conta à mão: L 50 → 30, lotes 50 → 30, em poder 0 → 20, nada a receber.
    expect($r->json('remessa.numero'))->toStartWith('CS-')
        ->and(cs8Retrato($this))->toBe(['L' => 30.0, 'L_lotes' => 30.0, 'D' => 0.0, 'em_poder' => 20.0, 'vendas' => $this->antes['vendas']]);

    $remessa = ConsignacaoRemessa::withoutGlobalScopes()->findOrFail($id);
    expect($remessa->estado)->toBe('aberta')
        ->and($remessa->com_nota)->toBeFalse()
        ->and($remessa->rota)->toBe('Rota Livre · Sul catarinense');
    // A baixa é um ajuste de estoque de valor 0 (não é perda), com a referência da remessa.
    $ajuste = DB::table('transactions')->where('id', $remessa->stock_adjustment_id)->first();
    expect($ajuste->type)->toBe('stock_adjustment')
        ->and((float) $ajuste->final_total)->toBe(0.0)
        ->and($ajuste->ref_no)->toBe($remessa->numero)
        ->and((int) $ajuste->business_id)->toBe($this->bizId);

    // A lista mostra o que está com o revendedor: 20 un, 700,00.
    $props = $this->withHeaders(cs8Inertia())->get('/vendas/consignacoes')->assertOk()->json('props');
    expect($props['kpis']['abertas'])->toBe(1)
        ->and((float) $props['kpis']['unidades_em_poder'])->toBe(20.0)
        ->and((float) $props['kpis']['valor_em_poder'])->toBe(700.0)
        ->and(collect($props['remessas']['data'])->pluck('id')->all())->toBe([$id]);

    // Remessa "com nota" só guarda a escolha (a NF-e 5.917 fica para depois do contador).
    $com = cs8Remessa($this, 2, 35.0, ['com_nota' => true])->assertOk();
    expect((bool) DB::table('consignacao_remessas')->where('id', $com->json('remessa.id'))->value('com_nota'))->toBeTrue()
        ->and(EstoqueFixture::currentStock($this->p, 0, $this->loc))->toBe(28.0);

    expect(cs8Vitima($this))->toBe($this->vitima);
});

it('UC-CONS-01b · [E0] cancelar a remessa sem acerto devolve tudo à loja (estoque e lotes)', function () {
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');
    expect(cs8Retrato($this)['L'])->toBe(30.0);

    $this->withHeaders(cs8Json())->post("/vendas/consignacoes/{$id}/cancelar")->assertOk()->assertJsonPath('remessa.estado', 'cancelada');

    expect(cs8Retrato($this))->toBe($this->antes)
        ->and(DB::table('transactions')->where('id', DB::table('consignacao_remessas')->where('id', $id)->value('stock_adjustment_id'))->exists())->toBeFalse();
});

// ── Acerto ────────────────────────────────────────────────────────────────────────────────────

it('UC-CONSAC-01 · [V0][E0] acerto em dinheiro: vendeu 12 e voltam 5; a venda de 420,00 nasce paga, entra no caixa e a remessa continua aberta', function () {
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');
    $caixa = (int) DB::table('cash_registers')->insertGetId([
        'business_id' => $this->bizId, 'user_id' => $this->usuario->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $r = cs8Acerto($this, $id, 12, 5)->assertOk();

    // Conta à mão: L 30 + 12 + 5 − 12 = 35 · em poder 20 → 3 · venda 12 × 35 = 420,00 paga.
    expect($r->json('remessa.estado'))->toBe('aberta')
        ->and($r->json('ocorrencia.numero'))->toStartWith('AC-')
        ->and($r->json('ocorrencia.estado'))->toBe('concluida')
        ->and((float) $r->json('ocorrencia.total'))->toBe(420.0)
        ->and(cs8Retrato($this))->toBe([
            'L' => 35.0, 'L_lotes' => 35.0, 'D' => 0.0, 'em_poder' => 3.0,
            'vendas' => ['n' => 1, 'total' => 420.0, 'recebido' => 420.0, 'a_receber' => 0.0],
        ]);

    $o = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail((int) $r->json('ocorrencia.id'));
    $venda = Transaction::findOrFail($o->acumulador_transaction_id);
    expect($o->area)->toBe('consig')
        ->and($o->modo)->toBe('consignacao')
        ->and($venda->status)->toBe('final')
        ->and($venda->payment_status)->toBe('paid')
        ->and((int) $venda->contact_id)->toBe($this->rev)
        ->and((int) $venda->location_id)->toBe($this->loc)
        // Preço da remessa (decisão 6).
        ->and((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)->value('unit_price_inc_tax'))->toBe(35.0)
        // Caixa de hoje: +420,00.
        ->and((float) DB::table('cash_register_transactions')->where('cash_register_id', $caixa)->where('transaction_id', $venda->id)->sum('amount'))->toBe(420.0);

    $item = DB::table('devolucao_ocorrencia_itens')->where('ocorrencia_id', $o->id)->first();
    expect((float) $item->quantidade_vendida)->toBe(12.0)
        ->and((float) $item->quantidade)->toBe(5.0)
        ->and((float) $item->total)->toBe(420.0);

    expect(cs8Vitima($this))->toBe($this->vitima);
});

it('UC-CONSAC-02 · [V0][E0] segundo acerto a prazo encerra a remessa; cancelá-lo volta ao ANTES dele', function () {
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');
    cs8Acerto($this, $id, 12, 5)->assertOk();
    $antes2 = cs8Retrato($this);
    expect($antes2['em_poder'])->toBe(3.0)->and($antes2['L'])->toBe(35.0);

    $venc = Carbon::today()->addDays(30)->toDateString();
    $r = cs8Acerto($this, $id, 3, 0, ['forma' => 'prazo', 'vencimento' => $venc])->assertOk();

    // Conta à mão: em poder 3 → 0 · L 35 (o vendido sai pela venda) · 105,00 a receber em 30 dias.
    expect($r->json('remessa.estado'))->toBe('encerrada')
        ->and($r->json('ocorrencia.estado'))->toBe('financeiro_pendente')
        ->and(cs8Retrato($this))->toBe([
            'L' => 35.0, 'L_lotes' => 35.0, 'D' => 0.0, 'em_poder' => 0.0,
            'vendas' => ['n' => 2, 'total' => 525.0, 'recebido' => 420.0, 'a_receber' => 105.0],
        ]);
    $venda = Transaction::findOrFail((int) $r->json('ocorrencia.venda_id'));
    expect($venda->payment_status)->toBe('due')
        ->and((int) $venda->pay_term_number)->toBe(30)
        ->and($venda->pay_term_type)->toBe('days');

    // Cancelar o acerto 2 → o ANTES dele, e a remessa reabre.
    cs8CancelarAcerto($this, (int) $r->json('ocorrencia.id'))->assertOk()->assertJsonPath('ocorrencia.estado', 'cancelada');
    expect(cs8Retrato($this))->toBe($antes2)
        ->and(DB::table('consignacao_remessas')->where('id', $id)->value('estado'))->toBe('aberta')
        ->and(Transaction::find($venda->id))->toBeNull();

    expect(cs8Vitima($this))->toBe($this->vitima);
});

it('UC-CONSAC-03 · [V0][E0] cancelar o acerto em dinheiro tira os 420,00 do caixa aberto e devolve as 17 un ao revendedor; depois a remessa cancela inteira', function () {
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');
    $caixa = (int) DB::table('cash_registers')->insertGetId([
        'business_id' => $this->bizId, 'user_id' => $this->usuario->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $depoisRemessa = cs8Retrato($this);
    $oc = (int) cs8Acerto($this, $id, 12, 5)->assertOk()->json('ocorrencia.id');

    // Com acerto valendo, a remessa não cancela.
    $this->withHeaders(cs8Json())->post("/vendas/consignacoes/{$id}/cancelar")->assertStatus(422);

    cs8CancelarAcerto($this, $oc)->assertOk();
    expect(cs8Retrato($this))->toBe($depoisRemessa)
        ->and((float) DB::table('cash_register_transactions')->where('cash_register_id', $caixa)->sum('amount'))->toBe(0.0);

    $this->withHeaders(cs8Json())->post("/vendas/consignacoes/{$id}/cancelar")->assertOk();
    expect(cs8Retrato($this))->toBe($this->antes);
});

it('UC-CONSAC-04 · [E0] o que volta vai para outro depósito: D 0 → 20, L fica 30; cancelar tira de D', function () {
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');

    $r = cs8Acerto($this, $id, 0, 20, ['deposito_location_id' => $this->locD])->assertOk();

    // Nada vendido: sem venda, sem cobrança. Tudo voltou: remessa encerrada.
    expect($r->json('remessa.estado'))->toBe('encerrada')
        ->and($r->json('ocorrencia.venda_id'))->toBeNull()
        ->and(cs8Retrato($this))->toBe([
            'L' => 30.0, 'L_lotes' => 30.0, 'D' => 20.0, 'em_poder' => 0.0, 'vendas' => $this->antes['vendas'],
        ]);

    cs8CancelarAcerto($this, (int) $r->json('ocorrencia.id'))->assertOk();
    expect(cs8Retrato($this))->toBe(['L' => 30.0, 'L_lotes' => 30.0, 'D' => 0.0, 'em_poder' => 20.0, 'vendas' => $this->antes['vendas']]);
});

it('UC-CONSAC-05 · [V0] crédito do revendedor que não cobre: 140,00 = 100,00 do crédito + 40,00 a receber; cancelar devolve o crédito', function () {
    DB::table('contacts')->where('id', $this->rev)->update(['balance' => 100]);
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');

    $tela = $this->withHeaders(cs8Inertia())->get("/vendas/consignacoes/{$id}/acerto")->assertOk()->json('props');
    expect((float) $tela['credito'])->toBe(100.0);

    $r = cs8Acerto($this, $id, 4, 0, ['forma' => 'credito', 'vencimento' => Carbon::today()->addDays(10)->toDateString()])->assertOk();

    // Conta à mão: 4 × 35 = 140 · crédito 100 → 0 · a receber 40.
    expect($r->json('ocorrencia.estado'))->toBe('financeiro_pendente')
        ->and(cs8Vendas($this))->toBe(['n' => 1, 'total' => 140.0, 'recebido' => 100.0, 'a_receber' => 40.0])
        ->and((float) DB::table('contacts')->where('id', $this->rev)->value('balance'))->toBe(0.0)
        ->and(DB::table('transaction_payments')->where('transaction_id', (int) $r->json('ocorrencia.venda_id'))->value('method'))->toBe('advance');

    cs8CancelarAcerto($this, (int) $r->json('ocorrencia.id'))->assertOk();
    expect((float) DB::table('contacts')->where('id', $this->rev)->value('balance'))->toBe(100.0)
        ->and(cs8Vendas($this)['n'])->toBe(0)
        ->and(cs8EmPoder($this))->toBe(20.0);
});

it('UC-CONSAC-06 · [V0] caixa fechado não se altera: o acerto em dinheiro com o caixa já fechado não cancela; a prazo cancela', function () {
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');
    $caixa = (int) DB::table('cash_registers')->insertGetId([
        'business_id' => $this->bizId, 'user_id' => $this->usuario->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $oc = (int) cs8Acerto($this, $id, 2, 0)->assertOk()->json('ocorrencia.id');
    DB::table('cash_registers')->where('id', $caixa)->update(['status' => 'close', 'closed_at' => now()]);
    $retrato = cs8Retrato($this);

    $res = cs8CancelarAcerto($this, $oc)->assertStatus(422);
    expect($res->json('mensagem'))->toContain('caixa que já foi fechado')
        ->and(cs8Retrato($this))->toBe($retrato)
        ->and(DB::table('devolucao_ocorrencias')->where('id', $oc)->value('estado'))->toBe('concluida');

    // A prazo não passa pelo caixa: cancela.
    $oc2 = (int) cs8Acerto($this, $id, 1, 0, ['forma' => 'prazo', 'vencimento' => Carbon::today()->toDateString()])->assertOk()->json('ocorrencia.id');
    cs8CancelarAcerto($this, $oc2)->assertOk();
    expect(cs8Retrato($this))->toBe($retrato);
});

it('UC-CONSAC-07 · [V0][E0] recusas: acima do que está em poder, nada informado e remessa acima do estoque; nada muda', function () {
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');
    $retrato = cs8Retrato($this);

    expect(cs8Acerto($this, $id, 15, 6)->assertStatus(422)->json('mensagem'))->toContain('acima do que está em poder')
        ->and(cs8Acerto($this, $id, 0, 0)->assertStatus(422)->json('mensagem'))->toContain('Nada informado')
        ->and(cs8Acerto($this, $id, 1, 0, ['forma' => 'prazo'])->assertStatus(422)->json('mensagem'))->toContain('vencimento');
    expect(cs8Retrato($this))->toBe($retrato);

    // A loja tem 30: uma remessa de 31 é recusada.
    expect(cs8Remessa($this, 31)->assertStatus(422)->json('mensagem'))->toContain('Estoque insuficiente')
        ->and(cs8Retrato($this))->toBe($retrato);

    // Consumidor final não recebe remessa.
    $padrao = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'Consumidor CS8', 'contact_id' => 'CS8CF-'.uniqid(),
        'is_default' => 1, 'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    cs8Remessa($this, 1, 35.0, ['contact_id' => $padrao])->assertStatus(422);
});

// ── Tier 0 e chave ────────────────────────────────────────────────────────────────────────────

it('UC-CONS-02 · [T0] a remessa, o revendedor, o local e o produto de outra empresa não aparecem nem aceitam nada', function () {
    $outra = $this->remessaOutro;
    $this->withHeaders(cs8Inertia())->get("/vendas/consignacoes/{$outra}/acerto")->assertNotFound();
    $this->withHeaders(cs8Json())->post("/vendas/consignacoes/{$outra}/acerto", [
        'itens' => [['item_id' => cs8Item($outra), 'vendeu' => 1, 'volta' => 0]], 'forma' => 'dinheiro',
    ])->assertNotFound();
    $this->withHeaders(cs8Json())->post("/vendas/consignacoes/{$outra}/cancelar")->assertNotFound();
    $acertoOutro = (int) DB::table('devolucao_ocorrencias')->where('business_id', $this->outroBizId)->max('id');
    if ($acertoOutro > 0) {
        cs8CancelarAcerto($this, $acertoOutro)->assertNotFound();
    }

    // Revendedor, local e produto do 99 são recusados na remessa do 98.
    cs8Remessa($this, 1, 35.0, ['contact_id' => $this->revOutro])->assertStatus(422);
    cs8Remessa($this, 1, 35.0, ['location_id' => $this->locOutro])->assertStatus(422);
    $this->withHeaders(cs8Json())->post('/vendas/consignacoes', [
        'contact_id' => $this->rev, 'location_id' => $this->loc,
        'itens' => [['variation_id' => $this->r->variations[0]['variation_id'], 'quantidade' => 1, 'preco_unitario' => 1]],
    ])->assertStatus(422);

    // A lista, a busca de produtos e a de revendedores do 98 não mostram nada do 99.
    $props = $this->withHeaders(cs8Inertia())->get('/vendas/consignacoes?estado=todas')->assertOk()->json('props');
    expect(collect($props['remessas']['data'])->pluck('id')->all())->not->toContain($outra);
    $this->withHeaders(cs8Inertia())->get("/vendas/consignacoes?ver={$outra}")->assertOk()->assertJsonPath('props.detalhe', null);
    expect($this->withHeaders(cs8Json())->get("/vendas/consignacoes/produtos?local={$this->locOutro}")->assertOk()->json('produtos'))->toBe([])
        ->and(collect($this->withHeaders(cs8Json())->get('/vendas/consignacoes/revendedores?q=vitima')->assertOk()->json('revendedores'))->pluck('id')->all())->not->toContain($this->revOutro);

    expect(cs8Retrato($this))->toBe($this->antes)
        ->and(cs8Vitima($this))->toBe($this->vitima);
});

it('UC-CONS-03 · com a chave VENDAS_CONSIGNACAO desligada tudo responde 404 e Nova devolução não tem o filtro', function () {
    config(['sells.consignacao.ligada' => false]);
    $this->withHeaders(cs8Inertia())->get('/vendas/consignacoes')->assertNotFound();
    cs8Remessa($this)->assertNotFound();
    $this->withHeaders(cs8Inertia())->get('/sell-return/create')->assertOk()->assertJsonPath('props.consignacao', false);

    // Ligada só para outra empresa: o 98 continua sem.
    config(['sells.consignacao.ligada' => true, 'sells.consignacao.business_ids' => [$this->outroBizId]]);
    $this->withHeaders(cs8Inertia())->get('/vendas/consignacoes')->assertNotFound();
    expect(cs8Retrato($this))->toBe($this->antes);
});

/** CONTA À MÃO: saem 20 com a revendedora; enquanto estão com ela a regra não desliga. Voltando as 20, desliga e a tela some. */
it('UC-VLOJ-812 · a loja liga a consignação em Regras da loja, só para ela, e não desliga com peça na rua', function () {
    config(['sells.consignacao.ligada' => false, 'sells.consignacao.business_ids' => []]);
    $regras = app(\App\Services\Loja\RegrasDaLoja::class);
    $regra = 'consignacao_com_revendedora';
    expect($regras->ligada($this->bizId, $regra))->toBeFalse();
    $regras->definir($this->outroBizId, $regra, true); // só a vizinha ligou
    $this->withHeaders(cs8Inertia())->get('/vendas/consignacoes')->assertNotFound();
    cs8Remessa($this)->assertNotFound();

    $regras->definir($this->bizId, $regra, true);
    $lista = $this->withHeaders(cs8Inertia())->get('/vendas/consignacoes')->assertOk()->json('props');
    expect(json_encode($lista))->not->toContain('"id":'.$this->remessaOutro.',');
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');
    $this->withHeaders(cs8Inertia())->get('/sell-return/create')->assertOk()->assertJsonPath('props.consignacao', true);

    expect(fn () => $regras->definir($this->bizId, $regra, false))->toThrow(\App\Services\Loja\LojaException::class, 'há 1 consignação com a revendedora');
    cs8Acerto($this, $id, 0, 20)->assertOk();
    $regras->definir($this->bizId, $regra, false);
    $this->withHeaders(cs8Inertia())->get('/vendas/consignacoes')->assertNotFound();
});

it('UC-SRCRE-12 · Nova devolução › filtro Consignação lista as remessas com unidades em poder e leva ao acerto', function () {
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');

    $props = $this->withHeaders(cs8Inertia() + ['X-Inertia-Partial-Data' => 'remessas', 'X-Inertia-Partial-Component' => 'SellReturn/Create'])
        ->get('/sell-return/create?nota=consig')->assertOk()->json('props');
    $linha = collect($props['remessas'])->firstWhere('id', $id);
    expect($linha)->not->toBeNull()
        ->and((float) $linha['em_poder'])->toBe(20.0)
        ->and((float) $linha['valor_em_poder'])->toBe(700.0)
        ->and(collect($props['remessas'])->pluck('id')->all())->not->toContain($this->remessaOutro);

    // O acerto abre com os itens: saiu 20, em poder 20, preço 35.
    $tela = $this->withHeaders(cs8Inertia())->get("/vendas/consignacoes/{$id}/acerto")->assertOk()->json('props');
    expect($tela['itens'][0]['saiu'])->toEqual(20)
        ->and($tela['itens'][0]['em_poder'])->toEqual(20)
        ->and($tela['itens'][0]['preco'])->toEqual(35);

    // Encerrada, sai do filtro.
    cs8Acerto($this, $id, 20, 0)->assertOk();
    $props = $this->withHeaders(cs8Inertia() + ['X-Inertia-Partial-Data' => 'remessas', 'X-Inertia-Partial-Component' => 'SellReturn/Create'])
        ->get('/sell-return/create?nota=consig')->assertOk()->json('props');
    expect(collect($props['remessas'])->pluck('id')->all())->not->toContain($id);
});

// ── As telas antigas não desfazem a consignação por fora ──────────────────────────────────────

/** Permissões das telas antigas para o usuário do 98. */
function cs8Permitir(object $t, array $permissoes): void
{
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
        $t->usuario->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
}

function cs8CaixaAberto(object $t): int
{
    return (int) DB::table('cash_registers')->insertGetId([
        'business_id' => $t->bizId, 'user_id' => $t->usuario->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** O acerto como a gaveta da remessa mostra. */
function cs8AcertoNaGaveta(object $t, int $remessaId, int $ocorrenciaId): array
{
    $props = $t->withHeaders(cs8Inertia())->get("/vendas/consignacoes?estado=todas&ver={$remessaId}")->assertOk()->json('props');

    return collect($props['detalhe']['acertos'])->firstWhere('id', $ocorrenciaId);
}

function cs8ExigeFinanceiro(): void
{
    if (! Schema::hasTable('fin_titulos') || ! Schema::hasTable('fin_titulo_baixas')) {
        test()->markTestSkipped('Módulo Financeiro ausente nesta lane (fin_titulos).');
    }
}

function cs8Titulo(object $t, int $vendaId): ?object
{
    return DB::table('fin_titulos')->where('business_id', $t->bizId)->where('origem', 'venda')->where('origem_id', $vendaId)->first();
}

it('UC-CONS-04 · [E0] o ajuste da remessa não é excluído em Ajuste de estoque; cancelar a remessa continua sendo o caminho', function () {
    cs8Permitir($this, ['purchase.delete']);
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');
    $ajuste = (int) DB::table('consignacao_remessas')->where('id', $id)->value('stock_adjustment_id');
    $retrato = cs8Retrato($this);

    $r = $this->withHeaders(cs8Json())->delete("/stock-adjustments/{$ajuste}")->assertOk();
    expect((int) $r->json('success'))->toBe(0)
        ->and($r->json('msg'))->toContain(DB::table('consignacao_remessas')->where('id', $id)->value('numero'))
        ->and(cs8Retrato($this))->toBe($retrato);

    // Encerrada também segura: cancelar o acerto devolve a mercadoria às linhas deste ajuste.
    $oc = (int) cs8Acerto($this, $id, 0, 20)->assertOk()->json('ocorrencia.id');
    expect((int) $this->withHeaders(cs8Json())->delete("/stock-adjustments/{$ajuste}")->json('success'))->toBe(0);
    cs8CancelarAcerto($this, $oc)->assertOk();

    $this->withHeaders(cs8Json())->post("/vendas/consignacoes/{$id}/cancelar")->assertOk();
    expect(cs8Retrato($this))->toBe($this->antes);

    // O ajuste comum segue excluível: a trava é só do ajuste da remessa.
    $comum = app(\App\Domain\Devolucao\Services\EstoqueDaRemessa::class)->criar($this->bizId, $this->loc, 'CS8-COMUM', 'ajuste comum', [
        ['product_id' => $this->p->productId, 'variation_id' => $this->p->variations[0]['variation_id'], 'quantidade' => 2.0],
    ], (int) $this->usuario->id)['ajuste'];
    expect(cs8Retrato($this)['L'])->toBe(48.0)
        ->and((int) $this->withHeaders(cs8Json())->delete("/stock-adjustments/{$comum}")->json('success'))->toBe(1)
        ->and(cs8Retrato($this))->toBe($this->antes);
});

it('UC-CONSAC-08 · [V0][E0] a venda e a transferência do acerto não são excluídas pelas telas delas, nem com o caixa fechado', function () {
    cs8Permitir($this, ['purchase.delete']);
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');
    $caixa = cs8CaixaAberto($this);
    $r = cs8Acerto($this, $id, 12, 5, ['deposito_location_id' => $this->locD])->assertOk();
    $oc = (int) $r->json('ocorrencia.id');
    $venda = (int) $r->json('ocorrencia.venda_id');
    $transferencia = (int) DB::table('devolucao_ocorrencias')->where('id', $oc)->value('consignacao_transferencia_id');
    expect($transferencia)->toBeGreaterThan(0);
    $retrato = cs8Retrato($this);

    foreach (["/sells/{$venda}", "/pos/{$venda}", "/stock-transfers/{$transferencia}"] as $url) {
        $x = $this->withHeaders(cs8Json())->delete($url)->assertOk();
        expect((int) $x->json('success'))->toBe(0)
            ->and($x->json('msg'))->toContain($r->json('ocorrencia.numero'));
    }
    DB::table('cash_registers')->where('id', $caixa)->update(['status' => 'close', 'closed_at' => now()]);
    expect((int) $this->withHeaders(cs8Json())->delete("/sells/{$venda}")->json('success'))->toBe(0)
        ->and(cs8Retrato($this))->toBe($retrato)
        ->and((float) DB::table('cash_register_transactions')->where('cash_register_id', $caixa)->sum('amount'))->toBe(420.0);

    // [T0] a trava lê só a própria empresa: para o 99, a venda do 98 não é de acerto nenhum.
    $trava = app(\App\Domain\Devolucao\Services\TravaDaConsignacao::class);
    expect($trava->daVenda($this->bizId, $venda))->not->toBeNull()
        ->and($trava->daVenda($this->outroBizId, $venda))->toBeNull();

    // Caixa reaberto: o cancelamento do acerto segue desfazendo tudo.
    DB::table('cash_registers')->where('id', $caixa)->update(['status' => 'open', 'closed_at' => null]);
    cs8CancelarAcerto($this, $oc)->assertOk();
    expect(cs8EmPoder($this))->toBe(20.0)->and(Transaction::find($venda))->toBeNull();
});

it('UC-CONSAC-09 · [V0][E0] a venda do acerto a prazo não muda quantidade nem cliente na edição; a observação muda', function () {
    cs8Permitir($this, ['sell.update']);
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');
    $r = cs8Acerto($this, $id, 3, 0, ['forma' => 'prazo', 'vencimento' => Carbon::today()->addDays(30)->toDateString()])->assertOk();
    $venda = (int) $r->json('ocorrencia.venda_id');
    $linha = DB::table('transaction_sell_lines')->where('transaction_id', $venda)->first();
    $retrato = cs8Retrato($this);

    $editar = fn (string $qtd, int $cliente, string $obs) => $this->put("/pos/{$venda}", [
        'transaction_date' => (string) DB::table('transactions')->where('id', $venda)->value('transaction_date'),
        'contact_id' => $cliente, 'location_id' => $this->loc, 'status' => 'final',
        'discount_type' => 'fixed', 'discount_amount' => '0,00', 'tax_rate_id' => null, 'shipping_charges' => '0,00',
        'calcular_total_no_servidor' => 1, 'additional_notes' => $obs,
        'products' => [[
            'transaction_sell_lines_id' => $linha->id, 'product_id' => $linha->product_id, 'variation_id' => $linha->variation_id,
            'quantity' => $qtd, 'unit_price' => '35,0000', 'unit_price_inc_tax' => '35,0000', 'item_tax' => '0,0000', 'tax_id' => null,
            'line_discount_amount' => '0,0000', 'line_discount_type' => 'fixed',
        ]],
    ]);

    $outroCliente = cs8Revendedor($this->bizId, (int) $this->usuario->id, 'Outro CS8');
    foreach ([['1,0000', $this->rev], ['3,0000', $outroCliente]] as [$qtd, $cliente]) {
        $editar($qtd, $cliente, 'troca')->assertRedirect();
        expect((int) data_get(session('status'), 'success', -1))->toBe(0)
            ->and((string) data_get(session('status'), 'msg'))->toContain($r->json('ocorrencia.numero'))
            ->and((float) DB::table('transaction_sell_lines')->where('id', $linha->id)->value('quantity'))->toBe(3.0)
            ->and(cs8Retrato($this))->toBe($retrato);
    }

    $editar('3,0000', $this->rev, 'combinado por telefone')->assertRedirect();
    expect((int) data_get(session('status'), 'success', -1))->toBe(1)
        ->and(DB::table('transactions')->where('id', $venda)->value('additional_notes'))->toBe('combinado por telefone')
        ->and(cs8Retrato($this))->toBe($retrato);
});

// ── Financeiro do acerto ──────────────────────────────────────────────────────────────────────

it('UC-CONSAC-10 · [V0] recebida a conta a prazo, o acerto aparece concluído; estornado o recebimento, volta a pendente', function () {
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');
    $r = cs8Acerto($this, $id, 3, 0, ['forma' => 'prazo', 'vencimento' => Carbon::today()->addDays(30)->toDateString()])->assertOk();
    $oc = (int) $r->json('ocorrencia.id');
    $venda = (int) $r->json('ocorrencia.venda_id');
    expect(cs8AcertoNaGaveta($this, $id, $oc)['estado'])->toBe('financeiro_pendente');

    // Recebe 105,00 em duas vezes: 100,00 (parcial, segue pendente) e 5,00 (fecha).
    $util = app(\App\Utils\TransactionUtil::class);
    $receber = function (float $valor) use ($venda, $util) {
        $p = \App\TransactionPayment::create([
            'transaction_id' => $venda, 'business_id' => $this->bizId, 'amount' => $valor, 'method' => 'cash', 'is_return' => 0,
            'paid_on' => now()->toDateTimeString(), 'created_by' => $this->usuario->id, 'payment_for' => $this->rev,
        ]);
        $util->updatePaymentStatus($venda, 105.0);

        return $p;
    };
    $receber(100.0);
    expect(cs8AcertoNaGaveta($this, $id, $oc)['estado'])->toBe('financeiro_pendente');
    $ultimo = $receber(5.0);
    expect(cs8AcertoNaGaveta($this, $id, $oc)['estado'])->toBe('concluida');

    $ultimo->delete();
    $util->updatePaymentStatus($venda, 105.0);
    expect(cs8AcertoNaGaveta($this, $id, $oc)['estado'])->toBe('financeiro_pendente');
});

it('UC-CONSAC-11 · [V0] o título do acerto nasce com valor, vencimento e cliente certos e é cancelado com ele; a remessa e o dinheiro não deixam conta em aberto', function () {
    cs8ExigeFinanceiro();
    $emAberto = fn () => round((float) DB::table('fin_titulos')->where('business_id', $this->bizId)->where('cliente_id', $this->rev)
        ->where('status', '<>', 'cancelado')->sum('valor_aberto'), 2);

    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');
    expect($emAberto())->toBe(0.0);
    cs8Acerto($this, $id, 12, 5)->assertOk();
    expect($emAberto())->toBe(0.0);

    // A prazo: 2 × 35 = 70,00 em 30 dias.
    $venc = Carbon::today()->addDays(30)->toDateString();
    $r = cs8Acerto($this, $id, 2, 0, ['forma' => 'prazo', 'vencimento' => $venc])->assertOk();
    $t = cs8Titulo($this, (int) $r->json('ocorrencia.venda_id'));
    expect($t)->not->toBeNull()
        ->and($t->tipo)->toBe('receber')
        ->and($t->status)->toBe('aberto')
        ->and((float) $t->valor_total)->toBe(70.0)
        ->and((float) $t->valor_aberto)->toBe(70.0)
        ->and((int) $t->cliente_id)->toBe($this->rev)
        ->and(Carbon::parse($t->vencimento)->toDateString())->toBe($venc);

    // Crédito que não cobre: 35,00 = 20,00 do crédito + 15,00 a receber.
    DB::table('contacts')->where('id', $this->rev)->update(['balance' => 20]);
    $c = cs8Acerto($this, $id, 1, 0, ['forma' => 'credito', 'vencimento' => $venc])->assertOk();
    expect((float) cs8Titulo($this, (int) $c->json('ocorrencia.venda_id'))->valor_aberto)->toBe(15.0)
        ->and($emAberto())->toBe(85.0);

    cs8CancelarAcerto($this, (int) $c->json('ocorrencia.id'))->assertOk();
    cs8CancelarAcerto($this, (int) $r->json('ocorrencia.id'))->assertOk();
    expect(DB::table('fin_titulos')->where('id', $t->id)->value('status'))->toBe('cancelado')
        ->and($emAberto())->toBe(0.0);
});

it('UC-CONSAC-12 · [V0] com baixa no Financeiro ou NF-e autorizada, em contingência ou em transmissão, o acerto não cancela', function () {
    cs8ExigeFinanceiro();
    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');
    $r = cs8Acerto($this, $id, 3, 0, ['forma' => 'prazo', 'vencimento' => Carbon::today()->addDays(30)->toDateString()])->assertOk();
    $oc = (int) $r->json('ocorrencia.id');
    $venda = (int) $r->json('ocorrencia.venda_id');
    $titulo = (int) cs8Titulo($this, $venda)->id;
    $retrato = cs8Retrato($this);

    $baixa = fn (float $valor, ?int $estornoDe = null) => (int) DB::table('fin_titulo_baixas')->insertGetId([
        'business_id' => $this->bizId, 'titulo_id' => $titulo, 'valor_baixa' => $valor, 'data_baixa' => now()->toDateString(),
        'meio_pagamento' => 'pix', 'idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'estorno_de_id' => $estornoDe,
        'created_by' => $this->usuario->id, 'created_at' => now(),
    ]);
    $b = $baixa(50.0);
    expect(cs8CancelarAcerto($this, $oc)->assertStatus(422)->json('mensagem'))->toContain('baixa no Financeiro')
        ->and(cs8Retrato($this))->toBe($retrato);
    $baixa(-50.0, $b);

    if (Schema::hasTable('nfe_emissoes')) {
        $nfe = (int) DB::table('nfe_emissoes')->insertGetId([
            'business_id' => $this->bizId, 'transaction_id' => $venda, 'modelo' => '55', 'serie' => '918', 'numero' => 9_181_001,
            'status' => 'autorizada', 'valor_total' => 105, 'emitido_em' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['autorizada', 'contingencia', 'pendente', 'enviando'] as $status) {
            DB::table('nfe_emissoes')->where('id', $nfe)->update(['status' => $status]);
            expect(cs8CancelarAcerto($this, $oc)->assertStatus(422)->json('mensagem'))->toContain('NF-e')
                ->and(cs8Retrato($this))->toBe($retrato);
        }
        DB::table('nfe_emissoes')->where('id', $nfe)->update(['status' => 'cancelada']);
    }

    // Baixa estornada e nota cancelada: cancela.
    cs8CancelarAcerto($this, $oc)->assertOk();
    expect(cs8EmPoder($this))->toBe(20.0);
});

it('UC-CONSAC-13 · [E0] a venda do acerto fica fora da FSM: sem etapa, sem histórico, sem OS e com uma baixa de estoque só', function () {
    // Empresa com o processo de venda ativo: é o caso em que entrar na FSM seria possível.
    (new \Database\Seeders\FsmProcessoVendaComProducaoSeeder())->runForBusiness($this->bizId);
    $os = fn () => Schema::hasTable('pcp_ordens') ? DB::table('pcp_ordens')->where('business_id', $this->bizId)->count() : 0;
    $osAntes = $os();

    $id = (int) cs8Remessa($this)->assertOk()->json('remessa.id');
    $venda = (int) cs8Acerto($this, $id, 12, 5)->assertOk()->json('ocorrencia.venda_id');

    expect(DB::table('transactions')->where('id', $venda)->value('current_stage_id'))->toBeNull()
        ->and(DB::table('sale_stage_history')->where('transaction_id', $venda)->count())->toBe(0)
        ->and($os())->toBe($osAntes)
        // L 30 + 12 + 5 − 12 = 35: o vendido saiu uma vez.
        ->and(cs8Retrato($this)['L'])->toBe(35.0)
        ->and(cs8Retrato($this)['L_lotes'])->toBe(35.0);
});
