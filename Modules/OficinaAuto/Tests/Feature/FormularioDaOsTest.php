<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Tests\Support\OficinaFixture;
use Tests\Support\WithSeededTenant;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

/**
 * O que o formulário da OS recebe e grava. Empresa 98; a 99 é a alheia.
 *
 * @covers-us US-OFICINA-001
 * @covers-us US-OFICINA-027
 */
beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped('Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).');
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->withoutVite();
    $this->f = new OficinaFixture($this);
    $this->f->ligar();
    $this->alheia = (int) $this->seededSupportClientTenant()->id;
});

/** As partes adiadas, pedidas como o navegador pede. */
function partesDoFormulario($teste, string $url, string $tela): array
{
    return $teste->withHeaders([
        'X-Requested-With'            => 'XMLHttpRequest',
        'X-Inertia'                   => 'true',
        'X-Inertia-Version'           => (string) app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => "OficinaAuto/ServiceOrders/{$tela}",
        'X-Inertia-Partial-Data'      => 'historico,opcoes',
    ])->get($url)->assertOk()->json('props');
}

function formularioDaOs(int $veiculo, array $extra = []): array
{
    return $extra + ['vehicle_id' => $veiculo, 'status' => 'aberta', 'order_type' => 'mecanica', 'notes' => 'Freio'];
}

it('UC-OCR-16 · a OS nasce com mecânico e box, e recusa mecânico de outra empresa e login de cliente', function () {
    $mecanico = User::factory()->create(['business_id' => $this->f->biz]);
    $os = $this->f->os(null, ['assigned_user_id' => $mecanico->id, 'box_label' => 'Elevador 1']);
    expect((int) $this->f->linha($os)->assigned_user_id)->toBe((int) $mecanico->id)
        ->and($this->f->linha($os)->box_label)->toBe('Elevador 1');

    $deFora = User::factory()->create(['business_id' => $this->alheia]);
    $cliente = User::factory()->create(['business_id' => $this->f->biz, 'user_type' => 'user_customer']);
    $veiculo = $this->f->veiculo();
    foreach ([$deFora, $cliente] as $pessoa) {
        $this->post('/oficina-auto/ordens-servico', formularioDaOs($veiculo, ['assigned_user_id' => $pessoa->id]))
            ->assertSessionHasErrors('assigned_user_id');
    }
    $this->post('/oficina-auto/ordens-servico', formularioDaOs($veiculo, ['box_label' => str_repeat('b', 51)]))
        ->assertSessionHasErrors('box_label');
    expect(DB::table('service_orders')->where('vehicle_id', $veiculo)->count())->toBe(0);
});

it('UC-OED-26 · a edição troca e limpa mecânico e box, não aceita gente de fora, e quem não os envia não os apaga', function () {
    $mecanico = User::factory()->create(['business_id' => $this->f->biz]);
    $os = $this->f->os();
    $rota = "/oficina-auto/ordens-servico/{$os}";
    $base = formularioDaOs((int) $this->f->linha($os)->vehicle_id);

    $this->put($rota, $base + ['assigned_user_id' => $mecanico->id, 'box_label' => 'Box 2'])->assertSessionHasNoErrors();
    $this->put($rota, $base)->assertSessionHasNoErrors();
    expect((int) $this->f->linha($os)->assigned_user_id)->toBe((int) $mecanico->id)->and($this->f->linha($os)->box_label)->toBe('Box 2');

    $deFora = User::factory()->create(['business_id' => $this->alheia]);
    $this->put($rota, $base + ['assigned_user_id' => $deFora->id])->assertSessionHasErrors('assigned_user_id');
    expect((int) $this->f->linha($os)->assigned_user_id)->toBe((int) $mecanico->id);

    $this->put($rota, $base + ['assigned_user_id' => '', 'box_label' => ''])->assertSessionHasNoErrors();
    expect($this->f->linha($os)->assigned_user_id)->toBeNull()->and($this->f->linha($os)->box_label)->toBeNull();
});

it('UC-OCR-18 · as listas, o último km e a OS aberta são só da própria empresa', function () {
    $veiculo = $this->f->veiculo();
    $os = $this->f->os($veiculo, ['mileage_at_service' => 45000, 'box_label' => 'Box daqui']);
    $mecanico = User::factory()->create(['business_id' => $this->f->biz]);

    $deFora = User::factory()->create(['business_id' => $this->alheia]);
    $clienteDeFora = $this->f->contato('Cliente alheio '.uniqid(), $this->alheia);
    $veiculoDeFora = $this->f->veiculo($clienteDeFora, ['business_id' => $this->alheia]);
    DB::table('service_orders')->insert(['business_id' => $this->alheia, 'vehicle_id' => $veiculoDeFora, 'status' => 'aberta',
        'mileage_at_service' => 9, 'box_label' => 'Box alheio', 'created_at' => now(), 'updated_at' => now()]);

    $props = $this->get("/oficina-auto/ordens-servico/create?vehicle={$veiculoDeFora}")->assertOk()->viewData('page')['props'];
    expect(collect($props['vehicles'])->firstWhere('id', $veiculo))->toMatchArray(['contact_id' => $this->f->cliente])
        ->and(collect($props['vehicles'])->pluck('id'))->not->toContain($veiculoDeFora)
        ->and(collect($props['contacts'])->pluck('id'))->not->toContain($clienteDeFora)
        ->and($props)->not->toHaveKey('historico');

    $partes = partesDoFormulario($this, '/oficina-auto/ordens-servico/create', 'Create');
    expect($partes['historico']['km'][$veiculo])->toBe(45000)
        ->and($partes['historico']['aberta'][$veiculo])->toBe($os)
        ->and($partes['historico']['km'])->not->toHaveKey($veiculoDeFora)
        ->and($partes['historico']['aberta'])->not->toHaveKey($veiculoDeFora)
        ->and(array_column($partes['opcoes']['mecanicos'], 'id'))->toContain($mecanico->id)->not->toContain($deFora->id)
        ->and($partes['opcoes']['boxes'])->toBe([])
        ->and($partes['opcoes']['boxes_usados'])->toContain('Box daqui')->not->toContain('Box alheio');

    // Na edição, a própria OS não é "a outra OS aberta" nem "a última visita".
    $edicao = partesDoFormulario($this, "/oficina-auto/ordens-servico/{$os}/edit", 'Edit');
    expect($edicao['historico']['km'])->not->toHaveKey($veiculo)->and($edicao['historico']['aberta'])->not->toHaveKey($veiculo);
});

it('UC-OCR-19 · com os boxes cadastrados na Gestão, o formulário oferece os cadastrados', function () {
    $this->f->ligar('equipe');
    $this->f->ajustar(['boxes' => ['Box A', 'Box B']]);
    expect(partesDoFormulario($this, '/oficina-auto/ordens-servico/create', 'Create')['opcoes']['boxes'])->toBe(['Box A', 'Box B']);
});

it('UC-OED-27 · o veículo que saiu do cadastro continua na edição da OS dele, e não na Nova OS', function () {
    $veiculo = $this->f->veiculo();
    $os = $this->f->os($veiculo);
    DB::table('vehicles')->where('id', $veiculo)->update(['deleted_at' => now()]);
    $ids = fn (string $url) => collect($this->get($url)->assertOk()->viewData('page')['props']['vehicles'])->pluck('id');
    expect($ids("/oficina-auto/ordens-servico/{$os}/edit"))->toContain($veiculo)
        ->and($ids("/oficina-auto/ordens-servico/create?vehicle={$veiculo}"))->not->toContain($veiculo);
});
