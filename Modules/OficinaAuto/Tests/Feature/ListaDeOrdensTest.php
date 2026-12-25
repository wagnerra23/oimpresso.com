<?php
// @covers-us US-OFICINA-004

declare(strict_types=1);

use App\Contracts\Financeiro\CobrancaDasVendas;
use App\Domain\Fsm\Models\SaleProcess;
use App\Domain\Fsm\Models\SaleProcessStage;
use App\Scopes\ScopeByBusiness;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Modules\OficinaAuto\Database\Seeders\OficinaAutoFsmSeeder;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Entities\Vehicle;
use Modules\OficinaAuto\Http\Controllers\ServiceOrderController;
use Modules\OficinaAuto\Services\ListaDeOrdens;

uses(Tests\TestCase::class);

/**
 * Aba Ordens de serviço (ServiceOrders/Index.casos.md, UC-OOS-*).
 *
 * Tenant 98 e adversário 2 (ADR 0358). Outros arquivos também deixam OS no 98: contagem é medida
 * como diferença e a OS é achada pelo id criado aqui.
 */
const BIZ_ORDENS = 98;
const BIZ_ORDENS_ALHEIO = 2;
const PLACA_ORDENS = 'LOS';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: requer schema MySQL UltimatePOS (ADR 0358)');
    }
    if (! Schema::hasTable('oficina_service_order_items') || ! Schema::hasColumn('service_orders', 'current_stage_id')) {
        $this->markTestSkipped('Rode as migrations da OficinaAuto primeiro');
    }
    $user = new User();
    $user->id = 1;
    $user->username = 'ordens-test-user';
    $user->business_id = BIZ_ORDENS;
    $user->exists = true;
    $this->actingAs($user);
    Gate::before(fn () => true);
    session(['user.business_id' => BIZ_ORDENS]);
    (new OficinaAutoFsmSeeder)->runForBusiness(BIZ_ORDENS);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        return;
    }
    $bizs = [BIZ_ORDENS, BIZ_ORDENS_ALHEIO];
    $veiculos = Vehicle::withoutGlobalScopes()->whereIn('business_id', $bizs)->where('plate', 'like', PLACA_ORDENS . '%')->pluck('id'); // SUPERADMIN: limpeza do teste
    $os = ServiceOrder::withoutGlobalScopes()->whereIn('vehicle_id', $veiculos)->pluck('id'); // SUPERADMIN: limpeza do teste
    ServiceOrderItem::withoutGlobalScopes()->whereIn('service_order_id', $os)->forceDelete(); // SUPERADMIN: limpeza do teste
    ServiceOrder::withoutGlobalScopes()->whereIn('id', $os)->forceDelete(); // SUPERADMIN: limpeza do teste
    Vehicle::withoutGlobalScopes()->whereIn('id', $veiculos)->forceDelete(); // SUPERADMIN: limpeza do teste
});

/** @param array<string, mixed> $extra */
function ordensOs(string $sufixo, ?string $etapa, array $extra = [], int $biz = BIZ_ORDENS): ServiceOrder
{
    $etapaId = null;
    if ($etapa !== null) {
        $processo = SaleProcess::withoutGlobalScope(ScopeByBusiness::class) // SUPERADMIN: fixture
            ->where('business_id', $biz)->where('key', 'oficina_mecanica_os')->firstOrFail();
        $etapaId = SaleProcessStage::where('process_id', $processo->id)->where('key', $etapa)->firstOrFail()->id;
    }
    $veiculo = Vehicle::withoutGlobalScopes()->create([ // SUPERADMIN: fixture
        'business_id' => $biz, 'plate' => PLACA_ORDENS . $sufixo, 'vehicle_type' => 'caminhao',
    ]);
    $os = new ServiceOrder();
    $os->forceFill($extra + [
        'business_id' => $biz, 'vehicle_id' => $veiculo->id, 'order_type' => 'mecanica',
        'status' => 'aberta', 'entered_at' => now(), 'current_stage_id' => $etapaId,
    ])->save();

    return $os;
}

function ordensItem(ServiceOrder $os, float $valor): ServiceOrderItem
{
    return ServiceOrderItem::withoutGlobalScopes()->create([ // SUPERADMIN: fixture
        'business_id' => $os->business_id, 'service_order_id' => $os->id, 'tipo' => 'mao_obra',
        'descricao' => 'Item de teste', 'quantidade' => 1, 'valor_unitario' => $valor,
    ]);
}

/** @return array{ids: list<int>, linhas: \Illuminate\Support\Collection<int, array<string, mixed>>, total: float, n: int} */
function ordensLista(string $situacao, string $q = '', ?int $mecanico = null): array
{
    $r = app(ListaDeOrdens::class)->listar(BIZ_ORDENS, auth()->user(), $situacao, $q, $mecanico);
    $linhas = collect($r['pagina']->items());

    return ['ids' => $linhas->pluck('id')->all(), 'linhas' => $linhas, 'total' => $r['total'], 'n' => $r['pagina']->total()];
}

/** @param array<int, string> $porVenda id da venda => situação */
function ordensCobranca(array $porVenda): void
{
    app()->instance(CobrancaDasVendas::class, new class($porVenda) implements CobrancaDasVendas {
        /** @param array<int, string> $porVenda */
        public function __construct(private array $porVenda)
        {
        }

        public function das(?Authorizable $usuario, int $businessId, iterable $vendas): array
        {
            foreach ($vendas as $venda) {
                return ['situacao' => $businessId === BIZ_ORDENS ? ($this->porVenda[$venda] ?? 'sem_titulo') : 'aberta'];
            }

            return ['situacao' => 'sem_venda'];
        }
    });
}

it('UC-OOS-01 · cada OS cai na situação da etapa dela, e a contagem bate com a lista', function () {
    $antes = app(ListaDeOrdens::class)->contagens(BIZ_ORDENS, auth()->user());

    $noPrazo = ordensOs('001', 'em_execucao', ['expected_completion' => now()->addDay()]);
    $atrasada = ordensOs('002', 'em_diagnostico', ['expected_completion' => now()->subDays(2)]);
    $foraDoFluxo = ordensOs('003', null);
    $entregue = ordensOs('004', 'entregue', ['status' => 'entregue', 'delivered_at' => now(), 'expected_completion' => now()->subDays(5)]);
    $cancelada = ordensOs('005', 'cancelado', ['status' => 'cancelada']);

    $criadas = [$noPrazo->id, $atrasada->id, $foraDoFluxo->id, $entregue->id, $cancelada->id];
    $em = fn (string $s) => collect(ordensLista($s, PLACA_ORDENS . '00')['ids'])->intersect($criadas)->sort()->values()->all();

    expect($em('abertas'))->toBe([$noPrazo->id, $atrasada->id, $foraDoFluxo->id]);
    expect($em('atrasadas'))->toBe([$atrasada->id]);
    expect($em('entregues'))->toBe([$entregue->id]);
    expect($em('todas'))->toBe($criadas);

    $depois = app(ListaDeOrdens::class)->contagens(BIZ_ORDENS, auth()->user());
    foreach (['abertas' => 3, 'atrasadas' => 1, 'entregues' => 1, 'todas' => 5] as $s => $n) {
        expect($depois[$s] - $antes[$s])->toBe($n, $s);
        expect(ordensLista($s)['n'])->toBe($depois[$s], $s);
    }

    $linha = ordensLista('entregues', PLACA_ORDENS . '004')['linhas']->firstWhere('id', $entregue->id);
    expect($linha['etapa'])->toBe('Entregue');
    expect($linha['aberta'])->toBeFalse();
    expect($linha['is_overdue'])->toBeFalse();
    expect($linha['saida'])->not->toBeNull();
});

it('UC-OOS-02 · a busca acha por placa, veículo, serviço e número, dentro da situação', function () {
    $termo = 'embreagem' . uniqid();
    $os = ordensOs('011', 'recepcao', ['notes' => "Trocar {$termo}"]);
    $outra = ordensOs('012', 'recepcao');

    expect(ordensLista('abertas', PLACA_ORDENS . '011')['ids'])->toBe([$os->id]);
    expect(ordensLista('abertas', $termo)['ids'])->toBe([$os->id]);
    expect(ordensLista('abertas', '#' . $outra->id)['ids'])->toBe([$outra->id]);
    expect(ordensLista('entregues', $termo)['ids'])->toBe([]);

    if (Schema::hasColumn('vehicles', 'brand') && Schema::hasColumn('vehicles', 'model')) {
        $modelo = 'FMX' . uniqid();
        Vehicle::withoutGlobalScopes()->whereKey($os->vehicle_id)->update(['brand' => 'Volvo', 'model' => $modelo]); // SUPERADMIN: fixture
        expect(ordensLista('abertas', 'Volvo ' . $modelo)['ids'])->toBe([$os->id]);
    }
});

it('UC-OOS-03 · retorno em garantia soma zero e está orçado; só a OS sem item está a orçar', function () {
    $garantia = ordensOs('031', 'em_diagnostico');
    ordensItem($garantia, 0);
    $semItem = ordensOs('032', 'em_diagnostico');
    ordensItem($semItem, 50)->delete();

    $linhas = ordensLista('abertas', PLACA_ORDENS . '03')['linhas']->keyBy('id');
    expect($linhas[$garantia->id])->toMatchArray(['total' => 0.0, 'tem_itens' => true]);
    expect($linhas[$semItem->id])->toMatchArray(['total' => 0.0, 'tem_itens' => false]);
});

it('UC-OOS-03 · o total soma o filtro inteiro e bate com a soma OS por OS', function () {
    $termo = 'soma' . uniqid();
    $criadas = [];
    foreach (range(1, 27) as $i) {
        $os = ordensOs(sprintf('1%02d', $i), 'em_execucao', ['notes' => $termo]);
        ordensItem($os, 10.10);
        ordensItem($os, 0.05 * $i);
        $criadas[] = $os;
    }
    ordensItem($criadas[0], 999.99)->delete();

    $lista = ordensLista('abertas', $termo);
    $porOs = array_sum(array_map(fn (ServiceOrder $os) => $os->fresh()->total_items, $criadas));

    // 27 × 10,10 + 0,05 × (1 + … + 27) = 272,70 + 18,90
    expect($lista['total'])->toEqual(291.60);
    expect(round($porOs, 2))->toEqual(291.60);
    // 25 por página: o total vale para as 27.
    expect($lista['n'])->toBe(27);
    expect($lista['ids'])->toHaveCount(25);
    foreach ($lista['linhas'] as $linha) {
        expect($linha['total'])->toEqual(ServiceOrder::findOrFail($linha['id'])->total_items);
    }
});

it('UC-OOS-04 · A receber traz só a OS pronta com valor em aberto, e some para quem não vê o Financeiro', function () {
    $aberta = ordensOs('021', 'pronto_retirada', ['transaction_id' => 990021]);
    $paga = ordensOs('022', 'pronto_retirada', ['transaction_id' => 990022]);
    $emServico = ordensOs('023', 'em_execucao', ['transaction_id' => 990023]);
    $semVenda = ordensOs('024', 'pronto_retirada');
    $minhas = [$aberta->id, $paga->id, $emServico->id, $semVenda->id];

    ordensCobranca([990021 => 'aberta', 990022 => 'paga', 990023 => 'aberta']);
    expect(collect(ordensLista('receber')['ids'])->intersect($minhas)->values()->all())->toBe([$aberta->id]);
    expect(app(ListaDeOrdens::class)->contagens(BIZ_ORDENS, auth()->user())['receber'])->toBe(ordensLista('receber')['n']);

    ordensCobranca([990021 => 'restrita', 990022 => 'restrita']);
    expect(ordensLista('receber')['ids'])->toBe([]);
    expect(app(ListaDeOrdens::class)->contagens(BIZ_ORDENS, auth()->user())['receber'])->toBeNull();
});

it('UC-OOS-05 · OS, contagem e valor de outra empresa nunca entram', function () {
    (new OficinaAutoFsmSeeder)->runForBusiness(BIZ_ORDENS_ALHEIO);
    $termo = 'tenant' . uniqid();
    $minha = ordensOs('031', 'recepcao', ['notes' => $termo]);
    ordensItem($minha, 100);
    $antes = app(ListaDeOrdens::class)->contagens(BIZ_ORDENS, auth()->user());

    $alheia = ordensOs('032', 'recepcao', ['notes' => $termo], BIZ_ORDENS_ALHEIO);
    ordensItem($alheia, 5000);

    foreach (['abertas', 'todas'] as $s) {
        $lista = ordensLista($s, $termo);
        expect($lista['ids'])->toBe([$minha->id]);
        expect($lista['total'])->toEqual(100.0);
    }
    expect(ordensLista('todas', '#' . $alheia->id)['ids'])->toBe([]);
    expect(app(ListaDeOrdens::class)->contagens(BIZ_ORDENS, auth()->user()))->toBe($antes);
});

it('UC-OOS-06 · mais OS na página não faz mais consultas', function () {
    $termo = 'consulta' . uniqid();
    $medir = function () use ($termo): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ordensLista('abertas', $termo);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    ordensItem(ordensOs('041', 'recepcao', ['notes' => $termo]), 10);
    $medir(); // aquece o que fica em memória (schema)
    $com1 = $medir();
    foreach (range(2, 6) as $i) {
        ordensItem(ordensOs('04' . $i, 'em_execucao', ['notes' => $termo]), 10);
    }

    expect($medir())->toBe($com1);
});

it('UC-OOS-01 · a rota da aba entrega a tela Index e corrige situação desconhecida', function () {
    $pedido = Request::create('/oficina-auto/ordens-servico', 'GET', ['situacao' => 'qualquer', 'q' => ' abc ']);
    $pedido->headers->set('X-Inertia', 'true');
    $pagina = app(ServiceOrderController::class)->index($pedido)->toResponse($pedido)->getData(true);

    expect($pagina['component'])->toBe('OficinaAuto/ServiceOrders/Index');
    expect($pagina['props']['filters'])->toBe(['situacao' => 'abertas', 'q' => 'abc', 'mecanico' => null]);
    // Lista, contagens e mecânicos chegam depois da tela.
    expect(collect($pagina['deferredProps'])->flatten()->sort()->values()->all())->toBe(['contagens', 'mecanicos', 'ordens']);
});
