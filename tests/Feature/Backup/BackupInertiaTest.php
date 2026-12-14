<?php

declare(strict_types=1);

// @covers-us UC-BKP-01 UC-BKP-02 UC-BKP-09

use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * ONDA 3 (F3) — o render Inertia da tela Backup/Index, atras da flag `mwart.backup_index`.
 *
 * Roda NO CT 100 contra o MySQL real, NUNCA local nem sqlite (proibicoes.md secao Ambiente).
 *
 * O dual-render e o contrato aqui: com a flag DESLIGADA a rota segue no Blade legado; com ela
 * LIGADA nasce o componente Inertia com as props que a tela consome. Testar os dois lados e o
 * que impede a onda de virar troca-por-baixo-do-pano.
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
    config(['mwart.backup_index.enabled' => true]);

    $this->pasta = str_replace(chr(92), '/', (string) config('backup.backup.name'));
    // o de 03:00 e "agendado"; o das 15:00 e "manual" — e o mais NOVO e o de 19/08.
    //
    // ⚠️ O NOME DO ARQUIVO NAO DECIDE NADA AQUI, e e esse justamente o contrato que estes casos
    // defendem: `listarParaTela()` ordena por `last_modified` e deriva `origem` de
    // `date('H', $ts)` — os dois vindos do `$disk->lastModified()`, o mtime REAL. Sem carimbar o
    // mtime, o `put()` cria os dois no MESMO instante (agora), e ai a ordem fica indefinida e a
    // `origem` passa a depender da hora em que o CI rodou. Medido no run 33912981922: veio
    // '2026-08-18-15-00-04.zip' na posicao 0, e os 2 casos nao tinham como passar em ambiente
    // nenhum. Carimbar o mtime e o que torna o teste deterministico E fiel ao UC-BKP-01.
    //
    // Carbon (nao strtotime) pra respeitar o timezone do app: `date('H')` le o tz do app, e o
    // runner do CI e UTC — a hora tem de ser a mesma dos dois lados, senao 'agendado' vira
    // 'manual' por acidente de fuso.
    $arquivos = [
        '2026-08-19-03-00-04.zip' => ['conteudo' => 'zip-agendado', 'quando' => '2026-08-19 03:00:04'],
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
    expect($page['props'])->toHaveKeys(['destino', 'retencao', 'cron', 'pode', 'agendado_ok']);
    expect($page['props']['retencao']['manter'])->toBe(5);
});

// UC-BKP-01 — a lista vem do mais novo pro mais velho, e so .zip
test('UC-BKP-01 · a lista vem do mais novo pro mais velho e ignora quem nao e zip', function () {
    Storage::disk('local')->put($this->pasta.'/lixo.txt', 'nao-e-backup');

    $backups = backupListaDeferida($this);

    expect($backups)->toHaveCount(2);
    expect($backups[0]['file_name'])->toBe('2026-08-19-03-00-04.zip');
    expect(collect($backups)->pluck('file_name')->every(fn ($n) => str_ends_with($n, '.zip')))->toBeTrue();
});

// UC-BKP-01 — a origem sai do ARQUIVO, nao do config (anti-hook do charter)
test('UC-BKP-01 · origem e derivada da hora do arquivo, nao do cron parseado', function () {
    $backups = backupListaDeferida($this);

    $porNome = collect($backups)->keyBy('file_name');
    expect($porNome['2026-08-19-03-00-04.zip']['origem'])->toBe('agendado');
    expect($porNome['2026-08-18-15-00-04.zip']['origem'])->toBe('manual');
});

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

// o dual-render precisa continuar servindo o Blade com a flag desligada
test('com a flag desligada a rota segue no Blade legado', function () {
    config(['mwart.backup_index.enabled' => false]);
    backupFlagPorEmpresa(null);

    $r = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => backupInertiaVersion()])->get('/backup');

    $r->assertOk();
    expect($r->headers->get('x-inertia'))->toBeNull();   // Blade nao responde como Inertia
});

/**
 * Stub do FeatureFlagService: liga `useV2BackupIndex` so para a empresa indicada (null = nenhuma).
 * Isola o teste do GrowthBook real, que no CI pode estar acessivel e responder outra coisa.
 */
function backupFlagPorEmpresa(?int $biz): void
{
    app()->instance(\App\Services\FeatureFlagService::class, new class($biz) extends \App\Services\FeatureFlagService
    {
        public function __construct(private ?int $biz) {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return $flag === 'useV2BackupIndex' && $this->biz !== null
                && (int) ($attrs['business_id'] ?? 0) === $this->biz;
        }
    });
}

// Canario por empresa: o .env desligado, a flag do GrowthBook ligada SO para a empresa do usuario.
test('a flag por empresa liga a tela React so para a empresa dela', function () {
    config(['mwart.backup_index.enabled' => false]);
    backupFlagPorEmpresa($this->biz->id);

    $page = backupPage($this);
    expect($page['component'])->toBe('Backup/Index');

    // outra empresa na flag: esta segue no Blade
    backupFlagPorEmpresa($this->biz->id + 100000);
    $r = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => backupInertiaVersion()])->get('/backup');
    $r->assertOk();
    expect($r->headers->get('x-inertia'))->toBeNull();
});

// Rota de fuga: `?classico=1` abre o Blade mesmo com a tela React ligada.
test('com ?classico=1 a rota abre o Blade mesmo com a tela ligada', function () {
    config(['mwart.backup_index.enabled' => true]);

    $r = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => backupInertiaVersion()])->get('/backup?classico=1');
    $r->assertOk();
    expect($r->headers->get('x-inertia'))->toBeNull();
});
