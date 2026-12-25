<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Isolamento multi-tenant Tier 0 do módulo Essentials (ADR 0093, Garantia 4).
 * Nasceu como esqueleto (3 ->todo()) na auditoria RBAC de 2026-11-14; os 3 casos foram
 * ativados no lote 4 da auditoria de 2026-12-22, sobre Base de conhecimento (essentials_kb)
 * e Lembretes (essentials_reminders) — Todo e Licença já têm o par em MultiTenantTodoTest /
 * MultiTenantLeaveTest.
 *
 * Desenho do caso, para o filtro de EMPRESA ser o único que separa os dois registros:
 *   - sessão do tenant 98 (`seededTenant()`), alvo no 99 (`seededSupportClientTenant()`);
 *   - o registro do 99 tem como autor/dono o MEU user (o do 98) — senão o filtro por
 *     `created_by`/`user_id` do controller esconderia o vazamento de empresa;
 *   - todo caso tem controle positivo no 98: teste só com asserts negativos passa verde
 *     mesmo se a sessão der 403/404 em tudo.
 * Fixtures por `DB::table` (os Models usam `HasBusinessScope`, que é parte do que se mede).
 * Modelo: Modules/KB/Tests/Feature/CrossTenantIsolationTest.php. NUNCA biz=4 nem biz=1.
 */
const ETI_BIZ = 98;
const ETI_BIZ_ALHEIO = 99;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL (lane essentials-pest).');
    }
    foreach (['essentials_kb', 'essentials_kb_users', 'essentials_reminders'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode o migrate do Essentials.");
        }
    }
    $this->seededTenant();
    $this->seededSupportClientTenant();

    $user = User::where('business_id', ETI_BIZ)->first();
    if (! $user) {
        $this->markTestSkipped('Sem user em business_id=98 — o seed canônico não rodou.');
    }
    $role = Role::firstOrCreate(['name' => 'Admin#'.ETI_BIZ, 'guard_name' => 'web'], ['business_id' => ETI_BIZ]);
    if (! $user->hasRole($role->name)) {
        $user->assignRole($role->name);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->etiUser = $user;

    session()->flush();
    $this->actingAs($user);
});

function etiLivro(int $biz, int $autor, string $titulo): int
{
    return (int) DB::table('essentials_kb')->insertGetId([
        'business_id' => $biz, 'title' => $titulo, 'content' => '<p>eti</p>', 'status' => 'published',
        'kb_type' => 'knowledge_base', 'parent_id' => null, 'share_with' => 'public',
        'created_by' => $autor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function etiLembrete(int $biz, int $dono, string $nome): int
{
    return (int) DB::table('essentials_reminders')->insertGetId([
        'business_id' => $biz, 'user_id' => $dono, 'name' => $nome, 'date' => '2099-07-01',
        'time' => '09:00:00', 'repeat' => 'one_time', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function etiInertia($test, string $url, ?string $componente = null, ?string $partial = null)
{
    $manifest = public_path('build-inertia/manifest.json');
    $headers = [
        'X-Inertia' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
    ];
    if ($partial !== null) {
        $headers['X-Inertia-Partial-Data'] = $partial;
        $headers['X-Inertia-Partial-Component'] = $componente;
    }

    return $test->withHeaders($headers)->get($url);
}

it('Essentials · listagem da empresa 98 não traz registro da 99 (com controle positivo)', function () {
    $eu = (int) $this->etiUser->id;
    $livro98 = etiLivro(ETI_BIZ, $eu, 'ETI livro 98 '.uniqid());
    $livro99 = etiLivro(ETI_BIZ_ALHEIO, $eu, 'ETI livro 99 '.uniqid());
    $lembrete98 = etiLembrete(ETI_BIZ, $eu, 'ETI lembrete 98 '.uniqid());
    $lembrete99 = etiLembrete(ETI_BIZ_ALHEIO, $eu, 'ETI lembrete 99 '.uniqid());

    // As duas listas são Inertia::defer: sem o partial viriam vazias e o "não traz"
    // passaria por ausência de dado.
    $livros = etiInertia($this, '/essentials/knowledge-base', 'Essentials/Knowledge/Index', 'books')
        ->assertStatus(200)->json('props.books') ?? [];
    $ids = collect($livros)->pluck('id')->all();
    expect($ids)->toContain($livro98);
    expect($ids)->not->toContain($livro99);

    $lembretes = etiInertia($this, '/essentials/reminder', 'Essentials/Reminders/Index', 'reminders')
        ->assertStatus(200)->json('props.reminders') ?? [];
    $ids = collect($lembretes)->pluck('id')->all();
    expect($ids)->toContain($lembrete98);
    expect($ids)->not->toContain($lembrete99);
});

it('Essentials · leitura por id de registro da 99 com sessão da 98 dá 404 (com controle positivo)', function () {
    $eu = (int) $this->etiUser->id;
    $livro98 = etiLivro(ETI_BIZ, $eu, 'ETI ler 98 '.uniqid());
    $livro99 = etiLivro(ETI_BIZ_ALHEIO, $eu, 'ETI ler 99 '.uniqid());

    etiInertia($this, "/essentials/knowledge-base/{$livro98}")->assertStatus(200)
        ->assertJsonPath('component', 'Essentials/Knowledge/Show');
    etiInertia($this, "/essentials/knowledge-base/{$livro98}/edit")->assertStatus(200);

    expect(etiInertia($this, "/essentials/knowledge-base/{$livro99}")->status())->toBe(404);
    expect(etiInertia($this, "/essentials/knowledge-base/{$livro99}/edit")->status())->toBe(404);
});

it('Essentials · escrita com id da 99 vindo do request não altera nada na 99 (com controle positivo)', function () {
    $eu = (int) $this->etiUser->id;
    $livro98 = etiLivro(ETI_BIZ, $eu, 'ETI livro antes');
    $livro99 = etiLivro(ETI_BIZ_ALHEIO, $eu, 'ETI livro antes');
    $lembrete98 = etiLembrete(ETI_BIZ, $eu, 'ETI lembrete antes');
    $lembrete99 = etiLembrete(ETI_BIZ_ALHEIO, $eu, 'ETI lembrete antes');

    $livro = ['title' => 'ETI INVADIDO', 'content' => '<p>x</p>', 'share_with' => 'public'];
    $this->put("/essentials/knowledge-base/{$livro98}", $livro)->assertSessionHasNoErrors()->assertRedirect();
    expect(DB::table('essentials_kb')->where('id', $livro98)->value('title'))->toBe('ETI INVADIDO');
    expect($this->put("/essentials/knowledge-base/{$livro99}", $livro)->status())->toBe(404);
    expect(DB::table('essentials_kb')->where('id', $livro99)->value('title'))->toBe('ETI livro antes');

    $lembrete = ['name' => 'ETI INVADIDO', 'date' => '2099-07-02', 'time' => '10:00', 'repeat' => 'every_day'];
    $this->put("/essentials/reminder/{$lembrete98}", $lembrete)->assertSessionHasNoErrors();
    expect(DB::table('essentials_reminders')->where('id', $lembrete98)->value('name'))->toBe('ETI INVADIDO');
    $this->put("/essentials/reminder/{$lembrete99}", $lembrete);
    $intacto = DB::table('essentials_reminders')->where('id', $lembrete99)->first();
    expect($intacto->name)->toBe('ETI lembrete antes');
    expect($intacto->repeat)->toBe('one_time');
});
