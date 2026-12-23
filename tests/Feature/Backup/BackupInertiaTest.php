<?php

declare(strict_types=1);

// @covers-us UC-BKP-01 UC-BKP-02 UC-BKP-09 UC-BKP-12

use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * O render Inertia da tela Backup/Index (Onda 3; cutover na Onda 5, 2026-12-22).
 *
 * Roda NO CT 100 contra o MySQL real, NUNCA local nem sqlite (proibicoes.md secao Ambiente).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('business') || ! Schema::hasTable('users')) {
        $this->markTestSkipped('Schema UltimatePOS ausente — rode no CT 100 (MySQL real). NAO sqlite.');
    }

    Permission::firstOrCreate(['name' => 'backup', 'guard_name' => 'web']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->biz = $this->seededTenant();                 // biz=98 ficticio (ADR 0358)
    // ->fresh() obrigatorio: o UserFactory nao declara `user_type`/`allow_login` (NOT NULL com
    // DEFAULT no banco), entao a instancia do factory traz os dois NULL — o Eloquent nao rele a
    // linha apos o INSERT. O actingAs autentica ESSA instancia e o middleware CheckUserLogin
    // aborta 403 antes de qualquer permissao. Medido no run 33912397069 (desenho B/A/B):
    // com fresh 200, sem fresh 403, com can('backup')=true nos dois.
    $this->admin = User::factory()->create(['business_id' => $this->biz->id])->fresh();
    $this->admin->givePermissionTo('backup');

    Storage::fake('local');
    config(['backup.backup.destination.disks' => ['local']]);

    $this->pasta = str_replace(chr(92), '/', (string) config('backup.backup.name'));
    // A `origem` sai da hora do NOME (inicio, gravada pelo spatie); a ordem, do mtime (fim). Sem
    // carimbar o mtime, o `put()` cria os dois no mesmo instante e a ordem fica indefinida
    // (run 33912981922). O 04:33 e so um fim bem depois do inicio: em producao leva ~5 minutos.
    //
    // Carbon (nao strtotime) pra respeitar o timezone do app.
    $arquivos = [
        '2026-08-19-01-30-06.zip' => ['conteudo' => 'zip-agendado', 'quando' => '2026-08-19 04:33:23'],
        '2026-08-18-15-00-04.zip' => ['conteudo' => 'zip-manual', 'quando' => '2026-08-18 15:00:04'],
    ];
    foreach ($arquivos as $nome => $dados) {
        $caminho = $this->pasta.'/'.$nome;
        Storage::disk('local')->put($caminho, $dados['conteudo']);
        touch(Storage::disk('local')->path($caminho), Carbon::parse($dados['quando'])->timestamp);
    }

    $this->actingAs($this->admin);
    session(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id]);
});

/**
 * Version que o SERVIDOR usa no check do Inertia — mandar a mesma evita o 409
 * (version mismatch) antes de o controller rodar.
 *
 * Espelha `HandleInertiaRequests::version()` (app/Http/Middleware): com o manifest presente
 * ele devolve o `md5_file` dele. O literal `'1'` que ficava aqui NUNCA batia —
 * `Middleware.php:149` compara o header com `Inertia::getVersion()`, que é `(string) $version`:
 * `''` sem manifest, um md5 com ele. Medido nos runs 33909230351 (com stub) e 33910354015 (sem):
 * os 6 casos deste arquivo davam 409 nas DUAS configurações. Mesmo helper do
 * ProdutoIndexContratoTest, que roda verde na lane do estoque.
 */
function backupInertiaVersion(): string
{
    $manifest = public_path('build-inertia/manifest.json');

    return file_exists($manifest) ? md5_file($manifest) : '1';
}

/**
 * Lista de backups — prop DEFERIDA (`BackUpController:105`, `Inertia::defer`), logo ela so vem
 * num partial reload, e o Inertia faz partial reload por HEADER
 * (`X-Inertia-Partial-Component` + `X-Inertia-Partial-Data`), nunca por query string.
 *
 * O `?only=backups` que ficava aqui era ignorado pelo Inertia: a resposta vinha sem a prop e
 * `props.backups.data` dava null — os 2 casos morriam com ErrorException/InvalidExpectationValue
 * em vez de falhar com mensagem util (run 33912700637, 2 errors). Mesmo padrao do
 * ProdutoIndexContratoTest, que roda verde na lane do estoque.
 *
 * @return array<int,array<string,mixed>>
 */
function backupListaDeferida($teste): array
{
    $r = $teste->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => backupInertiaVersion(),
        'X-Inertia-Partial-Component' => 'Backup/Index',
        'X-Inertia-Partial-Data' => 'backups',
    ])->get('/backup');

    $r->assertOk();

    return $r->json('props.backups.data') ?? [];
}

/** GET /backup como Inertia, devolvendo o page object decodificado. */
function backupPage($teste): array
{
    $r = $teste->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => backupInertiaVersion()])->get('/backup');
    $r->assertOk();

    return json_decode($r->getContent(), true);
}

// UC-BKP-01 — saber em um olhar se existe backup de hoje
test('a rota renderiza Backup/Index com as props que a tela consome', function () {
    $page = backupPage($this);

    expect($page['component'])->toBe('Backup/Index');
    expect($page['props'])->toHaveKeys(['destino', 'retencao', 'cron', 'pode', 'agendado_ok', 'falhou_em']);
    expect($page['props']['retencao']['manter'])->toBe(5);
});

// UC-BKP-01 — a lista vem do mais novo pro mais velho, e so .zip
test('UC-BKP-01 · a lista vem do mais novo pro mais velho e ignora quem nao e zip', function () {
    Storage::disk('local')->put($this->pasta.'/lixo.txt', 'nao-e-backup');

    $backups = backupListaDeferida($this);

    expect($backups)->toHaveCount(2);
    expect($backups[0]['file_name'])->toBe('2026-08-19-01-30-06.zip');
    expect(collect($backups)->pluck('file_name')->every(fn ($n) => str_ends_with($n, '.zip')))->toBeTrue();
});

// UC-BKP-01 — a origem sai do ARQUIVO, nao do config (anti-hook do charter)
test('UC-BKP-01 · origem sai da hora em que o backup comecou, nao da hora em que terminou', function () {
    $backups = backupListaDeferida($this);

    $porNome = collect($backups)->keyBy('file_name');
    expect($porNome['2026-08-19-01-30-06.zip']['origem'])->toBe('agendado');
    expect($porNome['2026-08-18-15-00-04.zip']['origem'])->toBe('manual');
});

test('UC-BKP-01 · so e agendado o que comecou ate 15 minutos depois do horario', function (string $hora, string $origem) {
    $nome = "2026-08-17-{$hora}-00.zip";
    Storage::disk('local')->put($this->pasta.'/'.$nome, 'zip');

    expect(collect(backupListaDeferida($this))->firstWhere('file_name', $nome)['origem'])->toBe($origem);
})->with([
    ['01-29', 'manual'], ['01-30', 'agendado'], ['01-45', 'agendado'], ['01-46', 'manual'], ['13-30', 'manual'],
]);

test('UC-BKP-01 · o agendado vale por 27 horas', function (int $minutos, bool $emDia) {
    $caminho = $this->pasta.'/2026-08-17-01-30-00.zip';
    Storage::disk('local')->put($caminho, 'zip');
    touch(Storage::disk('local')->path($caminho), time() - $minutos * 60);

    expect(backupPage($this)['props']['agendado_ok'])->toBe($emDia);
})->with(['26h55' => [27 * 60 - 5, true], '27h05' => [27 * 60 + 5, false]]);

// UC-BKP-02 — ver que o backup esta no mesmo servidor
test('UC-BKP-02 · destino local marca remoto=false e aponta a pasta dentro de public/uploads', function () {
    $page = backupPage($this);

    expect($page['props']['destino']['remoto'])->toBeFalse();
    expect($page['props']['destino']['pasta'])->toStartWith('public/uploads/');
});

// UC-BKP-09 — em demo as acoes desligam sem 500, e o cron nao vaza
test('em demo as acoes vem desabilitadas com motivo e o cron fica vazio', function () {
    config(['app.env' => 'demo']);

    $page = backupPage($this);

    expect($page['props']['pode']['gerar'])->toBeFalse();
    expect($page['props']['pode']['motivo'])->not->toBeNull();
    expect($page['props']['cron'])->toBe('');
});

// UC-BKP-12 — cutover: a rota serve so a tela React, sem flag e sem fuga para o Blade.
test('UC-BKP-12 · /backup abre a tela React sem flag, inclusive com ?classico=1', function () {
    foreach (['/backup', '/backup?classico=1'] as $url) {
        $r = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => backupInertiaVersion()])->get($url);
        $r->assertOk();
        expect($r->json('component'))->toBe('Backup/Index');
    }
});

// UC-BKP-01 — a origem nao depende de quanto o backup demorou.
test('UC-BKP-01 · o agendamento aparece em dia mesmo quando o zip termina horas depois', function () {
    Carbon::setTestNow();
    $inicio = now()->setTime(1, 30, 6);
    if ($inicio->isFuture()) {
        $inicio->subDay();
    }
    $fim = $inicio->copy()->addHours(3);
    $nome = $inicio->format('Y-m-d-H-i-s').'.zip';
    Storage::disk('local')->put($this->pasta.'/'.$nome, 'zip-de-hoje');
    touch(Storage::disk('local')->path($this->pasta.'/'.$nome), min($fim->timestamp, time()));

    expect(backupPage($this)['props']['agendado_ok'])->toBeTrue();
    expect(collect(backupListaDeferida($this))->firstWhere('file_name', $nome)['origem'])->toBe('agendado');
});
