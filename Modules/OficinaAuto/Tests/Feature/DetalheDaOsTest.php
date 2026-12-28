<?php

// @covers-us US-OFICINA-001

declare(strict_types=1);

// casos (G-2 rastreabilidade · ADR 0264): defende
//   UC-OSH-30 (OficinaAuto/ServiceOrders/Show) — a gaveta e a tela cheia leem o mesmo detalhe
//   UC-OSH-31 — os passos dizem onde a OS está, o prazo vencido aparece e só enquanto ela está aberta
//   UC-OSH-32 — quem só consulta a OS vê a conferência sem o botão de avançar

use App\Domain\Fsm\Models\SaleProcess;
use App\Domain\Fsm\Models\SaleProcessStage;
use App\Scopes\ScopeByBusiness;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\OficinaAuto\Database\Seeders\OficinaAutoFsmSeeder;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Entities\Vehicle;
use Modules\OficinaAuto\Services\EtapasDaOs;
use Tests\Support\WithSeededTenant;

uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

const DDO_VER = ['oficinaauto.access', 'oficinaauto.service_order.view'];

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('service_orders', 'current_stage_id')) {
        $this->markTestSkipped('Requer MySQL com o schema UltimatePOS + OficinaAuto (lane oficinaauto-pest).');
    }
    $this->biz = (int) $this->seededTenant()->id;
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz]);
    (new OficinaAutoFsmSeeder())->runForBusiness($this->biz);

    // O gate de pacote é outra regra (OficinaAutoPacoteGateTest): aqui a empresa tem o pacote.
    $fake = \Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $perm) => $perm === 'oficina_auto_module');
    app()->instance(\App\Utils\ModuleUtil::class, $fake);
});

function ddo_etapa(int $biz, string $etapa): int
{
    $processo = SaleProcess::withoutGlobalScope(ScopeByBusiness::class) // SUPERADMIN: fixture em tenant explícito
        ->where('business_id', $biz)->where('key', 'oficina_mecanica_os')->firstOrFail();

    return (int) SaleProcessStage::where('process_id', $processo->id)->where('key', $etapa)->firstOrFail()->id;
}

/** @param array<string, mixed> $extra */
function ddo_os(int $biz, ?string $etapa, array $extra = []): ServiceOrder
{
    $veiculo = Vehicle::withoutGlobalScopes()->create([ // SUPERADMIN: fixture em tenant explícito
        'business_id' => $biz, 'plate' => 'DDO' . random_int(1000, 9999), 'vehicle_type' => 'caminhao',
    ]);
    $os = new ServiceOrder();
    $os->forceFill($extra + [
        'business_id' => $biz, 'vehicle_id' => $veiculo->id, 'order_type' => 'mecanica',
        'status' => 'aberta', 'entered_at' => now(),
        'current_stage_id' => $etapa !== null ? ddo_etapa($biz, $etapa) : null,
    ])->save();

    return $os;
}

it('UC-OSH-30 · a gaveta (JSON) e a tela cheia recebem o mesmo detalhe, com o total dos itens', function () {
    $os = ddo_os($this->biz, 'em_execucao', ['notes' => 'Barulho no freio']);
    foreach ([[2, 150.00], [3, 120.00]] as [$qtd, $valor]) {
        ServiceOrderItem::withoutGlobalScopes()->create([ // SUPERADMIN: fixture em tenant explícito
            'business_id' => $this->biz, 'service_order_id' => $os->id, 'tipo' => 'peca',
            'descricao' => 'Item DDO', 'quantidade' => $qtd, 'valor_unitario' => $valor,
        ]);
    }
    $url = "/oficina-auto/ordens-servico/{$os->id}";
    $this->actingAs($this->usuarioComPermissoes(DDO_VER));

    $gaveta = $this->getJson($url)->assertOk()->json();
    // Conta à mão: 2 × 150,00 + 3 × 120,00 = 660,00.
    expect((float) $gaveta['items_total'])->toEqual(660.0)
        ->and($gaveta['notes'])->toBe('Barulho no freio')
        ->and($gaveta['cobranca']['situacao'])->toBe('sem_venda');

    $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('OficinaAuto/ServiceOrders/Show')
        ->where('order', fn ($order) => json_encode($order) !== false
            && array_keys(collect($order)->toArray()) === array_keys($gaveta)
            && (float) $order['items_total'] === 660.0
            && collect($order['etapas'])->pluck('situacao')->all() === array_column($gaveta['etapas'], 'situacao')));
});

it('UC-OSH-31 · os passos marcam o que passou, onde está e o que falta', function () {
    $passos = function (?string $etapa, array $extra = []): array {
        $r = app(EtapasDaOs::class)->de(ddo_os($this->biz, $etapa, $extra));

        return [$r['atual'], array_column($r['etapas'], 'situacao', 'key')];
    };

    [$atual, $meio] = $passos('em_execucao');
    expect($atual['key'])->toBe('em_execucao')->and($atual['final'])->toBeFalse()
        ->and($meio['recepcao'])->toBe('feita')
        ->and($meio['em_execucao'])->toBe('atual')
        ->and($meio['pronto_retirada'])->toBe('pendente')
        ->and($meio)->not->toHaveKey('entregue')
        ->and($meio)->not->toHaveKey('cancelado');

    // Fora do fluxo aparece na primeira etapa, como no Pátio.
    [$atual, $fora] = $passos(null);
    expect($atual['key'])->toBe('recepcao')->and($fora['recepcao'])->toBe('atual');

    [$atual, $entregue] = $passos('entregue');
    expect($atual['final'])->toBeTrue()
        ->and(array_values(array_unique($entregue)))->toBe(['feita']);

    // Cancelar é desvio: nenhum passo do caminho vira "feito" por isso.
    [, $cancelada] = $passos('cancelado', ['status' => 'cancelada']);
    expect(array_values(array_unique($cancelada)))->toBe(['pendente']);
});

it('UC-OSH-31 · prazo vencido aparece só enquanto a OS está aberta', function () {
    $this->actingAs($this->usuarioComPermissoes(DDO_VER));
    $atraso = fn (ServiceOrder $os) => $this->getJson("/oficina-auto/ordens-servico/{$os->id}")->assertOk()->json('is_overdue');
    $ontem = ['expected_completion' => now()->subDays(2)];

    expect($atraso(ddo_os($this->biz, 'em_execucao', $ontem)))->toBeTrue()
        ->and($atraso(ddo_os($this->biz, 'em_execucao', ['expected_completion' => now()->addDays(2)])))->toBeFalse()
        ->and($atraso(ddo_os($this->biz, 'em_execucao')))->toBeFalse()
        ->and($atraso(ddo_os($this->biz, 'entregue', $ontem + ['status' => 'entregue'])))->toBeFalse();
});

it('UC-OSH-31 · etapa de outra empresa não aparece nos passos [T0]', function () {
    $outra = (int) $this->seededSupportClientTenant()->id;
    (new OficinaAutoFsmSeeder())->runForBusiness($outra);
    $os = ddo_os($this->biz, null, ['current_stage_id' => ddo_etapa($outra, 'em_execucao')]);

    $r = app(EtapasDaOs::class)->de($os);
    expect($r['atual']['key'])->toBe('recepcao') // cai na etapa inicial da própria empresa
        ->and($r['etapas'][0]['situacao'])->toBe('atual');
});

it('UC-OSH-32 · quem só consulta recebe can_execute falso e o servidor recusa; quem atualiza a OS avança', function () {
    $os = ddo_os($this->biz, 'recepcao');
    $gate = "/oficina-auto/service-orders/{$os->id}/fsm/gate";
    $executar = fn () => $this->postJson("/oficina-auto/service-orders/{$os->id}/fsm/execute", ['action_key' => 'iniciar_diagnostico'])->status();

    $this->actingAs($this->usuarioComPermissoes(DDO_VER))->getJson($gate)->assertOk()
        ->assertJsonPath('forward_action.key', 'iniciar_diagnostico')
        ->assertJsonPath('forward_action.can_execute', false);
    expect($executar())->toBe(403);

    $this->actingAs($this->usuarioComPermissoes([...DDO_VER, 'oficinaauto.service_order.update']))->getJson($gate)->assertOk()
        ->assertJsonPath('forward_action.can_execute', true);
});
