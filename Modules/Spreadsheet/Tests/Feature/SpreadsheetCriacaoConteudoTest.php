<?php

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Spreadsheet\Entities\Spreadsheet;
use Modules\Spreadsheet\Entities\SpreadsheetShare;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class);

/**
 * Planilha nova, conteúdo gravado e rastro no histórico, pelas rotas — lote 2 da auditoria Spreadsheet.
 *
 * Substitui os testes de presença que nunca rodaram em lane (ArchitectureTest, ServiceContractTest,
 * Wave26/27/28…): eles conferiam assinatura de método, trait e texto de arquivo. Aqui o mesmo
 * cuidado é provado pelo comportamento: em que empresa e em nome de quem a planilha nasce, se o
 * conteúdo volta igual ao abrir e se criar e compartilhar ficam no histórico.
 *
 * Assinatura do módulo forçada por mock parcial do ModuleUtil. Tenant 98 × 99 (ADR 0358), nunca
 * biz=4. MySQL-only. Planilhas, compartilhamentos, usuários e papéis criados aqui são apagados no
 * afterEach; o activity_log não é apagado (é trilha append-only, no tenant fictício 98).
 *
 * @covers-us US-SHEET-002
 * @covers-us US-SHEET-001
 * @covers-us US-SHEET-009
 * @see Modules\Spreadsheet\Http\Controllers\SpreadsheetController::store
 * @see Modules\Spreadsheet\Http\Controllers\SpreadsheetController::update
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS exige MySQL (ADR 0358).');
    }
    if (! Schema::hasTable('sheet_spreadsheets') || ! Schema::hasTable('sheet_spreadsheet_shares')) {
        $this->markTestSkipped('Tabelas do Modules/Spreadsheet ausentes — rode migrate primeiro.');
    }
    $_SERVER['REMOTE_ADDR'] ??= '127.0.0.1';
    $_SERVER['HTTP_USER_AGENT'] ??= 'Pest/CI (X11; Linux x86_64) HeadlessChrome';

    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $mu);

    $this->ccBiz = (int) $this->seededTenant()->id;
    $this->ccAlheio = (int) $this->seededSupportClientTenant()->id;
    $this->ccUsers = [];
    $this->ccRoles = [];
});

afterEach(function () {
    app()->forgetInstance(ModuleUtil::class);
    $ids = DB::table('sheet_spreadsheets')
        ->whereIn('business_id', [$this->ccBiz, $this->ccAlheio])
        ->where('name', 'like', 'CC %')
        ->pluck('id')->all();
    if ($ids) {
        DB::table('sheet_spreadsheet_shares')->whereIn('sheet_spreadsheet_id', $ids)->delete();
        DB::table('sheet_spreadsheets')->whereIn('id', $ids)->delete();
    }
    foreach ($this->ccUsers as $u) {
        $u->forceDelete();
    }
    foreach ($this->ccRoles as $r) {
        $r->delete();
    }
});

function ccUser($test, int $biz): User
{
    $user = User::create([
        'business_id' => $biz,
        'first_name'  => 'CC',
        'surname'     => 'Criacao',
        'username'    => 'cc_criacao_'.$biz.'_'.uniqid(),
        'email'       => 'cc_criacao_'.$biz.'_'.uniqid().'@test.local',
        'password'    => bcrypt('test12345'),
        'language'    => 'pt_BR',
    ]);
    $role = Role::create(['name' => 'cc-criacao-'.uniqid().'#'.$biz, 'guard_name' => 'web', 'business_id' => $biz]);
    foreach (['access.spreadsheet', 'create.spreadsheet'] as $p) {
        Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
    }
    $role->givePermissionTo(['access.spreadsheet', 'create.spreadsheet']);
    $user->assignRole($role);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $test->ccUsers[] = $user;
    $test->ccRoles[] = $role;

    return $user;
}

/** Conteúdo no formato que o Editor.tsx manda: `JSON.stringify(getAllSheets())`. */
function ccConteudo(string $valor): array
{
    return [[
        'name'     => 'Plan1',
        'index'    => '0',
        'status'   => 1,
        'celldata' => [['r' => 0, 'c' => 0, 'v' => ['v' => $valor, 'm' => $valor]]],
    ]];
}

it('UC-PLED-12 · [T0] planilha nova nasce no meu negócio e em meu nome, ignorando o que o corpo diz', function () {
    $eu = ccUser($this, $this->ccBiz);
    $alheio = ccUser($this, $this->ccAlheio);
    $this->actingAs($eu);

    $this->post('/spreadsheet/sheets', [
        'name'        => 'CC nova',
        'sheet_data'  => json_encode(ccConteudo('a')),
        'business_id' => $this->ccAlheio,
        'created_by'  => (int) $alheio->id,
    ])->assertRedirect(url('/spreadsheet/sheets'));

    $linhas = DB::table('sheet_spreadsheets')->where('name', 'CC nova')->get(['business_id', 'created_by']);
    expect($linhas)->toHaveCount(1);
    expect((int) $linhas[0]->business_id)->toBe($this->ccBiz);
    expect((int) $linhas[0]->created_by)->toBe((int) $eu->id);
    expect(DB::table('sheet_spreadsheets')->where('business_id', $this->ccAlheio)->where('name', 'CC nova')->exists())
        ->toBeFalse();
});

it('UC-PLED-13 · o conteúdo que a tela grava volta igual ao abrir, na planilha nova e na existente', function () {
    $eu = ccUser($this, $this->ccBiz);
    $this->actingAs($eu);

    $this->post('/spreadsheet/sheets', ['name' => 'CC conteudo', 'sheet_data' => json_encode(ccConteudo('criada'))])
        ->assertRedirect(url('/spreadsheet/sheets'));
    $id = (int) DB::table('sheet_spreadsheets')->where('business_id', $this->ccBiz)->where('name', 'CC conteudo')->value('id');
    expect($id)->toBeGreaterThan(0);

    $this->get('/spreadsheet/sheets/'.$id)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Spreadsheet/Editor')
        ->where('planilha.dados', ccConteudo('criada')));

    $this->put('/spreadsheet/sheets/'.$id, ['name' => 'CC conteudo', 'sheet_data' => json_encode(ccConteudo('gravada'))])
        ->assertSessionHasNoErrors();

    $this->get('/spreadsheet/sheets/'.$id)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('planilha.dados', ccConteudo('gravada')));
});

it('UC-PLED-14 · criar e compartilhar planilha ficam no histórico do meu negócio, em meu nome', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $eu = ccUser($this, $this->ccBiz);
    $colega = ccUser($this, $this->ccBiz);
    $this->actingAs($eu);
    $antes = now()->subSecond();

    // Só quem e quando. Que o conteúdo não entra no histórico (decisão [W] 2026-12-29) é o
    // SpreadsheetHistoricoTest que prova.
    $this->post('/spreadsheet/sheets', ['name' => 'CC historico', 'sheet_data' => '[]'])
        ->assertRedirect(url('/spreadsheet/sheets'));
    $id = (int) DB::table('sheet_spreadsheets')->where('business_id', $this->ccBiz)->where('name', 'CC historico')->value('id');
    expect($id)->toBeGreaterThan(0);

    $criou = DB::table('activity_log')
        ->where('subject_type', (new Spreadsheet())->getMorphClass())
        ->where('subject_id', $id)
        ->where('event', 'created')
        ->get(['business_id', 'causer_id', 'created_at']);
    expect($criou)->toHaveCount(1);
    expect((int) $criou[0]->business_id)->toBe($this->ccBiz);
    expect((int) $criou[0]->causer_id)->toBe((int) $eu->id);
    expect(\Illuminate\Support\Carbon::parse($criou[0]->created_at)->greaterThanOrEqualTo($antes))->toBeTrue();

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post('/spreadsheet/post-share-sheet', ['sheet_id' => $id, 'share' => ['user' => [(int) $colega->id]]])
        ->assertOk();

    $share = (int) DB::table('sheet_spreadsheet_shares')->where('sheet_spreadsheet_id', $id)->value('id');
    expect($share)->toBeGreaterThan(0);
    $compartilhou = DB::table('activity_log')
        ->where('subject_type', (new SpreadsheetShare())->getMorphClass())
        ->where('subject_id', $share)
        ->where('event', 'created')
        ->get(['causer_id', 'created_at']);
    expect($compartilhou)->toHaveCount(1);
    expect((int) $compartilhou[0]->causer_id)->toBe((int) $eu->id);
    expect(\Illuminate\Support\Carbon::parse($compartilhou[0]->created_at)->greaterThanOrEqualTo($antes))->toBeTrue();
});

it('UC-PLED-15 · [T0] excluir a minha planilha leva junto os compartilhamentos dela, e só os dela', function () {
    $eu = ccUser($this, $this->ccBiz);
    $colega = ccUser($this, $this->ccBiz);
    $alheio = ccUser($this, $this->ccAlheio);
    $planilha = fn (int $biz, int $criador, string $nome) => (int) Spreadsheet::create([
        'business_id' => $biz, 'name' => $nome, 'sheet_data' => [], 'created_by' => $criador,
    ])->id;
    $minha = $planilha($this->ccBiz, (int) $eu->id, 'CC excluir minha');
    $outraMinha = $planilha($this->ccBiz, (int) $eu->id, 'CC fica minha');
    $alheia = $planilha($this->ccAlheio, (int) $alheio->id, 'CC fica alheia');
    foreach ([[$minha, $colega], [$outraMinha, $colega], [$alheia, $alheio]] as [$sheet, $com]) {
        DB::table('sheet_spreadsheet_shares')->insert([
            'sheet_spreadsheet_id' => $sheet, 'shared_with' => 'user', 'shared_id' => (int) $com->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    $this->actingAs($eu);

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->delete('/spreadsheet/sheets/'.$minha)->assertOk();

    $sharesDe = fn (int $sheet) => DB::table('sheet_spreadsheet_shares')->where('sheet_spreadsheet_id', $sheet)->count();
    expect(DB::table('sheet_spreadsheets')->where('id', $minha)->exists())->toBeFalse();
    expect($sharesDe($minha))->toBe(0);
    expect($sharesDe($outraMinha))->toBe(1);
    expect($sharesDe($alheia))->toBe(1);
    expect(DB::table('sheet_spreadsheets')->where('id', $alheia)->exists())->toBeTrue();
});

it('nenhum comando do módulo apaga planilha por prazo (decisão [W] 2026-07-27: num ERP não se apaga PII)', function () {
    $doModulo = collect(array_keys(Artisan::all()))->filter(fn ($c) => str_starts_with($c, 'spreadsheet:'));

    expect($doModulo->filter(fn ($c) => preg_match('/retention|purge|prune|expurg/i', $c)))->toBeEmpty();
});
