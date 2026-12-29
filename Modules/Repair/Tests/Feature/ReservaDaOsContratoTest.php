<?php

declare(strict_types=1);

use App\Domain\Fsm\Exceptions\InvalidActionForCurrentStageException;
use App\Domain\Fsm\Jobs\ExpireStaleReservationsJob;
use App\Domain\Fsm\Services\ExecuteStageActionService;
use App\Domain\Fsm\SideEffects\LiberarReserva;
use App\Services\Estoque\CompromissosDoEstoque;
use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Sells\ReservaDaOsNaVenda;
use App\Transaction;
use App\User;
use App\Utils\ProductUtil;
use Database\Seeders\FsmProcessoOsReparoPadraoSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Tests\Support\CenarioDeLojas;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\WithSeededTenant;

/**
 * A reserva das peças da OS, da aprovação à venda, pelo processo real (`os_reparo_padrao`, do seeder)
 * e pela porta real (`ExecuteStageActionService`).
 *
 * Antes, "Cliente aprovou orçamento" ligava o efeito ReservarEstoque, mas ele só sabia ler linha de
 * venda: na OS a reserva saía vazia e "Concluir execução" não baixava nada.
 *
 * Os valores esperados são CONTA À MÃO sobre a fixture (saldo 10, OS com 3 peças), nunca o retorno do
 * serviço sob teste. Tenant 98, adversária 99 (ADR 0358). Tudo em transação revertida.
 *
 * @see resources/js/Pages/Repair/JobSheet/AddParts.casos.md UC-JSP-11 e UC-JSP-12
 */
uses(Tests\TestCase::class, WithSeededTenant::class);

beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null || ! EstoqueFixture::schemaReady() || ! Schema::hasColumn('stock_reservations', 'subject_type')) {
        $this->markTestSkipped($motivo ?? 'Schema de estoque ou de reservas ausente.');
    }
    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->user = Fx::usuario($this->biz);
    Fx::sessao($this->biz, (int) $this->user->id);
    session(['business.enabled_modules' => []]);

    (new FsmProcessoOsReparoPadraoSeeder)->runForBusiness($this->biz);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $this->user->assignRole(array_map(fn (string $p) => "{$p}#{$this->biz}", ['repair.vendedor', 'repair.tecnico', 'repair.gerente']));
    $this->user = User::findOrFail($this->user->id);
    $this->actingAs($this->user);

    $this->etapas = DB::table('sale_process_stages as s')->join('sale_processes as p', 'p.id', '=', 's.process_id')
        ->where('p.business_id', $this->biz)->where('p.key', 'os_reparo_padrao')->pluck('s.id', 's.key');
    $this->local = EstoqueFixture::locationId($this->biz, 'RDO');
    $this->contato = Fx::cliente($this->biz, (int) $this->user->id);
    $this->aberto = Fx::status($this->biz, 'Aberto RDO');
    $this->pronto = Fx::status($this->biz, 'Entregue RDO');
    DB::table('repair_statuses')->where('id', $this->pronto)->update(['is_completed_status' => 1]);
    $this->peca = EstoqueFixture::singleProduct($this->biz);
    $this->variacao = (int) $this->peca->variations[0]['variation_id'];
    EstoqueFixture::setStock($this->peca, 0, $this->local, 10);
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

/** OS esperando a aprovação do cliente. Montar o estado inicial não é transição: vai direto na tabela. */
function rdoOs(object $t, mixed $parts = null, array $extra = []): JobSheet
{
    $id = Fx::os($t->biz, $t->contato, $t->aberto, (int) $t->user->id, $extra + [
        'location_id' => $t->local, 'estimated_cost' => 150.0,
        'parts' => json_encode($parts ?? [(string) $t->variacao => ['quantity' => 3]]),
        'current_stage_id' => $t->etapas['diagnosticado_aguardando_aprovacao'],
    ]);

    return JobSheet::query()->findOrFail($id);
}

function rdoAcao(object $t, JobSheet $os, string ...$acoes): void
{
    foreach ($acoes as $acao) {
        app(ExecuteStageActionService::class)->execute(JobSheet::query()->findOrFail($os->id), $acao, $t->user);
    }
}

function rdoMudar(JobSheet $os, array $dados): void
{
    JobSheet::query()->findOrFail($os->id)->update($dados);
}

function rdoReservas(JobSheet $os, string $status = 'active'): Collection
{
    return DB::table('stock_reservations')->where('business_id', $os->business_id)->where('transaction_id', $os->id)
        ->where('subject_type', $os->getMorphClass())->where('status', $status)->orderBy('id')->get();
}

function rdoReservado(JobSheet $os): float
{
    return (float) rdoReservas($os)->sum('qty_reserved');
}

/** Venda do PDV na ordem do `store`: grava a venda, baixa o saldo e só depois põe a OS (after_sale_saved). */
function rdoVendaDoPdv(object $t, JobSheet $os, EstoqueProduto $produto, float $qtd, ?int $local = null): Transaction
{
    $local ??= $t->local;
    $id = EstoqueFixture::saleWithLine($produto, 0, $local, $qtd)['transaction_id'];
    app(ProductUtil::class)->decreaseProductQuantity($produto->productId, (int) $produto->variations[0]['variation_id'], $local, $qtd);
    DB::table('transactions')->where('id', $id)->update(['contact_id' => $t->contato, 'payment_status' => 'due']);
    $tx = Transaction::where('business_id', $t->biz)->findOrFail($id);
    $tx->repair_job_sheet_id = $os->id;
    $tx->save();

    return $tx;
}

function rdoSaldo(object $t): float
{
    return EstoqueFixture::currentStock($t->peca, 0, $t->local);
}

it('UC-JSP-11: aprovar o orçamento reserva as peças da OS no local dela, uma vez, sem mexer no saldo', function () {
    $os = rdoOs($this);

    rdoAcao($this, $os, 'cliente_aprovou_orcamento');

    $r = rdoReservas($os)->sole();
    expect((float) $r->qty_reserved)->toBe(3.0)
        ->and([(int) $r->product_id, (int) $r->variation_id, (int) $r->location_id])->toBe([$this->peca->productId, $this->variacao, $this->local])
        ->and(rdoSaldo($this))->toBe(10.0)
        ->and(abs(now()->addDays(30)->diffInMinutes($r->expires_at)))->toBeLessThan(5.0);

    // Segundo caminho: a conta de compromissos que a consulta de estoque usa. Livre = 10 − 3 = 7.
    $prometido = app(CompromissosDoEstoque::class)->prometido($this->biz, [$this->local])->get()->firstWhere('variation_id', $this->variacao);
    expect((float) $prometido->qtd)->toBe(3.0);

    // Segundo clique: a ação não existe mais na etapa nova.
    expect(fn () => rdoAcao($this, $os, 'cliente_aprovou_orcamento'))->toThrow(InvalidActionForCurrentStageException::class);
    expect(rdoReservado($os))->toBe(3.0);
});

it('UC-JSP-11: kit reserva os componentes, e produto sem controle de estoque não reserva', function () {
    $servico = EstoqueFixture::singleProduct($this->biz, false);
    $kit = EstoqueFixture::singleProduct($this->biz, false);
    DB::table('products')->where('id', $kit->productId)->update(['type' => 'combo']);
    DB::table('variations')->where('id', $kit->variations[0]['variation_id'])->update(['combo_variations' => json_encode([
        ['variation_id' => $this->variacao, 'quantity' => 2, 'unit_id' => null],
        ['variation_id' => $servico->variations[0]['variation_id'], 'quantity' => 1, 'unit_id' => null],
    ])]);
    $os = rdoOs($this, [
        (string) $this->variacao => ['quantity' => 1],
        (string) $kit->variations[0]['variation_id'] => ['quantity' => 2],
        (string) $servico->variations[0]['variation_id'] => ['quantity' => 4],
    ]);

    rdoAcao($this, $os, 'cliente_aprovou_orcamento');

    $r = rdoReservas($os)->sole();
    expect((int) $r->variation_id)->toBe($this->variacao)
        ->and((float) $r->qty_reserved)->toBe(5.0); // 1 avulsa + 2 kits × 2
});

it('UC-JSP-11: mudar as peças depois da aprovação ajusta a reserva; antes dela, não reserva', function () {
    $os = rdoOs($this);
    rdoMudar($os, ['parts' => [(string) $this->variacao => ['quantity' => 4]]]);
    expect(rdoReservas($os))->toHaveCount(0);

    rdoAcao($this, $os, 'cliente_aprovou_orcamento');
    expect(rdoReservado($os))->toBe(4.0);

    $outra = EstoqueFixture::singleProduct($this->biz);
    $variacaoOutra = (int) $outra->variations[0]['variation_id'];
    rdoMudar($os, ['parts' => [
        ['variation_id' => $this->variacao, 'quantity' => 5],
        ['variation_id' => $variacaoOutra, 'quantity' => 1],
    ]]);
    expect(rdoReservas($os)->map(fn ($r) => [(int) $r->variation_id, (float) $r->qty_reserved])->sortBy(0)->values()->all())
        ->toBe(collect([[$this->variacao, 5.0], [$variacaoOutra, 1.0]])->sortBy(0)->values()->all());

    rdoMudar($os, ['parts' => null]);
    expect(rdoReservas($os))->toHaveCount(0)
        ->and(rdoSaldo($this))->toBe(10.0);
});

it('UC-JSP-11: a reserva da OS vence no prazo, sem vencer a de venda, e concluir ainda baixa a peça', function () {
    $os = rdoOs($this);
    rdoAcao($this, $os, 'cliente_aprovou_orcamento');
    $daVenda = (int) DB::table('stock_reservations')->insertGetId([
        'business_id' => $this->biz, 'transaction_id' => $os->id, 'product_id' => $this->peca->productId,
        'variation_id' => $this->variacao, 'location_id' => $this->local, 'qty_reserved' => 1, 'status' => 'active',
        'expires_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    (new ExpireStaleReservationsJob($os->getMorphClass()))->handle();
    expect(rdoReservado($os))->toBe(3.0); // ainda no prazo

    DB::table('stock_reservations')->where('id', rdoReservas($os)->sole()->id)->update(['expires_at' => now()->subDay()]);
    (new ExpireStaleReservationsJob($os->getMorphClass()))->handle();
    expect(rdoReservas($os))->toHaveCount(0)
        ->and(rdoReservas($os, 'expired'))->toHaveCount(1)
        ->and(rdoSaldo($this))->toBe(10.0)
        ->and(DB::table('stock_reservations')->where('id', $daVenda)->value('status'))->toBe('active');

    rdoAcao($this, $os, 'iniciar_execucao', 'concluir_execucao');
    expect(rdoSaldo($this))->toBe(7.0); // 10 − 3

    expect(collect(app(Schedule::class)->events())->contains(fn ($e) => $e->description === 'repair-vencer-reservas-da-os'))->toBeTrue();
});

it('UC-JSP-12: cancelar a OS solta a reserva, e cancelar depois de concluir devolve a peça uma vez só', function () {
    $antes = rdoOs($this);
    rdoAcao($this, $antes, 'cliente_aprovou_orcamento', 'cancelar_os');
    expect(rdoReservas($antes))->toHaveCount(0)
        ->and(rdoReservas($antes, 'released'))->toHaveCount(1)
        ->and(rdoSaldo($this))->toBe(10.0);

    $depois = rdoOs($this);
    rdoAcao($this, $depois, 'cliente_aprovou_orcamento', 'iniciar_execucao', 'concluir_execucao');
    expect(rdoSaldo($this))->toBe(7.0);
    rdoAcao($this, $depois, 'cancelar_os');
    expect(rdoSaldo($this))->toBe(10.0);

    app(LiberarReserva::class)->execute($depois); // repetir não devolve de novo
    expect(rdoSaldo($this))->toBe(10.0);
});

it('UC-JSP-12: excluir a OS solta a reserva', function () {
    $os = rdoOs($this);
    rdoAcao($this, $os, 'cliente_aprovou_orcamento');
    expect(rdoReservado($os))->toBe(3.0);

    JobSheet::query()->findOrFail($os->id)->delete();

    expect(rdoReservas($os))->toHaveCount(0)
        ->and(rdoSaldo($this))->toBe(10.0);
});

it('UC-JSP-12: concluir no fluxo e depois entregar baixa a peça uma vez só, e reabrir a mantém baixada', function () {
    $os = rdoOs($this);
    rdoAcao($this, $os, 'cliente_aprovou_orcamento', 'iniciar_execucao', 'concluir_execucao');
    expect(rdoSaldo($this))->toBe(7.0);

    rdoMudar($os, ['status_id' => $this->pronto]);
    $venda = DB::table('transactions')->where('repair_job_sheet_id', $os->id)->get()->sole();
    expect((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)->sum('quantity'))->toBe(3.0)
        ->and(rdoSaldo($this))->toBe(7.0) // 10 − 3; em dobro seria 4
        ->and(rdoReservas($os))->toHaveCount(0)
        ->and(rdoReservas($os, 'consumed'))->toHaveCount(0);

    // A venda cancelada devolve 3 (10) e a peça, que continua no aparelho, sai de novo (7). Duas voltas dão o mesmo.
    foreach (range(1, 2) as $volta) {
        rdoMudar($os, ['status_id' => $this->aberto]);
        expect(rdoSaldo($this))->toBe(7.0)
            ->and(rdoReservado($os))->toBe(0.0)
            ->and((float) rdoReservas($os, 'consumed')->sum('qty_reserved'))->toBe(3.0);
        rdoMudar($os, ['status_id' => $this->pronto]);
        expect(rdoSaldo($this))->toBe(7.0)
            ->and(rdoReservas($os, 'consumed'))->toHaveCount(0);
    }

    // Cancelar a OS reaberta devolve a peça uma vez só.
    rdoMudar($os, ['status_id' => $this->aberto]);
    rdoAcao($this, $os, 'cancelar_os');
    expect(rdoSaldo($this))->toBe(10.0);
    app(LiberarReserva::class)->execute($os);
    expect(rdoSaldo($this))->toBe(10.0);
});

it('UC-JSP-12: entregar antes de concluir no fluxo encerra a reserva, reabrir a refaz, e concluir depois não baixa de novo', function () {
    $os = rdoOs($this);
    rdoAcao($this, $os, 'cliente_aprovou_orcamento');

    rdoMudar($os, ['status_id' => $this->pronto]);
    expect(rdoSaldo($this))->toBe(7.0)
        ->and(rdoReservas($os))->toHaveCount(0);

    rdoMudar($os, ['status_id' => $this->aberto]);
    expect(rdoSaldo($this))->toBe(10.0)
        ->and(rdoReservado($os))->toBe(3.0);

    rdoMudar($os, ['status_id' => $this->pronto]);
    rdoAcao($this, $os, 'iniciar_execucao', 'concluir_execucao');
    expect(rdoSaldo($this))->toBe(7.0)
        ->and(rdoReservas($os))->toHaveCount(0);
});

it('UC-JSP-12: a venda do PDV, que recebe o vínculo com a OS depois de baixar, também não baixa em dobro', function () {
    $os = rdoOs($this);
    rdoAcao($this, $os, 'cliente_aprovou_orcamento', 'iniciar_execucao', 'concluir_execucao');

    // A ordem do SellPosController@store: grava a venda, baixa o saldo, e o after_sale_saved põe a OS.
    $venda = EstoqueFixture::saleWithLine($this->peca, 0, $this->local, 3);
    app(ProductUtil::class)->decreaseProductQuantity($this->peca->productId, $this->variacao, $this->local, 3);
    expect(rdoSaldo($this))->toBe(4.0);

    $tx = Transaction::where('business_id', $this->biz)->findOrFail($venda['transaction_id']);
    $tx->repair_job_sheet_id = $os->id;
    $tx->save();

    expect(rdoSaldo($this))->toBe(7.0);
});

it('UC-JSP-12: com falta de saldo, concluir, entregar, reabrir e cancelar voltam ao saldo de antes', function () {
    EstoqueFixture::setStock($this->peca, 0, $this->local, 1);
    $os = rdoOs($this);

    rdoAcao($this, $os, 'cliente_aprovou_orcamento', 'iniciar_execucao', 'concluir_execucao');
    expect(rdoSaldo($this))->toBe(-2.0); // 1 − 3
    rdoMudar($os, ['status_id' => $this->pronto]);
    expect(rdoSaldo($this))->toBe(-2.0);
    rdoMudar($os, ['status_id' => $this->aberto]);
    expect(rdoSaldo($this))->toBe(-2.0);
    rdoAcao($this, $os, 'cancelar_os');
    expect(rdoSaldo($this))->toBe(1.0);
});

it('UC-JSP-12: [T0] peça da 99 não é reservada, e a reserva da 99 com o mesmo id não é tocada', function () {
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $alheia = EstoqueFixture::singleProduct($vizinha);
    $localVizinho = EstoqueFixture::locationId($vizinha, 'RDO');
    EstoqueFixture::setStock($alheia, 0, $localVizinho, 10);
    $variacaoAlheia = (int) $alheia->variations[0]['variation_id'];
    $os = rdoOs($this, [(string) $this->variacao => ['quantity' => 3], (string) $variacaoAlheia => ['quantity' => 4]]);
    $daVizinha = (int) DB::table('stock_reservations')->insertGetId([
        'business_id' => $vizinha, 'transaction_id' => $os->id, 'subject_type' => $os->getMorphClass(),
        'product_id' => $alheia->productId, 'variation_id' => $variacaoAlheia, 'location_id' => $localVizinho,
        'qty_reserved' => 2, 'status' => 'active', 'expires_at' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now(),
    ]);

    rdoAcao($this, $os, 'cliente_aprovou_orcamento');
    expect((int) rdoReservas($os)->sole()->variation_id)->toBe($this->variacao);

    rdoAcao($this, $os, 'iniciar_execucao', 'concluir_execucao', 'cancelar_os');
    expect(DB::table('stock_reservations')->where('id', $daVizinha)->value('status'))->toBe('active')
        ->and(EstoqueFixture::totalStock($alheia))->toBe(10.0)
        ->and(rdoSaldo($this))->toBe(10.0);
});

it('UC-JSP-12: com o efeito de reserva desligado na ação, nada reserva e só a venda baixa', function () {
    DB::table('sale_stage_actions')->where('stage_id', $this->etapas['diagnosticado_aguardando_aprovacao'])
        ->where('key', 'cliente_aprovou_orcamento')->update(['side_effect_class' => null]);
    $os = rdoOs($this);

    rdoAcao($this, $os, 'cliente_aprovou_orcamento');
    rdoMudar($os, ['parts' => [(string) $this->variacao => ['quantity' => 2]]]);
    rdoAcao($this, $os, 'iniciar_execucao', 'concluir_execucao');
    expect(DB::table('stock_reservations')->where('transaction_id', $os->id)->where('subject_type', $os->getMorphClass())->count())->toBe(0)
        ->and(rdoSaldo($this))->toBe(10.0);

    rdoMudar($os, ['status_id' => $this->pronto]);
    expect(rdoSaldo($this))->toBe(8.0); // 10 − 2, pela venda
});

it('UC-JSP-12: venda da OS só com o serviço não devolve a peça que a execução usou', function () {
    $servico = EstoqueFixture::singleProduct($this->biz, false);
    $os = rdoOs($this);
    rdoAcao($this, $os, 'cliente_aprovou_orcamento', 'iniciar_execucao', 'concluir_execucao');
    expect(rdoSaldo($this))->toBe(7.0);

    rdoVendaDoPdv($this, $os, $servico, 1);
    expect(rdoSaldo($this))->toBe(7.0) // antes: 10
        ->and((float) rdoReservas($os, 'consumed')->sum('qty_reserved'))->toBe(3.0);

    // Reabrir cancela a venda do serviço, que não tinha peça: nada volta e nada sai de novo.
    rdoMudar($os, ['status_id' => $this->pronto]);
    rdoMudar($os, ['status_id' => $this->aberto]);
    expect(rdoSaldo($this))->toBe(7.0);
    rdoAcao($this, $os, 'cancelar_os');
    expect(rdoSaldo($this))->toBe(10.0);
});

it('UC-JSP-12: venda com parte das peças devolve só essa parte, uma vez, mesmo de outro local', function (bool $outroLocal) {
    $local = $outroLocal ? EstoqueFixture::locationId($this->biz, 'RDO2') : $this->local;
    if ($outroLocal) {
        EstoqueFixture::setStock($this->peca, 0, $local, 10);
    }
    $total = EstoqueFixture::totalStock($this->peca); // 10 ou 20
    $os = rdoOs($this);
    rdoAcao($this, $os, 'cliente_aprovou_orcamento', 'iniciar_execucao', 'concluir_execucao');

    $tx = rdoVendaDoPdv($this, $os, $this->peca, 1, $local);
    app(ReservaDaOsNaVenda::class)->encerrar($tx); // repetir não devolve de novo

    // Saíram 3 no total: 1 pela venda e 2 pela execução. As duas metades da reserva somam as 3 de antes.
    expect(EstoqueFixture::totalStock($this->peca))->toBe($total - 3)
        ->and((float) rdoReservas($os, 'consumed')->sum('qty_reserved'))->toBe(2.0)
        ->and((float) rdoReservas($os, 'released')->sum('qty_reserved'))->toBe(1.0);

    rdoMudar($os, ['status_id' => $this->pronto]);
    rdoMudar($os, ['status_id' => $this->aberto]);
    expect(EstoqueFixture::totalStock($this->peca))->toBe($total - 3);
    rdoAcao($this, $os, 'cancelar_os');
    expect(EstoqueFixture::totalStock($this->peca))->toBe($total);
})->with(['no local da OS' => [false], 'em outro local' => [true]]);

it('UC-JSP-12: a peça posta depois, na edição da venda, não sai duas vezes', function () {
    $servico = EstoqueFixture::singleProduct($this->biz, false);
    $os = rdoOs($this);
    rdoAcao($this, $os, 'cliente_aprovou_orcamento', 'iniciar_execucao', 'concluir_execucao');
    $tx = rdoVendaDoPdv($this, $os, $servico, 1);

    // A ordem do SellPosController@update: grava as linhas e depois acerta o saldo.
    $linha = ['product_id' => $this->peca->productId, 'variation_id' => $this->variacao, 'quantity' => 3];
    DB::table('transaction_sell_lines')->insert($linha + ['transaction_id' => $tx->id, 'quantity_returned' => 0, 'unit_price' => 20,
        'unit_price_inc_tax' => 20, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    app(ProductUtil::class)->adjustProductStockForInvoice('final', $tx, ['location_id' => $this->local, 'products' => [$linha]], false);

    expect(rdoSaldo($this))->toBe(7.0); // 7 + 3 da execução − 3 da venda
});

it('UC-JSP-12: orçamento da OS convertido em venda devolve só o que a venda leva', function (bool $comPeca) {
    foreach (['sell.create', 'access_all_locations'] as $p) {
        Spatie\Permission\Models\Permission::findOrCreate($p, 'web');
        $this->user->givePermissionTo($p);
    }
    CenarioDeLojas::abastecer($this->peca, 0, $this->local, 10);
    $os = rdoOs($this);
    rdoAcao($this, $os, 'cliente_aprovou_orcamento', 'iniciar_execucao', 'concluir_execucao');
    $produto = $comPeca ? $this->peca : EstoqueFixture::singleProduct($this->biz, false);
    $id = EstoqueFixture::saleWithLine($produto, 0, $this->local, 3)['transaction_id'];
    DB::table('transactions')->where('id', $id)->update(['status' => 'draft', 'sub_status' => 'quotation', 'is_quotation' => 1,
        'is_direct_sale' => 1, 'payment_status' => 'due', 'contact_id' => $this->contato, 'repair_job_sheet_id' => $os->id]);

    CenarioDeLojas::entrar($this, User::findOrFail($this->user->id));
    $this->get("/sells/convert-to-draft/{$id}")->assertStatus(302); // a rota tem esse nome e converte em venda

    expect(DB::table('transactions')->where('id', $id)->value('status'))->toBe('final')
        ->and(rdoSaldo($this))->toBe(7.0)
        ->and((float) rdoReservas($os, 'consumed')->sum('qty_reserved'))->toBe($comPeca ? 0.0 : 3.0);
})->with(['com a peça' => [true], 'só com o serviço' => [false]]);

it('UC-JSP-12: venda cancelada pela tela de vendas e OS reaberta depois: a peça usada volta a ficar baixada', function () {
    $os = rdoOs($this);
    rdoAcao($this, $os, 'cliente_aprovou_orcamento', 'iniciar_execucao', 'concluir_execucao');
    rdoMudar($os, ['status_id' => $this->pronto]);
    $venda = (int) DB::table('transactions')->where('repair_job_sheet_id', $os->id)->value('id');

    DB::transaction(fn () => app(CancelamentoDaVenda::class)->aplicar($this->biz, $venda, 'teste'));
    expect(rdoSaldo($this))->toBe(10.0);

    rdoMudar($os, ['status_id' => $this->aberto]);
    expect(rdoSaldo($this))->toBe(7.0);
});

it('UC-JSP-12: entregar, concluir no fluxo e só então reabrir também mantém a peça baixada', function () {
    $os = rdoOs($this);
    rdoAcao($this, $os, 'cliente_aprovou_orcamento');
    rdoMudar($os, ['status_id' => $this->pronto]);
    rdoAcao($this, $os, 'iniciar_execucao', 'concluir_execucao');
    expect(rdoSaldo($this))->toBe(7.0);

    rdoMudar($os, ['status_id' => $this->aberto]);
    expect(rdoSaldo($this))->toBe(7.0)
        ->and(rdoReservado($os))->toBe(0.0);
});

it('UC-JSP-12: sem o efeito de reserva, reabrir a OS concluída devolve a peça como antes', function () {
    DB::table('sale_stage_actions')->where('stage_id', $this->etapas['diagnosticado_aguardando_aprovacao'])
        ->where('key', 'cliente_aprovou_orcamento')->update(['side_effect_class' => null]);
    $os = rdoOs($this);
    rdoAcao($this, $os, 'cliente_aprovou_orcamento', 'iniciar_execucao', 'concluir_execucao');

    rdoMudar($os, ['status_id' => $this->pronto]);
    expect(rdoSaldo($this))->toBe(7.0);
    rdoMudar($os, ['status_id' => $this->aberto]);
    expect(rdoSaldo($this))->toBe(10.0);
});

it('UC-JSP-12: [T0] venda da 99 apontando para a OS da 98 não mexe na reserva da 98', function () {
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $alheia = EstoqueFixture::singleProduct($vizinha);
    $os = rdoOs($this);
    rdoAcao($this, $os, 'cliente_aprovou_orcamento', 'iniciar_execucao', 'concluir_execucao');

    $id = EstoqueFixture::saleWithLine($alheia, 0, EstoqueFixture::locationId($vizinha, 'RDO'), 3)['transaction_id'];
    app(ReservaDaOsNaVenda::class)->encerrar((new Transaction)->forceFill([
        'id' => $id, 'business_id' => $vizinha, 'type' => 'sell', 'status' => 'final', 'repair_job_sheet_id' => $os->id,
    ]));

    expect(rdoSaldo($this))->toBe(7.0)
        ->and((float) rdoReservas($os, 'consumed')->sum('qty_reserved'))->toBe(3.0);
});
