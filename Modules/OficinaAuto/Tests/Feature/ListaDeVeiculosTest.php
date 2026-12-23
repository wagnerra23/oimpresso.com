<?php
// @covers-us US-OFICINA-001
// @covers-us US-OFICINA-017

declare(strict_types=1);

use App\Domain\Fsm\Models\SaleProcess;
use App\Domain\Fsm\Models\SaleProcessStage;
use App\Scopes\ScopeByBusiness;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Modules\OficinaAuto\Database\Seeders\OficinaAutoFsmSeeder;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Entities\Vehicle;
use Modules\OficinaAuto\Http\Controllers\VehicleController;
use Modules\OficinaAuto\Services\ListaDeVeiculos;

uses(Tests\TestCase::class);

/**
 * Aba Veículos e ficha (Vehicles/Index.casos.md UC-OVI-* e Vehicles/Show.casos.md UC-OVS-*).
 *
 * Tenant 98 e adversário 2 (ADR 0358). Outros arquivos também deixam veículo no 98: contagem é
 * medida como diferença e a lista é sempre filtrada pela placa criada aqui.
 */
const BIZ_VEICULOS = 98;
const BIZ_VEICULOS_ALHEIO = 2;
const PLACA_VEICULOS = 'LVE';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: requer schema MySQL UltimatePOS (ADR 0358)');
    }
    if (! Schema::hasColumn('vehicles', 'next_service_date') || ! Schema::hasColumn('service_orders', 'current_stage_id')) {
        $this->markTestSkipped('Rode as migrations da OficinaAuto primeiro');
    }
    $user = new User();
    $user->id = 1;
    $user->username = 'veiculos-test-user';
    $user->business_id = BIZ_VEICULOS;
    $user->exists = true;
    $this->actingAs($user);
    session(['user.business_id' => BIZ_VEICULOS]);
    (new OficinaAutoFsmSeeder)->runForBusiness(BIZ_VEICULOS);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        return;
    }
    $veiculos = Vehicle::withoutGlobalScopes()->whereIn('business_id', [BIZ_VEICULOS, BIZ_VEICULOS_ALHEIO])->where('plate', 'like', PLACA_VEICULOS . '%')->pluck('id'); // SUPERADMIN: limpeza do teste
    $os = ServiceOrder::withoutGlobalScopes()->whereIn('vehicle_id', $veiculos)->pluck('id'); // SUPERADMIN: limpeza do teste
    ServiceOrderItem::withoutGlobalScopes()->whereIn('service_order_id', $os)->forceDelete(); // SUPERADMIN: limpeza do teste
    ServiceOrder::withoutGlobalScopes()->whereIn('id', $os)->forceDelete(); // SUPERADMIN: limpeza do teste
    Vehicle::withoutGlobalScopes()->whereIn('id', $veiculos)->forceDelete(); // SUPERADMIN: limpeza do teste
    DB::table('contacts')->where('business_id', BIZ_VEICULOS)->where('name', 'like', 'LVE Cliente%')->delete();
});

/** @param array<string, mixed> $extra */
function veiculosCarro(string $sufixo, array $extra = [], int $biz = BIZ_VEICULOS): Vehicle
{
    $v = new Vehicle();
    $v->forceFill($extra + ['business_id' => $biz, 'plate' => PLACA_VEICULOS . $sufixo, 'vehicle_type' => 'caminhao'])->save();

    return $v;
}

/** @param array<string, mixed> $extra */
function veiculosOs(Vehicle $v, string $etapa, array $extra = []): ServiceOrder
{
    $processo = SaleProcess::withoutGlobalScope(ScopeByBusiness::class) // SUPERADMIN: fixture
        ->where('business_id', $v->business_id)->where('key', 'oficina_mecanica_os')->firstOrFail();
    $os = new ServiceOrder();
    $os->forceFill($extra + [
        'business_id' => $v->business_id, 'vehicle_id' => $v->id, 'order_type' => 'mecanica', 'status' => $etapa === 'entregue' ? 'entregue' : 'aberta',
        'entered_at' => now(), 'current_stage_id' => SaleProcessStage::where('process_id', $processo->id)->where('key', $etapa)->firstOrFail()->id,
    ])->save();

    return $os;
}

function veiculosCliente(string $nome): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => BIZ_VEICULOS, 'type' => 'customer', 'name' => $nome, 'mobile' => '48999990000', 'contact_status' => 'active',
        'created_by' => (int) DB::table('business')->where('id', BIZ_VEICULOS)->value('owner_id'), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** @return \Illuminate\Support\Collection<int, array<string, mixed>> */
function veiculosLista(string $mostrar = 'todos', string $q = PLACA_VEICULOS): \Illuminate\Support\Collection
{
    return collect(app(ListaDeVeiculos::class)->listar(BIZ_VEICULOS, $mostrar, $q)->items());
}

/** @param list<string> $permissoes */
function veiculosPermissoes(array $permissoes): void
{
    Gate::before(fn ($u, string $abilidade) => in_array($abilidade, $permissoes, true) ? true : (str_contains($abilidade, '.') || $abilidade === 'superadmin' ? false : null));
}

it('UC-OVI-05 · "na oficina agora" é ter OS aberta, e a situação antiga do cadastro não conta', function () {
    $antes = app(ListaDeVeiculos::class)->contagens(BIZ_VEICULOS);
    $dentro = veiculosCarro('0A01', ['current_status' => 'disponivel']);
    $fora = veiculosCarro('0A02', ['current_status' => 'locada']);
    $nuncaVeio = veiculosCarro('0A03');
    veiculosOs($dentro, 'entregue', ['entered_at' => now()->subYear()]);
    $aberta = veiculosOs($dentro, 'em_execucao');
    veiculosOs($fora, 'entregue');

    expect(veiculosLista('oficina')->pluck('id')->all())->toBe([$dentro->id]);
    expect(veiculosLista()->pluck('id')->sort()->values()->all())->toBe([$dentro->id, $fora->id, $nuncaVeio->id]);

    $linhas = veiculosLista()->keyBy('id');
    expect($linhas[$dentro->id]['agora'])->toMatchArray(['id' => $aberta->id, 'etapa' => 'Em execução']);
    expect($linhas[$fora->id]['agora'])->toBeNull();
    expect($linhas[$nuncaVeio->id]['ultima_visita'])->toBeNull();

    $depois = app(ListaDeVeiculos::class)->contagens(BIZ_VEICULOS);
    foreach (['todos' => 3, 'oficina' => 1, 'vencida' => 0, 'sem' => 3] as $mostrar => $n) {
        expect($depois[$mostrar] - $antes[$mostrar])->toBe($n, $mostrar);
    }
});

it('UC-OVI-06 · revisão vence pelo km da última visita ou pela data', function () {
    $porKm = veiculosCarro('0B01', ['next_service_km' => 100000, 'mileage_at_entry' => 50000]);
    veiculosOs($porKm, 'entregue', ['mileage_at_service' => 98000, 'entered_at' => now()->subMonths(2)]);
    veiculosOs($porKm, 'entregue', ['mileage_at_service' => 102000, 'entered_at' => now()->subMonth()]);
    veiculosOs($porKm, 'entregue', ['mileage_at_service' => null]); // OS sem km não apaga o que se sabe
    $porData = veiculosCarro('0B02', ['next_service_date' => now()->subDay()->toDateString()]);
    $perto = veiculosCarro('0B03', ['next_service_km' => 53000, 'mileage_at_entry' => 50000]);
    $longe = veiculosCarro('0B04', ['next_service_km' => 53001, 'mileage_at_entry' => 50000, 'next_service_date' => now()->addDays(60)->toDateString()]);
    $semKm = veiculosCarro('0B05', ['next_service_km' => 10]);
    $semMarca = veiculosCarro('0B06');

    expect(veiculosLista('vencida')->pluck('id')->sort()->values()->all())->toBe([$porKm->id, $porData->id]);
    expect(veiculosLista('sem')->pluck('id')->all())->toBe([$semMarca->id]);

    $linhas = veiculosLista()->keyBy('id');
    expect($linhas[$porKm->id]['km'])->toBe(102000);
    expect($linhas[$porKm->id]['revisao'])->toMatchArray(['falta' => -2000, 'situacao' => 'vencida']);
    expect($linhas[$porData->id]['revisao']['situacao'])->toBe('vencida');
    expect($linhas[$perto->id]['revisao'])->toMatchArray(['falta' => 3000, 'situacao' => 'perto']);
    expect($linhas[$longe->id]['revisao']['situacao'])->toBe('ok');
    expect($linhas[$semKm->id]['revisao'])->toMatchArray(['falta' => null, 'situacao' => 'ok']);
    expect($linhas[$semMarca->id]['revisao'])->toBeNull();
});

it('UC-OVI-07 · acha por placa com ou sem hífen, segunda placa, modelo e cliente', function () {
    $modelo = 'FMX' . uniqid();
    $dono = veiculosCliente('LVE Cliente Dono ' . $modelo);
    $daOs = veiculosCliente('LVE Cliente Balcao ' . $modelo);
    $a = veiculosCarro('-0C01', ['secondary_plate' => 'LVZ-9C99', 'brand' => 'Volvo', 'model' => $modelo, 'model_year' => 2019, 'contact_id' => $dono]);
    $b = veiculosCarro('0C02');
    veiculosOs($b, 'recepcao', ['contact_id' => $daOs]);

    foreach (['LVE0C01', 'LVE-0C01', 'LVZ9C99', "Volvo {$modelo}", "Dono {$modelo}"] as $q) {
        expect(veiculosLista('todos', $q)->pluck('id')->all())->toBe([$a->id], $q);
    }
    // Sem dono no cadastro: mostra e acha pelo cliente da OS.
    $linha = veiculosLista('todos', "Balcao {$modelo}")->sole();
    expect($linha['id'])->toBe($b->id);
    expect($linha['cliente'])->toBe('LVE Cliente Balcao ' . $modelo);
    expect(veiculosLista('todos', 'LVE0C01')->sole()['veiculo'])->toBe("Volvo {$modelo} 2019");
});

it('UC-OVI-02 · veículo e OS de outra empresa não entram na lista, na contagem nem na ficha', function () {
    (new OficinaAutoFsmSeeder)->runForBusiness(BIZ_VEICULOS_ALHEIO);
    $meu = veiculosCarro('0D01');
    $antes = app(ListaDeVeiculos::class)->contagens(BIZ_VEICULOS);
    $alheio = veiculosCarro('0D02', ['next_service_date' => '2020-01-01'], BIZ_VEICULOS_ALHEIO);
    veiculosOs($alheio, 'recepcao');
    // OS da outra empresa apontando para o meu veículo: não pode marcar o meu como "na oficina".
    veiculosOs($alheio, 'recepcao', ['vehicle_id' => $meu->id, 'mileage_at_service' => 777]);

    foreach (ListaDeVeiculos::FILTROS as $mostrar) {
        expect(veiculosLista($mostrar)->pluck('id')->all())->not->toContain($alheio->id);
    }
    expect(app(ListaDeVeiculos::class)->contagens(BIZ_VEICULOS))->toBe($antes);
    $linha = veiculosLista('todos', 'LVE0D01')->sole();
    expect($linha['agora'])->toBeNull();
    expect($linha['km'])->toBeNull();
    expect(app(ListaDeVeiculos::class)->ficha($meu, BIZ_VEICULOS, true)['historico'])->toBe([]);
});

it('UC-OVI-08 · mais veículos na página não faz mais consultas', function () {
    $medir = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        veiculosLista('todos', 'LVE0E');
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    $criar = function (int $i): void {
        $cliente = veiculosCliente("LVE Cliente {$i}");
        veiculosOs(veiculosCarro("0E0{$i}", ['contact_id' => $i % 2 ? $cliente : null]), 'recepcao', ['contact_id' => $cliente]);
    };
    $criar(1);
    $criar(2);
    $medir(); // aquece o que fica em memória (schema)
    $com2 = $medir();
    foreach (range(3, 8) as $i) {
        $criar($i);
    }

    expect($medir())->toBe($com2);
});

it('UC-OVS-01 · a ficha lista todas as OS, da mais nova para a mais antiga, com o valor de cada uma', function () {
    $v = veiculosCarro('0F01', ['mileage_at_entry' => 1000, 'contact_id' => veiculosCliente('LVE Cliente Ficha')]);
    $velha = veiculosOs($v, 'entregue', ['entered_at' => now()->subMonths(3), 'mileage_at_service' => 5000, 'notes' => 'Freio']);
    $nova = veiculosOs($v, 'em_diagnostico', ['mileage_at_service' => 9000]);
    foreach ([10.10, 5.05] as $valor) {
        ServiceOrderItem::withoutGlobalScopes()->create([ // SUPERADMIN: fixture
            'business_id' => BIZ_VEICULOS, 'service_order_id' => $velha->id, 'tipo' => 'mao_obra', 'descricao' => 'Item', 'quantidade' => 1, 'valor_unitario' => $valor,
        ]);
    }

    $ficha = app(ListaDeVeiculos::class)->ficha($v, BIZ_VEICULOS, true);
    expect(array_column($ficha['historico'], 'id'))->toBe([$nova->id, $velha->id]);
    expect($ficha['historico'][0])->toMatchArray(['aberta' => true, 'etapa' => 'Em diagnóstico', 'km' => 9000]);
    // 10,10 + 5,05, e o mesmo pelo outro caminho (accessor da OS).
    expect($ficha['historico'][1]['total'])->toEqual(15.15);
    expect($ficha['historico'][1]['total'])->toEqual(round((float) $velha->fresh()->total_items, 2));
    expect($ficha['km'])->toBe(9000);
    expect($ficha['dono'])->toBe(['nome' => 'LVE Cliente Ficha', 'fone' => '48999990000']);
});

it('UC-OVS-05 · quem não vê ordens de serviço não recebe o valor nem os botões da OS', function () {
    veiculosPermissoes(['oficinaauto.vehicle.view']);
    $v = veiculosCarro('0G01');
    veiculosOs($v, 'recepcao');
    $pedido = Request::create('/oficina-auto/veiculos/' . $v->id);
    $pedido->headers->set('X-Inertia', 'true');
    $pagina = app(VehicleController::class)->show($v)->toResponse($pedido)->getData(true);

    expect($pagina['component'])->toBe('OficinaAuto/Vehicles/Show');
    expect($pagina['props']['pode'])->toBe(['editar' => false, 'ver_os' => false, 'abrir_os' => false]);
    expect($pagina['props']['veiculo']['historico'])->toHaveCount(1);
    expect($pagina['props']['veiculo']['historico'][0]['total'])->toBeNull();
});

it('UC-OVI-01 · a rota entrega a tela, corrige filtro desconhecido e adia a lista', function () {
    veiculosPermissoes(['oficinaauto.vehicle.view']);
    $pedido = Request::create('/oficina-auto/veiculos', 'GET', ['mostrar' => 'locada', 'q' => ' abc ']);
    $pedido->headers->set('X-Inertia', 'true');
    $pagina = app(VehicleController::class)->index($pedido)->toResponse($pedido)->getData(true);

    expect($pagina['component'])->toBe('OficinaAuto/Vehicles/Index');
    expect($pagina['props']['filters'])->toBe(['mostrar' => 'todos', 'q' => 'abc']);
    expect($pagina['props']['pode'])->toBe(['cadastrar' => false]);
    expect(collect($pagina['deferredProps'])->flatten()->sort()->values()->all())->toBe(['contagens', 'veiculos']);
});
