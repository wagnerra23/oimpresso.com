<?php
// @covers-us US-ESTOQUE-004

declare(strict_types=1);

use App\Domain\Fsm\Exceptions\InvalidActionForCurrentStageException;
use App\Domain\Fsm\Exceptions\UnauthorizedActionException;
use App\Domain\Fsm\Models\SaleStageAction;
use App\Domain\Fsm\Services\ExecuteStageActionService;
use App\Domain\Fsm\SideEffects\ReservarEstoque;
use App\Transaction;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * Ponte FSM → estoque pela porta real (ExecuteStageActionService), no MySQL.
 * Auditoria de integridade entre módulos, 2026-12-11:
 * memory/sessions/2026-12-11-auditoria-integridade-pontes-entre-modulos.md (ponte G).
 *
 * O ExecuteStageActionServiceTest roda só no SQLite (cria e derruba as tabelas sale_*), e o
 * ReservaDaVendaContratoTest chama o ReservarEstoque direto. Ninguém cobria a reserva, a troca de
 * etapa e o histórico juntos, na mesma transação. Aqui:
 *  - a ação reserva, muda a etapa e deixa o rastro (empresa, ação, de → para);
 *  - repetir a ação depois de executada é recusada e não duplica reserva nem histórico;
 *  - falha no meio (o evento da ação quebra depois da reserva) desfaz reserva, etapa e histórico;
 *  - [T0] o processo da 98 não executa sobre a venda da 99;
 *  - a quantidade reservada é a da venda, conferida por dois caminhos.
 *
 * Tenant 98 × vizinho (ADR 0358). NUNCA biz=4. Tudo dentro da transação desfeita.
 *
 * Números à mão: venda de 5 com 1 devolvida, saldo 10 → reserva 4; o saldo segue 10.
 */
class FsmPonteEstoqueFalhaEvent
{
    public function __construct(public Model $subject, public SaleStageAction $action, public ?User $user) {}
}

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('stock_reservations') || ! Schema::hasTable('sale_stage_history')) {
        $this->markTestSkipped('Schema UltimatePOS/FSM ausente — roda na lane MySQL / CT 100.');
    }
    $this->biz = EstoqueFixture::businessId();
    // Vizinho = tenant fictício 99 (ADR 0358). O secondBusinessId() pega o menor id ≠ 98 e pode
    // cair numa empresa real.
    $this->outro = (int) $this->seededSupportClientTenant()->id;

    // Processo da empresa com duas etapas e uma ação que reserva.
    $this->processo = function (int $biz, ?string $eventClass = null): array {
        $proc = DB::table('sale_processes')->insertGetId(['business_id' => $biz, 'key' => 'ponte_'.uniqid(),
            'name' => 'Ponte estoque', 'created_at' => now(), 'updated_at' => now()]);
        $aberta = DB::table('sale_process_stages')->insertGetId(['process_id' => $proc, 'key' => 'aberta',
            'name' => 'Aberta', 'is_initial' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $producao = DB::table('sale_process_stages')->insertGetId(['process_id' => $proc, 'key' => 'producao',
            'name' => 'Produção', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sale_stage_actions')->insert(['stage_id' => $aberta, 'key' => 'reservar', 'label' => 'Reservar',
            'target_stage_id' => $producao, 'side_effect_class' => ReservarEstoque::class, 'event_class' => $eventClass,
            'created_at' => now(), 'updated_at' => now()]);

        return [$aberta, $producao];
    };
    // Venda em rascunho, já na etapa inicial do processo, com 1 linha de 5 (1 devolvida).
    $this->venda = function (int $biz, int $etapa): Transaction {
        $loc = EstoqueFixture::locationId($biz, 'PONTE');
        $p = EstoqueFixture::singleProduct($biz, true);
        EstoqueFixture::setStock($p, 0, $loc, 10);
        $ids = EstoqueFixture::saleWithLine($p, 0, $loc, 5);
        DB::table('transaction_sell_lines')->where('id', $ids['sell_line_id'])->update(['quantity_returned' => 1]);
        // Direto na tabela: montar o estado inicial não é transição (a trait barra só o Eloquent).
        DB::table('transactions')->where('id', $ids['transaction_id'])->update(['status' => 'draft', 'current_stage_id' => $etapa]);

        // SUPERADMIN: teste sem sessão; a empresa é a da própria venda.
        return Transaction::withoutGlobalScopes()->findOrFail($ids['transaction_id']);
    };
    $this->reservas = fn (int $txId) => DB::table('stock_reservations')->where('transaction_id', $txId)->where('status', 'active')->get();
    $this->historico = fn (int $txId) => DB::table('sale_stage_history')->where('transaction_id', $txId)->get();
    $this->etapa = fn (int $txId) => (int) DB::table('transactions')->where('id', $txId)->value('current_stage_id');
    $this->servico = app(ExecuteStageActionService::class);
});

it('a ação reserva, muda a etapa e deixa o rastro; repetir é recusado e não duplica', function () {
    [$aberta, $producao] = ($this->processo)($this->biz);
    $tx = ($this->venda)($this->biz, $aberta);

    $this->servico->execute($tx, 'reservar', null, []);

    expect(($this->reservas)($tx->id))->toHaveCount(1)
        ->and(($this->etapa)($tx->id))->toBe($producao);
    $h = ($this->historico)($tx->id);
    expect($h)->toHaveCount(1)
        ->and([(int) $h[0]->business_id, (int) $h[0]->from_stage_id, (int) $h[0]->to_stage_id])
        ->toBe([$this->biz, $aberta, $producao]);

    // Segundo clique, com a venda relida: a ação não existe mais na etapa nova.
    expect(fn () => $this->servico->execute($tx->fresh(), 'reservar', null, []))
        ->toThrow(InvalidActionForCurrentStageException::class);
    expect(($this->reservas)($tx->id))->toHaveCount(1)
        ->and(($this->historico)($tx->id))->toHaveCount(1);
});

it('falha no meio desfaz tudo: sem reserva, etapa de volta e sem histórico', function () {
    [$aberta] = ($this->processo)($this->biz, FsmPonteEstoqueFalhaEvent::class);
    $tx = ($this->venda)($this->biz, $aberta);
    Event::listen(FsmPonteEstoqueFalhaEvent::class, function () {
        throw new RuntimeException('falha simulada depois da reserva');
    });

    expect(fn () => $this->servico->execute($tx, 'reservar', null, []))
        ->toThrow(RuntimeException::class, 'falha simulada depois da reserva');

    expect(($this->reservas)($tx->id))->toHaveCount(0)
        ->and(($this->etapa)($tx->id))->toBe($aberta)
        ->and(($this->historico)($tx->id))->toHaveCount(0);
});

it('[T0] o processo de uma empresa não executa sobre a venda da outra', function () {
    expect($this->outro)->not->toBe($this->biz);
    [$aberta] = ($this->processo)($this->biz);
    // Venda do vizinho apontando a etapa do processo da 98.
    $dele = ($this->venda)($this->outro, $aberta);

    expect(fn () => $this->servico->execute($dele, 'reservar', null, []))
        ->toThrow(UnauthorizedActionException::class);

    expect(($this->reservas)($dele->id))->toHaveCount(0)
        ->and(($this->etapa)($dele->id))->toBe($aberta)
        ->and(($this->historico)($dele->id))->toHaveCount(0);
});

it('a quantidade reservada é a da venda (dois caminhos) e o saldo não é baixado', function () {
    [$aberta] = ($this->processo)($this->biz);
    $tx = ($this->venda)($this->biz, $aberta);

    $this->servico->execute($tx, 'reservar', null, []);

    $r = ($this->reservas)($tx->id);
    expect((float) $r[0]->qty_reserved)->toBe(4.0);
    // Caminho 2: o MySQL soma vendido − devolvido das linhas e compara com a reserva.
    $confere = DB::selectOne(
        'SELECT (SELECT SUM(l.quantity - COALESCE(l.quantity_returned, 0)) FROM transaction_sell_lines l WHERE l.transaction_id = ?)
                = (SELECT SUM(r.qty_reserved) FROM stock_reservations r WHERE r.transaction_id = ? AND r.status = ?) AS ok',
        [$tx->id, $tx->id, 'active'],
    );
    expect((int) $confere->ok)->toBe(1);
    // Reserva não é baixa: o saldo do local segue 10.
    $saldo = DB::table('variation_location_details')->where('variation_id', (int) $r[0]->variation_id)
        ->where('location_id', (int) $r[0]->location_id)->value('qty_available');
    expect((float) $saldo)->toBe(10.0);
});
