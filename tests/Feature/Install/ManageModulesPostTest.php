<?php

/**
 * /manage-modules — instalar / desinstalar / atualizar por POST + CSRF.
 *
 * 2026-10-14 (playbook modulos/04): a tela AdminLTE saiu; /manage-modules redireciona para
 * /modulos. O censo e as guardas abaixo seguem valendo — são do InstallController de cada
 * módulo, não da tela.
 *
 * A tela montava <a href> (GET) para as ações de cada módulo nWidart; GET que muda estado
 * é alvo de CSRF e de prefetch. Agora a tela usa <form method="POST"> + @csrf quando o
 * módulo REGISTRA POST na mesma URL — decidido pelo router (ModulesController::aceitaPost),
 * não por lista à mão — e mantém o link GET nos que ainda só têm GET (senão 405).
 *
 * DB-less: só router, reflexão e render de partial. Roda na lane sqlite.
 */

use App\Http\Controllers\Install\ModulesController;
use Illuminate\Support\Facades\Route;

function manageModulesUrl(string $modulo, string $metodo): string
{
    try {
        return action('\Modules\\'.$modulo.'\Http\Controllers\InstallController@'.$metodo);
    } catch (\Throwable $e) {
        return '#';
    }
}

function manageModulesCorpo(string $classe, string $metodo): string
{
    $ref = new ReflectionMethod($classe, $metodo);
    $linhas = file($ref->getFileName());

    return implode('', array_slice($linhas, $ref->getStartLine() - 1, $ref->getEndLine() - $ref->getStartLine() + 1));
}

/** Censo derivado do router: [modulo => [acao => aceitaPost]] para módulos com InstallController. */
function manageModulesCenso(): array
{
    $censo = [];
    foreach (array_keys(json_decode(file_get_contents(base_path('modules_statuses.json')), true)) as $modulo) {
        if (! class_exists('Modules\\'.$modulo.'\\Http\\Controllers\\InstallController')) {
            continue;
        }
        foreach (['index' => 'install', 'uninstall' => 'uninstall', 'update' => 'update'] as $metodo => $acao) {
            $censo[$modulo][$acao] = ModulesController::aceitaPost(manageModulesUrl($modulo, $metodo));
        }
    }

    return $censo;
}

it('aceitaPost pergunta ao router: módulo migrado aceita, GET-only não, # não', function () {
    expect(ModulesController::aceitaPost(url('connector/install/uninstall')))->toBeTrue();
    expect(ModulesController::aceitaPost(url('arquivos/install/update')))->toBeTrue();
    expect(ModulesController::aceitaPost(url('arquivos/install')))->toBeTrue();

    // URL sem rota POST (405/404) não conta.
    expect(ModulesController::aceitaPost(url('manage-modules/inexistente/install/uninstall')))->toBeFalse();
    expect(ModulesController::aceitaPost('#'))->toBeFalse();
    // Rota POST que não é de InstallController de módulo não conta.
    expect(ModulesController::aceitaPost(url('manage-modules')))->toBeFalse();
});

it('o censo derivado: todo módulo com InstallController aceita POST nas 3 ações', function () {
    $censo = manageModulesCenso();

    expect(count($censo))->toBeGreaterThan(10);
    foreach ($censo as $modulo => $acoes) {
        foreach ($acoes as $acao => $aceita) {
            expect($aceita)->toBeTrue("{$modulo} {$acao} ainda só aceita GET");
        }
    }
});

it('POST na rota de um módulo migrado cai no método que executa a ação', function () {
    $rota = Route::getRoutes()->match(\Illuminate\Http\Request::create(url('connector/install/uninstall'), 'POST'));

    expect($rota->getActionName())->toBe('Modules\Connector\Http\Controllers\InstallController@uninstall');
});

it('nos módulos cujo uninstall/update aceita POST, o GET da mesma URL não executa', function () {
    foreach (manageModulesCenso() as $modulo => $acoes) {
        $classe = 'Modules\\'.$modulo.'\\Http\\Controllers\\InstallController';
        foreach (['index' => 'install', 'uninstall' => 'uninstall', 'update' => 'update'] as $metodo => $chave) {
            if (! $acoes[$chave]) {
                continue;
            }
            $get = Route::getRoutes()->match(\Illuminate\Http\Request::create(manageModulesUrl($modulo, $metodo), 'GET'));
            if (! str_ends_with($get->getActionName(), '@'.$metodo)) {
                continue; // GET vai para outro método — não é o mesmo endpoint.
            }

            $corpo = manageModulesCorpo($classe, $metodo);
            // Guarda inline (Connector/Arquivos) ou via trait InstalacaoSoPorPost.
            $guarda = strpos($corpo, "isMethod('post')");
            if ($guarda === false) {
                $guarda = strpos($corpo, 'confirmacaoSeNaoForPost(');
            }
            expect($guarda)->not->toBeFalse("{$modulo}@{$metodo} aceita POST mas executa no GET");

            $acao = strpos($corpo, 'parent::'.$metodo.'(');
            if ($acao === false) {
                // Controller que não estende o base: a guarda é a 1ª instrução do método.
                $primeira = ltrim(substr($corpo, strpos($corpo, '{') + 1));
                expect($primeira)->toStartWith('if ($confirmacao = $this->confirmacaoSeNaoForPost(');

                continue;
            }
            expect($guarda)->toBeLessThan($acao);
        }
    }
});

// A tela AdminLTE de /manage-modules saiu (playbook modulos/04, PR-8). O GET fica como
// redirecionamento para /modulos: os InstallController de módulo voltam para cá por
// action([ModulesController::class, 'index']), e sem rota o action() lança.

it('/manage-modules só responde GET, e o GET cai no redirecionamento', function () {
    $get = Route::getRoutes()->match(\Illuminate\Http\Request::create(url('manage-modules'), 'GET'));
    expect($get->getActionName())->toBe(ModulesController::class.'@index');

    // As ações da tela antiga (ativar/desativar por PUT, apagar por DELETE) não existem mais.
    foreach (['PUT' => 'manage-modules/Crm', 'DELETE' => 'manage-modules/destroy/Crm'] as $metodo => $uri) {
        $existe = true;
        try {
            Route::getRoutes()->match(\Illuminate\Http\Request::create(url($uri), $metodo));
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $existe = false;
        }
        expect($existe)->toBeFalse("{$metodo} {$uri} ainda tem rota");
    }

    // Os instaladores de módulo continuam conseguindo montar a URL de volta.
    expect(action([ModulesController::class, 'index']))->toBe(url('manage-modules'));
});

it('o redirecionamento vai para /modulos e leva junto o status que o instalador gravou', function () {
    session()->flash('status', ['success' => 1, 'msg' => 'Módulo X instalado com sucesso.']);
    session()->ageFlashData(); // simula a requisição seguinte, que é a de /manage-modules

    $resposta = app(ModulesController::class)->index();

    expect($resposta->getStatusCode())->toBe(301);
    expect($resposta->getTargetUrl())->toBe(route('modules.index'));
    expect(session('_flash.new'))->toContain('status');
    expect(session('status.msg'))->toBe('Módulo X instalado com sucesso.');
});

it('as views da tela antiga foram apagadas — inclusive a de confirmação (2026-12-02: GET redireciona pro /modulos)', function () {
    expect(file_exists(resource_path('views/install/modules/index.blade.php')))->toBeFalse();
    expect(file_exists(resource_path('views/install/modules/partials/acao.blade.php')))->toBeFalse();
    expect(file_exists(resource_path('views/install/modules/confirmar.blade.php')))->toBeFalse();
});
