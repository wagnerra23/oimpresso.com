<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\TokenPassport;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tier 0 (ADR 0093) — ids do corpo no follow-up do CRM pela API.
 *
 * Contrato: contato, responsáveis e categoria têm de ser da empresa do token; senão a gravação é
 * recusada com 422 e nada muda. Com ids próprios, grava como sempre.
 * Tenants fictícios 98 × 99 (ADR 0358), com token Passport real.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Schema UltimatePOS + Passport exigem MySQL (ADR 0358).');
    }
    $outra = $this->seededSupportClientTenant();
    // A API do CRM só responde com o módulo instalado.
    DB::table('system')->updateOrInsert(['key' => 'crm_version'], ['value' => '1.0']);

    $this->u98 = $this->usuarioComPermissoes(['crm.access_all_schedule']);
    $this->ids = [98 => idsDoFollowUp($this->u98), 99 => idsDoFollowUp($this->usuarioComPermissoes([], $outra))];
    expect([$this->ids[98]['empresa'], $this->ids[99]['empresa']])->toBe([98, 99]);
    $this->token = TokenPassport::emitir($this->u98);
    $this->titulo = 'Retorno '.uniqid();
});

/** Um contato, um responsável e uma categoria de follow-up na empresa do usuário. */
function idsDoFollowUp(App\User $dono): array
{
    $base = ['business_id' => $dono->business_id, 'name' => 'Follow-up', 'created_by' => $dono->id, 'created_at' => now(), 'updated_at' => now()];

    return [
        'empresa' => (int) $dono->business_id,
        'contact_id' => (int) DB::table('contacts')->insertGetId($base + ['type' => 'customer', 'mobile' => '', 'contact_id' => 'FU'.uniqid()]),
        'user_id' => (int) $dono->id,
        'followup_category_id' => (int) DB::table('categories')->insertGetId($base + ['parent_id' => 0, 'category_type' => 'followup_category']),
    ];
}

function corpoDoFollowUp(array $troca = []): array
{
    $ids = test()->ids[98];

    return $troca + [
        'title' => test()->titulo, 'contact_id' => $ids['contact_id'], 'user_id' => [$ids['user_id']],
        'followup_category_id' => $ids['followup_category_id'], 'schedule_type' => 'call', 'status' => 'open',
        'start_datetime' => '2026-12-23 10:00:00', 'end_datetime' => '2026-12-23 11:00:00',
    ];
}

function gravado(string $titulo): ?array
{
    $f = DB::table('crm_schedules')->where('title', $titulo)->first();

    return $f === null ? null : [
        (int) $f->business_id, (int) $f->contact_id, (int) $f->followup_category_id,
        DB::table('crm_schedule_users')->where('schedule_id', $f->id)->pluck('user_id')->map(fn ($i) => (int) $i)->all(),
    ];
}

/** Cada forma de mandar um id da 99; `[id => []]` é a forma em que o sync() lê a chave como id. */
dataset('id de outra empresa', [
    'contato' => ['contact_id', fn (array $a) => $a['contact_id']],
    'responsável na lista' => ['user_id', fn (array $a) => [test()->ids[98]['user_id'], $a['user_id']]],
    'responsável avulso' => ['user_id', fn (array $a) => $a['user_id']],
    'responsável na chave' => ['user_id', fn (array $a) => [$a['user_id'] => []]],
    'categoria' => ['followup_category_id', fn (array $a) => $a['followup_category_id']],
]);

it('criar follow-up com id de outra empresa é recusado e não grava nada', function (string $campo, Closure $valor) {
    $r = TokenPassport::json($this, $this->token, 'POST', '/connector/api/crm/follow-ups', corpoDoFollowUp([$campo => $valor($this->ids[99])]));

    expect(gravado($this->titulo))->toBeNull();
    $r->assertStatus(422);
    expect(implode(' ', array_keys($r->json('errors'))))->toContain($campo);
})->with('id de outra empresa');

it('editar follow-up com id de outra empresa é recusado e mantém o que estava gravado', function (string $campo, Closure $valor) {
    $id = TokenPassport::json($this, $this->token, 'POST', '/connector/api/crm/follow-ups', corpoDoFollowUp())->assertSuccessful()->json('data.id');
    $antes = gravado($this->titulo);

    $r = TokenPassport::json($this, $this->token, 'PUT', '/connector/api/crm/follow-ups/'.$id, corpoDoFollowUp([$campo => $valor($this->ids[99])]));

    expect(gravado($this->titulo))->toBe($antes);
    $r->assertStatus(422);
})->with('id de outra empresa');

it('criar e editar follow-up exigem a permissão de acompanhamentos do CRM', function () {
    $sem = TokenPassport::emitir($this->usuarioComPermissoes([]));
    TokenPassport::json($this, $sem, 'POST', '/connector/api/crm/follow-ups', corpoDoFollowUp())->assertStatus(403);
    expect(gravado($this->titulo))->toBeNull();

    // Controle: só a permissão dos próprios já basta para criar.
    $proprios = TokenPassport::emitir($this->usuarioComPermissoes(['crm.access_own_schedule']));
    $id = TokenPassport::json($this, $proprios, 'POST', '/connector/api/crm/follow-ups', corpoDoFollowUp())->assertSuccessful()->json('data.id');
    $antes = gravado($this->titulo);
    expect($antes)->not->toBeNull();

    TokenPassport::json($this, $sem, 'PUT', '/connector/api/crm/follow-ups/'.$id, corpoDoFollowUp(['followup_category_id' => null]))->assertStatus(403);
    expect(gravado($this->titulo))->toBe($antes);
});

it('ids próprios gravam ao criar e ao editar, com responsável em lista ou avulso', function () {
    $ids = $this->ids[98];
    $colega = (int) $this->usuarioComPermissoes([])->id;

    $id = TokenPassport::json($this, $this->token, 'POST', '/connector/api/crm/follow-ups', corpoDoFollowUp(['user_id' => $ids['user_id']]))
        ->assertSuccessful()->json('data.id');
    expect(gravado($this->titulo))->toBe([98, $ids['contact_id'], $ids['followup_category_id'], [$ids['user_id']]]);

    TokenPassport::json($this, $this->token, 'PUT', '/connector/api/crm/follow-ups/'.$id, corpoDoFollowUp([
        'user_id' => [$ids['user_id'], $colega], 'followup_category_id' => null,
    ]))->assertSuccessful();
    expect(gravado($this->titulo))->toBe([98, $ids['contact_id'], 0, [$ids['user_id'], $colega]]);
});

it('as quatro rotas do CRM pela API respondem e gravam na empresa do token', function () {
    $chamar = fn (string $metodo, string $rota, array $corpo = []) => TokenPassport::json($this, $this->token, $metodo, '/connector/api/crm/'.$rota, $corpo);

    $id = $chamar('POST', 'follow-ups', corpoDoFollowUp())->assertSuccessful()->json('data.id');
    expect($chamar('GET', 'follow-ups?per_page=-1')->assertOk()->json('data.*.id'))->toContain($id);
    expect($chamar('GET', 'follow-ups/'.$id)->assertOk()->json('data.0.title'))->toBe($this->titulo);
    expect($chamar('GET', 'follow-up-resources')->assertOk()->json('data'))
        ->toHaveKeys(['statuses', 'follow_up_types', 'notify_type', 'notify_via']);

    $lead = fn (int $empresa) => (int) DB::table('contacts')->insertGetId([
        'business_id' => $empresa, 'type' => 'lead', 'name' => $this->titulo, 'mobile' => '', 'contact_id' => 'LD'.uniqid(),
        'created_by' => $this->ids[$empresa]['user_id'], 'created_at' => now(), 'updated_at' => now(),
    ]);
    [$meu] = [$lead(98), $lead(99)];
    expect($chamar('GET', 'leads?per_page=-1&name='.urlencode($this->titulo))->assertOk()->json('data.*.id'))->toBe([$meu]);

    $numero = '+55489'.random_int(10000000, 99999999);
    $chamar('POST', 'call-logs', ['call_logs' => [[
        'mobile_number' => $numero, 'call_type' => 'incoming', 'start_time' => '2026-12-23 10:00:00', 'end_time' => '2026-12-23 10:01:00', 'duration' => 60,
    ]]])->assertOk()->assertJson(['success' => true]);
    expect(DB::table('crm_call_logs')->where('mobile_number', $numero)->pluck('business_id')->map(fn ($e) => (int) $e)->all())->toBe([98]);
});
