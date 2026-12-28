<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Entities\Meta;
use Modules\Jana\Entities\MetaFonte;

uses(DatabaseTransactions::class);

/**
 * Fonte de apuração da meta: validação por driver — auditoria KB 2026-12-22, lote 0 (PR 0.3).
 *
 * `PATCH /ia/metas/{id}/fonte` (FontesController, mora no KB) gravava `driver=sql` com
 * `config_json` livre. O SqlDriver da Jana só confere `SELECT` e o texto `:business_id`,
 * então um admin de empresa com `jana.metas.manage` escrevia uma consulta que lê números
 * de OUTRA empresa e o valor apurado devolvia o resultado. Agora:
 *   - sql: só superadmin (e precisa começar com SELECT/WITH e usar :business_id);
 *   - php: callable na allowlist `kb.fontes.php_allowlist` (vazia = recusado);
 *   - http: URL válida, HTTPS em produção.
 *
 * O conserto do SqlDriver em si é da Jana e fica fora deste PR.
 *
 * Tenant fictício 98 (ADR 0358). Nunca biz=1 nem biz=4.
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite: schema UltimatePOS requer MySQL.');
    }
    foreach (['jana_metas', 'jana_meta_fontes'] as $tbl) {
        if (! Schema::hasTable($tbl)) {
            $this->markTestSkipped("Tabela {$tbl} ausente — rode migrate Modules/Jana.");
        }
    }

    $business = Business::find(98);
    $user = User::where('business_id', 98)->first();
    if (! $business || ! $user) {
        $this->markTestSkipped('business 98 (ADR 0358) ou usuário dele ausente — rode o seed do pest-mysql-setup.');
    }
    $this->user = $user;

    $this->meta = Meta::withoutGlobalScopes()->create([ // SUPERADMIN: fixture
        'business_id'    => 98,
        'slug'           => 'kbl0-fonte-' . uniqid(),
        'nome'           => 'Meta fonte L0',
        'unidade'        => 'BRL',
        'tipo_agregacao' => 'soma',
        'ativo'          => true,
        'origem'         => 'manual',
    ]);

    \Spatie\Permission\Models\Permission::findOrCreate('jana.access', 'web');
    \Spatie\Permission\Models\Permission::findOrCreate('jana.metas.manage', 'web');
    $this->user->givePermissionTo('jana.access', 'jana.metas.manage');
    $this->user->forgetCachedPermissions();

    // Garante que o usuário de teste NÃO é superadmin, salvo quando o caso pedir.
    config(['constants.administrator_usernames' => '']);

    $this->actingAs($this->user);
    session([
        'user.business_id' => 98,
        'business'         => ['id' => 98, 'name' => $business->name],
    ]);
});

afterEach(function () {
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
});

function kbL0FonteSql(): array
{
    return [
        'driver'      => 'sql',
        'config_json' => ['query' => 'SELECT (SELECT COUNT(*) FROM transactions WHERE business_id = 99) WHERE :business_id IS NOT NULL'],
        'cadencia'    => 'diaria',
    ];
}

function kbL0FontesDaMeta(int $metaId): int
{
    return MetaFonte::withoutGlobalScopes()->where('meta_id', $metaId)->count(); // SUPERADMIN: assert
}

it('admin de empresa (nao superadmin) recebe 403 ao gravar driver=sql e nada e gravado', function () {
    $resp = $this->patchJson("/ia/metas/{$this->meta->id}/fonte", kbL0FonteSql());

    expect($resp->status())->toBe(403)
        ->and(kbL0FontesDaMeta($this->meta->id))->toBe(0);
});

it('controle positivo: superadmin grava driver=sql', function () {
    config(['constants.administrator_usernames' => $this->user->username]);

    $resp = $this->patch("/ia/metas/{$this->meta->id}/fonte", kbL0FonteSql());

    $resp->assertRedirect();
    expect(kbL0FontesDaMeta($this->meta->id))->toBe(1);
});

it('superadmin: consulta sem SELECT/WITH ou sem :business_id e recusada', function () {
    config(['constants.administrator_usernames' => $this->user->username]);

    foreach (['DELETE FROM transactions WHERE business_id = :business_id', 'SELECT 1'] as $query) {
        $resp = $this->patchJson("/ia/metas/{$this->meta->id}/fonte", [
            'driver' => 'sql', 'config_json' => ['query' => $query], 'cadencia' => 'diaria',
        ]);
        expect($resp->status())->toBe(422);
    }

    expect(kbL0FontesDaMeta($this->meta->id))->toBe(0);
});

it('driver=php fora da allowlist e recusado', function () {
    $resp = $this->patchJson("/ia/metas/{$this->meta->id}/fonte", [
        'driver' => 'php', 'config_json' => ['callable' => 'system'], 'cadencia' => 'diaria',
    ]);

    expect($resp->status())->toBe(422)
        ->and(kbL0FontesDaMeta($this->meta->id))->toBe(0);
});

it('driver=http: http:// recusado em producao, https:// aceito', function () {
    app()->detectEnvironment(fn () => 'live');
    // Fora do ambiente de teste o CSRF passa a valer e respondia 419 antes da regra medida aqui.
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

    $http = $this->patchJson("/ia/metas/{$this->meta->id}/fonte", [
        'driver' => 'http', 'config_json' => ['url' => 'http://exemplo.test/numero'], 'cadencia' => 'diaria',
    ]);
    expect($http->status())->toBe(422)
        ->and(kbL0FontesDaMeta($this->meta->id))->toBe(0);

    $https = $this->patch("/ia/metas/{$this->meta->id}/fonte", [
        'driver' => 'http', 'config_json' => ['url' => 'https://exemplo.test/numero'], 'cadencia' => 'diaria',
    ]);
    $https->assertRedirect();
    expect(kbL0FontesDaMeta($this->meta->id))->toBe(1);
});
