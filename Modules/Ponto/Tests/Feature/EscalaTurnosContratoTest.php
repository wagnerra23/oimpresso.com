<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\Escala;
use Modules\Ponto\Tests\Feature\PontoTestCase;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Models\Permission;

uses(PontoTestCase::class);

/**
 * Contrato da edição de turnos da escala (D-ESC-TURNOS · US-PONTO-021).
 *
 *   Escalas/Form.casos.md → UC-ESCF-04..06
 *
 * Empresa de teste 98 (tenant semeado pelo pest-mysql-setup) e o adversário fictício 99
 * (PontoTestCase::BIZ_ALHEIO_FICTICIO). Nunca 1 nem 4.
 *
 * Asserts sobre o ESTADO GRAVADO em `ponto_escala_turnos`, não sobre o status HTTP.
 *
 * @covers-us US-PONTO-021
 *
 * @see \Modules\Ponto\Http\Controllers\EscalaController::turnos
 */

const ESCT_BIZ_TESTE = 98;

const ESCT_MARCADOR = 'SDD-ESCTURNOS-CONTRATO';

function esctPrecisaDe(): void
{
    foreach (['ponto_escalas', 'ponto_escala_turnos'] as $t) {
        if (! Schema::hasTable($t)) {
            test()->markTestSkipped("Tabela {$t} ausente — schema do Ponto não migrado nesta lane.");
        }
    }
}

function esctEscala(int $businessId): Escala
{
    $e = new Escala();
    $e->forceFill([
        'business_id'           => $businessId,
        'nome'                  => ESCT_MARCADOR . '-' . uniqid(),
        'tipo'                  => 'FIXA',
        'carga_diaria_minutos'  => 480,
        'carga_semanal_minutos' => 2400,
        'permite_banco_horas'   => false,
    ])->save();

    return $e;
}

function esctTurnos(int $escalaId): array
{
    return DB::table('ponto_escala_turnos')->where('escala_id', $escalaId)
        ->orderBy('dia_semana')->get()
        ->map(fn ($t) => [
            (int) $t->dia_semana,
            substr((string) $t->hora_entrada, 0, 5),
            $t->hora_almoco_inicio ? substr((string) $t->hora_almoco_inicio, 0, 5) : null,
            $t->hora_almoco_fim ? substr((string) $t->hora_almoco_fim, 0, 5) : null,
            substr((string) $t->hora_saida, 0, 5),
        ])->all();
}

beforeEach(function () {
    esctPrecisaDe();

    $this->business = Business::query()->whereKey(ESCT_BIZ_TESTE)->first();
    if (! $this->business) {
        $this->markTestSkipped('Empresa de teste 98 ausente (seed do pest-mysql-setup).');
    }
    // Usuário de teste PRÓPRIO, com permissões diretas: dar o papel Admin#98 ao 1º usuário da
    // empresa vazava para os testes irmãos que usam esse usuário (o Fechamento passava a vê-lo
    // com `ponto.fechar`). Apagado no afterEach.
    $u = User::factory()->create([
        'business_id' => $this->business->id,
        'user_type'   => 'user',
        'username'    => 'esct-adm-' . uniqid(),
        'allow_login' => 1,
    ]);
    // Editar turnos exige `ponto.configuracoes.manage` desde 2026-12-22 ([W], lote 1.1).
    foreach (['ponto.access', 'ponto.configuracoes.manage'] as $perm) {
        Permission::findOrCreate($perm, 'web');
        $u->givePermissionTo($perm);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->admin = $u->fresh();
    session([
        'user.business_id' => $this->business->id,
        'user.id'          => $this->admin->id,
        'business.id'      => $this->business->id,
        'business.name'    => $this->business->name,
        'is_admin'         => true,
    ]);
    $this->actingAs($this->admin);
});

afterEach(function () {
    if (isset($this->admin)) {
        try {
            $this->admin->syncPermissions([]);
            $this->admin->delete();
        } catch (\Throwable $e) {
            // best-effort
        }
    }
    try {
        $ids = Escala::withoutGlobalScopes()->where('nome', 'like', ESCT_MARCADOR . '%')->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('ponto_escala_turnos')->whereIn('escala_id', $ids)->delete();
            Escala::withoutGlobalScopes()->whereIn('id', $ids)->delete();
        }
        $this->removerBizAlheio();
    } catch (\Throwable $e) {
        // schema ausente — cleanup best-effort
    }
});

it('UC-ESCF-04 · salvar os turnos troca o conjunto da escala e aparece na edição', function () {
    $escala = esctEscala($this->business->id);
    DB::table('ponto_escala_turnos')->insert([
        'escala_id' => $escala->id, 'dia_semana' => 6, 'hora_entrada' => '08:00:00',
        'hora_saida' => '12:00:00', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->put("/ponto/escalas/{$escala->id}/turnos", ['turnos' => [
        ['dia_semana' => 1, 'entrada' => '08:00', 'almoco_inicio' => '12:00', 'almoco_fim' => '13:00', 'saida' => '17:00'],
        ['dia_semana' => 2, 'entrada' => '19:00', 'almoco_inicio' => null, 'almoco_fim' => null, 'saida' => '07:00'],
    ]])->assertSessionHasNoErrors();

    expect(esctTurnos($escala->id))->toBe([
        [1, '08:00', '12:00', '13:00', '17:00'],
        [2, '19:00', null, null, '07:00'],
    ]);

    $edit = $this->inertiaGet("/ponto/escalas/{$escala->id}/edit");
    $edit->assertStatus(200);
    expect(collect($edit->json('props.escala.turnos'))->pluck('entrada')->all())->toBe(['08:00', '19:00']);

    // Lista vazia apaga todos: o conjunto enviado é o que fica.
    $this->put("/ponto/escalas/{$escala->id}/turnos", ['turnos' => []])->assertSessionHasNoErrors();
    expect(esctTurnos($escala->id))->toBe([]);
});

it('UC-ESCF-05 · turno inválido não grava nada', function (array $turnos, string $campo) {
    $escala = esctEscala($this->business->id);
    $this->put("/ponto/escalas/{$escala->id}/turnos", ['turnos' => [
        ['dia_semana' => 3, 'entrada' => '08:00', 'almoco_inicio' => null, 'almoco_fim' => null, 'saida' => '17:00'],
    ]])->assertSessionHasNoErrors();
    $antes = esctTurnos($escala->id);
    expect($antes)->toHaveCount(1);

    $this->put("/ponto/escalas/{$escala->id}/turnos", ['turnos' => $turnos])->assertSessionHasErrors($campo);

    expect(esctTurnos($escala->id))->toBe($antes);
})->with([
    'dia repetido' => [[
        ['dia_semana' => 1, 'entrada' => '08:00', 'saida' => '12:00'],
        ['dia_semana' => 1, 'entrada' => '13:00', 'saida' => '17:00'],
    ], 'turnos.1.dia_semana'],
    'saída igual à entrada' => [[['dia_semana' => 1, 'entrada' => '08:00', 'saida' => '08:00']], 'turnos.0.saida'],
    'almoço sem fim' => [[['dia_semana' => 1, 'entrada' => '08:00', 'almoco_inicio' => '12:00', 'saida' => '17:00']], 'turnos.0.almoco_fim'],
    'almoço fora do expediente' => [[['dia_semana' => 1, 'entrada' => '08:00', 'almoco_inicio' => '18:00', 'almoco_fim' => '19:00', 'saida' => '17:00']], 'turnos.0.almoco_inicio'],
    'fim do almoço antes do início' => [[['dia_semana' => 1, 'entrada' => '08:00', 'almoco_inicio' => '13:00', 'almoco_fim' => '12:00', 'saida' => '17:00']], 'turnos.0.almoco_fim'],
    'dia fora da semana' => [[['dia_semana' => 7, 'entrada' => '08:00', 'saida' => '17:00']], 'turnos.0.dia_semana'],
]);

it('UC-ESCF-06 · turnos da escala de outra empresa não mudam (404)', function () {
    $alheio = $this->garantirBizAlheio();
    $minha  = esctEscala($this->business->id);
    $alheia = esctEscala($alheio);
    DB::table('ponto_escala_turnos')->insert([
        'escala_id' => $alheia->id, 'dia_semana' => 1, 'hora_entrada' => '07:00:00',
        'hora_saida' => '16:00:00', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $novo = [['dia_semana' => 2, 'entrada' => '09:00', 'saida' => '18:00']];

    // Controle positivo: na escala da própria empresa o mesmo pedido grava.
    $this->put("/ponto/escalas/{$minha->id}/turnos", ['turnos' => $novo])->assertSessionHasNoErrors();
    expect(esctTurnos($minha->id))->toBe([[2, '09:00', null, null, '18:00']]);

    $this->put("/ponto/escalas/{$alheia->id}/turnos", ['turnos' => $novo])->assertStatus(404);
    expect(esctTurnos($alheia->id))->toBe([[1, '07:00', null, null, '16:00']]);
});
