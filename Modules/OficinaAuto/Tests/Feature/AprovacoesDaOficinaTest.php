<?php
// @covers-us US-OFICINA-041

declare(strict_types=1);

use App\Contact;
use App\Domain\Fsm\Models\SaleProcess;
use App\Domain\Fsm\Models\SaleProcessStage;
use App\Scopes\ScopeByBusiness;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Modules\OficinaAuto\Database\Seeders\OficinaAutoFsmSeeder;
use Modules\OficinaAuto\Entities\OaInspectionItem;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Entities\Vehicle;
use Modules\OficinaAuto\Http\Controllers\AprovacoesController;
use Modules\OficinaAuto\Services\AprovacoesDaOficina;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Tests\TestCase::class);

/**
 * Aba Aprovações (Pages/OficinaAuto/Aprovacoes.casos.md, UC-OAS-*).
 *
 * Tenant 98 e adversário 2 (ADR 0358). Outros arquivos também deixam OS no 98: a soma é medida como
 * diferença e a OS é achada pelo id criado aqui.
 */
const BIZ_APROVA = 98;
const BIZ_APROVA_ALHEIO = 2;
const PLACA_APROVA = 'APV';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: requer schema MySQL UltimatePOS (ADR 0358)');
    }
    if (! Schema::hasTable('oficina_service_order_items') || ! Schema::hasColumn('service_orders', 'approval_requested_at')) {
        $this->markTestSkipped('Rode as migrations da OficinaAuto primeiro');
    }
    $user = new User();
    $user->id = 1;
    $user->username = 'aprovacoes-test-user';
    $user->business_id = BIZ_APROVA;
    $user->exists = true;
    $this->actingAs($user);
    session(['user.business_id' => BIZ_APROVA]);
    (new OficinaAutoFsmSeeder)->runForBusiness(BIZ_APROVA);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        return;
    }
    $veiculos = Vehicle::withoutGlobalScopes()->whereIn('business_id', [BIZ_APROVA, BIZ_APROVA_ALHEIO])->where('plate', 'like', PLACA_APROVA . '%')->pluck('id'); // SUPERADMIN: limpeza do teste
    $os = ServiceOrder::withoutGlobalScopes()->whereIn('vehicle_id', $veiculos)->pluck('id'); // SUPERADMIN: limpeza do teste
    OaInspectionItem::withoutGlobalScopes()->whereIn('service_order_id', $os)->forceDelete(); // SUPERADMIN: limpeza do teste
    ServiceOrderItem::withoutGlobalScopes()->whereIn('service_order_id', $os)->forceDelete(); // SUPERADMIN: limpeza do teste
    ServiceOrder::withoutGlobalScopes()->whereIn('id', $os)->forceDelete(); // SUPERADMIN: limpeza do teste
    Vehicle::withoutGlobalScopes()->whereIn('id', $veiculos)->forceDelete(); // SUPERADMIN: limpeza do teste
});

/** @param array<string, mixed> $extra */
function aprovaOs(string $sufixo, ?string $etapa, array $extra = [], float $valor = 0, int $biz = BIZ_APROVA): ServiceOrder
{
    $etapaId = null;
    if ($etapa !== null) {
        $processo = SaleProcess::withoutGlobalScope(ScopeByBusiness::class) // SUPERADMIN: fixture
            ->where('business_id', $biz)->where('key', 'oficina_mecanica_os')->firstOrFail();
        $etapaId = SaleProcessStage::where('process_id', $processo->id)->where('key', $etapa)->firstOrFail()->id;
    }
    $veiculo = Vehicle::withoutGlobalScopes()->create([ // SUPERADMIN: fixture
        'business_id' => $biz, 'plate' => PLACA_APROVA . $sufixo, 'vehicle_type' => 'caminhao',
    ]);
    $os = new ServiceOrder();
    $os->forceFill($extra + [
        'business_id' => $biz, 'vehicle_id' => $veiculo->id, 'order_type' => 'mecanica',
        'status' => 'aberta', 'entered_at' => now(), 'current_stage_id' => $etapaId,
    ])->saveQuietly();
    if ($valor > 0) {
        ServiceOrderItem::withoutGlobalScopes()->create([ // SUPERADMIN: fixture
            'business_id' => $biz, 'service_order_id' => $os->id, 'tipo' => 'mao_obra',
            'descricao' => 'Item de teste', 'quantidade' => 1, 'valor_unitario' => $valor,
        ]);
    }

    return $os;
}

/** @return array<string, mixed> */
function aprovaEnviada(int $dias = 0): array
{
    return ['status' => 'orcamento', 'approval_requested_at' => now()->subDays($dias)];
}

/** @return array{esperando: \Illuminate\Support\Collection<int, array<string, mixed>>, a_enviar: \Illuminate\Support\Collection<int, array<string, mixed>>, parado: float} */
function aprovaLista(): array
{
    $r = app(AprovacoesDaOficina::class)->listar(BIZ_APROVA);

    return ['esperando' => collect($r['esperando'])->keyBy('id'), 'a_enviar' => collect($r['a_enviar'])->keyBy('id'), 'parado' => $r['parado']];
}

it('UC-OAS-01 · quem espera o cliente vem primeiro pelo envio mais antigo, com a resposta de cada um', function () {
    $ontem = aprovaOs('001', 'aguardando_aprovacao', aprovaEnviada(1));
    $velha = aprovaOs('002', 'aguardando_aprovacao', aprovaEnviada(8));
    $semLink = aprovaOs('003', 'aguardando_aprovacao');
    $aprovada = aprovaOs('004', 'aguardando_aprovacao', ['status' => 'aprovada', 'approval_decision' => 'approved'] + aprovaEnviada(3));
    $recusada = aprovaOs('005', 'aguardando_aprovacao', ['approval_decision' => 'declined'] + aprovaEnviada(2));
    // Fora do fluxo de etapas, mas com o orçamento enviado.
    $foraDoFluxo = aprovaOs('006', null, aprovaEnviada(4));
    $emExecucao = aprovaOs('007', 'em_execucao', ['status' => 'aprovada', 'approval_decision' => 'approved'] + aprovaEnviada(5));
    $cancelada = aprovaOs('008', 'aguardando_aprovacao', ['status' => 'cancelada'] + aprovaEnviada(5));

    $lista = aprovaLista();
    $criadas = [$ontem->id, $velha->id, $semLink->id, $aprovada->id, $recusada->id, $foraDoFluxo->id, $emExecucao->id, $cancelada->id];

    expect($lista['esperando']->keys()->intersect($criadas)->values()->all())
        ->toBe([$semLink->id, $velha->id, $foraDoFluxo->id, $aprovada->id, $recusada->id, $ontem->id]);
    expect($lista['esperando']->only($criadas)->map(fn ($l) => $l['resposta'])->all())->toEqual([
        $semLink->id => 'none', $velha->id => 'pending', $foraDoFluxo->id => 'pending',
        $aprovada->id => 'approved', $recusada->id => 'declined', $ontem->id => 'pending',
    ]);
    expect($lista['a_enviar']->keys()->intersect($criadas)->all())->toBe([]);
});

it('UC-OAS-02 · o valor parado soma só o que está sem resposta, e cada total bate com a OS', function () {
    $antes = aprovaLista()['parado'];
    $a = aprovaOs('011', 'aguardando_aprovacao', aprovaEnviada(1), 100.10);
    $b = aprovaOs('012', 'aguardando_aprovacao', aprovaEnviada(2), 250.25);
    aprovaOs('013', 'aguardando_aprovacao', ['status' => 'aprovada', 'approval_decision' => 'approved'] + aprovaEnviada(1), 1000);
    aprovaOs('014', 'aguardando_aprovacao', ['approval_decision' => 'declined'] + aprovaEnviada(1), 2000);
    aprovaOs('015', 'aguardando_aprovacao', [], 4000);
    aprovaOs('016', 'em_diagnostico', [], 8000);
    ServiceOrderItem::withoutGlobalScopes()->create([ // SUPERADMIN: fixture
        'business_id' => BIZ_APROVA, 'service_order_id' => $a->id, 'tipo' => 'peca',
        'descricao' => 'Item excluído', 'quantidade' => 1, 'valor_unitario' => 999.99,
    ])->delete();

    $lista = aprovaLista();

    // 100,10 + 250,25
    expect(round($lista['parado'] - $antes, 2))->toEqual(350.35);
    foreach ([$a, $b] as $os) {
        expect($lista['esperando'][$os->id]['total'])->toEqual($os->fresh()->total_items);
        expect($lista['esperando'][$os->id]['tem_itens'])->toBeTrue();
    }
});

it('UC-OAS-03 · em diagnóstico sem envio aparece embaixo, com o que falta para enviar', function () {
    $crua = aprovaOs('021', 'em_diagnostico');
    $meio = aprovaOs('022', 'em_diagnostico', [], 80);
    OaInspectionItem::withoutGlobalScopes()->create([ // SUPERADMIN: fixture
        'business_id' => BIZ_APROVA, 'service_order_id' => $meio->id, 'categoria' => 'freios',
        'descricao' => 'Lona no limite', 'severity' => 'critico',
    ]);
    $naRecepcao = aprovaOs('023', 'recepcao');

    $lista = aprovaLista();

    expect($lista['a_enviar'][$crua->id]['falta'])->toHaveCount(3);
    expect($lista['a_enviar'][$meio->id]['falta'])->toHaveCount(1);
    expect($lista['a_enviar'][$meio->id]['falta'][0])->toContain('foto');
    expect($lista['a_enviar']->has($naRecepcao->id))->toBeFalse();
    expect($lista['esperando']->keys()->intersect([$crua->id, $meio->id, $naRecepcao->id])->all())->toBe([]);
});

it('UC-OAS-04 · avisa quando o link venceu e quando o cliente não tem telefone', function () {
    $contato = Contact::where('business_id', BIZ_APROVA)->first();
    $noPrazo = aprovaOs('031', 'aguardando_aprovacao', aprovaEnviada(6));
    $vencida = aprovaOs('032', 'aguardando_aprovacao', aprovaEnviada(8));
    $respondida = aprovaOs('033', 'aguardando_aprovacao', ['approval_decision' => 'declined'] + aprovaEnviada(8));

    $l = aprovaLista()['esperando'];
    expect($l[$noPrazo->id]['link_vencido'])->toBeFalse();
    expect($l[$vencida->id]['link_vencido'])->toBeTrue();
    expect($l[$respondida->id]['link_vencido'])->toBeFalse();
    expect($l[$noPrazo->id]['sem_telefone'])->toBeTrue();

    if ($contato !== null) {
        $comCliente = aprovaOs('034', 'aguardando_aprovacao', ['contact_id' => $contato->id] + aprovaEnviada());
        $temTelefone = trim($contato->mobile . $contato->landline) !== '';
        expect(aprovaLista()['esperando'][$comCliente->id]['sem_telefone'])->toBe(! $temTelefone);
    }
});

it('UC-OAS-06 · OS e valor de outra empresa nunca entram', function () {
    (new OficinaAutoFsmSeeder)->runForBusiness(BIZ_APROVA_ALHEIO);
    $antes = aprovaLista();
    $esperando = aprovaOs('041', 'aguardando_aprovacao', aprovaEnviada(2), 5000, BIZ_APROVA_ALHEIO);
    $foraDoFluxo = aprovaOs('042', null, aprovaEnviada(2), 5000, BIZ_APROVA_ALHEIO);
    $diagnostico = aprovaOs('043', 'em_diagnostico', [], 5000, BIZ_APROVA_ALHEIO);

    $depois = aprovaLista();
    expect($depois['parado'])->toBe($antes['parado']);
    expect($depois['esperando']->keys()->all())->toBe($antes['esperando']->keys()->all());
    expect($depois['a_enviar']->keys()->all())->toBe($antes['a_enviar']->keys()->all());
    expect($depois['esperando']->has($esperando->id) || $depois['esperando']->has($foraDoFluxo->id) || $depois['a_enviar']->has($diagnostico->id))->toBeFalse();
});

it('UC-OAS-07 · mais OS na lista não faz mais consultas', function () {
    $medir = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        aprovaLista();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    aprovaOs('051', 'aguardando_aprovacao', aprovaEnviada(1), 10);
    aprovaOs('052', 'em_diagnostico', [], 10);
    $medir(); // aquece o que fica em memória (schema)
    $com2 = $medir();
    foreach (range(3, 6) as $i) {
        aprovaOs('05' . $i, $i % 2 === 0 ? 'em_diagnostico' : 'aguardando_aprovacao', $i % 2 === 0 ? [] : aprovaEnviada(1), 10);
    }

    expect($medir())->toBe($com2);
});

it('UC-OAS-05 · quem só consulta recebe pode_agir falso; sem permissão de ver, 403', function () {
    $permissoes = ['oficinaauto.service_order.view'];
    Gate::before(function ($user, string $abilidade) use (&$permissoes) {
        return in_array($abilidade, $permissoes, true);
    });
    $abrir = function (): array {
        $pedido = Illuminate\Http\Request::create('/oficina-auto/aprovacoes', 'GET');
        $pedido->headers->set('X-Inertia', 'true');

        return app(AprovacoesController::class)->index(app(AprovacoesDaOficina::class))->toResponse($pedido)->getData(true);
    };

    $leitor = $abrir();
    expect($leitor['component'])->toBe('OficinaAuto/Aprovacoes');
    expect($leitor['props']['pode_agir'])->toBeFalse();
    expect(collect($leitor['deferredProps'])->flatten()->all())->toBe(['aprovacoes']);

    $permissoes[] = 'oficinaauto.service_order.update';
    expect($abrir()['props']['pode_agir'])->toBeTrue();

    $permissoes = ['oficinaauto.vehicle.view'];
    expect($abrir)->toThrow(HttpException::class);
});

it('UC-OAS-05 · o menu e a barra do módulo levam à aba, e a rota passa pelo pacote da oficina', function () {
    $topnav = require base_path('Modules/OficinaAuto/Resources/menus/topnav.php');
    expect(array_column($topnav['items'], 'href'))->toContain('/oficina-auto/aprovacoes');

    $rota = app('router')->getRoutes()->getByName('oficinaauto.aprovacoes.index');
    expect($rota?->uri())->toBe('oficina-auto/aprovacoes');
    expect($rota->gatherMiddleware())->toContain('auth', Modules\OficinaAuto\Http\Middleware\OficinaAutoLiberado::class);
});
