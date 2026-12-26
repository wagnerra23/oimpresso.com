<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Essentials\Entities\EssentialsLeave;
use Modules\Essentials\Entities\ToDo;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Isolamento Tier 0 em operações EM LOTE (update/delete/count/join) de Todo e Leave.
 *
 * O vetor é o que o controller não protege: código que faz `ToDo::query()->update()`
 * ou `EssentialsLeave::query()->delete()` sem `where('business_id')` confia no
 * `ScopeByBusiness` (HasBusinessScope) do Model. Até 2026-12-22 este arquivo testava o
 * `where('business_id', 99)` que ele mesmo escrevia (tautologia) e gravava na empresa 1
 * real sem transação. Agora o teste NÃO escreve o filtro: a sessão é do tenant 98, o
 * alvo vazado seria o 99, e cada cenário prova também que o 98 FOI afetado (sem esse
 * controle, "não tocou no 99" passaria com o escopo bloqueando tudo).
 *
 * Fixtures por `DB::table`, para não dependerem do escopo que se mede.
 * ADR 0093 (Tier 0) · ADR 0358 (tenant 98 × adversário 99). NUNCA biz=4 nem biz=1.
 */
const XTL_BIZ = 98;
const XTL_BIZ_ALHEIO = 99;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL (lane essentials-pest).');
    }
    foreach (['essentials_to_dos', 'essentials_leaves'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode o migrate do Essentials.");
        }
    }
    $this->seededTenant();
    $this->seededSupportClientTenant();

    $user = User::where('business_id', XTL_BIZ)->first();
    $alheio = User::withoutGlobalScopes()->where('business_id', XTL_BIZ_ALHEIO)->first();
    if (! $user || ! $alheio) {
        $this->markTestSkipped('Sem user nos tenants 98/99 — o seed canônico não rodou.');
    }
    $this->xtlUser = $user;
    $this->xtlAlheio = $alheio;

    // Uma request real popula a sessão (SetSessionData) — é dela que o escopo lê a empresa.
    session()->flush();
    $this->actingAs($user);
    $this->get('/essentials/todo');
    if ((int) session('user.business_id') !== XTL_BIZ) {
        $this->markTestSkipped('A sessão não ficou no tenant 98 — o escopo não teria o que medir.');
    }
});

function xtlTarefa(int $biz, int $autor, string $tag): int
{
    return (int) DB::table('essentials_to_dos')->insertGetId([
        'business_id' => $biz, 'task' => $tag, 'task_id' => 'XTL-'.substr(md5(uniqid('', true)), 0, 10),
        'date' => now(), 'status' => 'new', 'priority' => 'low',
        'created_by' => $autor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function xtlLicenca(int $biz, int $userId, string $tag): int
{
    return (int) DB::table('essentials_leaves')->insertGetId([
        'business_id' => $biz, 'user_id' => $userId, 'ref_no' => 'XTL-'.substr(md5(uniqid('', true)), 0, 10),
        'start_date' => '2099-06-01', 'end_date' => '2099-06-02', 'reason' => $tag, 'status' => 'pending',
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('BULK UPDATE · update em lote pelo Model muda só a tarefa do 98', function () {
    $tag = 'XTL-bulk-update-'.uniqid();
    $minha = xtlTarefa(XTL_BIZ, (int) $this->xtlUser->id, $tag);
    $alheia = xtlTarefa(XTL_BIZ_ALHEIO, (int) $this->xtlAlheio->id, $tag);

    $afetadas = ToDo::where('task', $tag)->update(['priority' => 'urgent']);

    expect($afetadas)->toBe(1);
    expect(DB::table('essentials_to_dos')->where('id', $minha)->value('priority'))->toBe('urgent');
    expect(DB::table('essentials_to_dos')->where('id', $alheia)->value('priority'))->toBe('low');
});

it('BULK DELETE · delete em lote pelo Model apaga só a licença do 98', function () {
    $tag = 'XTL-bulk-delete-'.uniqid();
    $minha = xtlLicenca(XTL_BIZ, (int) $this->xtlUser->id, $tag);
    $alheia = xtlLicenca(XTL_BIZ_ALHEIO, (int) $this->xtlAlheio->id, $tag);

    $apagadas = EssentialsLeave::where('reason', $tag)->delete();

    expect($apagadas)->toBe(1);
    expect(DB::table('essentials_leaves')->where('id', $minha)->exists())->toBeFalse();
    expect(DB::table('essentials_leaves')->where('id', $alheia)->exists())->toBeTrue();
});

it('COUNT · count() pelo Model conta só o 98', function () {
    $tag = 'XTL-count-'.uniqid();
    xtlTarefa(XTL_BIZ, (int) $this->xtlUser->id, $tag);
    xtlTarefa(XTL_BIZ, (int) $this->xtlUser->id, $tag);
    xtlTarefa(XTL_BIZ_ALHEIO, (int) $this->xtlAlheio->id, $tag);

    expect(ToDo::where('task', $tag)->count())->toBe(2);
    expect(DB::table('essentials_to_dos')->where('task', $tag)->count())->toBe(3); // o 99 existe
});

it('JOIN · tarefa do 99 não entra no join com licença do 98 de mesmo id-alvo', function () {
    $tag = 'XTL-join-'.uniqid();
    $licenca98 = xtlLicenca(XTL_BIZ, (int) $this->xtlUser->id, $tag);
    $tarefa98 = xtlTarefa(XTL_BIZ, (int) $this->xtlUser->id, $tag);
    $tarefa99 = xtlTarefa(XTL_BIZ_ALHEIO, (int) $this->xtlAlheio->id, $tag);

    // O escopo do Model principal (ToDo) filtra o lado da tarefa; o join pela tag
    // junta as duas tarefas à licença do 98 — só a do 98 pode sair.
    $ids = ToDo::join('essentials_leaves as el', 'el.reason', '=', 'essentials_to_dos.task')
        ->where('el.id', $licenca98)
        ->pluck('essentials_to_dos.id')->all();

    expect($ids)->toBe([$tarefa98]);
    expect($ids)->not->toContain($tarefa99);
});
