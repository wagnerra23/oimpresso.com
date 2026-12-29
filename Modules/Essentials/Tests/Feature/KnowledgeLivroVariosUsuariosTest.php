<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Livro restrito liberado para VÁRIOS colegas de uma vez: cada um deles abre, não só o último.
 *
 * Origem: em 2026-12-29 o [W] liberou um livro para a Maiara e o Felipe e só um deles passou
 * (a outra recebeu 403 pelo link). O `KnowledgeLivroRestritoPeloLinkTest` prova a barreira,
 * mas grava a lista de acesso direto na tabela, com um colega só. Aqui a lista sai da tela,
 * como o usuário faz: criar o livro marcando três colegas, abrir a edição, salvar sem mexer
 * e salvar tirando um. Cada colega marcado abre livro, seção e artigo; quem saiu da lista e
 * quem nunca esteve nela recebem 403.
 *
 * Tier 0 (ADR 0093 + ADR 0358): empresa fictícia 98, colega de fora da lista também da 98,
 * usuário da 99 para a validação da lista. Nenhum usuário tem papel de administrador, para
 * que o acesso venha só da lista. NUNCA biz=4.
 */
const EKVU_BIZ = 98;
const EKVU_BIZ_FORA = 99;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL.');
    }
    foreach (['essentials_kb', 'essentials_kb_users'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode o migrate do Essentials.");
        }
    }
    $autor = User::where('business_id', EKVU_BIZ)->first();
    $daOutra = User::where('business_id', EKVU_BIZ_FORA)->first();
    if (! $autor || ! $daOutra) {
        $this->markTestSkipped('Sem usuário nas empresas 98 e 99 — o seed canônico não rodou.');
    }
    $autor->syncRoles([]); // dentro da transação: o autor passa por ser autor, não pelo papel
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->autor = $autor;
    $this->daOutra = $daOutra;
    $this->colegas = [ekvuUsuario('a'), ekvuUsuario('b'), ekvuUsuario('c')];
    $this->foraDaLista = ekvuUsuario('fora');

    session()->flush();
});

function ekvuUsuario(string $sufixo): User
{
    $id = (int) DB::table('users')->insertGetId([
        'first_name' => 'EKVU '.$sufixo, 'username' => 'ekvu_'.$sufixo.'_'.uniqid(), 'password' => bcrypt('x'),
        'business_id' => EKVU_BIZ, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return User::findOrFail($id);
}

function ekvuGet($test, string $url)
{
    try {
        $versao = (string) (new \App\Http\Middleware\HandleInertiaRequests)->version(request());
    } catch (\Throwable $e) {
        $versao = '';
    }

    return $test->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao])->get($url);
}

/** Ids de quem está na lista de acesso do livro, ordenados. */
function ekvuLista(int $livro): array
{
    return DB::table('essentials_kb_users')->where('kb_id', $livro)->orderBy('user_id')
        ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
}

/** O autor cria, pela rota, o livro restrito com a lista dada e uma seção e um artigo dentro. */
function ekvuCriarLivro($test, array $userIds): array
{
    $titulo = 'EKVU livro '.uniqid();
    $test->actingAs($test->autor);
    $test->post('/essentials/knowledge-base', [
        'title' => $titulo, 'share_with' => 'only_with', 'user_ids' => $userIds,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $livro = (int) DB::table('essentials_kb')->where('business_id', EKVU_BIZ)->where('title', $titulo)->value('id');
    expect($livro)->toBeGreaterThan(0);

    $test->post('/essentials/knowledge-base', ['title' => $titulo.' seção', 'parent_id' => $livro])->assertRedirect();
    $secao = (int) DB::table('essentials_kb')->where('parent_id', $livro)->value('id');
    $test->post('/essentials/knowledge-base', ['title' => $titulo.' artigo', 'parent_id' => $secao])->assertRedirect();
    $artigo = (int) DB::table('essentials_kb')->where('parent_id', $secao)->value('id');
    expect($secao)->toBeGreaterThan(0);
    expect($artigo)->toBeGreaterThan(0);

    return [$livro, $secao, $artigo];
}

/** O usuário abre (ou não) livro, seção e artigo pelo link. */
function ekvuAbre($test, User $u, array $nos, int $status): void
{
    session()->flush();
    $test->actingAs($u);
    foreach ($nos as $no) {
        $r = ekvuGet($test, "/essentials/knowledge-base/{$no}")->assertStatus($status);
        if ($status === 200) {
            $r->assertJsonPath('props.book.id', $nos[0]);
        }
    }
}

it('UC-EKBC-04 · livro restrito criado com três colegas marcados abre para cada um deles, não só para o último', function () {
    $ids = array_map(fn (User $u) => (int) $u->id, $this->colegas);
    $nos = ekvuCriarLivro($this, $ids);

    $esperado = $ids;
    sort($esperado);
    expect(ekvuLista($nos[0]))->toBe($esperado);

    foreach ($this->colegas as $colega) {
        ekvuAbre($this, $colega, $nos, 200);
    }
    ekvuAbre($this, $this->foraDaLista, $nos, 403);
});

it('UC-EKBE-04 · abrir a edição e salvar sem mexer mantém todos os colegas; tirar um barra só ele', function () {
    $ids = array_map(fn (User $u) => (int) $u->id, $this->colegas);
    $nos = ekvuCriarLivro($this, $ids);
    [$a, $b, $c] = $this->colegas;

    // A edição abre com os três marcados.
    session()->flush();
    $this->actingAs($this->autor);
    $kb = ekvuGet($this, "/essentials/knowledge-base/{$nos[0]}/edit")->assertStatus(200)->json('props.kb');
    $marcados = array_map('intval', $kb['assigned_user_ids']);
    sort($marcados);
    $esperado = $ids;
    sort($esperado);
    expect($marcados)->toBe($esperado);

    // Salvar o formulário como veio (o que o Edit.tsx manda) não perde ninguém.
    $this->put("/essentials/knowledge-base/{$nos[0]}", [
        'title' => $kb['title'], 'content' => $kb['content'], 'share_with' => $kb['share_with'],
        'user_ids' => $kb['assigned_user_ids'],
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect(ekvuLista($nos[0]))->toBe($esperado);
    foreach ($this->colegas as $colega) {
        ekvuAbre($this, $colega, $nos, 200);
    }

    // Tirar o B da lista barra só o B.
    session()->flush();
    $this->actingAs($this->autor);
    $this->put("/essentials/knowledge-base/{$nos[0]}", [
        'title' => $kb['title'], 'content' => $kb['content'], 'share_with' => 'only_with',
        'user_ids' => [(int) $a->id, (int) $c->id],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $restantes = [(int) $a->id, (int) $c->id];
    sort($restantes);
    expect(ekvuLista($nos[0]))->toBe($restantes);
    ekvuAbre($this, $a, $nos, 200);
    ekvuAbre($this, $c, $nos, 200);
    ekvuAbre($this, $b, $nos, 403);
    ekvuAbre($this, $this->foraDaLista, $nos, 403);
});

it('UC-EKBE-04 · [T0] marcar junto um usuário de outra empresa recusa o pedido inteiro e a lista não muda', function () {
    $ids = array_map(fn (User $u) => (int) $u->id, $this->colegas);
    $nos = ekvuCriarLivro($this, $ids);
    $antes = ekvuLista($nos[0]);

    session()->flush();
    $this->actingAs($this->autor);
    $this->put("/essentials/knowledge-base/{$nos[0]}", [
        'title' => 'EKVU livro alterado', 'share_with' => 'only_with',
        'user_ids' => [(int) $this->colegas[0]->id, (int) $this->daOutra->id],
    ])->assertSessionHasErrors('user_ids.1');

    expect(ekvuLista($nos[0]))->toBe($antes);
    expect(DB::table('essentials_kb')->where('id', $nos[0])->value('title'))->not->toBe('EKVU livro alterado');
});
