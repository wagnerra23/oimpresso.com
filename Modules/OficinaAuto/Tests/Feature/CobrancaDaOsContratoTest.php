<?php
// @covers-us US-OFICINA-001

declare(strict_types=1);

// casos (G-2 rastreabilidade · ADR 0264): defende
//   UC-OSH-27 (OficinaAuto/ServiceOrders/Show) — a OS mostra a cobrança que gerou e leva ao título
//   UC-OSH-28 — a etapa que cobra avisa cliente e valor antes; sem cliente, a OS não conclui
//   UC-OSH-29 — a 1ª requisição depois do login também respeita a empresa [T0]
//   UC-OED-20 (Edit) — fora do fluxo, o select também não conclui sem cliente
//   UC-OED-19 (Edit) — o cliente entra pela edição, só da própria empresa e só antes de faturar

use App\Domain\Fsm\Exceptions\InvalidActionForCurrentStageException;
use App\Domain\Fsm\Services\ExecuteStageActionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Financeiro\Models\Titulo;
use Modules\OficinaAuto\Database\Seeders\OficinaAutoFsmSeeder;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Entities\Vehicle;
use Modules\OficinaAuto\Services\ServiceOrderItemService;
use Modules\OficinaAuto\Services\ServiceOrderPipelineStarter;
use Tests\Support\WithSeededTenant;

uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

// Conta à mão (tenant 98): peça 2 × 150,00 + mão de obra 3 × 120,00 = 660,00.
const CDO_TOTAL = 660.0;
const CDO_OFICINA = ['oficinaauto.access', 'oficinaauto.service_order.view', 'oficinaauto.service_order.update'];

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('service_orders', 'current_stage_id')
        || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Requer MySQL com o schema UltimatePOS + OficinaAuto + Financeiro (lane oficinaauto-pest).');
    }
    $this->biz = (int) $this->seededTenant()->id;
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz]);
    (new OficinaAutoFsmSeeder())->runForBusiness($this->biz);

    // O gate de pacote é outra regra (OficinaAutoPacoteGateTest): aqui a empresa tem o pacote.
    $fake = \Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $perm) => $perm === 'oficina_auto_module');
    app()->instance(\App\Utils\ModuleUtil::class, $fake);

    $this->operador = $this->usuarioComPermissoes(CDO_OFICINA);
    $this->cliente = cdo_contato($this->biz, $this->operador->id, 'Cliente Cobranca CDO');
});

function cdo_contato(int $biz, int $userId, string $nome): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '',
        'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Quem libera o checklist: mesma permissão da oficina, mais o papel de gerente da empresa. */
function cdo_gerente(object $t): \App\User
{
    $u = $t->usuarioComPermissoes(CDO_OFICINA);
    \Spatie\Permission\Models\Role::firstOrCreate(['name' => "gerente#{$t->biz}", 'business_id' => $t->biz, 'guard_name' => 'web']);
    $u->assignRole("gerente#{$t->biz}");

    return $u;
}

/** OS em execução, com peça e mão de obra, andada pelo fluxo de verdade. */
function cdo_os(int $biz, ?int $contato, \App\User $quem): ServiceOrder
{
    $veiculo = Vehicle::withoutGlobalScopes()->create([ // SUPERADMIN: fixture em tenant explícito
        'business_id' => $biz, 'contact_id' => $contato, 'plate' => 'CDO' . random_int(1000, 9999), 'vehicle_type' => 'caminhao',
    ]);
    $os = ServiceOrder::withoutGlobalScopes()->create([ // SUPERADMIN: fixture em tenant explícito
        'business_id' => $biz, 'vehicle_id' => $veiculo->id, 'contact_id' => $contato,
        'order_type' => 'mecanica', 'status' => 'em_servico', 'entered_at' => now(),
    ]);
    $itens = app(ServiceOrderItemService::class);
    $itens->addItem($biz, (int) $os->id, [
        'tipo' => ServiceOrderItem::TIPO_PECA, 'descricao' => 'Filtro', 'quantidade' => 2, 'valor_unitario' => 150.00,
    ]);
    $itens->addItem($biz, (int) $os->id, [
        'tipo' => ServiceOrderItem::TIPO_MAO_OBRA, 'descricao' => 'Troca', 'quantidade' => 3, 'valor_unitario' => 120.00,
    ]);
    app(ServiceOrderPipelineStarter::class)->start($os, null, $quem->id);
    foreach (['iniciar_diagnostico', 'enviar_orcamento', 'aprovar_executar'] as $acao) {
        $os = ServiceOrder::withoutGlobalScopes()->findOrFail($os->id); // SUPERADMIN: releitura
        app(ExecuteStageActionService::class)->execute($os, $acao, $quem, []);
    }

    return ServiceOrder::withoutGlobalScopes()->findOrFail($os->id); // SUPERADMIN: releitura
}

it('UC-OSH-27 · a OS concluída mostra 660,00 a receber e o endereço do título; sem permissão, só "restrita"', function () {
    $os = cdo_os($this->biz, $this->cliente, $this->operador);
    $url = "/oficina-auto/ordens-servico/{$os->id}";
    $financeiro = $this->usuarioComPermissoes([...CDO_OFICINA, 'financeiro.contas_receber.view']);

    $this->actingAs($financeiro)->get($url)->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('order.cobranca.situacao', 'sem_venda')->where('order.cobranca.concluida', false));

    app(ExecuteStageActionService::class)->execute($os, 'concluir_servico', $this->operador, []);
    $venda = (int) ServiceOrder::withoutGlobalScopes()->whereKey($os->id)->value('transaction_id'); // SUPERADMIN: releitura
    $titulo = Titulo::query()->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $venda)->sole();
    expect(round((float) $titulo->valor_total, 2))->toBe(CDO_TOTAL)
        ->and((int) $titulo->cliente_id)->toBe($this->cliente);

    $this->actingAs($financeiro)->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('order.cobranca.situacao', 'aberta')
        ->where('order.cobranca.titulo', (string) $titulo->numero)
        ->where('order.cobranca.valor', fn ($v) => (float) $v === CDO_TOTAL)
        ->where('order.cobranca.href', fn ($h) => str_contains((string) $h, 'busca=' . $titulo->numero)));

    $this->actingAs($this->operador)->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('order.cobranca.situacao', 'restrita')->missing('order.cobranca.valor')->missing('order.cobranca.href'));
});

it('UC-OSH-28 · a etapa que cobra diz cliente e valor antes; sem cliente a OS não conclui, nem com a liberação do gerente', function () {
    $com = cdo_os($this->biz, $this->cliente, $this->operador);
    $previsao = $this->actingAs($this->operador)
        ->getJson("/oficina-auto/service-orders/{$com->id}/fsm/gate")->assertOk()->json('forward_action.cobranca');
    expect($previsao['cliente'])->toBe('Cliente Cobranca CDO')
        ->and(round((float) $previsao['valor'], 2))->toBe(CDO_TOTAL);

    $sem = cdo_os($this->biz, null, $this->operador);
    $vendas = fn (ServiceOrder $os) => DB::table('transactions')->where('business_id', $this->biz)->where('os_ref', "SO-{$os->id}")->count();
    $url = "/oficina-auto/service-orders/{$sem->id}/fsm";
    $etapa = $sem->current_stage_id;

    // Nem quem libera o checklist passa: o POST com override recebe 422 e nada muda.
    foreach ([$this->operador, cdo_gerente($this)] as $quem) {
        $gate = $this->actingAs($quem)->getJson("{$url}/gate")->assertOk()->json();
        expect($gate['satisfied'])->toBeFalse()
            ->and($gate['can_override'])->toBeFalse()
            ->and(collect($gate['requirements'])->firstWhere('key', 'cliente')['ok'])->toBeFalse();
        $r = $this->postJson("{$url}/execute", ['action_key' => 'concluir_servico', 'override' => true])->assertStatus(422);
        expect((string) $r->json('error'))->toContain('informe o cliente');
    }
    // E a trava vale também sem passar pela tela.
    expect(fn () => app(ExecuteStageActionService::class)->execute($sem, 'concluir_servico', $this->operador, []))
        ->toThrow(InvalidActionForCurrentStageException::class);
    $depois = ServiceOrder::withoutGlobalScopes()->findOrFail($sem->id); // SUPERADMIN: releitura
    expect($depois->status)->toBe('em_servico')
        ->and((int) $depois->current_stage_id)->toBe((int) $etapa)
        ->and($vendas($sem))->toBe(0);

    // Com o cliente informado, a mesma OS conclui e cobra; a que já tinha cliente nunca viu o requisito.
    DB::table('service_orders')->where('id', $sem->id)->update(['contact_id' => $this->cliente]);
    foreach ([$com, $sem] as $os) {
        $this->actingAs($this->operador)->postJson("/oficina-auto/service-orders/{$os->id}/fsm/execute", ['action_key' => 'concluir_servico'])->assertOk();
        expect($vendas($os))->toBe(1);
    }
});

it('UC-OED-20 · fora do fluxo, o select também não conclui OS sem cliente; escolher o cliente no mesmo salvar libera', function () {
    $veiculo = Vehicle::withoutGlobalScopes()->create([ // SUPERADMIN: fixture em tenant explícito
        'business_id' => $this->biz, 'plate' => 'CDO' . random_int(1000, 9999), 'vehicle_type' => 'caminhao',
    ]);
    $os = ServiceOrder::withoutGlobalScopes()->create([ // SUPERADMIN: fixture em tenant explícito
        'business_id' => $this->biz, 'vehicle_id' => $veiculo->id, 'order_type' => 'mecanica', 'status' => 'em_servico', 'entered_at' => now(),
    ]);
    expect($os->current_stage_id)->toBeNull();
    $url = "/oficina-auto/ordens-servico/{$os->id}";
    $corpo = ['vehicle_id' => $veiculo->id, 'status' => 'concluida'];
    $status = fn () => ServiceOrder::withoutGlobalScopes()->whereKey($os->id)->value('status'); // SUPERADMIN: releitura

    $this->actingAs($this->operador)->put($url, $corpo)->assertSessionHasErrors('status');
    $this->put($url, $corpo + ['contact_id' => null])->assertSessionHasErrors('status');
    expect($status())->toBe('em_servico');

    $this->put($url, $corpo + ['contact_id' => $this->cliente])->assertSessionHasNoErrors();
    expect($status())->toBe('concluida')
        ->and(DB::table('transactions')->where('business_id', $this->biz)->where('os_ref', "SO-{$os->id}")->value('contact_id'))->toEqual($this->cliente);
});

it('UC-OSH-29 · na 1ª requisição depois do login, com a sessão sem empresa, a OS de outra empresa não abre', function () {
    $os = cdo_os($this->biz, $this->cliente, $this->operador);
    $vizinho = $this->usuarioComPermissoes(CDO_OFICINA, $this->seededSupportClientTenant());
    $rotas = ["/oficina-auto/ordens-servico/{$os->id}", "/oficina-auto/ordens-servico/{$os->id}/edit", "/oficina-auto/veiculos/{$os->vehicle_id}"];

    foreach ($rotas as $rota) {
        // O `{order}` da rota é resolvido antes do SetSessionData: é aqui que o filtro sumia.
        session()->flush();
        $this->actingAs($vizinho)->get($rota)->assertNotFound();
    }

    session()->flush();
    $this->actingAs($this->operador)->get($rotas[0])->assertOk(); // controle: a dona abre
});

it('UC-OED-19 · o cliente entra pela edição, só da própria empresa, e não muda depois de faturada', function () {
    $os = cdo_os($this->biz, null, $this->operador);
    $url = "/oficina-auto/ordens-servico/{$os->id}";
    $corpo = ['vehicle_id' => $os->vehicle_id, 'status' => $os->status];
    $atual = fn () => ServiceOrder::withoutGlobalScopes()->whereKey($os->id)->value('contact_id'); // SUPERADMIN: releitura

    $outra = $this->seededSupportClientTenant();
    $alheio = cdo_contato((int) $outra->id, (int) $outra->owner_id, 'Cliente Alheio CDO');
    $this->actingAs($this->operador)->put($url, $corpo + ['contact_id' => $alheio])->assertSessionHasErrors('contact_id');
    expect($atual())->toBeNull();

    $this->put($url, $corpo + ['contact_id' => $this->cliente])->assertSessionHasNoErrors();
    expect((int) $atual())->toBe($this->cliente);

    app(ExecuteStageActionService::class)->execute(
        ServiceOrder::withoutGlobalScopes()->findOrFail($os->id), 'concluir_servico', $this->operador, [] // SUPERADMIN: releitura
    );
    $faturada = ['vehicle_id' => $os->vehicle_id, 'status' => 'concluida'];
    $novo = cdo_contato($this->biz, $this->operador->id, 'Outro Cliente CDO');
    $this->put($url, $faturada + ['contact_id' => $novo])->assertSessionHasErrors('contact_id');
    expect((int) $atual())->toBe($this->cliente);

    // O resto do formulário segue salvando.
    $this->put($url, $faturada + ['contact_id' => $this->cliente, 'notes' => 'ok'])->assertSessionHasNoErrors();
});
