<?php

declare(strict_types=1);

use App\Domain\Fsm\Services\ExecuteStageActionService;
use App\User;
use Database\Seeders\FsmProcessoOsReparoPadraoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\CorridaDeCaixas;
use Tests\Support\EstoqueFixture;

/**
 * UC-JSP-12: o técnico conclui a execução no instante em que o balcão vende a OS. São pedidos HTTP em processos e
 * conexões MySQL de verdade. Sem transação de teste: o que o teste cria sai em CorridaDeCaixas::limpar().
 *
 * A linha do saldo fica presa até os dois pedidos entrarem na fila, na ordem da lista. Conta à mão: saldo 10, OS e
 * venda com as mesmas 3 peças, sobra 7. Em dobro seria 4. Tenant 98 (ADR 0358).
 */
uses(Tests\TestCase::class, Tests\Support\WithSeededTenant::class);

beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null || ! EstoqueFixture::schemaReady() || ! Schema::hasColumn('stock_reservations', 'subject_type')) {
        $this->markTestSkipped($motivo ?? 'Schema de estoque ou de reservas ausente.');
    }
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->corrida = new CorridaDeCaixas;
    (new FsmProcessoOsReparoPadraoSeeder)->runForBusiness($this->biz);
    $this->user = $this->usuarioComPermissoes(['access_all_locations', 'sell.create', 'sell.view', 'direct_sell.access', 'sell.payments'], $empresa);
    $this->user->assignRole(["repair.vendedor#{$this->biz}", "repair.tecnico#{$this->biz}"]);
    $this->user = User::findOrFail($this->user->id);
    $this->actingAs($this->user);
    Fx::sessao($this->biz, (int) $this->user->id);

    $this->local = EstoqueFixture::locationId($this->biz, '-RAT-'.uniqid());
    $this->contato = Lojas::contato($this->biz, (int) $this->user->id, 'customer');
    $this->peca = EstoqueFixture::singleProduct($this->biz);
    Lojas::abastecer($this->peca, 0, $this->local, 10);
    $variacao = (int) $this->peca->variations[0]['variation_id'];
    $etapa = DB::table('sale_process_stages as s')->join('sale_processes as p', 'p.id', '=', 's.process_id')
        ->where('p.business_id', $this->biz)->where('p.key', 'os_reparo_padrao')
        ->where('s.key', 'diagnosticado_aguardando_aprovacao')->value('s.id');
    $this->os = Fx::os($this->biz, $this->contato, Fx::status($this->biz, 'Aberto RAT'), (int) $this->user->id, [
        'location_id' => $this->local, 'parts' => json_encode([(string) $variacao => ['quantity' => 3]]), 'current_stage_id' => $etapa,
    ]);
    foreach (['cliente_aprovou_orcamento', 'iniciar_execucao'] as $acao) {
        app(ExecuteStageActionService::class)->execute(JobSheet::query()->findOrFail($this->os), $acao, $this->user);
    }
    $this->concluir = ["/repair/job-sheets/{$this->os}/fsm-action", ['action_key' => 'concluir_execucao']];
    $this->saldoPreso = 'SELECT id FROM variation_location_details WHERE id = '
        .(int) DB::table('variation_location_details')->where('variation_id', $variacao)->where('location_id', $this->local)->value('id');
});

afterEach(function () {
    if (isset($this->corrida)) {
        $this->corrida->limpar();
    }
});

function ratConferir(object $t, array $respostas, int $venda): void
{
    $motivo = implode(' | ', $t->corrida->respostas);
    foreach ($respostas as $r) {
        expect($r['http'])->toBeLessThan(400, $motivo);
    }
    expect((int) DB::table('transactions')->where('id', $venda)->value('repair_job_sheet_id'))->toBe($t->os, $motivo)
        ->and(DB::table('transactions')->where('id', $venda)->value('status'))->toBe('final', $motivo)
        ->and(EstoqueFixture::currentStock($t->peca, 0, $t->local))->toBe(7.0, $motivo)
        // Segundo caminho: o que saiu é a linha da venda, e a reserva da OS não segura nem baixa mais nada.
        ->and((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->sum('quantity'))->toBe(3.0)
        ->and(DB::table('stock_reservations')->where('business_id', $t->biz)->where('transaction_id', $t->os)
            ->where('subject_type', (new JobSheet)->getMorphClass())->whereIn('status', ['active', 'consumed'])->count())->toBe(0, $motivo);
}

it('UC-JSP-12: concluir a execução enquanto o orçamento da OS vira venda baixa a peça uma vez só', function () {
    $venda = EstoqueFixture::saleWithLine($this->peca, 0, $this->local, 3)['transaction_id'];
    DB::table('transactions')->where('id', $venda)->update(['status' => 'draft', 'sub_status' => 'quotation', 'is_quotation' => 1,
        'is_direct_sale' => 1, 'payment_status' => 'due', 'contact_id' => $this->contato, 'repair_job_sheet_id' => $this->os]);

    // O nome da rota é este, e ela converte em venda.
    $r = $this->corrida->juntos((int) $this->user->id, [["/sells/convert-to-draft/{$venda}", [], [], [], 'GET'], $this->concluir], $this->saldoPreso, emOrdem: true);

    ratConferir($this, $r, $venda);
});

it('UC-JSP-12: concluir a execução enquanto o PDV vende a OS não trava nem baixa em dobro', function (bool $vendaPrimeiro) {
    $antes = (int) DB::table('transactions')->max('id');
    $vender = ['/pos', Lojas::venda($this->peca, 0, $this->local, $this->contato, 3, ['repair_job_sheet_id' => $this->os])];

    $r = $this->corrida->juntos((int) $this->user->id, $vendaPrimeiro ? [$vender, $this->concluir] : [$this->concluir, $vender], $this->saldoPreso, emOrdem: true);

    ratConferir($this, $r, (int) DB::table('transactions')->where('id', '>', $antes)->where('type', 'sell')->value('id'));
})->with(['a venda chega antes' => [true], 'a conclusão chega antes' => [false]]);
