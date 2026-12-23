<?php
// @covers-us US-OFICINA-049

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Modules\OficinaAuto\Entities\Agendamento;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\Vehicle;
use Modules\OficinaAuto\Http\Controllers\AgendaController;
use Modules\OficinaAuto\Services\AgendaDaOficina;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Tests\TestCase::class);

/**
 * Aba Agenda (Pages/OficinaAuto/Agenda.casos.md, UC-OAG-*). Tenant 98 e adversário 2 (ADR 0358; o 99
 * não existe no seed da lane). Outros arquivos podem deixar entrada no 98: a busca é pelo id criado.
 */
const BIZ_AGENDA = 98;
const BIZ_AGENDA_ALHEIO = 2;
const PLACA_AGENDA = 'AGD';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: requer schema MySQL UltimatePOS (ADR 0358)');
    }
    if (! Schema::hasTable('oficina_agendamentos') || ! Schema::hasColumn('oficina_agendamentos', 'confirmado_em')) {
        $this->markTestSkipped('Rode as migrations da OficinaAuto primeiro');
    }
    session(['user.business_id' => BIZ_AGENDA]);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        return;
    }
    $ids = Vehicle::withoutGlobalScopes()->whereIn('business_id', [BIZ_AGENDA, BIZ_AGENDA_ALHEIO])->where('plate', 'like', PLACA_AGENDA . '%')->pluck('id'); // SUPERADMIN: limpeza do teste
    if (Schema::hasTable('oficina_agendamentos')) {
        DB::table('oficina_agendamentos')->whereIn('vehicle_id', $ids)->delete();
    }
    Vehicle::withoutGlobalScopes()->whereIn('id', $ids)->update(['current_rental_id' => null]); // SUPERADMIN: limpeza do teste
    ServiceOrder::withoutGlobalScopes()->whereIn('vehicle_id', $ids)->forceDelete(); // SUPERADMIN: limpeza do teste
    Vehicle::withoutGlobalScopes()->whereIn('id', $ids)->forceDelete(); // SUPERADMIN: limpeza do teste
});

function agendaCarro(string $sufixo, int $biz = BIZ_AGENDA): Vehicle
{
    return Vehicle::withoutGlobalScopes()->create([ // SUPERADMIN: fixture
        'business_id' => $biz, 'plate' => PLACA_AGENDA . $sufixo, 'vehicle_type' => 'caminhao',
    ]);
}

/** @param array<string, mixed> $extra */
function agendaEntrada(Vehicle $v, ?\Carbon\CarbonInterface $inicio = null, array $extra = []): int
{
    return (int) DB::table('oficina_agendamentos')->insertGetId($extra + [
        'business_id' => $v->business_id, 'vehicle_id' => $v->id, 'inicio' => $inicio ?? now()->startOfDay()->addHours(14),
        'status' => 'agendado', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function agendaLinha(int $id): object
{
    return DB::table('oficina_agendamentos')->where('id', $id)->first();
}

function agendaGerente(): User
{
    // user_type/allow_login: sem eles o CheckUserLogin devolve 403 antes do controller.
    $user = User::factory()->create(['business_id' => BIZ_AGENDA, 'user_type' => 'user', 'allow_login' => 1]);
    $user->givePermissionTo('superadmin');

    return $user;
}

it('UC-OAG-01 · lista o que está em aberto, por dia e hora, e guarda à vista quem não veio', function () {
    $v = agendaCarro('001');
    $hoje = now()->startOfDay();
    $tarde = agendaEntrada($v, $hoje->copy()->addHours(16));
    $cedo = agendaEntrada($v, $hoje->copy()->addHours(8), ['confirmado_em' => now(), 'observacao' => 'Revisão']);
    $ontem = agendaEntrada($v, $hoje->copy()->subDay()->addHours(9));
    $longe = agendaEntrada($v, $hoje->copy()->addDays(40)->addHours(9));
    $antiga = agendaEntrada($v, $hoje->copy()->subDays(31)->addHours(9));
    $virouOs = agendaEntrada($v, null, ['status' => 'atendido']);
    $cancelada = agendaEntrada($v, null, ['status' => 'cancelado']);

    $lista = collect(app(AgendaDaOficina::class)->listar(BIZ_AGENDA))->keyBy('id');

    expect($lista->keys()->intersect([$tarde, $cedo, $ontem, $longe, $antiga, $virouOs, $cancelada])->values()->all())
        ->toBe([$ontem, $cedo, $tarde, $longe]);
    expect($lista[$cedo])->toMatchArray(['dia' => $hoje->format('Y-m-d'), 'hora' => '08:00', 'placa' => PLACA_AGENDA . '001', 'motivo' => 'Revisão', 'confirmado' => true]);
    expect($lista[$tarde]['confirmado'])->toBeFalse();
});

it('UC-OAG-02 · marca a entrada, inclusive no mesmo horário de outra', function () {
    $v = agendaCarro('011');
    $inicio = now()->addDays(3)->format('Y-m-d') . 'T10:30';
    $user = agendaGerente();
    foreach ([1, 2] as $_) {
        $this->actingAs($user)->post('/oficina-auto/agenda', ['vehicle_id' => $v->id, 'inicio' => $inicio, 'motivo' => ' Barulho '])
            ->assertSessionHasNoErrors()->assertRedirect();
    }

    $linhas = DB::table('oficina_agendamentos')->where('vehicle_id', $v->id)->get();
    expect($linhas)->toHaveCount(2);
    expect($linhas[0]->business_id)->toEqual(BIZ_AGENDA);
    expect($linhas[0]->status)->toBe('agendado');
    expect($linhas[0]->observacao)->toBe('Barulho');
    expect(\Carbon\Carbon::parse($linhas[0]->inicio)->format('Y-m-d\TH:i'))->toBe($inicio);
});

it('UC-OAG-02 · dia que já passou é recusado e nada é gravado', function () {
    $v = agendaCarro('012');
    $this->actingAs(agendaGerente())
        ->post('/oficina-auto/agenda', ['vehicle_id' => $v->id, 'inicio' => now()->subDay()->format('Y-m-d') . 'T10:00'])
        ->assertSessionHasErrors('inicio');
    expect(DB::table('oficina_agendamentos')->where('vehicle_id', $v->id)->count())->toBe(0);
});

it('UC-OAG-03 · confirmar e cancelar mudam só o que está em aberto', function () {
    $v = agendaCarro('021');
    $agenda = app(AgendaDaOficina::class);
    $id = agendaEntrada($v);

    expect($agenda->confirmar(BIZ_AGENDA, $id))->toBeNull();
    expect(agendaLinha($id)->confirmado_em)->not->toBeNull();
    expect(agendaLinha($id)->status)->toBe('agendado');

    expect($agenda->cancelar(BIZ_AGENDA, $id))->toBeNull();
    expect(agendaLinha($id)->status)->toBe('cancelado');
    expect($agenda->cancelar(BIZ_AGENDA, $id))->toBe('Este agendamento já foi cancelado.');

    $virouOs = agendaEntrada($v, null, ['status' => 'atendido']);
    expect($agenda->cancelar(BIZ_AGENDA, $virouOs))->toBe('Este agendamento já virou OS.');
    expect(agendaLinha($virouOs)->status)->toBe('atendido');
});

it('UC-OAG-04 · "Chegou" abre a Nova OS preenchida, e criar a OS atende a entrada', function () {
    $v = agendaCarro('031');
    $id = agendaEntrada($v, null, ['observacao' => 'Troca de lona']);
    $user = agendaGerente();

    $this->actingAs($user)->get('/oficina-auto/ordens-servico/create?agendamento=' . $id)->assertOk()
        ->assertInertia(fn ($p) => $p->where('agendamento.id', $id)->where('agendamento.vehicle_id', $v->id)->where('agendamento.motivo', 'Troca de lona')->etc());

    $this->actingAs($user)->post('/oficina-auto/ordens-servico', [
        'vehicle_id' => $v->id, 'order_type' => 'mecanica', 'status' => 'aberta', 'agendamento_id' => $id,
    ])->assertSessionHasNoErrors();

    $os = ServiceOrder::withoutGlobalScopes()->where('vehicle_id', $v->id)->sole(); // SUPERADMIN: conferência do teste
    expect(agendaLinha($id)->status)->toBe('atendido');
    expect(agendaLinha($id)->os_id)->toEqual($os->id);
});

it('UC-OAG-05 · entrada já atendida, ou de outro veículo, não cria OS', function () {
    $v = agendaCarro('041');
    $outro = agendaCarro('042');
    $atendida = agendaEntrada($v, null, ['status' => 'atendido']);
    $doOutro = agendaEntrada($outro);
    $user = agendaGerente();

    foreach ([$atendida, $doOutro] as $id) {
        $this->actingAs($user)->post('/oficina-auto/ordens-servico', [
            'vehicle_id' => $v->id, 'order_type' => 'mecanica', 'status' => 'aberta', 'agendamento_id' => $id,
        ])->assertSessionHasErrors('agendamento_id');
    }
    expect(ServiceOrder::withoutGlobalScopes()->where('vehicle_id', $v->id)->count())->toBe(0); // SUPERADMIN: conferência do teste
    expect(agendaLinha($doOutro)->status)->toBe('agendado');
});

it('UC-OAG-06 · uma oficina não vê, não muda e não atende a entrada da outra', function () {
    $alheio = agendaCarro('051', BIZ_AGENDA_ALHEIO);
    $meu = agendaCarro('052');
    $id = agendaEntrada($alheio);
    $minha = agendaEntrada($meu);
    $agenda = app(AgendaDaOficina::class);

    $ids = array_column($agenda->listar(BIZ_AGENDA), 'id');
    expect(in_array($minha, $ids, true))->toBeTrue();
    expect(in_array($id, $ids, true))->toBeFalse();
    expect(in_array($alheio->id, array_column($agenda->veiculos(BIZ_AGENDA), 'id'), true))->toBeFalse();
    expect($agenda->aberto(BIZ_AGENDA, $id))->toBeNull();

    $user = agendaGerente();
    $this->actingAs($user)->post("/oficina-auto/agenda/{$id}/confirmar")->assertNotFound();
    $this->actingAs($user)->post("/oficina-auto/agenda/{$id}/cancelar")->assertNotFound();
    $this->actingAs($user)->post('/oficina-auto/agenda', ['vehicle_id' => $alheio->id, 'inicio' => now()->addDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('vehicle_id');
    $this->actingAs($user)->post('/oficina-auto/ordens-servico', [
        'vehicle_id' => $meu->id, 'order_type' => 'mecanica', 'status' => 'aberta', 'agendamento_id' => $id,
    ])->assertSessionHasErrors('agendamento_id');

    expect(agendaLinha($id)->status)->toBe('agendado');
    expect(agendaLinha($id)->confirmado_em)->toBeNull();
    expect(DB::table('oficina_agendamentos')->where('vehicle_id', $alheio->id)->count())->toBe(1);
});

it('UC-OAG-07 · quem só consulta vê a agenda sem poder mexer; sem ver OS, 403', function () {
    $user = new User();
    $user->id = 1;
    // Com username vazio e administrator_usernames vazio, o Gate trata o usuário como superadmin.
    $user->username = 'agenda-test-user';
    $user->business_id = BIZ_AGENDA;
    $user->exists = true;
    $this->actingAs($user);
    $permissoes = ['oficinaauto.service_order.view'];
    Gate::before(function ($u, string $abilidade) use (&$permissoes) {
        return in_array($abilidade, $permissoes, true);
    });
    $controller = app(AgendaController::class);
    $abrir = function () use ($controller): array {
        $pedido = Illuminate\Http\Request::create('/oficina-auto/agenda', 'GET');
        $pedido->headers->set('X-Inertia', 'true');

        return $controller->index()->toResponse($pedido)->getData(true);
    };
    $id = agendaEntrada(agendaCarro('061'));

    $leitor = $abrir();
    expect($leitor['component'])->toBe('OficinaAuto/Agenda');
    expect($leitor['props']['pode_agir'])->toBeFalse();
    expect($leitor['props']['hoje'])->toBe(now()->format('Y-m-d'));
    expect(collect($leitor['deferredProps'])->flatten()->sort()->values()->all())->toBe(['entradas', 'veiculos']);
    expect(fn () => $controller->cancelar($id))->toThrow(HttpException::class);
    expect(agendaLinha($id)->status)->toBe('agendado');

    $permissoes[] = 'oficinaauto.service_order.create';
    expect($abrir()['props']['pode_agir'])->toBeTrue();
    $controller->cancelar($id);
    expect(agendaLinha($id)->status)->toBe('cancelado');

    $permissoes = ['oficinaauto.service_order.create'];
    expect($abrir)->toThrow(HttpException::class);
});

it('UC-OAG-08 · mais entradas na lista não fazem mais consultas', function () {
    $medir = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(AgendaDaOficina::class)->listar(BIZ_AGENDA);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };
    agendaEntrada(agendaCarro('071'));
    $medir();
    $com1 = $medir();
    foreach (range(2, 5) as $i) {
        agendaEntrada(agendaCarro('07' . $i));
    }
    expect($medir())->toBe($com1);
});

it('UC-OAG-07 · o menu e a barra do módulo levam à aba, e as rotas passam pelo pacote da oficina', function () {
    $topnav = require base_path('Modules/OficinaAuto/Resources/menus/topnav.php');
    expect(in_array('/oficina-auto/agenda', array_column($topnav['items'], 'href'), true))->toBeTrue();

    foreach (['index', 'store', 'confirmar', 'cancelar'] as $nome) {
        $middleware = app('router')->getRoutes()->getByName('oficinaauto.agenda.' . $nome)?->gatherMiddleware() ?? [];
        expect(in_array('auth', $middleware, true))->toBeTrue();
        expect(in_array(Modules\OficinaAuto\Http\Middleware\OficinaAutoLiberado::class, $middleware, true))->toBeTrue();
    }
});
