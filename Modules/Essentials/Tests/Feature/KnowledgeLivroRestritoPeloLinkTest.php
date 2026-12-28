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
 * B2 da auditoria do Essentials (2026-12-22, decisão [W]: "Sim, barrar"): o livro restrito
 * da Base de conhecimento barra também quem chega pelo link.
 *
 * Antes, a lista (`index`) escondia o livro restrito, mas `show`, `edit`, `update`,
 * `destroy` e `create?parent=` abriam qualquer nó da empresa por id. Agora todos seguem a
 * regra da lista, aplicada ao livro de topo: público, ou criado por mim, ou eu na lista.
 * O administrador da empresa também abre.
 *
 * Tier 0 (ADR 0093 + ADR 0358): empresa fictícia 98; o livro de fora vem da 99. Três
 * usuários comuns da 98 (o autor, um colega na lista de acesso e um colega fora dela), sem
 * papel de administrador, e um administrador fora da lista. NUNCA biz=4.
 */
const EKLR_BIZ = 98;
const EKLR_BIZ_FORA = 99;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL.');
    }
    foreach (['essentials_kb', 'essentials_kb_users'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode o migrate do Essentials.");
        }
    }
    $autor = User::where('business_id', EKLR_BIZ)->first();
    $fora = User::where('business_id', EKLR_BIZ_FORA)->first();
    if (! $autor || ! $fora) {
        $this->markTestSkipped('Sem usuário nas empresas 98 e 99 — o seed canônico não rodou.');
    }
    $role = Role::firstOrCreate(['name' => 'Admin#'.EKLR_BIZ, 'guard_name' => 'web'], ['business_id' => EKLR_BIZ]);

    $this->autor = $autor;
    $this->naLista = eklrUsuario('lista');
    $this->foraDaLista = eklrUsuario('fora');
    $this->administrador = eklrUsuario('admin');
    $this->administrador->assignRole($role);
    $autor->syncRoles([]); // dentro da transação: o autor passa por ser autor, não pelo papel
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    // Livro restrito do autor, com o colega "na lista"; seção e artigo dentro dele.
    $this->livro = eklrNo(EKLR_BIZ, (int) $autor->id, 'knowledge_base', null, 'only_with');
    $this->secao = eklrNo(EKLR_BIZ, (int) $autor->id, 'section', $this->livro);
    $this->artigo = eklrNo(EKLR_BIZ, (int) $autor->id, 'article', $this->secao);
    DB::table('essentials_kb_users')->insert(['kb_id' => $this->livro, 'user_id' => (int) $this->naLista->id]);

    // Livro de outra empresa, criado lá.
    $this->livroFora = eklrNo(EKLR_BIZ_FORA, (int) $fora->id, 'knowledge_base', null, 'public');

    session()->flush();
});

function eklrUsuario(string $sufixo): User
{
    $id = (int) DB::table('users')->insertGetId([
        'first_name' => 'EKLR '.$sufixo, 'username' => 'eklr_'.$sufixo.'_'.uniqid(), 'password' => bcrypt('x'),
        'business_id' => EKLR_BIZ, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return User::findOrFail($id);
}

function eklrNo(int $biz, int $autor, string $tipo, ?int $pai, ?string $shareWith = null): int
{
    return (int) DB::table('essentials_kb')->insertGetId([
        'business_id' => $biz, 'title' => 'EKLR '.$tipo.' '.uniqid(), 'content' => '<p>conteúdo</p>',
        'status' => 'published', 'kb_type' => $tipo, 'parent_id' => $pai,
        'share_with' => $shareWith, 'created_by' => $autor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function eklrGet($test, string $url)
{
    try {
        $versao = (string) (new \App\Http\Middleware\HandleInertiaRequests)->version(request());
    } catch (\Throwable $e) {
        $versao = '';
    }

    return $test->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao])->get($url);
}

it('UC-EKBS-04 · autor, colega da lista e administrador abrem livro, seção e artigo restritos pelo link', function () {
    foreach ([$this->autor, $this->naLista, $this->administrador] as $u) {
        session()->flush();
        $this->actingAs($u);
        foreach ([$this->livro, $this->secao, $this->artigo] as $no) {
            eklrGet($this, "/essentials/knowledge-base/{$no}")->assertStatus(200)
                ->assertJsonPath('props.book.id', $this->livro);
            eklrGet($this, "/essentials/knowledge-base/{$no}/edit")->assertStatus(200);
        }
    }
});

it('UC-EKBS-04 · [T0] sem acesso, o link do livro, da seção e do artigo restritos é barrado', function () {
    $this->actingAs($this->foraDaLista);

    foreach ([$this->livro, $this->secao, $this->artigo] as $no) {
        eklrGet($this, "/essentials/knowledge-base/{$no}")->assertStatus(403);
    }
});

it('UC-EKBE-03 · [T0] sem acesso, editar, salvar e apagar pelo link são barrados e nada muda', function () {
    $this->actingAs($this->foraDaLista);
    $tituloAntes = DB::table('essentials_kb')->where('id', $this->artigo)->value('title');

    foreach ([$this->livro, $this->secao, $this->artigo] as $no) {
        eklrGet($this, "/essentials/knowledge-base/{$no}/edit")->assertStatus(403);
    }
    $this->put("/essentials/knowledge-base/{$this->artigo}", ['title' => 'EKLR invasor'])->assertStatus(403);
    $this->delete("/essentials/knowledge-base/{$this->secao}")->assertStatus(403);

    expect(DB::table('essentials_kb')->where('id', $this->artigo)->value('title'))->toBe($tituloAntes);
    expect(DB::table('essentials_kb')->whereIn('id', [$this->livro, $this->secao, $this->artigo])->count())->toBe(3);

    // Quem só está na lista lê, mas não apaga o que não escreveu.
    session()->flush();
    $this->actingAs($this->naLista);
    $this->delete("/essentials/knowledge-base/{$this->secao}")->assertStatus(403);
    expect(DB::table('essentials_kb')->where('id', $this->secao)->exists())->toBeTrue();

    // Controle: o administrador apaga o artigo e o autor apaga a seção.
    session()->flush();
    $this->actingAs($this->administrador);
    $this->delete("/essentials/knowledge-base/{$this->artigo}")->assertRedirect();
    expect(DB::table('essentials_kb')->where('id', $this->artigo)->exists())->toBeFalse();
    session()->flush();
    $this->actingAs($this->autor);
    $this->delete("/essentials/knowledge-base/{$this->secao}")->assertRedirect();
    expect(DB::table('essentials_kb')->where('id', $this->secao)->exists())->toBeFalse();
});

it('UC-EKBC-03 · [T0] sem acesso, criar item dentro do livro restrito é barrado', function () {
    $this->actingAs($this->foraDaLista);
    $titulo = 'EKLR filho '.uniqid();

    eklrGet($this, "/essentials/knowledge-base/create?parent={$this->secao}")->assertStatus(403);
    $this->post('/essentials/knowledge-base', ['title' => $titulo, 'parent_id' => $this->livro])->assertStatus(403);
    expect(DB::table('essentials_kb')->where('title', $titulo)->exists())->toBeFalse();

    // Controle: quem está na lista cria a seção.
    session()->flush();
    $this->actingAs($this->naLista);
    $this->post('/essentials/knowledge-base', ['title' => $titulo, 'parent_id' => $this->livro])->assertRedirect();
    expect(DB::table('essentials_kb')->where('title', $titulo)->value('kb_type'))->toBe('section');
});

it('UC-EKBE-03 · [T0] livro de outra empresa não abre, não edita e não apaga', function () {
    $this->actingAs($this->autor);

    eklrGet($this, "/essentials/knowledge-base/{$this->livroFora}")->assertStatus(404);
    eklrGet($this, "/essentials/knowledge-base/{$this->livroFora}/edit")->assertStatus(404);
    $this->put("/essentials/knowledge-base/{$this->livroFora}", ['title' => 'EKLR invasor'])->assertStatus(404);
    $this->delete("/essentials/knowledge-base/{$this->livroFora}")->assertStatus(404);

    expect(DB::table('essentials_kb')->where('id', $this->livroFora)->exists())->toBeTrue();
});

it('UC-EKBS-05 · o livro público continua abrindo para quem não está em lista nenhuma', function () {
    $publico = eklrNo(EKLR_BIZ, (int) $this->autor->id, 'knowledge_base', null, 'public');
    $secao = eklrNo(EKLR_BIZ, (int) $this->autor->id, 'section', $publico);
    $artigo = eklrNo(EKLR_BIZ, (int) $this->autor->id, 'article', $secao);
    $this->actingAs($this->foraDaLista);

    foreach ([$publico, $secao, $artigo] as $no) {
        eklrGet($this, "/essentials/knowledge-base/{$no}")->assertStatus(200)
            ->assertJsonPath('props.book.id', $publico);
    }
});
