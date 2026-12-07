<?php
// @covers-us US-OFICINA-003

declare(strict_types=1);

// casos (G-2 rastreabilidade · ADR 0264): defende
//   UC-OED-14 (OficinaAuto/ServiceOrders/Edit) — concluir pelo fluxo gera a venda e baixa o estoque uma vez
//   UC-OED-15 — entregar OS ainda não concluída fatura na entrega, uma vez
//   UC-OED-16 — o select não conclui OS que está no fluxo
//   UC-OED-17 — concluir pelo fluxo legado de manutenção também fatura
//   UC-OED-18 — concluir exige permissão ou papel; o deploy não muda nenhuma OS

use App\Contact;
use App\Domain\Fsm\Exceptions\UnauthorizedActionException;
use App\Domain\Fsm\Models\SaleProcessStage;
use App\Domain\Fsm\Services\ExecuteStageActionService;
use App\User;
use App\VariationLocationDetails;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\OficinaAuto\Database\Seeders\OficinaAutoFsmSeeder;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Entities\Vehicle;
use Modules\OficinaAuto\Services\ServiceOrderItemService;
use Modules\OficinaAuto\Services\ServiceOrderPipelineStarter;
use Tests\Support\WithSeededTenant;

uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

/**
 * Gap D1 do BRIEFING da OficinaAuto (2026-12-07): a conclusão da OS passa pelo fluxo de etapas.
 *
 * Âncoras: BRIEFING §Gaps D1 + RUNBOOK-fsm-pipeline §"Dois donos do estado da OS"; ADR 0143 (toda
 * mudança de etapa pelo ExecuteStageActionService); proibicoes §FSM (ação crítica exige papel);
 * REGRA MESTRE de valor/estoque (dupla prova).
 *
 * ⚠️ Eixo VALOR e ESTOQUE. Conta à mão do arranjo usado em todos os casos (tenant 98):
 *   peça       2 × 150,00 = 300,00  (produto com estoque, saldo 10)
 *   mão de obra 1,5 × 120,00 = 180,00
 *   total da venda = 480,00 · estoque depois = 10 − 2 = 8
 * Dois caminhos: (a) a conta acima; (b) a mesma OS concluída pelo caminho de antes (status gravado
 * direto, OS fora do fluxo) — os dois têm de dar a MESMA venda e a MESMA baixa.
 *
 * As OS andam pelo fluxo de verdade (ServiceOrderPipelineStarter + ExecuteStageActionService);
 * nenhum teste escreve `current_stage_id` na mão. ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */

const CPF_SALDO = 10.0;
const CPF_TOTAL = 480.0;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('service_orders', 'current_stage_id')
        || ! Schema::hasTable('variation_location_details')) {
        $this->markTestSkipped('Requer MySQL com o schema UltimatePOS + OficinaAuto (lane oficinaauto-pest).');
    }

    $this->biz = (int) $this->seededTenant()->id;
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz]);
    (new OficinaAutoFsmSeeder())->runForBusiness($this->biz);

    $this->dono = User::factory()->create(['business_id' => $this->biz]);
    // O gate de pacote é outra regra (OficinaAutoPacoteGateTest): aqui a empresa tem o pacote.
    $fake = \Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === 'oficina_auto_module');
    app()->instance(\App\Utils\ModuleUtil::class, $fake);

    $this->operador = $this->usuarioComPermissoes([
        'oficinaauto.access', 'oficinaauto.service_order.view', 'oficinaauto.service_order.update',
    ]);
    $this->contato = (int) Contact::withoutGlobalScopes() // SUPERADMIN: fixture lê contato do tenant 98
        ->where('business_id', $this->biz)->value('id');
    expect($this->contato)->toBeGreaterThan(0);
});

function cpf_produto(int $biz, int $userId): int
{
    $agora = now();
    $sku = 'CPF-' . uniqid();
    $unitId = (int) (DB::table('units')->where('business_id', $biz)->value('id')
        ?? DB::table('units')->insertGetId([
            'business_id' => $biz, 'actual_name' => 'Un ' . $sku, 'short_name' => 'un', 'allow_decimal' => 0,
            'created_by' => $userId, 'created_at' => $agora, 'updated_at' => $agora,
        ]));
    $productId = DB::table('products')->insertGetId([
        'business_id' => $biz, 'name' => 'Peca ' . $sku, 'type' => 'single', 'unit_id' => $unitId, 'sku' => $sku,
        'enable_stock' => 1, 'alert_quantity' => 0, 'tax_type' => 'exclusive', 'barcode_type' => 'C128',
        'created_by' => $userId, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $grupo = DB::table('product_variations')->insertGetId([
        'product_id' => $productId, 'name' => 'DUMMY', 'is_dummy' => 1, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $variationId = DB::table('variations')->insertGetId([
        'product_id' => $productId, 'product_variation_id' => $grupo, 'name' => 'DUMMY', 'sub_sku' => $sku . '-1',
        'default_purchase_price' => 90, 'dpp_inc_tax' => 90, 'profit_percent' => 0,
        'default_sell_price' => 150, 'sell_price_inc_tax' => 150, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $scheme = DB::table('invoice_schemes')->where('business_id', $biz)->value('id')
        ?? DB::table('invoice_schemes')->insertGetId([
            'business_id' => $biz, 'name' => 'CI ' . $sku, 'scheme_type' => 'blank', 'created_at' => $agora, 'updated_at' => $agora,
        ]);
    $layout = DB::table('invoice_layouts')->where('business_id', $biz)->value('id')
        ?? DB::table('invoice_layouts')->insertGetId([
            'business_id' => $biz, 'name' => 'CI ' . $sku, 'created_at' => $agora, 'updated_at' => $agora,
        ]);
    $localId = DB::table('business_locations')->insertGetId([
        'business_id' => $biz, 'name' => 'Dep ' . $sku, 'location_id' => 'CP' . substr(uniqid(), -6),
        'country' => 'BR', 'state' => 'SC', 'city' => 'Teste', 'zip_code' => '0000000',
        'invoice_scheme_id' => $scheme, 'invoice_layout_id' => $layout, 'is_active' => 1,
        'created_at' => $agora, 'updated_at' => $agora,
    ]);
    DB::table('variation_location_details')->insert([
        'product_id' => $productId, 'product_variation_id' => $grupo, 'variation_id' => $variationId,
        'location_id' => $localId, 'qty_available' => CPF_SALDO, 'created_at' => $agora, 'updated_at' => $agora,
    ]);

    return (int) $productId;
}

function cpf_saldo(int $productId): float
{
    return (float) VariationLocationDetails::query()->where('product_id', $productId)->sum('qty_available');
}

/** OS com os 2 itens do arranjo (peça 2 × 150 + mão de obra 1,5 × 120). */
function cpf_os(int $biz, int $contato, int $productId, string $orderType = 'mecanica'): ServiceOrder
{
    $veiculo = Vehicle::withoutGlobalScopes()->create([ // SUPERADMIN: fixture em tenant explícito
        'business_id' => $biz, 'contact_id' => $contato, 'plate' => 'CPF' . random_int(1000, 9999),
        'vehicle_type' => 'caminhao',
    ]);
    $os = ServiceOrder::withoutGlobalScopes()->create([ // SUPERADMIN: fixture em tenant explícito
        'business_id' => $biz, 'vehicle_id' => $veiculo->id, 'contact_id' => $contato,
        'order_type' => $orderType, 'status' => 'em_servico', 'entered_at' => now(),
    ]);
    $itens = app(ServiceOrderItemService::class);
    $itens->addItem($biz, (int) $os->id, [
        'tipo' => ServiceOrderItem::TIPO_PECA, 'descricao' => 'Cilindro', 'quantidade' => 2,
        'valor_unitario' => 150.00, 'product_id' => $productId,
    ]);
    $itens->addItem($biz, (int) $os->id, [
        'tipo' => ServiceOrderItem::TIPO_MAO_OBRA, 'descricao' => 'Troca + sangria', 'quantidade' => 1.5,
        'valor_unitario' => 120.00,
    ]);

    return ServiceOrder::withoutGlobalScopes()->findOrFail($os->id); // SUPERADMIN: releitura da fixture
}

/** Põe a OS no fluxo e anda até $ate pelo Service (nunca escreve current_stage_id na mão). */
function cpf_andar(ServiceOrder $os, User $quem, array $acoes): ServiceOrder
{
    app(ServiceOrderPipelineStarter::class)->start($os, null, $quem->id);
    foreach ($acoes as $acao) {
        $os = ServiceOrder::withoutGlobalScopes()->findOrFail($os->id); // SUPERADMIN: releitura
        app(ExecuteStageActionService::class)->execute($os, $acao, $quem, []);
    }

    return ServiceOrder::withoutGlobalScopes()->findOrFail($os->id); // SUPERADMIN: releitura
}

function cpf_ate_execucao(ServiceOrder $os, User $quem): ServiceOrder
{
    return cpf_andar($os, $quem, ['iniciar_diagnostico', 'enviar_orcamento', 'aprovar_executar']);
}

function cpf_vendas(int $biz, int $osId): \Illuminate\Support\Collection
{
    return DB::table('transactions')->where('business_id', $biz)->where('os_ref', "SO-{$osId}")->get();
}

function cpf_etapa(ServiceOrder $os): string
{
    return (string) SaleProcessStage::query()->whereKey(
        ServiceOrder::withoutGlobalScopes()->whereKey($os->id)->value('current_stage_id') // SUPERADMIN: releitura
    )->value('key');
}

it('UC-OED-14 · "Concluir serviço" pelo fluxo gera a venda de 480,00 e baixa 2 peças, uma vez (dupla prova)', function () {
    $produto = cpf_produto($this->biz, $this->dono->id);
    $os = cpf_ate_execucao(cpf_os($this->biz, $this->contato, $produto), $this->operador);
    expect(cpf_etapa($os))->toBe('em_execucao')
        ->and(cpf_vendas($this->biz, $os->id))->toHaveCount(0)
        ->and(cpf_saldo($produto))->toBe(CPF_SALDO);

    $this->actingAs($this->operador)
        ->postJson("/oficina-auto/service-orders/{$os->id}/fsm/execute", ['action_key' => 'concluir_servico'])
        ->assertOk()
        ->assertJsonPath('to_stage.key', 'pronto_retirada');

    $depois = ServiceOrder::withoutGlobalScopes()->findOrFail($os->id); // SUPERADMIN: releitura
    $vendas = cpf_vendas($this->biz, $os->id);
    expect($depois->status)->toBe('concluida')
        ->and($depois->completed_at)->not->toBeNull()
        ->and($vendas)->toHaveCount(1)
        ->and((int) $depois->transaction_id)->toBe((int) $vendas[0]->id);

    // Caminho (a): conta à mão.
    $aMao = round(2 * 150.00 + 1.5 * 120.00, 2);
    expect($aMao)->toBe(CPF_TOTAL)
        ->and(round((float) $vendas[0]->final_total, 2))->toBe($aMao)
        ->and(round((float) $vendas[0]->total_before_tax, 2))->toBe($aMao)
        ->and(cpf_saldo($produto))->toBe(CPF_SALDO - 2);

    // Caminho (b): a MESMA OS pelo caminho de antes (status gravado direto, fora do fluxo).
    $produtoB = cpf_produto($this->biz, $this->dono->id);
    $antiga = cpf_os($this->biz, $this->contato, $produtoB);
    $antiga->status = 'concluida';
    $antiga->save();
    $vendaB = cpf_vendas($this->biz, $antiga->id);
    expect($vendaB)->toHaveCount(1)
        ->and(round((float) $vendaB[0]->final_total, 2))->toBe(round((float) $vendas[0]->final_total, 2))
        ->and(round((float) $vendaB[0]->total_before_tax, 2))->toBe(round((float) $vendas[0]->total_before_tax, 2))
        ->and([$vendaB[0]->type, $vendaB[0]->status, $vendaB[0]->payment_status, $vendaB[0]->source])
            ->toBe([$vendas[0]->type, $vendas[0]->status, $vendas[0]->payment_status, $vendas[0]->source])
        ->and((int) DB::table('transaction_sell_lines')->where('transaction_id', $vendaB[0]->id)->count())
            ->toBe((int) DB::table('transaction_sell_lines')->where('transaction_id', $vendas[0]->id)->count())
        ->and(CPF_SALDO - cpf_saldo($produtoB))->toBe(CPF_SALDO - cpf_saldo($produto));

    // Uma vez só: re-gravar o status concluído não cria 2ª venda nem baixa de novo.
    $depois->status = 'concluida';
    $depois->notes = 'regravado';
    $depois->save();
    expect(cpf_vendas($this->biz, $os->id))->toHaveCount(1)
        ->and(cpf_saldo($produto))->toBe(CPF_SALDO - 2);
});

it('UC-OED-15 · "Entregar" uma OS que chegou pronta sem ter sido faturada fatura na entrega, uma vez', function () {
    $produto = cpf_produto($this->biz, $this->dono->id);
    $os = cpf_ate_execucao(cpf_os($this->biz, $this->contato, $produto), $this->operador);

    // Simula a OS que passou por "Concluir serviço" ANTES deste deploy (ação sem side effect).
    DB::table('sale_stage_actions')->where('stage_id', $os->current_stage_id)->where('key', 'concluir_servico')
        ->update(['side_effect_class' => null]);
    app(ExecuteStageActionService::class)->execute($os, 'concluir_servico', $this->operador, []);
    $pronta = ServiceOrder::withoutGlobalScopes()->findOrFail($os->id); // SUPERADMIN: releitura
    expect(cpf_etapa($pronta))->toBe('pronto_retirada')
        ->and($pronta->status)->toBe('em_servico')
        ->and(cpf_vendas($this->biz, $os->id))->toHaveCount(0)
        ->and(cpf_saldo($produto))->toBe(CPF_SALDO);

    app(ExecuteStageActionService::class)->execute($pronta, 'entregar', $this->operador, []);

    $entregue = ServiceOrder::withoutGlobalScopes()->findOrFail($os->id); // SUPERADMIN: releitura
    $vendas = cpf_vendas($this->biz, $os->id);
    expect(cpf_etapa($entregue))->toBe('entregue')
        ->and($entregue->status)->toBe('entregue')
        ->and($entregue->delivered_at)->not->toBeNull()
        ->and($vendas)->toHaveCount(1)
        ->and(round((float) $vendas[0]->final_total, 2))->toBe(CPF_TOTAL)
        ->and(cpf_saldo($produto))->toBe(CPF_SALDO - 2);
});

it('UC-OED-15 · concluir e depois entregar não fatura de novo nem baixa em dobro', function () {
    $produto = cpf_produto($this->biz, $this->dono->id);
    $os = cpf_andar(cpf_os($this->biz, $this->contato, $produto), $this->operador,
        ['iniciar_diagnostico', 'enviar_orcamento', 'aprovar_executar', 'concluir_servico', 'entregar']);

    expect(cpf_etapa($os))->toBe('entregue')
        ->and($os->status)->toBe('entregue')
        ->and(cpf_vendas($this->biz, $os->id))->toHaveCount(1)
        ->and(round((float) cpf_vendas($this->biz, $os->id)[0]->final_total, 2))->toBe(CPF_TOTAL)
        ->and(cpf_saldo($produto))->toBe(CPF_SALDO - 2);
});

it('UC-OED-16 · o select não conclui OS que está no fluxo: recusa, nada muda', function () {
    $produto = cpf_produto($this->biz, $this->dono->id);
    $os = cpf_ate_execucao(cpf_os($this->biz, $this->contato, $produto), $this->operador);

    $this->actingAs($this->operador)
        ->from("/oficina-auto/ordens-servico/{$os->id}/edit")
        ->put("/oficina-auto/ordens-servico/{$os->id}", [
            'vehicle_id' => $os->vehicle_id, 'status' => 'concluida', 'notes' => 'pelo select',
        ])
        ->assertSessionHasErrors(['status']);

    $depois = ServiceOrder::withoutGlobalScopes()->findOrFail($os->id); // SUPERADMIN: releitura
    expect($depois->status)->toBe('em_servico')
        ->and($depois->notes)->not->toBe('pelo select')
        ->and(cpf_etapa($depois))->toBe('em_execucao')
        ->and(cpf_vendas($this->biz, $os->id))->toHaveCount(0)
        ->and(cpf_saldo($produto))->toBe(CPF_SALDO);

    // Controle: o mesmo formulário com outro status passa (a recusa é só do "concluida").
    $this->actingAs($this->operador)
        ->put("/oficina-auto/ordens-servico/{$os->id}", [
            'vehicle_id' => $os->vehicle_id, 'status' => 'em_servico', 'notes' => 'outra nota',
        ])
        ->assertSessionHasNoErrors();
    expect(ServiceOrder::withoutGlobalScopes()->whereKey($os->id)->value('notes'))->toBe('outra nota'); // SUPERADMIN: releitura
});

it('UC-OED-16 · OS já concluída salva o resto do formulário sem 2ª venda; OS fora do fluxo segue concluindo pelo select', function () {
    $produto = cpf_produto($this->biz, $this->dono->id);
    $os = cpf_andar(cpf_os($this->biz, $this->contato, $produto), $this->operador,
        ['iniciar_diagnostico', 'enviar_orcamento', 'aprovar_executar', 'concluir_servico']);

    $this->actingAs($this->operador)
        ->put("/oficina-auto/ordens-servico/{$os->id}", [
            'vehicle_id' => $os->vehicle_id, 'status' => 'concluida', 'notes' => 'ajuste pós-conclusão',
        ])
        ->assertSessionHasNoErrors();
    expect(ServiceOrder::withoutGlobalScopes()->whereKey($os->id)->value('notes'))->toBe('ajuste pós-conclusão') // SUPERADMIN: releitura
        ->and(cpf_vendas($this->biz, $os->id))->toHaveCount(1)
        ->and(cpf_saldo($produto))->toBe(CPF_SALDO - 2);

    // OS fora do fluxo (legado sem etapa): o select é o único caminho e continua valendo.
    $produtoL = cpf_produto($this->biz, $this->dono->id);
    $legado = cpf_os($this->biz, $this->contato, $produtoL);
    expect($legado->current_stage_id)->toBeNull();
    $this->actingAs($this->operador)
        ->put("/oficina-auto/ordens-servico/{$legado->id}", [
            'vehicle_id' => $legado->vehicle_id, 'status' => 'concluida',
        ])
        ->assertSessionHasNoErrors();
    expect(cpf_vendas($this->biz, $legado->id))->toHaveCount(1)
        ->and(round((float) cpf_vendas($this->biz, $legado->id)[0]->final_total, 2))->toBe(CPF_TOTAL)
        ->and(cpf_saldo($produtoL))->toBe(CPF_SALDO - 2);
});

it('UC-OED-17 · "Concluir serviço" no fluxo legado de manutenção também fatura e baixa, uma vez', function () {
    $produto = cpf_produto($this->biz, $this->dono->id);
    $os = cpf_andar(cpf_os($this->biz, $this->contato, $produto, 'manutencao'), $this->operador,
        ['iniciar_servico', 'concluir']);

    expect(cpf_etapa($os))->toBe('concluida')
        ->and($os->status)->toBe('concluida')
        ->and(cpf_vendas($this->biz, $os->id))->toHaveCount(1)
        ->and(round((float) cpf_vendas($this->biz, $os->id)[0]->final_total, 2))->toBe(CPF_TOTAL)
        ->and(cpf_saldo($produto))->toBe(CPF_SALDO - 2);
});

it('UC-OED-18 · concluir exige permissão ou papel cadastrado; sem nenhum dos dois, nada é faturado', function () {
    $produto = cpf_produto($this->biz, $this->dono->id);
    $os = cpf_ate_execucao(cpf_os($this->biz, $this->contato, $produto), $this->operador);

    $acao = DB::table('sale_stage_actions')->where('stage_id', $os->current_stage_id)->where('key', 'concluir_servico')->first();
    $papeis = DB::table('sale_stage_action_roles')->where('action_id', $acao->id)->pluck('role_name')->all();
    expect((bool) $acao->is_critical)->toBeTrue()
        ->and($acao->side_effect_class)->toBe(\Modules\OficinaAuto\SideEffects\ConcluirOsOficina::class)
        ->and($papeis)->toContain("mecanico#{$this->biz}");

    $semNada = User::factory()->create(['business_id' => $this->biz]);
    expect(fn () => app(ExecuteStageActionService::class)->execute($os, 'concluir_servico', $semNada, []))
        ->toThrow(UnauthorizedActionException::class);
    expect(ServiceOrder::withoutGlobalScopes()->whereKey($os->id)->value('status'))->toBe('em_servico') // SUPERADMIN: releitura
        ->and(cpf_vendas($this->biz, $os->id))->toHaveCount(0)
        ->and(cpf_saldo($produto))->toBe(CPF_SALDO);

    // Só o papel (sem a permissão do módulo) basta.
    $mecanico = User::factory()->create(['business_id' => $this->biz]);
    $mecanico->assignRole("mecanico#{$this->biz}");
    app(ExecuteStageActionService::class)->execute($os, 'concluir_servico', $mecanico, []);
    expect(cpf_vendas($this->biz, $os->id))->toHaveCount(1)
        ->and(cpf_saldo($produto))->toBe(CPF_SALDO - 2);
});

it('UC-OED-18 · a migration liga as ações sem tocar em nenhuma OS', function () {
    $produto = cpf_produto($this->biz, $this->dono->id);
    $os = cpf_ate_execucao(cpf_os($this->biz, $this->contato, $produto), $this->operador);

    // Estado de produção antes do deploy: ações sem side effect.
    $etapas = DB::table('sale_process_stages as s')->join('sale_processes as p', 'p.id', '=', 's.process_id')
        ->where('p.business_id', $this->biz)->where('p.key', 'oficina_mecanica_os')->pluck('s.id');
    DB::table('sale_stage_actions')->whereIn('stage_id', $etapas)->whereIn('key', ['concluir_servico', 'entregar'])
        ->update(['side_effect_class' => null]);

    $foto = fn () => DB::table('service_orders')->where('business_id', $this->biz)->orderBy('id')
        ->get(['id', 'status', 'current_stage_id', 'transaction_id', 'completed_at', 'delivered_at', 'updated_at'])
        ->map(fn ($r) => (array) $r)->all();
    $antes = $foto();
    $vendasAntes = DB::table('transactions')->where('business_id', $this->biz)->count();

    $migration = require base_path('Modules/OficinaAuto/Database/Migrations/2026_12_07_120000_conclusao_da_os_pelo_fluxo.php');
    $migration->up();
    $migration->up(); // idempotente

    expect($foto())->toBe($antes)
        ->and(DB::table('transactions')->where('business_id', $this->biz)->count())->toBe($vendasAntes)
        ->and(cpf_saldo($produto))->toBe(CPF_SALDO)
        ->and(DB::table('sale_stage_actions')->whereIn('stage_id', $etapas)->where('key', 'concluir_servico')->value('side_effect_class'))
            ->toBe(\Modules\OficinaAuto\SideEffects\ConcluirOsOficina::class)
        ->and(DB::table('sale_stage_actions')->whereIn('stage_id', $etapas)->where('key', 'entregar')->value('side_effect_class'))
            ->toBe(\Modules\OficinaAuto\SideEffects\EntregarOsOficina::class);

    // Side effect já escolhido pela empresa não é sobrescrito.
    DB::table('sale_stage_actions')->whereIn('stage_id', $etapas)->where('key', 'entregar')
        ->update(['side_effect_class' => 'App\\Outro\\EfeitoDaEmpresa']);
    $migration->up();
    expect(DB::table('sale_stage_actions')->whereIn('stage_id', $etapas)->where('key', 'entregar')->value('side_effect_class'))
        ->toBe('App\\Outro\\EfeitoDaEmpresa');
});
