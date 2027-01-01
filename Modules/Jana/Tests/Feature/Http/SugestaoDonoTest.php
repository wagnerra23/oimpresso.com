<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Jobs\ApurarMetaJob;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Sugestão de meta da conversa: dono e permissão (auditoria Jana 2026-12-22, lote L2, P2.1 + P4.1).
 *
 * ── UC-JPERM-06 — a sugestão nasce numa conversa e herda o DONO dela. Antes, `escolher` e
 * `rejeitar` faziam `Sugestao::findOrFail` só com o escopo de empresa: outra pessoa da MESMA
 * empresa aceitava ou recusava a sugestão de uma conversa alheia trocando o id na URL.
 *
 * ── UC-JPERM-03 — escolher cria Meta + Período + Fonte e dispara a apuração. É o ato que o
 * `MetasController@store` só faz com `jana.metas.manage`; pela conversa bastava `jana.chat`.
 *
 * TENANT: 98 (ADR 0358). NUNCA biz=4, NUNCA biz=1.
 */
const SUGDONO_BIZ = 98;

function sugDonoConversa(int $userId): int
{
    return (int) DB::table('jana_conversas')->insertGetId([
        'business_id' => SUGDONO_BIZ,
        'user_id' => $userId,
        'titulo' => 'conversa da sugestão',
        'status' => 'ativa',
        'iniciada_em' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function sugDonoSugestao(int $conversaId, string $slug): int
{
    return (int) DB::table('jana_sugestoes')->insertGetId([
        'conversa_id' => $conversaId,
        'payload_json' => json_encode([
            'slug' => $slug,
            'nome' => 'Meta de teste',
            'unidade' => 'un',
            'tipo_agregacao' => 'soma',
            'periodo_tipo' => 'ano',
            'data_ini' => now()->startOfYear()->toDateString(),
            'data_fim' => now()->endOfYear()->toDateString(),
            'valor_alvo' => 10,
            'fonte' => ['query' => null],
        ]),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function sugDonoMetas(string $slug): int
{
    return DB::table('jana_metas')->where('business_id', SUGDONO_BIZ)->where('slug', $slug)->count();
}

function sugDonoPermissoes(User $user, array $perms): void
{
    $user->syncRoles([]);
    $user->syncPermissions($perms);
    $user->forgetCachedPermissions();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL (ADR 0062).');
    }
    if (! Business::find(SUGDONO_BIZ)) {
        $this->markTestSkipped('business_id='.SUGDONO_BIZ.' ausente — rode o seed do pest-mysql-setup.');
    }
    $user = User::where('business_id', SUGDONO_BIZ)->first();
    if (! $user) {
        $this->markTestSkipped('Sem user em business_id='.SUGDONO_BIZ.'.');
    }
    // A conversa alheia nasce em biz 98: o escopo de tenant NÃO a esconde. Quem barra é o
    // dono da conversa, que é o que se mede.
    $outro = User::where('id', '!=', $user->id)->first();
    if (! $outro) {
        $this->markTestSkipped('Precisa de um 2º usuário no banco pra ser o dono da conversa alheia.');
    }

    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    foreach (['jana.access', 'jana.chat', 'jana.metas.manage'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    sugDonoPermissoes($user, ['jana.access', 'jana.chat', 'jana.metas.manage']);
    $this->user = $user;
    $this->outro = $outro;

    Bus::fake([ApurarMetaJob::class]);

    $this->actingAs($user);
    session([
        'user.business_id' => SUGDONO_BIZ,
        'business' => ['id' => SUGDONO_BIZ, 'name' => Business::find(SUGDONO_BIZ)->name],
    ]);
});

afterEach(function () {
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
});

it('UC-JPERM-06 · escolher a sugestão da conversa de outra pessoa da mesma empresa dá 403 e não cria meta', function () {
    $slug = 'sugdono_'.uniqid();
    $sug = sugDonoSugestao(sugDonoConversa((int) $this->outro->id), $slug);

    $this->post(route('jana.sugestoes.escolher', $sug))->assertStatus(403);

    expect(sugDonoMetas($slug))->toBe(0);
    expect(DB::table('jana_sugestoes')->where('id', $sug)->value('escolhida_em'))->toBeNull();
    Bus::assertNotDispatched(ApurarMetaJob::class);
})->group('tier0');

it('UC-JPERM-06 · rejeitar a sugestão da conversa de outra pessoa dá 403 e não marca nada', function () {
    $sug = sugDonoSugestao(sugDonoConversa((int) $this->outro->id), 'sugdono_'.uniqid());

    $this->post(route('jana.sugestoes.rejeitar', $sug))->assertStatus(403);

    expect(DB::table('jana_sugestoes')->where('id', $sug)->value('rejeitada_em'))->toBeNull();
})->group('tier0');

it('UC-JPERM-03 · sem jana.metas.manage, escolher a PRÓPRIA sugestão dá 403 e não cria meta', function () {
    sugDonoPermissoes($this->user, ['jana.access', 'jana.chat']);
    $slug = 'sugdono_'.uniqid();
    $sug = sugDonoSugestao(sugDonoConversa((int) $this->user->id), $slug);

    $this->post(route('jana.sugestoes.escolher', $sug))->assertStatus(403);

    expect(sugDonoMetas($slug))->toBe(0);
    Bus::assertNotDispatched(ApurarMetaJob::class);
})->group('tier0');

it('anti-vácuo · o dono com jana.metas.manage escolhe e a meta nasce; rejeitar a própria dá 200', function () {
    // Sem isto, uma rota morta ou um 500 deixaria "nenhuma meta criada" verdadeiro e os casos
    // de cima passariam sem provar dono nem permissão.
    $slug = 'sugdono_'.uniqid();
    $sug = sugDonoSugestao(sugDonoConversa((int) $this->user->id), $slug);

    $this->post(route('jana.sugestoes.escolher', $sug))->assertRedirect();

    expect(sugDonoMetas($slug))->toBe(1);
    expect(DB::table('jana_sugestoes')->where('id', $sug)->value('escolhida_em'))->not->toBeNull();
    Bus::assertDispatched(ApurarMetaJob::class);

    $outra = sugDonoSugestao(sugDonoConversa((int) $this->user->id), 'sugdono_'.uniqid());
    $this->post(route('jana.sugestoes.rejeitar', $outra))->assertStatus(200)->assertJson(['ok' => true]);
    expect(DB::table('jana_sugestoes')->where('id', $outra)->value('rejeitada_em'))->not->toBeNull();
})->group('tier0');

it('UC-JMETA-01 · SQL que venha na sugestão é ignorado: a fonte da meta é um nome do catálogo', function () {
    $fonteDe = function (array $fonte): array {
        $slug = 'sugdono_'.uniqid();
        $sug = sugDonoSugestao(sugDonoConversa((int) $this->user->id), $slug);
        $payload = json_decode((string) DB::table('jana_sugestoes')->where('id', $sug)->value('payload_json'), true);
        DB::table('jana_sugestoes')->where('id', $sug)->update(['payload_json' => json_encode(['fonte' => $fonte] + $payload)]);
        $this->post(route('jana.sugestoes.escolher', $sug))->assertRedirect();
        $meta = DB::table('jana_metas')->where('business_id', SUGDONO_BIZ)->where('slug', $slug)->value('id');

        return (array) json_decode((string) DB::table('jana_meta_fontes')->where('meta_id', $meta)->value('config_json'), true);
    };

    expect($fonteDe(['query' => 'SELECT SUM(final_total), :business_id FROM transactions'])['query'])->toBeNull()
        ->and($fonteDe(['consulta' => 'faturamento'])['query'])->toBe(\Modules\Jana\Drivers\Sql\CatalogoDeConsultas::sql('faturamento'))
        ->and($fonteDe(['consulta' => 'não existe'])['query'])->toBeNull();
})->group('tier0');

it('UC-JMETA-02 · clique duplo cria uma meta, e a primeira decisão vale', function () {
    $slug = 'sugdono_'.uniqid();
    $sug = sugDonoSugestao(sugDonoConversa((int) $this->user->id), $slug);
    $primeira = $this->post(route('jana.sugestoes.escolher', $sug))->assertRedirect()->headers->get('Location');
    $segunda = $this->post(route('jana.sugestoes.escolher', $sug))->assertRedirect()->headers->get('Location');

    expect($segunda)->toBe($primeira)->and(sugDonoMetas($slug))->toBe(1);
    Bus::assertDispatchedTimes(ApurarMetaJob::class, 1);
    $this->postJson(route('jana.sugestoes.rejeitar', $sug))->assertStatus(409);
    expect(DB::table('jana_sugestoes')->where('id', $sug)->value('rejeitada_em'))->toBeNull();

    $slug2 = 'sugdono_'.uniqid();
    $outra = sugDonoSugestao(sugDonoConversa((int) $this->user->id), $slug2);
    $this->postJson(route('jana.sugestoes.rejeitar', $outra))->assertOk();
    $this->postJson(route('jana.sugestoes.escolher', $outra))->assertStatus(409);
    expect(sugDonoMetas($slug2))->toBe(0);
});

it('UC-JMETA-03 · rejeitar pela tela volta para a conversa, e pedir de novo não muda a hora da decisão', function () {
    $sug = sugDonoSugestao(sugDonoConversa((int) $this->user->id), 'sugdono_'.uniqid());
    $tela = url('/ia/unica?conversa=7');
    $rejeitar = fn () => $this->from($tela)->post(route('jana.sugestoes.rejeitar', $sug), [], ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest']);

    $rejeitar()->assertRedirect($tela)->assertSessionHasNoErrors();
    $quando = DB::table('jana_sugestoes')->where('id', $sug)->value('rejeitada_em');
    expect($quando)->not->toBeNull();

    $this->travel(5)->minutes();
    $rejeitar()->assertRedirect($tela);
    expect(DB::table('jana_sugestoes')->where('id', $sug)->value('rejeitada_em'))->toBe($quando);
});
