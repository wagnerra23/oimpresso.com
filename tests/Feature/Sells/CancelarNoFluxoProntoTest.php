<?php
// @covers-us US-SELL-077

declare(strict_types=1);

use App\Domain\Fsm\Modelos\AplicarModelo;
use App\Domain\Fsm\Modelos\CatalogoModelos;
use App\Domain\Fsm\Models\SaleStageAction;
use App\Transaction;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateway\Jobs\CancelarCobrancasDaVendaJob;
use Spatie\Permission\Models\Role;
use Tests\Support\EstoqueFixture;

/**
 * UC-VCAN-20/21 · "Cancelar" e "Marcar perdido" nos fluxos prontos do ramo (AplicarModelo).
 *
 * Âncora: resources/js/Pages/Sells/Show.casos.md. A ação "Cancelar" do fluxo pronto não tinha efeito gravado: só trocava
 * a etapa, e a venda seguia valendo no estoque e no Financeiro.
 *
 * Números feitos à mão: 10 un em estoque, venda de 3 un a 20,00 = 60,00. Saldo 7; cancelada, 10.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fsm_modelos_empresa') || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL / CT 100.');
    }
    Queue::fake();
    $this->biz = EstoqueFixture::businessId();
    $this->loc = EstoqueFixture::locationId($this->biz, 'CFP');
    $this->user = User::findOrFail(EstoqueFixture::userId($this->biz));

    /** Fluxo pronto aplicado e uma venda parada na etapa pedida. */
    $this->vendaEm = function (string $modelo, string $etapa, string $status = 'final'): int {
        $processo = app(AplicarModelo::class)->aplicar($this->biz, $modelo)['venda'];
        foreach (['vendas.gerente', 'vendas.enviar'] as $papel) {
            $this->user->assignRole(Role::where('name', "{$papel}#{$this->biz}")->firstOrFail());
        }
        $this->p = EstoqueFixture::singleProduct($this->biz);
        $id = (int) EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 3.0, 20.0)['transaction_id'];
        $etapas = DB::table('sale_process_stages')->where('process_id', $processo)->pluck('id', 'key');
        DB::table('transactions')->where('id', $id)->update(['status' => $status, 'payment_status' => 'due', 'final_total' => 60,
            'process_id' => $processo, 'current_stage_id' => $etapas[$etapa]]);
        EstoqueFixture::setStock($this->p, 0, $this->loc, $status === 'final' ? 7 : 10);
        if ($status === 'final') {
            DB::table('transactions')->where('id', $id)->update(['contact_id' => DB::table('contacts')->where('business_id', $this->biz)->value('id')]);
            app(\Modules\Financeiro\Services\TituloAutoService::class)->sincronizarDeTransacao(Transaction::findOrFail($id));
        }

        return $id;
    };
    $this->agir = fn (int $id, string $acao, string $motivo = 'Cliente desistiu da compra') => $this->actingAs($this->user)
        ->withSession(['user.business_id' => $this->biz, 'business.id' => $this->biz, 'user.id' => $this->user->id])
        ->postJson("/sells/{$id}/fsm-action", ['action_key' => $acao, 'payload' => ['motivo' => $motivo]]);
    /** @return array{0:string,1:string,2:?string,3:float} etapa, situação, conta a receber, saldo */
    $this->foto = fn (int $id) => [
        (string) DB::table('transactions as t')->join('sale_process_stages as s', 's.id', '=', 't.current_stage_id')->where('t.id', $id)->value('s.key'),
        (string) DB::table('transactions')->where('id', $id)->value('status'),
        DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $id)->value('status'),
        EstoqueFixture::currentStock($this->p, 0, $this->loc),
    ];
});

it('UC-VCAN-20 [V0] cancelar no fluxo pronto devolve o estoque, cancela a venda, a conta a receber e a cobrança', function (string $modelo, string $etapa) {
    $id = ($this->vendaEm)($modelo, $etapa);

    ($this->agir)($id, 'cancelar')->assertOk();

    expect(($this->foto)($id))->toBe(['cancelado', 'cancelled', 'cancelado', 10.0]);
    Queue::assertPushed(CancelarCobrancasDaVendaJob::class, fn ($j) => $j->transactionId === $id);
    Queue::assertNotPushed(\Modules\Whatsapp\Jobs\NotificarClienteCancelamentoJob::class);
})->with([
    'balcão' => ['balcao', 'aprovado'], 'comunicação visual pequena' => ['cv-pequena', 'faturado'],
    'comunicação visual com PCP' => ['cv-pcp', 'aprovado'], 'gráfica' => ['grafica', 'aprovado'],
    'brindes' => ['brindes', 'producao'], 'instalação' => ['instalacao', 'faturado'],
    'oficina' => ['oficina', 'em_servico'], 'loja de roupa' => ['loja-roupa', 'atendimento'],
]);

it('UC-VCAN-20 todo fluxo pronto de venda está na lista acima', function () {
    $deVenda = array_keys(array_filter(CatalogoModelos::modelos(), fn (array $m) => isset($m['processos']['venda'])));
    expect($deVenda)->toEqualCanonicalizing(['balcao', 'cv-pequena', 'cv-pcp', 'grafica', 'brindes', 'instalacao', 'oficina', 'loja-roupa']);
});

it('UC-VCAN-20 [V0] com dinheiro recebido, recusa e nada muda', function () {
    $id = ($this->vendaEm)('grafica', 'aprovado');
    DB::table('transaction_payments')->insert(['business_id' => $this->biz, 'transaction_id' => $id, 'amount' => 25, 'is_return' => 0,
        'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);

    expect(($this->agir)($id, 'cancelar')->assertStatus(422)->json('error'))->toContain('R$ 25,00 recebidos');
    expect(($this->foto)($id))->toBe(['aprovado', 'final', 'aberto', 7.0]);
    Queue::assertNothingPushed();
});

it('UC-VCAN-20 orçamento cancelado não mexe no estoque', function () {
    $id = ($this->vendaEm)('grafica', 'orcamento', 'draft');

    ($this->agir)($id, 'cancelar')->assertOk();

    expect(($this->foto)($id))->toBe(['cancelado', 'cancelled', null, 10.0]);
});

it('UC-VCAN-20 [T0] a ação de uma OS não ganha o efeito da venda, mesmo com o mesmo número', function () {
    $id = ($this->vendaEm)('oficina', 'em_servico');
    $acao = SaleStageAction::where('stage_id', DB::table('transactions')->where('id', $id)->value('current_stage_id'))->where('key', 'cancelar')->firstOrFail();
    $os = new class extends \Illuminate\Database\Eloquent\Model {};

    expect($acao->efeito($os))->toBeNull()->and($acao->efeito(Transaction::findOrFail($id)))->not->toBeNull();
});

it('UC-VCAN-21 [V0] "Marcar perdido" vale para orçamento; em venda fechada recusa e aponta o Cancelar', function () {
    $id = ($this->vendaEm)('cv-pcp', 'enviado');

    expect(($this->agir)($id, 'marcar_perdido')->assertStatus(422)->json('error'))->toContain('Use "Cancelar"');
    expect(($this->foto)($id))->toBe(['enviado', 'final', 'aberto', 7.0]);

    $orcamento = ($this->vendaEm)('cv-pcp', 'enviado', 'draft');
    ($this->agir)($orcamento, 'marcar_perdido')->assertOk();
    expect(($this->foto)($orcamento))->toBe(['perdido', 'draft', null, 10.0]);
});
