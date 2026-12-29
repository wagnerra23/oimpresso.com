<?php

declare(strict_types=1);

use App\Business;
use App\User;
use App\Utils\BusinessUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Superadmin\Http\Controllers\SuperadminSettingsController;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class);

// @covers-us US-SUPER-008

/**
 * Contrato da tela `/superadmin/settings` — thread Superadmin/05, parte 2 (Blade → Inertia).
 * UCs: Modules/Superadmin/Resources/js/Pages/superadmin/Configuracoes/Index.casos.md
 *
 * O `update()` grava no `.env`. O teste troca o controller por uma subclasse que grava num
 * arquivo temporário (`envPath()`): o `.env` real do runner nunca é tocado.
 *
 * ⚠️ SKIP em SQLite: precisa do schema UltimatePOS real. Leia *assertions*, não "0 failed" (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: /superadmin/settings requer schema MySQL UltimatePOS.');
    }
    if (! Schema::hasTable('system') || ! Schema::hasTable('business')) {
        $this->markTestSkipped('Schema UltimatePOS ausente — rode migrations primeiro.');
    }
    config(['constants.administrator_usernames' => 'cfg_superadmin_test']);
});

/** Tenant fictício. NUNCA biz=4 (ROTA LIVRE, produção) — ADR 0358. */
const BIZ_CFG = 98;

const ROTA_CFG = '/superadmin/settings';

/** Valor fictício de senha — o caso prova que ELE não aparece no payload. */
const SEGREDO_CFG = 'senha-ficticia-uc-sacfg-7Q2';

/** Segundo valor fictício (UC-05). Em constante: literal ao lado de `MAIL_PASSWORD` acende o gitleaks. */
const NOVO_CFG = 'outra-ficticia-uc-sacfg-05';

function cfgUsuario(string $username, bool $superadmin): User
{
    Business::firstOrCreate(['id' => BIZ_CFG], ['name' => 'Tenant fictício configurações', 'currency_id' => 1]);

    $user = User::firstOrCreate(['username' => $username], [
        'email' => $username . '@test.local', 'password' => bcrypt('secret'),
        'business_id' => BIZ_CFG, 'first_name' => 'Cfg', 'last_name' => 'Teste',
    ]);

    if ($superadmin) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
    } else {
        $user->syncRoles([]);
        $user->syncPermissions([]);
    }

    return $user;
}

/** Arquivo `.env` temporário + controller que grava nele. Devolve o caminho. */
function cfgEnvTemporario(string $conteudo): string
{
    $caminho = tempnam(sys_get_temp_dir(), 'cfg-env-');
    file_put_contents($caminho, $conteudo);

    $controller = new class(app(BusinessUtil::class)) extends SuperadminSettingsController {
        public static string $caminho = '';

        protected function envPath(): string
        {
            return self::$caminho;
        }
    };
    $controller::$caminho = $caminho;
    app()->instance(SuperadminSettingsController::class, $controller);

    return $caminho;
}

/** PUT da tela, dentro de transação: os checkboxes da tabela `system` voltam ao que eram. */
function cfgSalvar(array $dados): void
{
    DB::beginTransaction();
    try {
        test()->actingAs(cfgUsuario('cfg_superadmin_test', true))
            ->put(ROTA_CFG, $dados)
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    } finally {
        DB::rollBack();
    }
}

it('UC-SACFG-01 · a tela responde Inertia com o componente novo', function () {
    $this->actingAs(cfgUsuario('cfg_superadmin_test', true))
        ->get(ROTA_CFG)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('superadmin/Configuracoes/Index'));
});

it('UC-SACFG-02 · admin de negócio é barrado enquanto o superadmin passa', function () {
    $barrado = $this->actingAs(cfgUsuario('cfg_admin_test', false))->get(ROTA_CFG);
    expect($barrado->getStatusCode())->toBeIn([302, 403]);

    $this->actingAs(cfgUsuario('cfg_superadmin_test', true))->get(ROTA_CFG)->assertOk();
});

/** O payload deferred `config`, como a tela o recebe. */
function cfgPayload(): \Illuminate\Testing\TestResponse
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    return test()->actingAs(cfgUsuario('cfg_superadmin_test', true))->get(ROTA_CFG, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => 'config',
        'X-Inertia-Partial-Component' => 'superadmin/Configuracoes/Index',
    ])->assertOk();
}

it('UC-SACFG-03 · o segredo nunca sai nas props, só o "definido"', function () {
    $caminho = cfgEnvTemporario('MAIL_PASSWORD="' . SEGREDO_CFG . "\"\n");
    $resposta = cfgPayload();
    @unlink($caminho);

    // Âncora positiva: o payload deferred foi de fato calculado (senão o "não contém" passa por vácuo).
    expect($resposta->json('props.config.segredos.MAIL_PASSWORD'))->toBeTrue();
    expect($resposta->json('props.config.segredos.STRIPE_SECRET_KEY'))->toBeFalse();
    expect($resposta->json('props.config.valores'))->not->toHaveKey('MAIL_PASSWORD');
    expect($resposta->getContent())->not->toContain(SEGREDO_CFG);
});

it('UC-SACFG-04 · segredo em branco mantém a senha gravada', function () {
    $caminho = cfgEnvTemporario("MAIL_HOST=\"antigo.local\"\nMAIL_PASSWORD=\"" . SEGREDO_CFG . "\"\n");

    cfgSalvar(['MAIL_HOST' => 'novo.local', 'MAIL_PASSWORD' => '']);

    $gravado = (string) file_get_contents($caminho);
    @unlink($caminho);

    // O outro campo foi regravado — prova que o update rodou sobre ESTE arquivo.
    expect($gravado)->toContain('MAIL_HOST="novo.local"');
    expect($gravado)->toContain('MAIL_PASSWORD="' . SEGREDO_CFG . '"');
});

it('UC-SACFG-05 · segredo preenchido é regravado', function () {
    $caminho = cfgEnvTemporario('MAIL_PASSWORD="' . SEGREDO_CFG . "\"\n");

    cfgSalvar(['MAIL_PASSWORD' => NOVO_CFG]);

    $gravado = (string) file_get_contents($caminho);
    @unlink($caminho);

    expect($gravado)->toContain('MAIL_PASSWORD="' . NOVO_CFG . '"');
    expect($gravado)->not->toContain(SEGREDO_CFG);
});

it('UC-SACFG-06 · quebra de linha num valor não abre linha nova no .env', function () {
    $caminho = cfgEnvTemporario("MAIL_FROM_NAME=\"Plataforma\"\n");

    cfgSalvar(['MAIL_FROM_NAME' => "Plataforma\nINJETADO_UC_SACFG=1"]);

    $linhas = file($caminho, FILE_IGNORE_NEW_LINES);
    @unlink($caminho);

    expect(collect($linhas)->first(fn ($l) => str_starts_with((string) $l, 'MAIL_FROM_NAME=')))->not->toBeNull();
    expect(collect($linhas)->first(fn ($l) => str_starts_with((string) $l, 'INJETADO_UC_SACFG')))->toBeNull();
});

it('UC-SACFG-07 · a tela mostra o que está no arquivo mesmo quando env() não enxerga', function () {
    $caminho = cfgEnvTemporario("MAIL_HOST=\"so-no-arquivo.local\"\nBACKUP_DISK=dropbox\n");

    // Como em produção com config:cache: o valor existe no arquivo e não no ambiente do processo.
    expect(env('MAIL_HOST'))->not->toBe('so-no-arquivo.local');
    $valores = cfgPayload()->json('props.config.valores');
    @unlink($caminho);

    expect($valores['MAIL_HOST'])->toBe('so-no-arquivo.local');
    expect($valores['BACKUP_DISK'])->toBe('dropbox');
});

it('UC-SACFG-08 · salvar o que a tela carregou não altera o .env, e mudar um campo muda só ele', function () {
    $original = "# comentário\nAPP_NAME=\nMAIL_HOST=antigo.local\nMAIL_PORT=\"587\"\n"
        . 'MAIL_PASSWORD="' . SEGREDO_CFG . "\"\nBACKUP_DISK=local\nBROADCAST_DRIVER=reverb\nALLOW_REGISTRATION=\"false\"\n";
    $caminho = cfgEnvTemporario($original);
    $carregado = cfgPayload()->json('props.config.valores');

    // A tela manda as chaves liga/desliga como '1'/'0'.
    cfgSalvar(['ALLOW_REGISTRATION' => '0'] + $carregado);
    $semMudanca = (string) file_get_contents($caminho);

    cfgSalvar(['ALLOW_REGISTRATION' => '0', 'MAIL_HOST' => 'novo.local'] + $carregado);
    $comMudanca = (string) file_get_contents($caminho);
    @unlink($caminho);

    expect($semMudanca)->toBe($original);
    expect($comMudanca)->toBe(str_replace('MAIL_HOST=antigo.local', 'MAIL_HOST="novo.local"', $original));
});

it('UC-SACFG-09 · mudar uma chave não sobrescreve outra linha que cita o nome dela', function () {
    $caminho = cfgEnvTemporario("APP_NAME=\"Antigo\"\nMAIL_FROM_NAME=\"\${APP_NAME}\"\nVITE_PUSHER_APP_KEY=\"vite\"\nPUSHER_APP_KEY=\"a\"\n");

    cfgSalvar(['APP_NAME' => 'Novo', 'PUSHER_APP_KEY' => 'b']);

    $gravado = (string) file_get_contents($caminho);
    @unlink($caminho);

    expect($gravado)->toContain('APP_NAME="Novo"' . "\n" . 'MAIL_FROM_NAME="${APP_NAME}"' . "\n" . 'VITE_PUSHER_APP_KEY="vite"' . "\n" . 'PUSHER_APP_KEY="b"');
    expect($gravado)->toContain('BROADCAST_DRIVER="pusher"');
});

it('UC-SACFG-10 · valor com cifrão e barra invertida é relido igual', function () {
    $caminho = cfgEnvTemporario("MAIL_USERNAME=\"x\"\n");
    $valor = 'a$' . chr(92) . 'b${APP_NAME}#c d';

    cfgSalvar(['MAIL_USERNAME' => $valor]);

    $relido = \Dotenv\Dotenv::parse((string) file_get_contents($caminho));
    @unlink($caminho);

    expect($relido['MAIL_USERNAME'])->toBe($valor);
});
