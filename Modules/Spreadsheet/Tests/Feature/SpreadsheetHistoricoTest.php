<?php

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Spreadsheet\Entities\Spreadsheet;
use Modules\Spreadsheet\Entities\SpreadsheetShare;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class);

/**
 * Histórico das planilhas: quem mudou e quando, sem o conteúdo.
 *
 * Decisão [W] 2026-12-29 (pergunta "O histórico da planilha registra só quem mudou e quando, sem o
 * conteúdo?", resposta "Sim, sem conteúdo"). Um caso por evento, todos pela rota: existe registro no
 * `activity_log`, no negócio certo, em nome de quem fez, e o conteúdo da planilha não aparece nele —
 * nem a chave `sheet_data`, nem o texto que estava nas células.
 *
 * Tenant 98 × 99 (ADR 0358), nunca biz=4. MySQL-only. Pacote do módulo forçado por mock parcial do
 * ModuleUtil. Planilhas, compartilhamentos, usuários e papéis criados aqui são apagados no afterEach;
 * o activity_log não é apagado (trilha append-only, no tenant fictício 98).
 *
 * @covers-us US-SHEET-002
 * @covers-us US-SHEET-004
 * @covers-us US-SHEET-011
 * @see Modules\Spreadsheet\Entities\Spreadsheet::getActivitylogOptions
 * @see Modules\Spreadsheet\Http\Controllers\SpreadsheetController
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS exige MySQL (ADR 0358).');
    }
    if (! Schema::hasTable('sheet_spreadsheets') || ! Schema::hasTable('activity_log')) {
        $this->markTestSkipped('Tabelas do Modules/Spreadsheet ou activity_log ausentes — rode migrate primeiro.');
    }
    $_SERVER['REMOTE_ADDR'] ??= '127.0.0.1';
    $_SERVER['HTTP_USER_AGENT'] ??= 'Pest/CI (X11; Linux x86_64) HeadlessChrome';

    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $mu);
    \Illuminate\Support\Facades\Notification::fake();

    $this->hsBiz = (int) $this->seededTenant()->id;
    $this->hsAlheio = (int) $this->seededSupportClientTenant()->id;
    $this->hsUsers = [];
    $this->hsRoles = [];
    $this->hsPastas = [];
    // Texto único posto nas células: se aparecer em qualquer registro do histórico, o conteúdo vazou.
    $this->hsSegredo = 'HS-CONTEUDO-'.uniqid();
});

afterEach(function () {
    app()->forgetInstance(ModuleUtil::class);
    $ids = DB::table('sheet_spreadsheets')->whereIn('business_id', [$this->hsBiz, $this->hsAlheio])
        ->where('name', 'like', 'HS %')->pluck('id')->all();
    if ($ids) {
        DB::table('sheet_spreadsheet_shares')->whereIn('sheet_spreadsheet_id', $ids)->delete();
        DB::table('sheet_spreadsheets')->whereIn('id', $ids)->delete();
    }
    if ($this->hsPastas) {
        DB::table('categories')->whereIn('id', $this->hsPastas)->delete();
    }
    foreach ($this->hsUsers as $u) {
        $u->forceDelete();
    }
    foreach ($this->hsRoles as $r) {
        $r->delete();
    }
});

function hsUser($test, int $biz): User
{
    $user = User::create([
        'business_id' => $biz,
        'first_name'  => 'HS',
        'surname'     => 'Historico',
        'username'    => 'hs_hist_'.$biz.'_'.uniqid(),
        'email'       => 'hs_hist_'.$biz.'_'.uniqid().'@test.local',
        'password'    => bcrypt('test12345'),
        'language'    => 'pt_BR',
    ]);
    $role = Role::create(['name' => 'hs-hist-'.uniqid().'#'.$biz, 'guard_name' => 'web', 'business_id' => $biz]);
    foreach (['access.spreadsheet', 'create.spreadsheet'] as $p) {
        Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
    }
    $role->givePermissionTo(['access.spreadsheet', 'create.spreadsheet']);
    $user->assignRole($role);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $test->hsUsers[] = $user;
    $test->hsRoles[] = $role;

    return $user;
}

/** Conteúdo no formato que o Editor.tsx manda (`JSON.stringify(getAllSheets())`), com o texto marcador. */
function hsConteudo(string $texto): string
{
    return json_encode([[
        'name'     => 'Plan1',
        'index'    => '0',
        'status'   => 1,
        'celldata' => [['r' => 0, 'c' => 0, 'v' => ['v' => $texto, 'm' => $texto]]],
    ]]);
}

/** Planilha minha, criada direto no banco com o conteúdo marcador. */
function hsPlanilha($test, int $biz, int $criador, string $nome): int
{
    return (int) Spreadsheet::create([
        'business_id' => $biz,
        'name'        => $nome,
        'sheet_data'  => hsConteudo($test->hsSegredo),
        'created_by'  => $criador,
    ])->id;
}

/** Registros do histórico de um subject para um evento. */
function hsLogs(string $model, int $id, string $evento)
{
    return DB::table('activity_log')
        ->where('subject_type', (new $model())->getMorphClass())
        ->where('subject_id', $id)
        ->where('event', $evento)
        ->orderBy('id')
        ->get(['business_id', 'causer_id', 'created_at', 'properties']);
}

/** O registro existe uma vez, no negócio e em nome de quem fez, e não carrega o conteúdo. */
function hsConfere($test, $logs, int $biz, int $quem): array
{
    expect($logs)->toHaveCount(1);
    expect((int) $logs[0]->business_id)->toBe($biz);
    expect((int) $logs[0]->causer_id)->toBe($quem);
    expect($logs[0]->created_at)->not->toBeNull();
    $props = (string) $logs[0]->properties;
    expect(str_contains($props, 'sheet_data'))->toBeFalse();
    expect(str_contains($props, $test->hsSegredo))->toBeFalse();

    return json_decode($props, true) ?? [];
}

it('UC-PLED-16 · criar planilha fica no histórico em meu nome, sem o conteúdo', function () {
    $eu = hsUser($this, $this->hsBiz);
    $this->actingAs($eu);

    $this->post('/spreadsheet/sheets', ['name' => 'HS criar', 'sheet_data' => hsConteudo($this->hsSegredo)])
        ->assertRedirect(url('/spreadsheet/sheets'));
    $id = (int) DB::table('sheet_spreadsheets')->where('business_id', $this->hsBiz)->where('name', 'HS criar')->value('id');
    expect($id)->toBeGreaterThan(0);
    // O conteúdo foi gravado na planilha; só não vai para o histórico.
    expect(str_contains((string) DB::table('sheet_spreadsheets')->where('id', $id)->value('sheet_data'), $this->hsSegredo))->toBeTrue();

    $props = hsConfere($this, hsLogs(Spreadsheet::class, $id, 'created'), $this->hsBiz, (int) $eu->id);
    expect($props['attributes']['name'] ?? null)->toBe('HS criar');
});

it('UC-PLED-17 · editar nome e conteúdo fica no histórico com o nome antigo e o novo, sem o conteúdo', function () {
    $eu = hsUser($this, $this->hsBiz);
    $id = hsPlanilha($this, $this->hsBiz, (int) $eu->id, 'HS antes');
    $this->actingAs($eu);

    $this->put('/spreadsheet/sheets/'.$id, ['name' => 'HS depois', 'sheet_data' => hsConteudo($this->hsSegredo.'-novo')])
        ->assertRedirect();
    expect(DB::table('sheet_spreadsheets')->where('id', $id)->value('name'))->toBe('HS depois');

    $props = hsConfere($this, hsLogs(Spreadsheet::class, $id, 'updated'), $this->hsBiz, (int) $eu->id);
    expect($props['old']['name'] ?? null)->toBe('HS antes');
    expect($props['attributes']['name'] ?? null)->toBe('HS depois');
    expect($props['conteudo_alterado'] ?? null)->toBeTrue();
});

it('UC-PLED-18 · editar só o conteúdo também fica no histórico, marcado como conteúdo alterado', function () {
    $eu = hsUser($this, $this->hsBiz);
    $id = hsPlanilha($this, $this->hsBiz, (int) $eu->id, 'HS so conteudo');
    $this->actingAs($eu);

    $this->put('/spreadsheet/sheets/'.$id, ['name' => 'HS so conteudo', 'sheet_data' => hsConteudo($this->hsSegredo.'-novo')])
        ->assertRedirect();
    expect(str_contains((string) DB::table('sheet_spreadsheets')->where('id', $id)->value('sheet_data'), $this->hsSegredo.'-novo'))->toBeTrue();

    // Tirar `sheet_data` do log com `dontSubmitEmptyLogs` faria esta edição sumir do histórico.
    $props = hsConfere($this, hsLogs(Spreadsheet::class, $id, 'updated'), $this->hsBiz, (int) $eu->id);
    expect($props['conteudo_alterado'] ?? null)->toBeTrue();
    expect(array_key_exists('name', $props['attributes'] ?? []))->toBeFalse();
});

it('UC-PLED-21 · gravar sem mudar nome nem conteúdo não cria registro no histórico', function () {
    $eu = hsUser($this, $this->hsBiz);
    $id = hsPlanilha($this, $this->hsBiz, (int) $eu->id, 'HS sem mudanca');
    $this->actingAs($eu);

    // O Editor grava o estado inteiro a cada salvar; salvar de novo o mesmo estado não é mudança.
    $this->put('/spreadsheet/sheets/'.$id, ['name' => 'HS sem mudanca', 'sheet_data' => hsConteudo($this->hsSegredo)])
        ->assertRedirect();
    expect(hsLogs(Spreadsheet::class, $id, 'updated'))->toHaveCount(0);

    // Controle: mudar o conteúdo, aí sim, registra.
    $this->put('/spreadsheet/sheets/'.$id, ['name' => 'HS sem mudanca', 'sheet_data' => hsConteudo($this->hsSegredo.'-novo')])
        ->assertRedirect();
    expect(hsLogs(Spreadsheet::class, $id, 'updated'))->toHaveCount(1);
});

it('UC-PLAN-22 · mudar a planilha de pasta fica no histórico com a pasta antiga e a nova', function () {
    $eu = hsUser($this, $this->hsBiz);
    $id = hsPlanilha($this, $this->hsBiz, (int) $eu->id, 'HS mover');
    $pasta = (int) DB::table('categories')->insertGetId([
        'name' => 'HS pasta', 'business_id' => $this->hsBiz, 'parent_id' => 0, 'created_by' => (int) $eu->id,
        'category_type' => 'spreadsheet', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->hsPastas[] = $pasta;
    $this->actingAs($eu);

    $this->post('/spreadsheet/move-to-folder', ['spreadsheet_id' => $id, 'move_to_folder' => $pasta])
        ->assertRedirect(url('/spreadsheet/sheets'));

    $props = hsConfere($this, hsLogs(Spreadsheet::class, $id, 'updated'), $this->hsBiz, (int) $eu->id);
    expect(array_key_exists('folder_id', $props['old'] ?? []))->toBeTrue();
    expect($props['old']['folder_id'])->toBeNull();
    expect((int) ($props['attributes']['folder_id'] ?? 0))->toBe($pasta);
    expect($props['conteudo_alterado'] ?? null)->toBeFalse();
});

it('UC-PLAN-23 · compartilhar e tirar o compartilhamento ficam no histórico do meu negócio, em meu nome', function () {
    $eu = hsUser($this, $this->hsBiz);
    $colega = hsUser($this, $this->hsBiz);
    $id = hsPlanilha($this, $this->hsBiz, (int) $eu->id, 'HS compartilhar');
    $this->actingAs($eu);
    $ajax = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    $this->withHeaders($ajax)
        ->post('/spreadsheet/post-share-sheet', ['sheet_id' => $id, 'share' => ['user' => [(int) $colega->id]]])
        ->assertOk()->assertJson(['success' => true]);
    $share = (int) DB::table('sheet_spreadsheet_shares')->where('sheet_spreadsheet_id', $id)->value('id');
    expect($share)->toBeGreaterThan(0);
    hsConfere($this, hsLogs(SpreadsheetShare::class, $share, 'created'), $this->hsBiz, (int) $eu->id);

    // Mandar a lista vazia tira o compartilhamento: antes saía por `->delete()` em massa, sem registro.
    $this->withHeaders($ajax)
        ->post('/spreadsheet/post-share-sheet', ['sheet_id' => $id, 'share' => []])
        ->assertOk()->assertJson(['success' => true]);
    expect(DB::table('sheet_spreadsheet_shares')->where('id', $share)->exists())->toBeFalse();
    $props = hsConfere($this, hsLogs(SpreadsheetShare::class, $share, 'deleted'), $this->hsBiz, (int) $eu->id);
    expect((int) ($props['old']['shared_id'] ?? 0))->toBe((int) $colega->id);
});

it('UC-PLED-19 · excluir a planilha fica no histórico, junto com cada compartilhamento que saiu com ela', function () {
    $eu = hsUser($this, $this->hsBiz);
    $colega = hsUser($this, $this->hsBiz);
    $id = hsPlanilha($this, $this->hsBiz, (int) $eu->id, 'HS excluir');
    $share = (int) DB::table('sheet_spreadsheet_shares')->insertGetId([
        'sheet_spreadsheet_id' => $id, 'shared_with' => 'user', 'shared_id' => (int) $colega->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->actingAs($eu);

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->delete('/spreadsheet/sheets/'.$id)->assertOk()->assertJson(['success' => true]);
    expect(DB::table('sheet_spreadsheets')->where('id', $id)->exists())->toBeFalse();
    expect(DB::table('sheet_spreadsheet_shares')->where('id', $share)->exists())->toBeFalse();

    // Nem o conteúdo antigo vai junto na exclusão.
    $props = hsConfere($this, hsLogs(Spreadsheet::class, $id, 'deleted'), $this->hsBiz, (int) $eu->id);
    expect($props['old']['name'] ?? null)->toBe('HS excluir');
    hsConfere($this, hsLogs(SpreadsheetShare::class, $share, 'deleted'), $this->hsBiz, (int) $eu->id);
});

it('UC-PLED-20 · [T0] usuário de outro negócio não edita, não exclui e não deixa registro na minha planilha', function () {
    $eu = hsUser($this, $this->hsBiz);
    $alheio = hsUser($this, $this->hsAlheio);
    $id = hsPlanilha($this, $this->hsBiz, (int) $eu->id, 'HS de outro negocio');
    $this->actingAs($alheio);
    session(['user.business_id' => $this->hsAlheio, 'user.id' => (int) $alheio->id]);

    $this->put('/spreadsheet/sheets/'.$id, ['name' => 'HS invadida', 'sheet_data' => hsConteudo('x')])->assertNotFound();
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->delete('/spreadsheet/sheets/'.$id)->assertOk();

    expect(DB::table('sheet_spreadsheets')->where('id', $id)->value('name'))->toBe('HS de outro negocio');
    expect(hsLogs(Spreadsheet::class, $id, 'updated'))->toHaveCount(0);
    expect(hsLogs(Spreadsheet::class, $id, 'deleted'))->toHaveCount(0);
    expect(DB::table('activity_log')->where('causer_id', (int) $alheio->id)
        ->where('subject_type', (new Spreadsheet())->getMorphClass())->where('subject_id', $id)->count())->toBe(0);
});
