<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Lote 2.2 da auditoria do Essentials (2026-12-22, itens D12, D13 e D21).
 *
 * - D12: Feriados e Mensagens aceitavam `location_id` de outra empresa (`BusinessLocation`
 *   não tem escopo global), e o nome da loja do vizinho aparecia na tela.
 * - D13: a verba (allowance/deduction) gravava no pivô usuário de outra empresa.
 * - D21: a Base de conhecimento gravava o `kb_type` que o cliente mandava; dava para criar
 *   filho de artigo (4º nível) ou livro pendurado em seção.
 *
 * Tier 0 (ADR 0093 + ADR 0358): sessão na empresa fictícia 98; o de fora vem da 99. Cada
 * recusa tem controle positivo com dado da 98. NUNCA biz=4.
 */
const ELVT_BIZ = 98;
const ELVT_BIZ_FORA = 99;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL.');
    }
    foreach (['essentials_holidays', 'essentials_messages', 'essentials_allowances_and_deductions', 'essentials_user_allowance_and_deductions', 'essentials_kb'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode o migrate do Essentials.");
        }
    }
    $user = User::where('business_id', ELVT_BIZ)->first();
    $fora = User::where('business_id', ELVT_BIZ_FORA)->first();
    if (! $user || ! $fora) {
        $this->markTestSkipped('Sem usuário nas empresas 98 e 99 — o seed canônico não rodou.');
    }
    $role = Role::firstOrCreate(['name' => 'Admin#'.ELVT_BIZ, 'guard_name' => 'web'], ['business_id' => ELVT_BIZ]);
    if (! $user->hasRole($role->name)) {
        $user->assignRole($role);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Notification::fake();

    $this->eu = $user;
    $this->fora = (int) $fora->id;
    session()->flush();
    $this->actingAs($user);
});

function elvtLoja(int $biz): int
{
    $esq = DB::table('invoice_schemes')->insertGetId(['business_id' => $biz, 'name' => 'ELVT '.uniqid(), 'scheme_type' => 'blank']);
    $lay = DB::table('invoice_layouts')->insertGetId(['business_id' => $biz, 'name' => 'ELVT '.uniqid()]);

    return (int) DB::table('business_locations')->insertGetId([
        'business_id' => $biz, 'name' => 'Loja ELVT '.uniqid(), 'country' => 'Brasil', 'state' => 'SC', 'city' => 'Teste',
        'zip_code' => '00000000', 'invoice_scheme_id' => $esq, 'invoice_layout_id' => $lay, 'is_active' => 1,
    ]);
}

function elvtNo(int $biz, int $autor, string $tipo, ?int $pai): int
{
    return (int) DB::table('essentials_kb')->insertGetId([
        'business_id' => $biz, 'title' => 'ELVT '.$tipo.' '.uniqid(), 'content' => '<p>x</p>',
        'status' => 'published', 'kb_type' => $tipo, 'parent_id' => $pai,
        'share_with' => $tipo === 'knowledge_base' ? 'public' : null,
        'created_by' => $autor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('D12 · [T0] feriado com loja de outra empresa é recusado; com loja da empresa, gravado', function () {
    $nome = 'ELVT feriado '.uniqid();
    $dados = ['name' => $nome, 'start_date' => '2034-12-25', 'end_date' => '2034-12-25'];

    $this->post('/hrm/holiday', $dados + ['location_id' => elvtLoja(ELVT_BIZ_FORA)])
        ->assertSessionHasErrors('location_id');
    expect(DB::table('essentials_holidays')->where('name', $nome)->exists())->toBeFalse();

    $minha = elvtLoja(ELVT_BIZ);
    $this->post('/hrm/holiday', $dados + ['location_id' => $minha])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect((int) DB::table('essentials_holidays')->where('name', $nome)->value('location_id'))->toBe($minha);
});

it('D12 · [T0] editar feriado trocando a loja por uma de outra empresa é recusado', function () {
    $id = (int) DB::table('essentials_holidays')->insertGetId([
        'business_id' => ELVT_BIZ, 'name' => 'ELVT edit '.uniqid(), 'start_date' => '2034-11-15',
        'end_date' => '2034-11-15', 'location_id' => null, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $dados = ['name' => 'ELVT editado', 'start_date' => '2034-11-15', 'end_date' => '2034-11-15'];

    $this->put("/hrm/holiday/{$id}", $dados + ['location_id' => elvtLoja(ELVT_BIZ_FORA)])
        ->assertSessionHasErrors('location_id');
    expect(DB::table('essentials_holidays')->where('id', $id)->value('location_id'))->toBeNull();
});

it('D12 · [T0] mensagem com loja de outra empresa é recusada; com loja da empresa, gravada', function () {
    $texto = 'ELVT msg '.uniqid();

    $this->post('/essentials/messages', ['message' => $texto, 'location_id' => elvtLoja(ELVT_BIZ_FORA)])
        ->assertSessionHasErrors('location_id');
    expect(DB::table('essentials_messages')->where('message', $texto)->exists())->toBeFalse();

    $minha = elvtLoja(ELVT_BIZ);
    $this->post('/essentials/messages', ['message' => $texto, 'location_id' => $minha])
        ->assertSessionHasNoErrors();
    expect((int) DB::table('essentials_messages')->where('message', $texto)->value('location_id'))->toBe($minha);
});

it('D13 · [T0] verba grava só os funcionários da empresa; o de fora é descartado', function () {
    $descricao = 'ELVT verba '.uniqid();

    $this->post('/essentials/allowance-deduction', [
        'description' => $descricao, 'type' => 'allowance', 'amount' => '10', 'amount_type' => 'fixed',
        'employees' => [(int) $this->eu->id, $this->fora],
    ])->assertOk()->assertJsonPath('success', true);

    $id = DB::table('essentials_allowances_and_deductions')->where('description', $descricao)->value('id');
    expect($id)->not->toBeNull();
    expect(DB::table('essentials_user_allowance_and_deductions')->where('allowance_deduction_id', $id)
        ->pluck('user_id')->map('intval')->all())->toBe([(int) $this->eu->id]);
});

it('D13 · [T0] editar verba não liga funcionário de outra empresa', function () {
    $id = (int) DB::table('essentials_allowances_and_deductions')->insertGetId([
        'business_id' => ELVT_BIZ, 'description' => 'ELVT edit '.uniqid(), 'type' => 'deduction',
        'amount' => 5, 'amount_type' => 'fixed', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->put("/essentials/allowance-deduction/{$id}", [
        'description' => 'ELVT editada', 'type' => 'deduction', 'amount' => '5', 'amount_type' => 'fixed',
        'employees' => [$this->fora, (int) $this->eu->id],
    ])->assertOk()->assertJsonPath('success', true);

    expect(DB::table('essentials_user_allowance_and_deductions')->where('allowance_deduction_id', $id)
        ->pluck('user_id')->map('intval')->all())->toBe([(int) $this->eu->id]);
});

it('D21 · o tipo do item vem do pai, não do que o cliente manda', function () {
    $eu = (int) $this->eu->id;
    $livro = elvtNo(ELVT_BIZ, $eu, 'knowledge_base', null);
    $secao = elvtNo(ELVT_BIZ, $eu, 'section', $livro);

    $casos = [
        // [título, kb_type mandado, pai, kb_type esperado]
        ['ELVT livro '.uniqid(), 'article', null, 'knowledge_base'],
        ['ELVT secao '.uniqid(), 'knowledge_base', $livro, 'section'],
        ['ELVT artigo '.uniqid(), 'section', $secao, 'article'],
    ];
    foreach ($casos as [$titulo, $mandado, $pai, $esperado]) {
        $this->post('/essentials/knowledge-base', ['title' => $titulo, 'kb_type' => $mandado, 'parent_id' => $pai])
            ->assertSessionHasNoErrors()->assertRedirect();
        expect(DB::table('essentials_kb')->where('title', $titulo)->value('kb_type'))->toBe($esperado);
    }
});

it('D21 · item dentro de artigo (4º nível) é recusado', function () {
    $eu = (int) $this->eu->id;
    $livro = elvtNo(ELVT_BIZ, $eu, 'knowledge_base', null);
    $secao = elvtNo(ELVT_BIZ, $eu, 'section', $livro);
    $artigo = elvtNo(ELVT_BIZ, $eu, 'article', $secao);
    $titulo = 'ELVT quarto nivel '.uniqid();

    $this->post('/essentials/knowledge-base', ['title' => $titulo, 'kb_type' => 'article', 'parent_id' => $artigo])
        ->assertSessionHasErrors('parent_id');
    expect(DB::table('essentials_kb')->where('title', $titulo)->exists())->toBeFalse();
});
