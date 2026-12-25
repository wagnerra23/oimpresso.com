<?php

declare(strict_types=1);

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Services\Menu\MenuPorRamo;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Nwidart\Modules\Facades\Module;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

// O TestCase já vem do tests/Pest.php (->in('Feature')); repetir aqui aborta a lane.
uses(DatabaseTransactions::class);

/**
 * Menu por ramo (ADR 0511 · UC-SHELL-18 a UC-SHELL-24).
 *
 * O contrato é um só: a chave muda a ARRUMAÇÃO do menu, nunca o que a pessoa alcança. Por isso a prova é
 * sempre contra o `shell.menu` de verdade, montado pelo AdminSidebarMenu e pelos módulos, e não contra uma
 * lista escrita aqui. Tenant 98 (ADR 0358).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do UltimatePOS (MySQL).');
    }
    $this->biz = $this->seededTenant();
    foreach (array_keys(Module::all()) as $nome) {
        $chave = strtolower($nome).'_version';
        if (empty(\App\System::getProperty($chave))) {
            DB::table('system')->insert(['key' => $chave, 'value' => 'teste']);
        }
    }
    config(['inertia.testing.ensure_pages_exist' => false]);
    $this->withoutVite();
});

/** @param  list<string>|null  $permissoes  nulo = administrador da empresa e da plataforma */
function ramoEntrar(object $test, ?array $permissoes = null): User
{
    $user = User::factory()->create(['business_id' => $test->biz->id]);
    if ($permissoes === null) {
        $user->assignRole(Role::firstOrCreate(['name' => 'Admin#'.$test->biz->id, 'business_id' => $test->biz->id, 'guard_name' => 'web'], ['is_default' => 0]));
        config(['constants.administrator_usernames' => $user->username]);
    } else {
        foreach ($permissoes as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $user->givePermissionTo($permissoes);
        config(['constants.administrator_usernames' => 'ninguem-'.uniqid()]);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    session(['user.business_id' => $test->biz->id, 'user.id' => $user->id, 'business.id' => $test->biz->id,
        // A Blade compilada guarda o formato de hora de quem a abriu primeiro: sem ele aqui, outro teste da lane leria "PM".
        'business' => ['id' => $test->biz->id, 'name' => 'Teste', 'currency_symbol' => 'R$', 'time_format' => 24, 'date_format' => 'd/m/Y']]);
    test()->actingAs($user);

    return $user;
}

function ramoLigar(object $test, bool $ligar = true): void
{
    app(FuncoesDaEmpresa::class)->definir((int) $test->biz->id, MenuPorRamo::AREA, MenuPorRamo::FUNCAO, $ligar);
}

/** O shell que o React recebe em /home. @return array<string, mixed> */
function ramoShell(): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    return (array) test()->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest'])
        ->get('/home')->assertOk()->json('props.shell');
}

/** @param  array<int, array<string, mixed>>  $menu  @return list<string> */
function ramoEnderecosDeHoje(array $menu): array
{
    $saida = [];
    $por = function (?string $h) use (&$saida): void {
        if ($h !== null && $h !== '' && preg_match('~^/?#$~', $h) !== 1) {
            $saida[$h] = true;
        }
    };
    foreach ($menu as $item) {
        $por($item['href'] ?? null);
        $por($item['primary']['href'] ?? null);
        foreach ([...($item['children'] ?? []), ...($item['ghosts'] ?? [])] as $x) {
            $por($x['href'] ?? null);
        }
    }

    return array_keys($saida);
}

/** @param  array<string, mixed>  $novo  @return array<string, list<string>> endereço => lugares em que aparece */
function ramoEnderecosDoNovo(array $novo): array
{
    $saida = [];
    foreach ([...$novo['topo'], ...array_merge(...array_column($novo['grupos'], 'lugares')), ['chave' => 'conta', 'telas' => $novo['conta'], 'acoes' => []]] as $lugar) {
        foreach ([...$lugar['telas'], ...$lugar['acoes']] as $t) {
            foreach (array_unique([$t['href'], ...array_column($t['dentro'] ?? [], 'href')]) as $h) {
                $saida[$h][] = $lugar['chave'];
            }
        }
    }

    return $saida;
}

it('UC-SHELL-18 · empresa sem a chave não recebe o menu por ramo, e o menu de hoje não muda com ela', function () {
    ramoEntrar($this);
    $antes = ramoShell();
    expect($antes['menu_novo'])->toBeNull()->and($antes['menu'])->not->toBeEmpty();

    ramoLigar($this);
    $depois = ramoShell();
    expect($depois['menu_novo'])->not->toBeNull()->and($depois['menu'])->toEqual($antes['menu']);
});

it('UC-SHELL-19 · nenhum endereço do menu de hoje se perde, e nenhum aparece em dois lugares', function () {
    ramoEntrar($this);
    ramoLigar($this);
    $shell = ramoShell();
    $novo = ramoEnderecosDoNovo($shell['menu_novo']);
    // A lista de clientes de hoje chega por um endereço que redireciona para /cliente.
    $hoje = array_diff(ramoEnderecosDeHoje($shell['menu']), ['/contacts?type=all']);

    expect(count($hoje))->toBeGreaterThan(150)
        ->and(array_values(array_diff($hoje, array_keys($novo))))->toBe([])
        ->and(array_filter($novo, fn (array $lugares) => count($lugares) > 1))->toBe([]);
});

it('UC-SHELL-20 · tela que o menu de hoje não publica só entra com a permissão da rota dela', function () {
    $enderecos = fn (array $shell) => array_keys(ramoEnderecosDoNovo($shell['menu_novo']));
    ramoLigar($this);

    ramoEntrar($this, ['customer.view_own', 'sell.view']);
    expect($enderecos(ramoShell()))->toContain('/cliente')->not->toContain('/customer-group')->not->toContain('/contacts/import')->not->toContain('/users');

    ramoEntrar($this, ['customer.view', 'customer.create', 'sell.view']);
    expect($enderecos(ramoShell()))->toContain('/customer-group')->toContain('/contacts/import')->not->toContain('/users');
});

it('UC-SHELL-20 · quem só vende abre tudo o que o menu mostra: nenhuma tela responde 403 ou 404', function () {
    ramoEntrar($this, ['sell.view', 'sell.create', 'direct_sell.view', 'customer.view', 'product.view']);
    ramoLigar($this);
    $enderecos = array_keys(ramoEnderecosDoNovo(ramoShell()['menu_novo']));
    session(['business' => ['time_format' => 24] + \App\Business::findOrFail($this->biz->id)->toArray() + ['currency_symbol' => 'R$'], 'currency' => ['symbol' => 'R$', 'code' => 'BRL', 'thousand_separator' => '.', 'decimal_separator' => ',']]);

    $barradas = [];
    foreach ($enderecos as $h) {
        $codigo = $this->flushHeaders()->get($h)->getStatusCode();
        if (in_array($codigo, [403, 404], true)) {
            $barradas[] = "{$codigo} {$h}";
        }
    }
    expect(count($enderecos))->toBeGreaterThan(8)->and($barradas)->toBe([]);
});

it('UC-SHELL-19 · no espaço da associação, o Início do próprio espaço abre o menu', function () {
    $pessoa = ramoEntrar($this, []);
    request()->attributes->set('espaco_da_empresa.'.$this->biz->id, 'associacao');
    app()->forgetInstance(\App\Services\Espaco\EspacoDaEmpresa::class);
    $hoje = [['label' => 'Início', 'href' => '/associacoes/inicio', 'inertia' => true, 'group' => 'landing']];

    $menu = app(\App\Services\Menu\MenuPorRamo::class)->montar([], $hoje, $pessoa, (int) $this->biz->id);

    expect($menu['topo'][0]['telas'])->toBe([['nome' => 'Início', 'href' => '/associacoes/inicio', 'inertia' => true]])
        ->and($menu['grupos'])->toBe([]);
});

it('UC-SHELL-20 · toda permissão que a config pede existe no sistema, e todo endereço leva a uma rota', function () {
    $telas = [];
    foreach (config('menu_novo.lugares') as $lugar) {
        foreach ([...$lugar['telas'], ...($lugar['acoes'] ?? [])] as $t) {
            array_push($telas, $t, ...($t['dentro'] ?? []));
        }
    }
    $pedidas = collect($telas)->flatMap(fn ($t) => $t['pede'] ?? [])->reject(fn ($p) => str_contains($p, ':') || $p === 'administrador')->flatMap(fn ($p) => explode('|', $p))->unique();
    $codigo = collect([base_path('app'), base_path('Modules'), base_path('database')]);
    foreach ($pedidas as $p) {
        $usa = $codigo->contains(fn ($d) => trim((string) shell_exec('grep -rlF --include=*.php '.escapeshellarg("'".$p."'").' '.escapeshellarg($d).' | grep -v menu_novo | head -1')) !== '');
        expect($usa)->toBeTrue("permissão {$p} não existe no código");
    }
    foreach (collect($telas)->pluck(1)->filter()->merge(config('menu_novo.antigas'))->unique() as $href) {
        $rota = Route::getRoutes()->match(\Illuminate\Http\Request::create($href, 'GET'));
        expect($rota->uri())->not->toBe('{fallbackPlaceholder}', $href);
    }
});

it('UC-SHELL-21 · tela antiga abre a atual só com a chave ligada, guardando a consulta', function () {
    ramoEntrar($this);
    expect($this->get('/warranties')->getStatusCode())->toBe(200);

    ramoLigar($this);
    $this->get('/warranties?x=1')->assertRedirect('/units?aba=garantias&x=1');
    // Pedido de dentro de outra tela (modal, tabela) e quem pede a antiga seguem na antiga.
    expect($this->get('/warranties', ['X-Requested-With' => 'XMLHttpRequest'])->isRedirection())->toBeFalse();
    $volta = $this->get('/warranties?classico=1');
    expect((string) $volta->headers->get('Location'))->not->toContain('/units');
});

it('UC-SHELL-21 · quem não tem a tela atual no menu fica na antiga', function () {
    ramoLigar($this);
    $menu = ['topo' => [], 'grupos' => [], 'conta' => []];
    expect(MenuPorRamo::atualDe('/warranties', $menu))->toBeNull()
        ->and(MenuPorRamo::atualDe('/sells', $menu))->toBeNull();
});

it('UC-SHELL-24 · conta que não é de pessoa da empresa (portal do contador) não recebe o menu nem a chave, e a página abre', function () {
    ramoEntrar($this);
    ramoLigar($this);
    $contador = new class extends \Illuminate\Foundation\Auth\User {};
    $contador->id = 1;
    request()->setLaravelSession(session()->driver());
    request()->setUserResolver(fn () => $contador);

    expect(\App\Http\Controllers\MenuPorRamoController::podeLigar(request()))->toBeFalse()
        ->and(app(\App\Services\ShellMenuBuilder::class)->porRamo(request()))->toBeNull();
});

it('UC-SHELL-24 · só o superadmin liga a chave, e ela vale para a empresa aberta', function () {
    $ligada = fn (int $biz) => app(MenuPorRamo::class)->ligado($biz);
    $biz = (int) $this->biz->id;

    ramoEntrar($this, ['business_settings.access']);
    $this->post('/menu-por-ramo', ['ligar' => true])->assertForbidden();
    expect(ramoShell()['menu_novo_chave'])->toBeNull()->and($ligada($biz))->toBeFalse();

    ramoEntrar($this);
    expect(ramoShell()['menu_novo_chave'])->toBeFalse();
    $this->post('/menu-por-ramo', ['ligar' => true])->assertRedirect();
    expect($ligada($biz))->toBeTrue()->and($ligada($biz + 1))->toBeFalse();
    $this->post('/menu-por-ramo', ['ligar' => false])->assertRedirect();
    expect($ligada($biz))->toBeFalse();
});
