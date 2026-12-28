<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Tests\Support\EstoqueFixture;
use Tests\Support\WithSeededTenant;

/**
 * Lote 1.4 da auditoria do Repair (2026-12-22) — `saveParts` e `updateRepairStatus`.
 *
 * Antes: `saveParts` engolia o erro do findOrFail e o redirect usava `$job_sheet` indefinido
 * (500 em vez de 404), e respondia sucesso mesmo quando a troca de status falhava (com as
 * peças já gravadas). `updateRepairStatus` gravava o status da requisição antes de conferir
 * se era da empresa, sem transação.
 *
 * REGRA MESTRE de valor/estoque: o caminho feliz não muda. Prova por dois caminhos:
 *   (a) conta à mão sobre a fixture — serviço 150,00 + 3 peças × 20,00 = 210,00; estoque 10 − 3 = 7;
 *   (b) os mesmos números que o `VendaDaOsContratoTest` (UC-JSP-08) obtém concluindo a OS
 *       direto no model — aqui a conclusão vem pela rota `saveParts`.
 *
 * Tenant 98 (fictício, ADR 0358); o vizinho é o 99. biz=4 proibido. Tudo revertido no afterEach.
 */
uses(Tests\TestCase::class, WithSeededTenant::class);

beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null || ! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped($motivo ?? 'Schema de estoque ausente.');
    }
    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->user = Fx::usuario($this->biz);
    Fx::sessao($this->biz, (int) $this->user->id);
    session(['business.enabled_modules' => []]);
    $this->actingAs($this->user);
    $this->local = EstoqueFixture::locationId($this->biz, 'REP');
    $this->contato = Fx::cliente($this->biz, (int) $this->user->id);
    $this->aberto = Fx::status($this->biz, 'Aberto REP');
    $this->pronto = Fx::status($this->biz, 'Entregue REP');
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

function repOs(object $t): int
{
    return Fx::os($t->biz, $t->contato, $t->aberto, (int) $t->user->id, [
        'location_id' => $t->local, 'estimated_cost' => 150.0, 'parts' => null,
    ]);
}

function repSalvarPecas(object $t, int $os, int $statusId)
{
    // O fluxo real: a troca de status para concluído passa pela tela de peças, que lê este dado.
    session(['repair_status_update_data' => ['status_id' => $statusId]]);

    return $t->post("/repair/job-sheet/save-parts/{$os}", [
        'parts' => [(string) $t->variacao => ['quantity' => 3]],
        'status_id' => $statusId,
        'update_note' => '',
    ]);
}

it('salvar peças de OS de outra empresa dá 404 (antes era 500)', function () {
    $vizinho = (int) $this->seededSupportClientTenant()->id;
    $donoVizinho = Fx::usuario($vizinho, superadmin: false);
    $osAlheia = Fx::os($vizinho, Fx::cliente($vizinho, (int) $donoVizinho->id), Fx::status($vizinho, 'REP-VIZ'), (int) $donoVizinho->id);

    $this->post("/repair/job-sheet/save-parts/{$osAlheia}", ['parts' => [(string) $this->variacao => ['quantity' => 1]]])
        ->assertNotFound();

    expect(DB::table('repair_job_sheets')->where('id', $osAlheia)->value('parts'))->toBeNull();
});

it('caminho feliz: peças + conclusão pela tela de peças geram a mesma venda e a mesma baixa', function () {
    $os = repOs($this);

    repSalvarPecas($this, $os, $this->pronto)->assertRedirect();

    $folha = JobSheet::query()->findOrFail($os);
    expect((int) $folha->status_id)->toBe($this->pronto);
    // toEqual: o form chega como texto ("3"), o JSON guarda o que veio.
    expect($folha->parts)->toEqual([(string) $this->variacao => ['quantity' => 3]]);

    $venda = DB::table('transactions')->where('repair_job_sheet_id', $os)->get()->sole();
    expect((float) $venda->final_total)->toBe(210.0)          // 150 + 3 × 20 (conta à mão)
        ->and((float) $venda->total_before_tax)->toBe(60.0);  // só as peças
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->local))->toBe(7.0); // 10 − 3
    expect(session('status')['success'] ?? null)->toBeTrue();
});

it('falha na troca de status desfaz as peças e a resposta não anuncia sucesso', function () {
    $os = repOs($this);
    $vizinho = (int) $this->seededSupportClientTenant()->id;
    $statusAlheio = Fx::status($vizinho, 'REP-ALHEIO'); // updateJobsheetStatus não acha → exceção

    repSalvarPecas($this, $os, $statusAlheio)->assertRedirect();

    $folha = DB::table('repair_job_sheets')->where('id', $os)->first();
    expect($folha->parts)->toBeNull();
    expect((int) $folha->status_id)->toBe($this->aberto);
    expect(DB::table('transactions')->where('repair_job_sheet_id', $os)->count())->toBe(0);
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->local))->toBe(10.0);
    expect(session('status')['success'] ?? null)->toBeFalse();
});

it('status de reparo de outra empresa não é gravado na venda', function () {
    $venda = EstoqueFixture::saleWithLine($this->peca, 0, $this->local, 1)['transaction_id'];
    DB::table('transactions')->where('id', $venda)->update(['sub_type' => 'repair', 'repair_status_id' => $this->aberto]);
    $vizinho = (int) $this->seededSupportClientTenant()->id;
    $statusAlheio = Fx::status($vizinho, 'REP-ALHEIO-VENDA');

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->post('/repair/update-repair-status', [
            'repair_id' => $venda, 'repair_status_id_modal' => $statusAlheio, 'update_note' => '',
        ])
        ->assertJson(['success' => false]);
    expect((int) DB::table('transactions')->where('id', $venda)->value('repair_status_id'))->toBe($this->aberto);

    // Controle: status da própria empresa grava.
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->post('/repair/update-repair-status', [
            'repair_id' => $venda, 'repair_status_id_modal' => $this->pronto, 'update_note' => '',
        ])
        ->assertJson(['success' => true]);
    expect((int) DB::table('transactions')->where('id', $venda)->value('repair_status_id'))->toBe($this->pronto);
});
