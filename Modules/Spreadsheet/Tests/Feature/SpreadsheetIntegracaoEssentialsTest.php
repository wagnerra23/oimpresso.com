<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Spreadsheet\Http\Controllers\DataController;

uses(Tests\TestCase::class);

/**
 * Os dois ganchos que outros módulos chamam no DataController do Spreadsheet.
 *
 * 1. `getSharedSpreadsheetForGivenData` — o diálogo "Docs compartilhados" da tarefa
 *    (Essentials `ToDoController::viewSharedDocs`) lê `id`, `name` e `url` de cada linha.
 *    Até 2026-12-22 o gancho devolvia só `sheet_name`/`sheet_id`: o diálogo mostrava "—" e
 *    nenhum link. `sheet_name`/`sheet_id` continuam (Blade antiga da tarefa).
 * 2. `parse_notification` — a central de avisos (web e app mobile) monta a mensagem da
 *    planilha compartilhada. Até 2026-12-22 fazia `Spreadsheet::find` sem `business_id`.
 *
 * Tenant 98 × 99 (ADR 0358). MySQL-only. Tudo o que é criado aqui é apagado no afterEach.
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS exige MySQL (ADR 0358).');
    }
    if (! Schema::hasTable('sheet_spreadsheets') || ! Schema::hasTable('sheet_spreadsheet_shares')) {
        $this->markTestSkipped('Tabelas do Modules/Spreadsheet ausentes — rode migrate primeiro.');
    }

    $this->biz = (int) $this->seededTenant()->id;
    $this->alheio = (int) $this->seededSupportClientTenant()->id;
    $this->sheets = [];
    $this->users = [];
    // id de tarefa fictício: o gancho só cruza shared_with/shared_id, não lê essentials_to_dos.
    $this->todoId = 900000 + random_int(1, 99999);
});

afterEach(function () {
    if ($this->sheets) {
        DB::table('sheet_spreadsheet_shares')->whereIn('sheet_spreadsheet_id', $this->sheets)->delete();
        DB::table('sheet_spreadsheets')->whereIn('id', $this->sheets)->delete();
    }
    foreach ($this->users as $u) {
        $u->forceDelete();
    }
});

function integUser($test, int $biz): User
{
    $user = User::create([
        'business_id' => $biz,
        'first_name'  => 'INT',
        'surname'     => 'Planilha',
        'username'    => 'int_sheet_'.$biz.'_'.uniqid(),
        'email'       => 'int_sheet_'.$biz.'_'.uniqid().'@test.local',
        'password'    => bcrypt('test12345'),
        'language'    => 'pt_BR',
    ]);
    $test->users[] = $user;

    return $user;
}

function integSheet($test, int $biz, int $createdBy, string $name, ?int $todoId = null): int
{
    $id = (int) DB::table('sheet_spreadsheets')->insertGetId([
        'business_id' => $biz,
        'name'        => $name,
        'sheet_data'  => '[]',
        'created_by'  => $createdBy,
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);
    $test->sheets[] = $id;
    if ($todoId !== null) {
        DB::table('sheet_spreadsheet_shares')->insert([
            'sheet_spreadsheet_id' => $id,
            'shared_with'          => 'todo',
            'shared_id'            => $todoId,
            'created_at'           => now(),
            'updated_at'           => now(),
        ]);
    }

    return $id;
}

it('devolve id, name e url que o diálogo da tarefa lê — e só da empresa pedida', function () {
    $dono = integUser($this, $this->biz);
    $donoAlheio = integUser($this, $this->alheio);
    $minha = integSheet($this, $this->biz, $dono->id, 'INT planilha da tarefa', $this->todoId);
    integSheet($this, $this->alheio, $donoAlheio->id, 'INT planilha de outra empresa', $this->todoId);

    $linhas = (new DataController())->getSharedSpreadsheetForGivenData([
        'business_id' => $this->biz,
        'shared_with' => 'todo',
        'shared_id'   => $this->todoId,
    ]);

    expect($linhas)->toHaveCount(1);
    $linha = $linhas->first();

    // O que ToDoController::viewSharedDocs lê ($sheet->id / ->name / ->url).
    expect($linha->id)->toBe($minha);
    expect($linha->name)->toBe('INT planilha da tarefa');
    expect($linha->url)->toBe(action([\Modules\Spreadsheet\Http\Controllers\SpreadsheetController::class, 'show'], [$minha]));
    // O que a Blade antiga da tarefa lê.
    expect($linha->sheet_name)->toBe('INT planilha da tarefa');
    expect((int) $linha->sheet_id)->toBe($minha);
});

it('parse_notification monta a mensagem para planilha da empresa de quem recebeu', function () {
    $dono = integUser($this, $this->biz);
    $destino = integUser($this, $this->biz);
    $sheet = integSheet($this, $this->biz, $dono->id, 'INT aviso da casa');

    $aviso = (object) [
        'type'       => 'Modules\Spreadsheet\Notifications\SpreadsheetShared',
        'data'       => ['sheet_id' => $sheet],
        'notifiable' => $destino,
        'read_at'    => null,
        'created_at' => now(),
    ];

    $dados = (new DataController())->parse_notification($aviso);

    expect($dados)->toHaveKey('link');
    expect($dados['link'])->toBe(action([\Modules\Spreadsheet\Http\Controllers\SpreadsheetController::class, 'show'], [$sheet]));
    expect($dados['msg'])->toContain('INT aviso da casa');
});

it('parse_notification não abre planilha de outra empresa pelo id do aviso', function () {
    $donoAlheio = integUser($this, $this->alheio);
    $destino = integUser($this, $this->biz);
    $alheia = integSheet($this, $this->alheio, $donoAlheio->id, 'INT planilha alheia');

    $aviso = (object) [
        'type'       => 'Modules\Spreadsheet\Notifications\SpreadsheetShared',
        'data'       => ['sheet_id' => $alheia],
        'notifiable' => $destino,
        'read_at'    => null,
        'created_at' => now(),
    ];

    expect((new DataController())->parse_notification($aviso))->toBe([]);
});
