<?php

declare(strict_types=1);
// Cobre UC-RESV-01, UC-RESV-02, UC-RESV-03, UC-RESV-04, UC-RESV-05, UC-RESV-06, UC-RESV-07 (Restaurante/Reservas/Index.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * Thread restaurante/playbook/03, F3 — /bookings em Inertia atrás da flag useV2RestauranteReservas.
 *
 * A flag é ligada pelo override de ambiente (`feature-flags.forced_on`, inerte em produção).
 * A Blade está travada em ReservasBaselineTest. Tenant de teste 98 x cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    // As telas moram no Modules/Restaurante, atrás do pacote (ADR 0503).
    \Tests\Support\RestaurantePacote::ligar();

    if (! Schema::hasTable('bookings') || ! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->user = $this->usuarioComPermissoes(['crud_all_bookings', 'access_all_locations'], $this->business);
    $this->local = EstoqueFixture::locationId($this->business->id, '-RES-'.uniqid());
    $this->versaoInertia = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    reservasContratoEntrar($this, $this->user);
});

function reservasContratoEntrar($teste, \App\User $user): void
{
    $teste->actingAs($user);
    session(['user.business_id' => $teste->business->id, 'user.id' => $user->id, 'business.id' => $teste->business->id]);
}

function reservasContratoReserva(int $businessId, int $local, int $criador, string $cliente, array $extra = []): int
{
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $businessId, 'type' => 'customer', 'name' => $cliente, 'mobile' => '',
        'created_by' => $criador, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('bookings')->insertGetId($extra + [
        'business_id' => $businessId, 'location_id' => $local, 'contact_id' => $contato,
        'booking_start' => now()->addDay()->setTime(10, 0), 'booking_end' => now()->addDay()->setTime(11, 0),
        'created_by' => $criador, 'booking_status' => 'booked', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Prop deferida `reservas`, pedida como o browser pede (X-Inertia + X-Requested-With). */
function reservasContratoLista($teste): \Illuminate\Support\Collection
{
    $r = $teste->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => $teste->versaoInertia, 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Restaurante/Reservas/Index', 'X-Inertia-Partial-Data' => 'reservas',
    ])->get('/bookings');
    $r->assertOk();

    return collect($r->json('props.reservas') ?? [])->keyBy('id');
}

function reservasFlagDesligada(): void
{
    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function isOn(string $flag, array $attrs = []): bool
        {
            return $flag === 'useV2RestauranteReservas' ? false : parent::isOn($flag, $attrs);
        }
    });
}

test('UC-RESV-01 com a flag ligada, GET /bookings renderiza Inertia (não o JSON do calendário)', function () {
    config(['feature-flags.forced_on' => 'useV2RestauranteReservas']);

    $r = $this->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => $this->versaoInertia, 'X-Requested-With' => 'XMLHttpRequest',
    ])->get('/bookings');

    $r->assertOk();
    expect($r->json('component'))->toBe('Restaurante/Reservas/Index');
});

test('UC-RESV-02 com a flag desligada, ou com ?classico=1, GET /bookings segue na Blade', function () {
    reservasFlagDesligada();
    $this->get('/bookings')->assertOk()->assertViewIs('restaurant.booking.index');

    app()->forgetInstance(\App\Services\FeatureFlagService::class);
    config(['feature-flags.forced_on' => 'useV2RestauranteReservas']);
    $this->get('/bookings?classico=1')->assertOk()->assertViewIs('restaurant.booking.index');
});

test('UC-RESV-03 Tier 0 — só as reservas do meu negócio, deste mês em diante, com a situação', function () {
    config(['feature-flags.forced_on' => 'useV2RestauranteReservas']);
    $outro = $this->seededSupportClientTenant();
    $atendente = \App\User::factory()->create(['business_id' => $this->business->id, 'first_name' => 'Larissa', 'surname' => null, 'last_name' => 'Prado']);
    $mesa = DB::table('res_tables')->insertGetId([
        'business_id' => $this->business->id, 'location_id' => $this->local, 'name' => 'Mesa '.uniqid(),
        'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $minha = reservasContratoReserva($this->business->id, $this->local, $this->user->id, 'Minha '.uniqid(),
        ['table_id' => $mesa, 'waiter_id' => $atendente->id, 'booking_status' => 'waiting']);
    $antiga = reservasContratoReserva($this->business->id, $this->local, $this->user->id, 'Antiga '.uniqid(), [
        'booking_start' => now()->startOfMonth()->subDays(3), 'booking_end' => now()->startOfMonth()->subDays(3)->addHour(),
    ]);
    $alheia = reservasContratoReserva($outro->id, EstoqueFixture::locationId($outro->id, '-RES-'.uniqid()), $this->user->id, 'Alheia '.uniqid());

    $lista = reservasContratoLista($this);

    expect($lista->has($alheia))->toBeFalse();
    expect($lista->has($antiga))->toBeFalse();
    expect($lista[$minha]['situacao'])->toBe('waiting');
    expect($lista[$minha]['atendente'])->toBe('Larissa Prado');
    expect($lista[$minha]['mesa'])->toBe(DB::table('res_tables')->where('id', $mesa)->value('name'));
    expect($lista[$minha]['local_id'])->toBe($this->local);
});

test('UC-RESV-04 Tier 0 — com só crud_own_bookings, só as reservas que o usuário criou', function () {
    config(['feature-flags.forced_on' => 'useV2RestauranteReservas']);
    $proprio = $this->usuarioComPermissoes(['crud_own_bookings', 'access_all_locations'], $this->business);
    $criou = reservasContratoReserva($this->business->id, $this->local, $proprio->id, 'Criou '.uniqid());
    $doColega = reservasContratoReserva($this->business->id, $this->local, $this->user->id, 'Colega '.uniqid(),
        ['waiter_id' => $proprio->id]);

    reservasContratoEntrar($this, $proprio);
    $lista = reservasContratoLista($this);

    expect($lista->has($criou))->toBeTrue();
    expect($lista->has($doColega))->toBeFalse();
});

/** Chamada JSON como a gaveta faz (fetch com X-Requested-With e Accept JSON). */
function reservasAjax($teste, string $metodo, string $url, array $dados = []): \Illuminate\Testing\TestResponse
{
    $teste->flushHeaders();

    return $teste->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->json($metodo, $url, $dados);
}

/** Sessão com o que o store e o create leem do negócio: formato de data (para a Blade) e módulo de mesas. */
function reservasSessaoNegocio($teste): void
{
    session(['business.date_format' => 'd/m/Y', 'business.time_format' => 24, 'business.enabled_modules' => ['tables']]);
}

function reservasCliente(int $businessId, int $criador, string $nome): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $businessId, 'type' => 'customer', 'name' => $nome, 'mobile' => '',
        'created_by' => $criador, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function reservasMesa(int $businessId, int $local, int $criador): int
{
    return (int) DB::table('res_tables')->insertGetId([
        'business_id' => $businessId, 'location_id' => $local, 'name' => 'Mesa '.uniqid(),
        'created_by' => $criador, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('UC-RESV-05 Tier 0 — a gaveta abre só com clientes e mesas do meu negócio, e cria a reserva nele', function () {
    reservasSessaoNegocio($this);
    $outro = $this->seededSupportClientTenant();
    $localAlheio = EstoqueFixture::locationId($outro->id, '-RES-'.uniqid());
    $cliente = reservasCliente($this->business->id, $this->user->id, 'Cliente '.uniqid());
    $clienteAlheio = reservasCliente($outro->id, $this->user->id, 'Alheio '.uniqid());
    $mesa = reservasMesa($this->business->id, $this->local, $this->user->id);

    $op = reservasAjax($this, 'GET', '/bookings/create')->assertOk()->json();
    expect(array_keys($op['clientes']))->toContain($cliente)->not->toContain($clienteAlheio);
    expect(array_keys($op['por_local']))->toContain($this->local)->not->toContain($localAlheio);
    expect(array_keys($op['por_local'][$this->local]['mesas']))->toBe([$mesa]);

    // ISO, como o datetime-local da gaveta manda.
    $inicio = now()->addDays(2)->setTime(19, 30);
    reservasAjax($this, 'POST', '/bookings', [
        'location_id' => $this->local, 'contact_id' => $cliente, 'res_table_id' => $mesa,
        'booking_start' => $inicio->format('Y-m-d\TH:i'), 'booking_end' => $inicio->copy()->addHours(2)->format('Y-m-d\TH:i'),
        'booking_note' => 'Aniversário',
    ])->assertOk()->assertJson(['success' => 1]);
    $gravada = DB::table('bookings')->where('contact_id', $cliente)->first();
    expect((int) $gravada->business_id)->toBe($this->business->id);
    expect((int) $gravada->table_id)->toBe($mesa);
    expect($gravada->booking_start)->toBe($inicio->format('Y-m-d H:i:00'));
    expect($gravada->booking_status)->toBe('booked');
    expect($gravada->booking_note)->toBe('Aniversário');

    // O formato da empresa, como a Blade manda, continua gravando igual.
    $outroCliente = reservasCliente($this->business->id, $this->user->id, 'Blade '.uniqid());
    reservasAjax($this, 'POST', '/bookings', [
        'location_id' => $this->local, 'contact_id' => $outroCliente,
        'booking_start' => $inicio->format('d/m/Y H:i'), 'booking_end' => $inicio->copy()->addHour()->format('d/m/Y H:i'),
    ])->assertOk()->assertJson(['success' => 1]);
    expect(DB::table('bookings')->where('contact_id', $outroCliente)->value('booking_start'))->toBe($inicio->format('Y-m-d H:i:00'));
});

test('UC-RESV-05 Tier 0 — id de outro negócio, mesa de outro local ou fim antes do início não gravam (422)', function () {
    reservasSessaoNegocio($this);
    $outro = $this->seededSupportClientTenant();
    $cliente = reservasCliente($this->business->id, $this->user->id, 'Cliente '.uniqid());
    $outroLocal = EstoqueFixture::locationId($this->business->id, '-RES2-'.uniqid());
    $mesaDeOutroLocal = reservasMesa($this->business->id, $outroLocal, $this->user->id);
    $base = ['location_id' => $this->local, 'contact_id' => $cliente,
        'booking_start' => now()->addDay()->format('Y-m-d\TH:i'), 'booking_end' => now()->addDay()->addHour()->format('Y-m-d\TH:i')];
    $antes = DB::table('bookings')->count();

    reservasAjax($this, 'POST', '/bookings', ['contact_id' => reservasCliente($outro->id, $this->user->id, 'Alheio '.uniqid())] + $base)
        ->assertStatus(422)->assertJsonValidationErrors(['contact_id']);
    reservasAjax($this, 'POST', '/bookings', ['location_id' => EstoqueFixture::locationId($outro->id, '-RES-'.uniqid())] + $base)
        ->assertStatus(422)->assertJsonValidationErrors(['location_id']);
    reservasAjax($this, 'POST', '/bookings', ['res_table_id' => $mesaDeOutroLocal] + $base)
        ->assertStatus(422)->assertJsonValidationErrors(['res_table_id']);
    reservasAjax($this, 'POST', '/bookings', ['booking_end' => now()->format('Y-m-d\TH:i')] + $base)
        ->assertStatus(422)->assertJsonValidationErrors(['booking_end']);
    expect(DB::table('bookings')->count())->toBe($antes);
});

test('UC-RESV-06 Tier 0 — mudar situação só na reserva que posso mexer, e só para uma situação válida', function () {
    $minha = reservasContratoReserva($this->business->id, $this->local, $this->user->id, 'Minha '.uniqid());
    $outro = $this->seededSupportClientTenant();
    $alheia = reservasContratoReserva($outro->id, EstoqueFixture::locationId($outro->id, '-RES-'.uniqid()), $this->user->id, 'Alheia '.uniqid());

    reservasAjax($this, 'PUT', "/bookings/{$minha}", ['booking_status' => 'completed'])->assertOk()->assertJson(['success' => 1]);
    expect(DB::table('bookings')->where('id', $minha)->value('booking_status'))->toBe('completed');
    reservasAjax($this, 'PUT', "/bookings/{$minha}", ['booking_status' => 'qualquer'])->assertStatus(422);
    reservasAjax($this, 'PUT', "/bookings/{$alheia}", ['booking_status' => 'cancelled'])->assertOk()->assertJson(['success' => 0]);
    expect(DB::table('bookings')->where('id', $alheia)->value('booking_status'))->toBe('booked');

    // Com só crud_own_bookings, a reserva do colega não muda (a mesma regra da lista, UC-RESV-04).
    $proprio = $this->usuarioComPermissoes(['crud_own_bookings', 'access_all_locations'], $this->business);
    reservasContratoEntrar($this, $proprio);
    reservasAjax($this, 'PUT', "/bookings/{$minha}", ['booking_status' => 'cancelled'])->assertOk()->assertJson(['success' => 0]);
    expect(DB::table('bookings')->where('id', $minha)->value('booking_status'))->toBe('completed');
});

test('UC-RESV-07 Tier 0 — excluir tira só a reserva do meu negócio que posso mexer', function () {
    $minha = reservasContratoReserva($this->business->id, $this->local, $this->user->id, 'Minha '.uniqid());
    $doColega = reservasContratoReserva($this->business->id, $this->local, $this->user->id, 'Colega '.uniqid());
    $outro = $this->seededSupportClientTenant();
    $alheia = reservasContratoReserva($outro->id, EstoqueFixture::locationId($outro->id, '-RES-'.uniqid()), $this->user->id, 'Alheia '.uniqid());

    reservasAjax($this, 'DELETE', "/bookings/{$minha}")->assertOk()->assertJson(['success' => 1]);
    reservasAjax($this, 'DELETE', "/bookings/{$alheia}")->assertOk()->assertJson(['success' => 0]);
    expect(DB::table('bookings')->where('id', $minha)->exists())->toBeFalse();
    expect(DB::table('bookings')->where('id', $alheia)->exists())->toBeTrue();

    $proprio = $this->usuarioComPermissoes(['crud_own_bookings', 'access_all_locations'], $this->business);
    reservasContratoEntrar($this, $proprio);
    reservasAjax($this, 'DELETE', "/bookings/{$doColega}")->assertOk()->assertJson(['success' => 0]);
    expect(DB::table('bookings')->where('id', $doColega)->exists())->toBeTrue();
});
