<?php

declare(strict_types=1);

// @covers-us UC-BKP-05 UC-BKP-06 UC-BKP-07 UC-BKP-10

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * ONDA 1 da migracao do Backup — endurecimento do legado (sem tocar a UI).
 *
 * Roda NO CT 100 contra o MySQL real, NUNCA local nem sqlite (proibicoes.md secao Ambiente).
 *
 * O que estes casos defendem (medido em app/Http/Controllers/BackUpController.php@HEAD~):
 *
 *  1. TRAVESSIA DE CAMINHO em download/delete. O legado fazia
 *     `config('backup.backup.name').'/'.$file_name` sem validar. O disco de backup e o
 *     `local`, cuja raiz e `public_path('uploads')` (config/filesystems.php) — ou seja, a
 *     MESMA pasta onde vivem logos, imagens de produto e documentos de TODOS os tenants.
 *
 *     ATENCAO, precisao medida (Flysystem 3.33): um `..` que ESCAPA a raiz do disco lanca
 *     PathTraversalDetected (WhitespacePathNormalizer::normalizeRelativePath), entao o
 *     payload `..%2F..%2F..%2F.env` NAO le o .env do projeto — vira 500. O dano real e
 *     alcancavel e DENTRO de `public/uploads`: ler e, sobretudo, APAGAR arquivo de outro
 *     tenant via delete. E isso que estes casos travam. Ver ADR 0093 (Tier 0).
 *
 *  2. `catch (Exception $e)` SEM barra dentro de `namespace App\Http\Controllers`: a classe
 *     nao existe, o catch nunca casava e falha de backup virava 500 em vez de banner.
 *
 *  3. Excluir o UNICO backup do disco era permitido, sem lixeira.
 *
 *  4. `Route::resource(...)->only(..., 'store')` registrava POST /backup sem `store()` no
 *     controller — a rota existia e estourava.
 *
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('business') || ! Schema::hasTable('users')) {
        $this->markTestSkipped('Schema UltimatePOS ausente — rode no CT 100 (MySQL real). NAO sqlite.');
    }

    Permission::firstOrCreate(['name' => 'backup', 'guard_name' => 'web']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->biz = $this->seededTenant();                 // biz=98 ficticio (ADR 0358)

    // ->fresh() NAO e enfeite: `users.user_type` e `users.allow_login` sao NOT NULL com DEFAULT
    // no banco ('user' e 1), e o UserFactory nao os declara — entao a instancia que o factory
    // devolve traz os dois como NULL, porque o Eloquent nao rele a linha depois do INSERT. O
    // `actingAs` autentica ESSA instancia, e o middleware CheckUserLogin (grupo da rota, web.php:473)
    // faz `user_type != 'user' || allow_login != 1` -> abort(403) ANTES de qualquer permissao.
    //
    // Medido no CI (run 33912397069), desenho B/A/B pra separar variavel de ordem:
    //   recarregando -> GET /backup 200 · sem recarregar -> 403 · recarregando de novo -> 200,
    //   com can('backup')=true nos TRES. Ou seja: o 403 nunca foi de permissao.
    //
    // O `semPermissao` recarrega pelo mesmo motivo, e este e o ponto que mais importa: sem o
    // fresh() ele tomava 403 do CheckUserLogin, e o caso "as quatro rotas devolvem 403 sem a
    // permissao backup" passava PELO MOTIVO ERRADO — verde tautologico, que e pior que vermelho.
    $this->comPermissao = User::factory()->create(['business_id' => $this->biz->id])->fresh();
    $this->comPermissao->givePermissionTo('backup');

    $this->semPermissao = User::factory()->create(['business_id' => $this->biz->id])->fresh();

    // Disco de backup falso. `vizinho.png` fica na RAIZ do disco — e o arquivo de outro
    // tenant que a travessia alcancaria (public/uploads/...), e o nosso canario.
    Storage::fake('local');
    config(['backup.backup.destination.disks' => ['local']]);

    $this->pasta = str_replace(chr(92), '/', (string) config('backup.backup.name'));
    Storage::disk('local')->put($this->pasta.'/2026-08-19-03-00-04.zip', 'zip-novo');
    Storage::disk('local')->put($this->pasta.'/2026-08-18-03-00-04.zip', 'zip-velho');
    Storage::disk('local')->put('vizinho.png', 'arquivo-de-outro-tenant');

    $this->actingAs($this->comPermissao);
    session(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id]);
});

// UC-BKP-07 — sem permissao, a tela nao existe
test('UC-BKP-07 · as quatro rotas devolvem 403 sem a permissao backup', function () {
    $this->actingAs($this->semPermissao);

    $this->get('/backup')->assertForbidden();
    $this->post('/backup')->assertForbidden();
    $this->get('/backup/download/2026-08-19-03-00-04.zip')->assertForbidden();
    $this->delete('/backup/2026-08-19-03-00-04.zip')->assertForbidden();
});

test('UC-BKP-07 · o administrador da empresa nao entra: o zip tem os dados de todas', function () {
    $papel = Role::firstOrCreate(['name' => 'Admin#'.$this->biz->id, 'business_id' => $this->biz->id, 'guard_name' => 'web']);
    $this->semPermissao->assignRole($papel);
    $this->actingAs($this->semPermissao->fresh());

    $this->get('/backup')->assertForbidden();
    $this->get('/backup/download/2026-08-19-03-00-04.zip')->assertForbidden();
});

test('UC-BKP-13 · abrir um link nao apaga nem gera backup', function () {
    Queue::fake();

    foreach (['/backup/2026-08-18-03-00-04.zip/delete', '/backup/2026-08-18-03-00-04.zip', '/backup/create'] as $link) {
        expect($this->get($link)->status())->toBeIn([404, 405]);
    }

    Queue::assertNothingPushed();
    expect(Storage::disk('local')->files($this->pasta))->toHaveCount(2);
});

// UC-BKP-06 — nome de arquivo nao sai da pasta de backup (Tier 0)
dataset('nomes recusados', [
    'sobe um nivel (alcanca public/uploads)' => '../vizinho.png',
    'sobe varios niveis' => '../../../.env',
    'sem extensao zip' => 'vizinho.png',
    'php disfarcado' => '2026-08-19-03-00-04.zip.php',
    'zip que nao existe' => 'nao-existe.zip',
    'barra crua no nome' => 'sub/2026-08-19-03-00-04.zip',
]);

test('UC-BKP-06 · download recusa nome fora do padrao e nao entrega arquivo vizinho', function (string $nome) {
    $this->get('/backup/download/'.$nome)->assertNotFound();

    expect(Storage::disk('local')->get('vizinho.png'))->toBe('arquivo-de-outro-tenant');
})->with('nomes recusados');

test('UC-BKP-06 · delete recusa nome fora do padrao e nao apaga arquivo vizinho', function (string $nome) {
    // 405 = o nome com barra nem casa a rota de exclusão e cai numa rota só de leitura.
    expect($this->delete('/backup/'.$nome)->status())->toBeIn([404, 405]);

    expect(Storage::disk('local')->exists('vizinho.png'))->toBeTrue();
    expect(Storage::disk('local')->files($this->pasta))->toHaveCount(2);
})->with('nomes recusados');

// UC-BKP-05 — nao conseguir apagar o unico backup
test('UC-BKP-05 · nao exclui quando e o unico backup do disco', function () {
    Storage::disk('local')->delete($this->pasta.'/2026-08-18-03-00-04.zip');

    $this->from('/backup')->delete('/backup/2026-08-19-03-00-04.zip')
        ->assertRedirect('/backup')
        ->assertSessionHas('status.success', 0);

    expect(Storage::disk('local')->files($this->pasta))->toHaveCount(1);
});

test('exclui quando ha mais de um backup', function () {
    $this->from('/backup')->delete('/backup/2026-08-18-03-00-04.zip')
        ->assertSessionHas('status.success', 1);

    expect(Storage::disk('local')->exists($this->pasta.'/2026-08-18-03-00-04.zip'))->toBeFalse();
    expect(Storage::disk('local')->exists($this->pasta.'/2026-08-19-03-00-04.zip'))->toBeTrue();
});

test('UC-BKP-05 · restando dois, excluir os dois deixa um', function () {
    $this->delete('/backup/2026-08-18-03-00-04.zip')->assertSessionHas('status.success', 1);
    $this->delete('/backup/2026-08-19-03-00-04.zip')->assertSessionHas('status.success', 0);

    expect(Storage::disk('local')->files($this->pasta))->toHaveCount(1);
});

test('UC-BKP-05 · com outra exclusao em andamento, nao apaga; depois dela, apaga', function () {
    $outraAba = Cache::lock('backup:excluir', 60);
    expect($outraAba->get())->toBeTrue();

    try {
        $this->delete('/backup/2026-08-18-03-00-04.zip')->assertSessionHas('status.success', 0);
        expect(Storage::disk('local')->files($this->pasta))->toHaveCount(2);
    } finally {
        $outraAba->release();
    }

    $this->delete('/backup/2026-08-18-03-00-04.zip')->assertSessionHas('status.success', 1);
});

// UC-BKP-10 (demo) + download legitimo
test('download entrega o zip como attachment', function () {
    $r = $this->get('/backup/download/2026-08-19-03-00-04.zip');

    $r->assertOk();
    expect($r->headers->get('content-disposition'))->toContain('2026-08-19-03-00-04.zip');
});

test('UC-BKP-10 · em demo o download e bloqueado sem 500', function () {
    config(['app.env' => 'demo']);

    $this->from('/backup')->get('/backup/download/2026-08-19-03-00-04.zip')
        ->assertRedirect('/backup')
        ->assertSessionHas('status.success', 0);
});

// POST /backup existia sem store() no controller
test('POST /backup responde sem estourar (store existe)', function () {
    config(['app.env' => 'demo']);   // demo evita rodar backup:run de verdade no CT 100

    $r = $this->from('/backup')->post('/backup');

    expect($r->status())->toBeLessThan(500);
});

it('a cópia diária leva todo disco local, menos segredo e cópia temporária', function () {
    // De fora de propósito: certificados e chaves (moram no Vaultwarden) e a cópia pedida pela empresa.
    $deFora = ['nfe_certs', 'cobranca', 'copias_da_empresa'];
    $inclui = (array) config('backup.backup.source.files.include');

    $semCopia = [];
    foreach ((array) config('filesystems.disks') as $nome => $disco) {
        if (($disco['driver'] ?? '') === 'local' && ! in_array($nome, $deFora, true) && ! in_array($disco['root'], $inclui, true)) {
            $semCopia[] = $nome;
        }
    }

    expect($semCopia)->toBe([]);
    expect($inclui)->toContain((string) config('filesystems.disks.whatsapp_midia.root'));
    foreach ($deFora as $nome) {
        expect(in_array(config("filesystems.disks.{$nome}.root"), $inclui, true))->toBeFalse();
    }
});
