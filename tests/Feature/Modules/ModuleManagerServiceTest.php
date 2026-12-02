<?php

declare(strict_types=1);

use App\Http\Controllers\BaseModuleInstallController;
use App\Services\ModuleManagerService;
use Illuminate\Support\Facades\File;

// Tests\TestCase já aplicado globalmente em tests/Pest.php. NÃO redeclarar.

/**
 * ModuleManagerService — ciclo de vida dos módulos nWidart (US-SUPER-006).
 *
 * Roda 100% em SANDBOX (diretório temporário + statuses próprio): nenhum teste daqui toca o
 * `Modules/` nem o `modules_statuses.json` REAIS do repo. É por isso que o construtor recebe
 * os dois paths — o rascunho [CC] fazia backup/restore do arquivo de verdade, o que deixa o
 * repo com módulo desligado se um teste morrer no meio.
 *
 * Sem banco: o service é filesystem-only. Nenhum tenant envolvido (a tela é app-wide
 * cross-tenant por desenho — ver Index.charter.md).
 *
 * FICA EM tests/Feature/ de propósito: `tests/Pest.php` só liga `Tests\TestCase` em
 * Feature/Browser/KB. Teste estilo Pest em `tests/Unit/` roda sem container Laravel — os 22
 * arquivos PHP de lá que precisam do app usam classe clássica (`extends Tests\TestCase`),
 * nenhum usa `uses(TestCase::class)`. Como este arquivo usa `storage_path()` e a facade
 * `File`, em `tests/Unit/Services/` ele quebraria.
 *
 * UCs: 05, 07, 11, 12, 13, 14, 17, 18, 19, 20, 21.
 *
 * @see app/Services/ModuleManagerService.php
 * @see resources/js/Pages/Modules/Index.casos.md
 */

/** Cria um módulo fake no sandbox. */
function fakeModule(string $dir, string $name, array $json = [], int $migrations = 0, bool $dataController = false): void
{
    $path = $dir . DIRECTORY_SEPARATOR . $name;
    File::makeDirectory($path, 0777, true);

    if ($json !== []) {
        File::put($path . DIRECTORY_SEPARATOR . 'module.json', json_encode($json));
    }

    if ($migrations > 0) {
        $mig = $path . '/Database/Migrations';
        File::makeDirectory($mig, 0777, true);
        for ($i = 1; $i <= $migrations; $i++) {
            File::put($mig . "/2026_01_0{$i}_000000_criar_tabela.php", '<?php // fixture');
        }
    }

    if ($dataController) {
        $ctrl = $path . '/Http/Controllers';
        File::makeDirectory($ctrl, 0777, true);
        File::put($ctrl . '/DataController.php', '<?php // fixture');
    }
}

beforeEach(function () {
    $this->sandbox = storage_path('framework/testing/modmgr-' . uniqid());
    $this->statuses = $this->sandbox . DIRECTORY_SEPARATOR . 'modules_statuses.json';
    File::makeDirectory($this->sandbox . DIRECTORY_SEPARATOR . 'Modules', 0777, true);
    $this->modulesDir = $this->sandbox . DIRECTORY_SEPARATOR . 'Modules';

    $this->svc = fn () => new ModuleManagerService($this->modulesDir, $this->statuses);
});

afterEach(function () {
    File::deleteDirectory($this->sandbox);
});

it('UC-MOD-05 · ordena ativos primeiro, depois área, depois nome', function () {
    // guessArea: 'crm' => Comercial · 'repair' => Operações · 'jana' => IA · sem keyword => Outros
    fakeModule($this->modulesDir, 'Repair', ['alias' => 'repair']);   // Operações, ativo
    fakeModule($this->modulesDir, 'Crm', ['alias' => 'crm']);         // Comercial, ativo
    fakeModule($this->modulesDir, 'Jana', ['alias' => 'jana']);       // IA, INATIVO
    File::put($this->statuses, json_encode(['Repair' => true, 'Crm' => true, 'Jana' => false]));

    $rows = ($this->svc)()->list();

    // ativos antes de inativos
    $ativos = array_map(fn ($m) => $m['active'], $rows);
    expect($ativos)->toBe([true, true, false]);

    // entre os ativos, área alfabética: Comercial (Crm) < Operações (Repair)
    expect(array_column($rows, 'name'))->toBe(['Crm', 'Repair', 'Jana']);
})->group('modules');

it('UC-MOD-07 · módulo com pasta mas ausente do statuses vem como não registrado e inativo', function () {
    fakeModule($this->modulesDir, 'Orfao', ['alias' => 'orfao']);
    File::put($this->statuses, json_encode(['OutroQualquer' => true]));

    $row = collect(($this->svc)()->list())->firstWhere('name', 'Orfao');

    expect($row['registered'])->toBeFalse()
        ->and($row['active'])->toBeFalse();
})->group('modules');

it('UC-MOD-11 · alternar grava a flag daquele módulo e não toca as outras chaves', function () {
    fakeModule($this->modulesDir, 'Alvo', ['alias' => 'alvo']);
    fakeModule($this->modulesDir, 'Vizinho', ['alias' => 'vizinho']);
    File::put($this->statuses, json_encode(['Alvo' => false, 'Vizinho' => true]));

    ($this->svc)()->setActive('Alvo', true);
    expect(json_decode(File::get($this->statuses), true))->toBe(['Alvo' => true, 'Vizinho' => true]);

    ($this->svc)()->setActive('Alvo', false);
    expect(json_decode(File::get($this->statuses), true))->toBe(['Alvo' => false, 'Vizinho' => true]);
})->group('modules');

it('UC-MOD-11 · alternar módulo inexistente é recusado antes de escrever qualquer coisa', function () {
    File::put($this->statuses, json_encode(['Alvo' => true]));

    expect(fn () => ($this->svc)()->setActive('NaoExiste', true))
        ->toThrow(InvalidArgumentException::class);

    expect(json_decode(File::get($this->statuses), true))->toBe(['Alvo' => true]);
})->group('modules');

it('UC-MOD-12 · install de módulo inexistente é recusado e não altera o JSON', function () {
    File::put($this->statuses, json_encode(['Alvo' => true]));
    $antes = File::get($this->statuses);

    expect(fn () => ($this->svc)()->install('NaoExiste', null))
        ->toThrow(InvalidArgumentException::class);

    expect(File::get($this->statuses))->toBe($antes);
})->group('modules');

it('UC-MOD-13 - install que falha no migrate NAO deixa o modulo marcado como ativo', function () {
    // Era caracterizacao do defeito ate 2026-08-19 (P1). Agora exige o comportamento certo:
    // migrate de modulo que o nWidart nao conhece falha, e a flag tem que voltar ao que era.
    fakeModule($this->modulesDir, 'ModuloFantasma', ['alias' => 'modulofantasma'], 1);
    File::put($this->statuses, json_encode(['ModuloFantasma' => false]));

    $result = ($this->svc)()->install('ModuloFantasma', null);

    expect($result['success'])->toBeFalse('migrate de modulo nao registrado tem que falhar')
        ->and(json_decode(File::get($this->statuses), true)['ModuloFantasma'])
        ->toBeFalse('install que falhou nao pode deixar o modulo marcado como ativo');
})->group('modules');

it('UC-MOD-13 - reinstalar que falha preserva o modulo ATIVO, nao o derruba', function () {
    // O patch [CC] propunha setActive(false) no catch. Isso conserta o caso "instalar" e
    // QUEBRA o caso "reinstalar": um modulo que ja estava ativo e funcionando seria
    // desativado por causa de um migrate que falhou. O certo e restaurar o estado ANTERIOR.
    fakeModule($this->modulesDir, 'ModuloFantasma', ['alias' => 'modulofantasma'], 1);
    File::put($this->statuses, json_encode(['ModuloFantasma' => true]));

    $result = ($this->svc)()->install('ModuloFantasma', null);

    expect($result['success'])->toBeFalse()
        ->and(json_decode(File::get($this->statuses), true)['ModuloFantasma'])
        ->toBeTrue('reinstalar que falha nao pode derrubar modulo que ja estava ativo');
})->group('modules');

it('UC-MOD-20 - modulo sem module.json aparece Com erro, nao silenciosamente OK', function () {
    fakeModule($this->modulesDir, 'SemJson', []); // sem module.json
    File::put($this->statuses, json_encode(['SemJson' => true]));

    $row = collect(($this->svc)()->list())->firstWhere('name', 'SemJson');

    expect($row['error'])->toContain('module.json ausente');
})->group('modules');

it('UC-MOD-20 - module.json malformado aparece Com erro (json_decode nao lanca)', function () {
    $path = $this->modulesDir . DIRECTORY_SEPARATOR . 'JsonQuebrado';
    File::makeDirectory($path, 0777, true);
    File::put($path . DIRECTORY_SEPARATOR . 'module.json', '{ "alias": "quebrado", ');
    File::put($this->statuses, json_encode(['JsonQuebrado' => true]));

    $row = collect(($this->svc)()->list())->firstWhere('name', 'JsonQuebrado');

    // prefixo sem acento: a mensagem do Service e 'module.json invalido: <motivo>' com acento
    // no 'a'; casar pelo prefixo evita depender do encoding do assert.
    expect($row['error'])->toContain('module.json inv');
})->group('modules');

it('UC-MOD-20 - module.json sem providers[] aparece Com erro (o modulo nao carrega)', function () {
    fakeModule($this->modulesDir, 'SemProviders', ['alias' => 'semproviders']);
    fakeModule($this->modulesDir, 'ComProviders', ['alias' => 'comproviders', 'providers' => ['X\Y\Z']]);
    File::put($this->statuses, json_encode(['SemProviders' => true, 'ComProviders' => true]));

    $byName = collect(($this->svc)()->list())->keyBy('name');

    expect($byName['SemProviders']['error'])->toContain('providers')
        ->and($byName['ComProviders']['error'])->toBeNull();
})->group('modules');

it('UC-MOD-14 · desativar preserva as tabelas: uninstall só derruba a flag', function () {
    fakeModule($this->modulesDir, 'Alvo', ['alias' => 'alvo'], 2);
    File::put($this->statuses, json_encode(['Alvo' => true]));

    ($this->svc)()->uninstall('Alvo');

    expect(json_decode(File::get($this->statuses), true))->toBe(['Alvo' => false])
        ->and(File::isDirectory($this->modulesDir . '/Alvo/Database/Migrations'))->toBeTrue();
})->group('modules');

it('UC-MOD-17 - versao vem do module.json quando declarada', function () {
    fakeModule($this->modulesDir, 'ComVersao', ['alias' => 'comversao', 'version' => '2.1.0']);
    File::put($this->statuses, json_encode(['ComVersao' => true]));

    $row = collect(($this->svc)()->list())->firstWhere('name', 'ComVersao');

    expect($row['version'])->toBe('2.1.0');
})->group('modules');

it('UC-MOD-17 - sem versao em lugar nenhum, a linha devolve null (a tela mostra "—")', function () {
    // Antes o fallback era '0.0' -- numero falso em 32 linhas. Decisao D1 [W] 2026-08-20:
    // sem dado, a coluna diz "—". `null` e o que a tela usa pra distinguir.
    fakeModule($this->modulesDir, 'SemVersaoNenhuma', ['alias' => 'semversaonenhuma']);
    File::put($this->statuses, json_encode(['SemVersaoNenhuma' => true]));

    $row = collect(($this->svc)()->list())->firstWhere('name', 'SemVersaoNenhuma');

    expect($row['version'])->toBeNull()
        ->and($row['version'])->not->toBe('0.0');
})->group('modules');

it('UC-MOD-17 - versao INSTALADA aparece quando o module.json nao declara', function () {
    if (! \Illuminate\Support\Facades\Schema::hasTable('system')) {
        test()->markTestSkipped('tabela `system` ausente nesta base — nao da pra medir');
    }

    fakeModule($this->modulesDir, 'InstaladoX', ['alias' => 'instaladox']);
    File::put($this->statuses, json_encode(['InstaladoX' => true]));

    \App\System::updateOrCreate(['key' => 'instaladox_version'], ['value' => '3.7']);

    try {
        $row = collect(($this->svc)()->list())->firstWhere('name', 'InstaladoX');
        expect($row['version'])->toBe('3.7');
    } finally {
        \App\System::where('key', 'instaladox_version')->delete();
    }
})->group('modules');

it('UC-MOD-17 - modulo RENOMEADO acha a versao pela chave do ALIAS', function () {
    // O caso real: `Forja` nao tem `forja_version`, mas tem `projectmgmt_version` = 0.1, e o
    // module.json dele documenta essa row como "legacy por compat". Sem o passo do alias o
    // modulo apareceria sem versao tendo uma -- e o comando de carimbo o rebaixaria pra 1.0.
    if (! \Illuminate\Support\Facades\Schema::hasTable('system')) {
        test()->markTestSkipped('tabela `system` ausente nesta base — nao da pra medir');
    }

    fakeModule($this->modulesDir, 'NomeNovo', ['alias' => 'nomeantigo']);
    File::put($this->statuses, json_encode(['NomeNovo' => true]));

    \App\System::updateOrCreate(['key' => 'nomeantigo_version'], ['value' => '0.1']);

    try {
        $row = collect(($this->svc)()->list())->firstWhere('name', 'NomeNovo');
        expect($row['version'])->toBe('0.1');
    } finally {
        \App\System::where('key', 'nomeantigo_version')->delete();
    }
})->group('modules');

it('UC-MOD-18 · sinaliza has_datacontroller, que é o que faz o módulo montar item na sidebar', function () {
    fakeModule($this->modulesDir, 'ComMenu', ['alias' => 'commenu'], 0, true);
    fakeModule($this->modulesDir, 'SemMenu', ['alias' => 'semmenu'], 0, false);
    File::put($this->statuses, json_encode(['ComMenu' => true, 'SemMenu' => true]));

    $byName = collect(($this->svc)()->list())->keyBy('name');

    expect($byName['ComMenu']['has_datacontroller'])->toBeTrue()
        ->and($byName['SemMenu']['has_datacontroller'])->toBeFalse();
})->group('modules');

it('UC-MOD-19 · conta as migrations do módulo e marca has_migrations', function () {
    fakeModule($this->modulesDir, 'ComMig', ['alias' => 'commig'], 3);
    fakeModule($this->modulesDir, 'SemMig', ['alias' => 'semmig'], 0);
    File::put($this->statuses, json_encode([]));

    $byName = collect(($this->svc)()->list())->keyBy('name');

    expect($byName['ComMig']['migration_count'])->toBe(3)
        ->and($byName['ComMig']['has_migrations'])->toBeTrue()
        ->and($byName['SemMig']['migration_count'])->toBe(0)
        ->and($byName['SemMig']['has_migrations'])->toBeFalse();
})->group('modules');

// ─── UC-MOD-21 · Instalar pelo /modulos usa a rotina do InstallController ───────────────────
//
// Achado de produção [W] 2026-12-02: "Reinstalar" no /modulos rodava migrate + <alias>:install
// mas NÃO gravava `system.<key>_version` — o módulo ficava "Ativo" com "versão —" e sumia do
// menu (ModuleUtil::isModuleInstalled lê essa chave). Agora o service DELEGA à rotina única
// BaseModuleInstallController::executarInstalacao(), a mesma do POST <prefix>/install.

/** InstallController-base dublê: migrations viram um flag (sem nWidart), sem module:publish. */
class InstallControllerRotinaFalsa extends BaseModuleInstallController
{
    public bool $migrou = false;

    public bool $falhar = false;

    protected function moduleName(): string
    {
        return 'ModuloRotina';
    }

    protected function moduleSystemKey(): string
    {
        return 'modulorotina';
    }

    protected function moduleVersion(): string
    {
        return '4.2';
    }

    protected function shouldPublishModule(): bool
    {
        return false;
    }

    protected function rodarMigrations(): void
    {
        if ($this->falhar) {
            throw new \RuntimeException('migration quebrou');
        }
        $this->migrou = true;
    }
}

/** Service do sandbox que resolve o dublê como instalador de `ModuloRotina`. */
function serviceComInstalador(string $modulesDir, string $statuses, BaseModuleInstallController $instalador): ModuleManagerService
{
    return new class($modulesDir, $statuses, $instalador) extends ModuleManagerService
    {
        public function __construct(string $d, string $s, private BaseModuleInstallController $instalador)
        {
            parent::__construct($d, $s);
        }

        protected function instaladorDoModulo(string $name): ?BaseModuleInstallController
        {
            return $name === 'ModuloRotina' ? $this->instalador : null;
        }
    };
}

it('UC-MOD-21 · instalar pelo /modulos grava <key>_version — a linha deixa de dizer "não instalado"', function () {
    if (! \Illuminate\Support\Facades\Schema::hasTable('system')) {
        test()->markTestSkipped('tabela `system` ausente nesta base — nao da pra medir');
    }

    fakeModule($this->modulesDir, 'ModuloRotina', ['alias' => 'modulorotina', 'providers' => ['X']]);
    File::put($this->statuses, json_encode(['ModuloRotina' => false]));
    \App\System::where('key', 'modulorotina_version')->delete();

    $instalador = new InstallControllerRotinaFalsa();
    $svc = serviceComInstalador($this->modulesDir, $this->statuses, $instalador);

    try {
        $antes = collect($svc->list())->firstWhere('name', 'ModuloRotina');
        expect($antes['installed_version'])->toBeNull('sem <key>_version o módulo NÃO está instalado')
            ->and($antes['has_installer'])->toBeTrue();

        $result = $svc->install('ModuloRotina', null);

        expect($result['success'])->toBeTrue()
            ->and($result['version_key'])->toBe('modulorotina_version')
            ->and($instalador->migrou)->toBeTrue('a rotina do InstallController tem que ter rodado')
            ->and(\App\System::getProperty('modulorotina_version'))->toBe('4.2')
            ->and(json_decode(File::get($this->statuses), true)['ModuloRotina'])->toBeTrue();

        $depois = collect($svc->list())->firstWhere('name', 'ModuloRotina');
        expect($depois['installed_version'])->toBe('4.2');
    } finally {
        \App\System::where('key', 'modulorotina_version')->delete();
    }
})->group('modules');

it('UC-MOD-21 · rotina que falha não grava versão e devolve o módulo ao estado anterior', function () {
    if (! \Illuminate\Support\Facades\Schema::hasTable('system')) {
        test()->markTestSkipped('tabela `system` ausente nesta base — nao da pra medir');
    }

    fakeModule($this->modulesDir, 'ModuloRotina', ['alias' => 'modulorotina', 'providers' => ['X']]);
    File::put($this->statuses, json_encode(['ModuloRotina' => false]));
    \App\System::where('key', 'modulorotina_version')->delete();

    $instalador = new InstallControllerRotinaFalsa();
    $instalador->falhar = true;

    try {
        $result = serviceComInstalador($this->modulesDir, $this->statuses, $instalador)->install('ModuloRotina', null);

        expect($result['success'])->toBeFalse()
            ->and($result['output'])->toContain('migration quebrou')
            ->and(\App\System::getProperty('modulorotina_version'))->toBeNull()
            ->and(json_decode(File::get($this->statuses), true)['ModuloRotina'])->toBeFalse();
    } finally {
        \App\System::where('key', 'modulorotina_version')->delete();
    }
})->group('modules');

it('UC-MOD-21 · o service acha o InstallController-base real do módulo (e só o base)', function () {
    $svc = new ModuleManagerService();
    $resolve = (new ReflectionMethod($svc, 'instaladorDoModulo'))->getClosure($svc);

    // Estende o base → a rotina que grava <key>_version é dele.
    expect($resolve('Crm'))->toBeInstanceOf(BaseModuleInstallController::class)
        ->and($resolve('Crm')->chaveVersao())->toBe('crm_version');

    // InstallController próprio (não estende o base) → caminho antigo do service.
    expect($resolve('Compras'))->toBeNull();
    // Sem InstallController → caminho antigo.
    expect($resolve('NaoExiste'))->toBeNull();

    // O aviso do Connector (regera chaves OAuth) chega ao diálogo do /modulos.
    expect($resolve('Connector')->avisoInstalacao())->toContain('passport:install');
})->group('modules');
