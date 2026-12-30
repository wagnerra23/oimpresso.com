<?php

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Spreadsheet\Entities\Spreadsheet;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class);

/**
 * Segurança e tenant do módulo de planilhas — lote 1 da auditoria de 2026-12-22.
 *
 * Tudo pela rota, tenant 98 × 99 (ADR 0358), MySQL-only. O pacote do módulo é forçado por mock
 * parcial do ModuleUtil (`sgPacote`), antes da primeira requisição do teste. Tudo o que é criado
 * aqui é apagado no afterEach.
 *
 * @covers-us US-SHEET-001
 * @covers-us US-SHEET-002
 * @covers-us US-SHEET-006
 * @covers-us US-SHEET-007
 * @see Modules\Spreadsheet\Http\Controllers\SpreadsheetController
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

    sgPacote(true);

    $this->sgBiz = (int) $this->seededTenant()->id;
    $this->sgAlheio = (int) $this->seededSupportClientTenant()->id;
    $this->sgSheets = [];
    $this->sgPastas = [];
    $this->sgUsers = [];
    $this->sgRoles = [];
});

afterEach(function () {
    app()->forgetInstance(ModuleUtil::class);
    $nomes = DB::table('sheet_spreadsheets')->whereIn('business_id', [$this->sgBiz, $this->sgAlheio])
        ->where('name', 'like', 'SG %')->pluck('id')->all();
    $sheets = array_values(array_unique(array_merge($this->sgSheets, $nomes)));
    if ($sheets) {
        DB::table('sheet_spreadsheet_shares')->whereIn('sheet_spreadsheet_id', $sheets)->delete();
        DB::table('sheet_spreadsheets')->whereIn('id', $sheets)->delete();
    }
    DB::table('categories')->whereIn('business_id', [$this->sgBiz, $this->sgAlheio])
        ->where('category_type', 'spreadsheet')->where('name', 'like', 'SG %')->delete();
    if ($this->sgPastas) {
        DB::table('categories')->whereIn('id', $this->sgPastas)->delete();
    }
    foreach ($this->sgUsers as $u) {
        $u->forceDelete();
    }
    foreach ($this->sgRoles as $r) {
        $r->delete();
    }
});

function sgPacote(bool $tem): void
{
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn($tem);
    app()->instance(ModuleUtil::class, $mu);
}

/** Usuário do negócio com um papel próprio e as permissões pedidas. */
function sgUser($test, int $biz, array $permissoes = ['access.spreadsheet', 'create.spreadsheet']): User
{
    $user = User::create([
        'business_id' => $biz,
        'first_name'  => 'SG',
        'surname'     => 'Seguranca',
        'username'    => 'sg_seg_'.$biz.'_'.uniqid(),
        'email'       => 'sg_seg_'.$biz.'_'.uniqid().'@test.local',
        'password'    => bcrypt('test12345'),
        'language'    => 'pt_BR',
    ]);
    $role = Role::create(['name' => 'sg-seg-'.uniqid().'#'.$biz, 'guard_name' => 'web', 'business_id' => $biz]);
    foreach ($permissoes as $p) {
        Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
    }
    $role->givePermissionTo($permissoes);
    $user->assignRole($role);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $test->sgUsers[] = $user;
    $test->sgRoles[] = $role;

    return $user;
}

function sgPlanilha($test, int $biz, int $criador, string $nome, ?int $pasta = null): int
{
    $id = (int) Spreadsheet::create([
        'business_id' => $biz,
        'name'        => $nome,
        'sheet_data'  => ['celula' => 'original'],
        'created_by'  => $criador,
        'folder_id'   => $pasta,
    ])->id;
    $test->sgSheets[] = $id;

    return $id;
}

function sgPasta($test, int $biz, int $criador, string $nome, string $tipo = 'spreadsheet'): int
{
    $id = (int) DB::table('categories')->insertGetId([
        'name' => $nome, 'business_id' => $biz, 'parent_id' => 0, 'created_by' => $criador,
        'category_type' => $tipo, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $test->sgPastas[] = $id;

    return $id;
}

function sgPastaDe(int $sheet): ?int
{
    $v = DB::table('sheet_spreadsheets')->where('id', $sheet)->value('folder_id');

    return $v === null ? null : (int) $v;
}

// ── 1.1 Pastas ────────────────────────────────────────────────────────────────────────────

it('UC-PLAN-13 · sem create.spreadsheet não crio pasta nem movo planilha', function () {
    $dono = sgUser($this, $this->sgBiz);
    $leitor = sgUser($this, $this->sgBiz, ['access.spreadsheet']);
    $pasta = sgPasta($this, $this->sgBiz, (int) $dono->id, 'SG pasta destino');
    $minha = sgPlanilha($this, $this->sgBiz, (int) $leitor->id, 'SG do leitor');
    $this->actingAs($leitor);

    $this->post('/spreadsheet/add-folder', ['name' => 'SG pasta do leitor'])->assertForbidden();
    $this->post('/spreadsheet/move-to-folder', ['spreadsheet_id' => $minha, 'move_to_folder' => $pasta])->assertForbidden();

    expect(DB::table('categories')->where('name', 'SG pasta do leitor')->exists())->toBeFalse();
    expect(sgPastaDe($minha))->toBeNull();
});

it('UC-PLAN-14 · sem o módulo no pacote não crio pasta nem movo planilha', function () {
    sgPacote(false);
    $eu = sgUser($this, $this->sgBiz);
    $pasta = sgPasta($this, $this->sgBiz, (int) $eu->id, 'SG pasta destino');
    $minha = sgPlanilha($this, $this->sgBiz, (int) $eu->id, 'SG minha');
    $this->actingAs($eu);

    $this->post('/spreadsheet/add-folder', ['name' => 'SG pasta sem pacote'])->assertForbidden();
    $this->post('/spreadsheet/move-to-folder', ['spreadsheet_id' => $minha, 'move_to_folder' => $pasta])->assertForbidden();

    expect(DB::table('categories')->where('name', 'SG pasta sem pacote')->exists())->toBeFalse();
    expect(sgPastaDe($minha))->toBeNull();
});

it('UC-PLAN-15 · [T0] não movo para pasta de outro negócio nem para categoria que não é de planilha', function () {
    $eu = sgUser($this, $this->sgBiz);
    $alheio = sgUser($this, $this->sgAlheio);
    $minhaPasta = sgPasta($this, $this->sgBiz, (int) $eu->id, 'SG minha pasta');
    $pastaAlheia = sgPasta($this, $this->sgAlheio, (int) $alheio->id, 'SG pasta alheia');
    $deProduto = sgPasta($this, $this->sgBiz, (int) $eu->id, 'SG categoria de produto', 'product');
    $minha = sgPlanilha($this, $this->sgBiz, (int) $eu->id, 'SG minha', $minhaPasta);
    $this->actingAs($eu);

    $this->post('/spreadsheet/move-to-folder', ['spreadsheet_id' => $minha, 'move_to_folder' => $pastaAlheia])
        ->assertSessionHasErrors('move_to_folder');
    $this->post('/spreadsheet/move-to-folder', ['spreadsheet_id' => $minha, 'move_to_folder' => $deProduto])
        ->assertSessionHasErrors('move_to_folder');

    expect(sgPastaDe($minha))->toBe($minhaPasta);
});

it('UC-PLAN-16 · mover para 0 tira da pasta ("Sem pasta") e volta para a lista', function () {
    $eu = sgUser($this, $this->sgBiz);
    $pasta = sgPasta($this, $this->sgBiz, (int) $eu->id, 'SG pasta');
    $minha = sgPlanilha($this, $this->sgBiz, (int) $eu->id, 'SG minha', $pasta);
    $this->actingAs($eu);

    $this->post('/spreadsheet/move-to-folder', ['spreadsheet_id' => $minha, 'move_to_folder' => 0])
        ->assertRedirect(url('/spreadsheet/sheets'));

    expect(sgPastaDe($minha))->toBeNull();

    // Controle positivo: para uma pasta minha, o id grava.
    $this->post('/spreadsheet/move-to-folder', ['spreadsheet_id' => $minha, 'move_to_folder' => $pasta])
        ->assertRedirect(url('/spreadsheet/sheets'));
    expect(sgPastaDe($minha))->toBe($pasta);
});

it('UC-PLAN-17 · [T0] não movo planilha de outro negócio nem a de colega', function () {
    $eu = sgUser($this, $this->sgBiz);
    $colega = sgUser($this, $this->sgBiz);
    $alheio = sgUser($this, $this->sgAlheio);
    $pasta = sgPasta($this, $this->sgBiz, (int) $eu->id, 'SG pasta');
    $doColega = sgPlanilha($this, $this->sgBiz, (int) $colega->id, 'SG do colega');
    $alheia = sgPlanilha($this, $this->sgAlheio, (int) $alheio->id, 'SG alheia');
    $this->actingAs($eu);

    $this->post('/spreadsheet/move-to-folder', ['spreadsheet_id' => $doColega, 'move_to_folder' => $pasta])->assertNotFound();
    // A de outro negócio nem passa da validação: o `exists` de `spreadsheet_id` é escopado ao negócio.
    $this->post('/spreadsheet/move-to-folder', ['spreadsheet_id' => $alheia, 'move_to_folder' => 0])
        ->assertSessionHasErrors('spreadsheet_id');

    expect(sgPastaDe($doColega))->toBeNull();
});

it('UC-PLAN-18 · [T0] não renomeio pasta de outro negócio', function () {
    $eu = sgUser($this, $this->sgBiz);
    $alheio = sgUser($this, $this->sgAlheio);
    $pastaAlheia = sgPasta($this, $this->sgAlheio, (int) $alheio->id, 'SG pasta alheia');
    $this->actingAs($eu);

    $this->post('/spreadsheet/add-folder', ['name' => 'SG renomeada', 'folder_id' => $pastaAlheia])
        ->assertSessionHasErrors('folder_id');

    expect(DB::table('categories')->where('id', $pastaAlheia)->value('name'))->toBe('SG pasta alheia');
});

it('UC-PLAN-24 · renomear muda só o nome da pasta, não cria outra e fica no histórico', function () {
    $eu = sgUser($this, $this->sgBiz);
    $leitor = sgUser($this, $this->sgBiz, ['access.spreadsheet']);
    $pasta = sgPasta($this, $this->sgBiz, (int) $eu->id, 'SG nome antigo');
    $minha = sgPlanilha($this, $this->sgBiz, (int) $eu->id, 'SG minha', $pasta);
    $linha = fn () => collect((array) DB::table('categories')->where('id', $pasta)->first())->except(['name', 'updated_at'])->all();
    $antes = $linha();
    $total = DB::table('categories')->where('business_id', $this->sgBiz)->count();

    // Quem só lê é recusado na rota, não só no botão.
    $this->actingAs($leitor);
    $this->post('/spreadsheet/add-folder', ['name' => 'SG do leitor', 'folder_id' => $pasta])->assertForbidden();
    expect(DB::table('categories')->where('id', $pasta)->value('name'))->toBe('SG nome antigo');

    $this->actingAs($eu);
    $this->post('/spreadsheet/add-folder', ['name' => 'SG nome novo', 'folder_id' => $pasta])
        ->assertRedirect(url('/spreadsheet/sheets'));

    expect(DB::table('categories')->where('id', $pasta)->value('name'))->toBe('SG nome novo');
    expect($linha())->toBe($antes);
    expect(DB::table('categories')->where('business_id', $this->sgBiz)->count())->toBe($total);
    expect(sgPastaDe($minha))->toBe($pasta);

    $logs = DB::table('activity_log')->where('subject_type', App\Category::class)->where('subject_id', $pasta)->where('description', 'updated')->get();
    expect($logs)->toHaveCount(1);
    expect((int) $logs[0]->causer_id)->toBe((int) $eu->id);
    $props = json_decode((string) $logs[0]->properties, true);
    expect($props['old']['name'] ?? null)->toBe('SG nome antigo');
    expect($props['attributes']['name'] ?? null)->toBe('SG nome novo');
});

it('UC-PLED-08 · [T0] planilha nova não entra em pasta de outro negócio', function () {
    $eu = sgUser($this, $this->sgBiz);
    $alheio = sgUser($this, $this->sgAlheio);
    $pastaAlheia = sgPasta($this, $this->sgAlheio, (int) $alheio->id, 'SG pasta alheia');
    $minhaPasta = sgPasta($this, $this->sgBiz, (int) $eu->id, 'SG minha pasta');
    $this->actingAs($eu);

    $this->post('/spreadsheet/sheets', ['name' => 'SG nova alheia', 'sheet_data' => '[]', 'folder_id' => $pastaAlheia])
        ->assertSessionHasErrors('folder_id');
    expect(DB::table('sheet_spreadsheets')->where('name', 'SG nova alheia')->exists())->toBeFalse();

    // Controle positivo: na minha pasta, a planilha nasce lá.
    $this->post('/spreadsheet/sheets', ['name' => 'SG nova minha', 'sheet_data' => '[]', 'folder_id' => $minhaPasta])
        ->assertRedirect(url('/spreadsheet/sheets'));
    expect((int) DB::table('sheet_spreadsheets')->where('name', 'SG nova minha')->value('folder_id'))->toBe($minhaPasta);
});

// ── 1.2 Pacote ────────────────────────────────────────────────────────────────────────────

it('UC-PLED-09 · sem o módulo no pacote não abro, não gravo e não excluo planilha, mesmo a minha', function () {
    sgPacote(false);
    $eu = sgUser($this, $this->sgBiz);
    $minha = sgPlanilha($this, $this->sgBiz, (int) $eu->id, 'SG minha');
    $this->actingAs($eu);

    $this->get('/spreadsheet/sheets/'.$minha)->assertForbidden();
    $this->put('/spreadsheet/sheets/'.$minha, ['name' => 'SG sobrescrita', 'sheet_data' => ['x' => 1]])->assertForbidden();
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->delete('/spreadsheet/sheets/'.$minha)->assertForbidden();

    expect(DB::table('sheet_spreadsheets')->where('id', $minha)->value('name'))->toBe('SG minha');
});

it('UC-PLED-10 · com o módulo no pacote a minha abre, grava e exclui; /edit não existe', function () {
    $eu = sgUser($this, $this->sgBiz);
    $minha = sgPlanilha($this, $this->sgBiz, (int) $eu->id, 'SG minha');
    $this->actingAs($eu);

    $this->get('/spreadsheet/sheets/'.$minha)->assertOk();
    // A rota `edit` está fora do resource; o método morto (Blade inexistente) saiu do controller.
    $this->get('/spreadsheet/sheets/'.$minha.'/edit')->assertNotFound();
    $this->put('/spreadsheet/sheets/'.$minha, ['name' => 'SG gravada', 'sheet_data' => ['x' => 1]]);
    expect(DB::table('sheet_spreadsheets')->where('id', $minha)->value('name'))->toBe('SG gravada');

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->delete('/spreadsheet/sheets/'.$minha)->assertOk();
    expect(DB::table('sheet_spreadsheets')->where('id', $minha)->exists())->toBeFalse();
});

// ── 1.3 Requests ──────────────────────────────────────────────────────────────────────────

it('UC-PLED-11 · planilha acima de 1 MB não grava, nem nova nem existente', function () {
    $eu = sgUser($this, $this->sgBiz);
    $minha = sgPlanilha($this, $this->sgBiz, (int) $eu->id, 'SG minha');
    $this->actingAs($eu);
    $grande = json_encode([str_repeat('a', 1048576)]);

    $this->put('/spreadsheet/sheets/'.$minha, ['name' => 'SG gigante', 'sheet_data' => $grande])->assertSessionHasErrors('sheet_data');
    $this->put('/spreadsheet/sheets/'.$minha, ['name' => 'SG gigante', 'sheet_data' => [str_repeat('a', 1048576)]])->assertSessionHasErrors('sheet_data');
    $this->post('/spreadsheet/sheets', ['name' => 'SG nova gigante', 'sheet_data' => $grande])->assertSessionHasErrors('sheet_data');

    expect(DB::table('sheet_spreadsheets')->where('id', $minha)->value('name'))->toBe('SG minha');
    expect(DB::table('sheet_spreadsheets')->where('name', 'SG nova gigante')->exists())->toBeFalse();

    // Controle positivo: abaixo do limite, no formato da tela (string JSON), grava.
    $this->put('/spreadsheet/sheets/'.$minha, ['name' => 'SG gravada', 'sheet_data' => json_encode([['celula' => 'ok']])]);
    expect(DB::table('sheet_spreadsheets')->where('id', $minha)->value('name'))->toBe('SG gravada');
});

it('UC-PLAN-19 · o compartilhamento valida os campos que a tela manda (sheet_id, share)', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $dono = sgUser($this, $this->sgBiz);
    $colega = sgUser($this, $this->sgBiz);
    $sheet = sgPlanilha($this, $this->sgBiz, (int) $dono->id, 'SG do dono');
    $this->actingAs($dono);
    $xhr = fn () => $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);

    $xhr()->post('/spreadsheet/post-share-sheet', ['share' => ['user' => [(int) $colega->id]]])
        ->assertStatus(422)->assertJsonValidationErrors('sheet_id');
    $xhr()->post('/spreadsheet/post-share-sheet', ['sheet_id' => $sheet, 'share' => ['user' => 'todos']])
        ->assertStatus(422)->assertJsonValidationErrors('share.user');
    $xhr()->post('/spreadsheet/post-share-sheet', ['sheet_id' => $sheet, 'share' => ['user' => range(1, 101)]])
        ->assertStatus(422)->assertJsonValidationErrors('share.user');
    expect(DB::table('sheet_spreadsheet_shares')->where('sheet_spreadsheet_id', $sheet)->count())->toBe(0);

    // Controle positivo: o formato da tela passa e grava.
    $xhr()->post('/spreadsheet/post-share-sheet', ['sheet_id' => $sheet, 'share' => ['user' => [(int) $colega->id], 'role' => [], 'todo' => []]])
        ->assertOk();
    expect(DB::table('sheet_spreadsheet_shares')->where('sheet_spreadsheet_id', $sheet)->pluck('shared_id')->map(fn ($v) => (int) $v)->all())
        ->toBe([(int) $colega->id]);
});

// ── 1.4 Global scope ──────────────────────────────────────────────────────────────────────

it('UC-PLAN-20 · [T0] com sessão, consulta sem filtro não acha planilha nem compartilhamento de outro negócio', function () {
    $eu = sgUser($this, $this->sgBiz);
    $alheio = sgUser($this, $this->sgAlheio);
    $minha = sgPlanilha($this, $this->sgBiz, (int) $eu->id, 'SG minha');
    $alheia = sgPlanilha($this, $this->sgAlheio, (int) $alheio->id, 'SG alheia');
    foreach ([$minha, $alheia] as $s) {
        DB::table('sheet_spreadsheet_shares')->insert([
            'sheet_spreadsheet_id' => $s, 'shared_with' => 'user', 'shared_id' => (int) $eu->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    $this->actingAs($eu);
    session(['user.business_id' => $this->sgBiz, 'user.id' => (int) $eu->id]);

    // Sem `where('business_id')` à mão: o scope do Model filtra.
    expect(Spreadsheet::find($alheia))->toBeNull();
    expect(Spreadsheet::find($minha))->not->toBeNull();
    $shares = \Modules\Spreadsheet\Entities\SpreadsheetShare::where('shared_with', 'user')
        ->where('shared_id', (int) $eu->id)->pluck('sheet_spreadsheet_id')->map(fn ($v) => (int) $v)->all();
    expect($shares)->toBe([$minha]);

    // Consumidor do Essentials (diálogo "Docs compartilhados" da tarefa) segue achando a minha.
    $linhas = (new \Modules\Spreadsheet\Http\Controllers\DataController())->getSharedSpreadsheetForGivenData([
        'business_id' => $this->sgBiz, 'shared_with' => 'user', 'shared_id' => (int) $eu->id,
    ]);
    expect(collect($linhas)->pluck('id')->map(fn ($v) => (int) $v)->all())->toBe([$minha]);

    // E pela rota a minha recebida continua abrindo.
    $this->get('/spreadsheet/sheets/'.$minha)->assertOk();
});

// ── 1.5 Vários papéis ─────────────────────────────────────────────────────────────────────

it('UC-PLAN-21 · com dois papéis, vejo e abro o compartilhado com cada um; com papel que não tenho, não', function () {
    $eu = sgUser($this, $this->sgBiz);
    $dono = sgUser($this, $this->sgBiz);
    $papel1 = $eu->roles()->first();
    $papel2 = Role::create(['name' => 'sg-seg-2-'.uniqid().'#'.$this->sgBiz, 'guard_name' => 'web', 'business_id' => $this->sgBiz]);
    $this->sgRoles[] = $papel2;
    $eu->assignRole($papel2);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    $pelo1 = sgPlanilha($this, $this->sgBiz, (int) $dono->id, 'SG pelo papel 1');
    $pelo2 = sgPlanilha($this, $this->sgBiz, (int) $dono->id, 'SG pelo papel 2');
    // Papel do mesmo negócio que eu NÃO tenho: o compartilhado com ele segue fora do meu alcance.
    $papelAlheio = Role::create(['name' => 'sg-seg-3-'.uniqid().'#'.$this->sgBiz, 'guard_name' => 'web', 'business_id' => $this->sgBiz]);
    $this->sgRoles[] = $papelAlheio;
    $outroPapel = sgPlanilha($this, $this->sgBiz, (int) $dono->id, 'SG papel que não tenho');
    foreach ([[$pelo1, $papel1->id], [$pelo2, $papel2->id], [$outroPapel, $papelAlheio->id]] as [$sheet, $papel]) {
        DB::table('sheet_spreadsheet_shares')->insert([
            'sheet_spreadsheet_id' => $sheet, 'shared_with' => 'role', 'shared_id' => (int) $papel,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    $this->actingAs($eu);

    // Antes só o primeiro papel (`roles()->first()`) contava: uma das duas sumia.
    $this->get('/spreadsheet/sheets/'.$pelo1)->assertOk();
    $this->get('/spreadsheet/sheets/'.$pelo2)->assertOk();
    $props = $this->withHeaders([
        'X-Inertia'                   => 'true',
        'X-Inertia-Version'           => (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Spreadsheet/Index',
        'X-Inertia-Partial-Data'      => 'planilhas',
    ])->get('/spreadsheet/sheets')->assertOk()->json('props');
    $ids = collect($props['planilhas'] ?? [])->pluck('id')->map(fn ($v) => (int) $v)->all();
    expect($ids)->toContain($pelo1)->toContain($pelo2)->not->toContain($outroPapel);
    $this->get('/spreadsheet/sheets/'.$outroPapel)->assertNotFound();
});
