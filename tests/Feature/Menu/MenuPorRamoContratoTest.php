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

it('UC-SHELL-18 · toda empresa abre no menu por ramo, com o que estiver gravado na chave antiga, e o menu de hoje segue igual por baixo', function () {
    ramoEntrar($this);
    $semLinha = ramoShell();
    expect($semLinha['menu_novo'])->not->toBeNull()->and($semLinha['menu'])->not->toBeEmpty();
    // Empresa que tinha a chave antiga desligada: ela não é mais lida, e a linha fica como está.
    $antiga = ['business_id' => $this->biz->id, 'area' => 'menu_novo', 'funcao' => 'menu_por_ramo'];
    DB::table('empresa_funcoes')->insert($antiga + ['ligada' => false, 'created_at' => now(), 'updated_at' => now()]);
    expect(ramoShell()['menu_novo'])->toEqual($semLinha['menu_novo'])
        ->and((int) DB::table('empresa_funcoes')->where($antiga)->value('ligada'))->toBe(0);


    // A chave que devolvia a empresa ao menu anterior (ADR 0515) também não é mais lida, e não há rota que a grave.
    DB::table('empresa_funcoes')->insert(['business_id' => $this->biz->id, 'area' => 'menu_novo', 'funcao' => 'menu_anterior', 'ligada' => true, 'created_at' => now(), 'updated_at' => now()]);
    $shell = ramoShell();
    expect($shell['menu_novo'])->toEqual($semLinha['menu_novo'])->and($shell)->not->toHaveKey('menu_novo_chave');
    $this->post('/menu-por-ramo', ['ligar' => false])->assertNotFound();
});

it('UC-SHELL-18 · o cliente no portal não recebe o menu da empresa', function () {
    $pessoa = ramoEntrar($this, []);
    $pedido = \Illuminate\Http\Request::create('/home');
    $pedido->setLaravelSession(app('session.store'));
    $pedido->setUserResolver(fn () => $pessoa);
    expect(app(\App\Services\ShellMenuBuilder::class)->porRamo($pedido))->not->toBeNull();
    $pessoa->user_type = 'user_customer';
    expect(app(\App\Services\ShellMenuBuilder::class)->porRamo($pedido))->toBeNull();
});

it('UC-SHELL-18 · todo espaço de empresa tem o desenho do menu dele', function () {
    expect(array_keys(config('menu_novo.espacos')))->toEqualCanonicalizing(array_keys(config('espacos')));
});

it('UC-SHELL-18 · pelo endereço com a marca o menu é o mesmo, só com as telas do recorte dela', function () {
    $pessoa = ramoEntrar($this);
    ramoShell();
    $menuEm = function (string $host) use ($pessoa): array {
        $pedido = \Illuminate\Http\Request::create("https://{$host}/linha-cuidado");
        $pedido->setLaravelSession(app('session.store'));
        $pedido->setUserResolver(fn () => $pessoa);

        return ramoEnderecosDoNovo(app(\App\Services\ShellMenuBuilder::class)->porRamo($pedido));
    };
    $inteiro = $menuEm('oimpresso.com');
    $daMarca = $menuEm('app.vivafibro.com.br');

    $recorte = \App\Support\Uniafibro\RecorteDaMarca::doHost('app.vivafibro.com.br');
    expect($recorte)->not->toBeNull()
        ->and($inteiro)->toHaveKey('/sells')
        ->and($daMarca)->not->toBeEmpty()->not->toHaveKey('/sells')->not->toHaveKey('/home')
        ->and(array_diff_key($daMarca, $inteiro))->toBe([]);
    foreach (array_keys($daMarca) as $href) {
        expect(\App\Support\Uniafibro\RecorteDaMarca::foraDoEndereco($recorte, $href))->toBeFalse($href);
    }
});

it('UC-SHELL-18 · tirar telas do menu não deixa aba, lugar nem grupo vazio, e a tela de dentro que fica sobe', function () {
    $t = fn (string $nome, array $dentro = []) => ['nome' => $nome, 'href' => '/'.$nome, 'inertia' => true] + ($dentro === [] ? [] : ['dentro' => $dentro]);
    $l = fn (string $chave, array $telas, array $acoes = []) => compact('chave', 'telas', 'acoes');
    $menu = [
        'topo' => [$l('inicio', [$t('fora')])],
        'grupos' => [
            ['chave' => 'some', 'lugares' => [$l('a', [$t('fora')])]],
            ['chave' => 'fica', 'lugares' => [$l('b', [$t('fora', [$t('x'), $t('fora')])]), $l('c', [$t('fora')], [$t('novo')]), $l('d', [$t('y', [$t('fora')])])]],
        ],
        'conta' => [$t('fora'), $t('z')],
    ];
    $fica = MenuPorRamo::semAsTelas($menu, fn (string $h) => $h === '/fora');

    expect($fica['topo'])->toBe([])
        ->and(array_column($fica['grupos'], 'chave'))->toBe(['fica'])
        ->and(array_map(fn ($x) => array_column($x['telas'], 'nome'), $fica['grupos'][0]['lugares']))->toBe([['x'], ['novo'], ['y']])
        ->and($fica['grupos'][0]['lugares'][1]['acoes'])->toBe([])
        ->and($fica['grupos'][0]['lugares'][2]['telas'][0])->not->toHaveKey('dentro')
        ->and(array_column($fica['conta'], 'nome'))->toBe(['z']);
});

it('UC-SHELL-22 · a tela antiga do módulo abre sem a barra que repetia o menu, e os links dela estão no menu', function () {
    ramoEntrar($this);
    $menu = ramoEnderecosDoNovo(ramoShell()['menu_novo']);
    $this->flushHeaders(); // o pedido do shell é Inertia e ajax; aqui é a página inteira
    foreach (['/taxonomies?type=asset', '/manufacturing/production/create', '/crm/commissions'] as $href) {
        $html = (string) $this->get($href)->assertOk()->getContent();
        expect(str_contains($html, 'id="menu-por-ramo"'))->toBeTrue($href)
            ->and(str_contains($html, 'navbar-brand'))->toBeFalse($href);
    }
    expect($menu)->toHaveKeys(['/woocommerce/view-sync-log', '/woocommerce/api-settings', '/cms/cms-page?type=page', '/cms/cms-page?type=blog', '/cms/cms-page?type=testimonial', '/cms/site-details',
        '/taxonomies?type=source', '/taxonomies?type=life_stage', '/taxonomies?type=followup_category', '/taxonomies?type=asset', '/asset/assets', '/asset/allocation', '/asset/settings', '/crm/leads', '/crm/reports', '/crm/settings',
        '/manufacturing/recipe', '/manufacturing/report', '/repair/job-sheet', '/repair/repair-settings', '/hrm/payroll', '/hrm/holiday', '/officeimpresso/licenca_log']);
});

it('UC-SHELL-19 · nenhum endereço do menu de hoje se perde, e nenhum aparece em dois lugares', function () {
    ramoEntrar($this);
    $shell = ramoShell();
    $novo = ramoEnderecosDoNovo($shell['menu_novo']);
    // A lista de clientes de hoje chega por um endereço que redireciona para /cliente, e as conversas anteriores
    // da Jana abrem a própria conversa.
    $hoje = array_diff(ramoEnderecosDeHoje($shell['menu']), ['/contacts?type=all', '/ia/conversa']);
    expect($novo)->toHaveKeys(['/cliente', '/cliente?type=supplier']);

    expect(count($hoje))->toBeGreaterThan(150)
        ->and(array_values(array_diff($hoje, array_keys($novo))))->toBe([])
        ->and(array_filter($novo, fn (array $lugares) => count($lugares) > 1))->toBe([]);
});

/** Menu montado à mão, com o que um módulo publicaria. @param  list<array<string, mixed>>  $hoje */
function ramoMontar(object $test, User $pessoa, array $hoje): array
{
    return app(MenuPorRamo::class)->montar($hoje, $hoje, $pessoa, (int) $test->biz->id);
}

/** @param  array<string, mixed>  $menu  @return array<string, list<string>> lugar => endereços das abas, na ordem */
function ramoLugares(array $menu): array
{
    $saida = [];
    foreach ([...$menu['topo'], ...array_merge(...array_column($menu['grupos'], 'lugares'))] as $l) {
        $saida[$l['chave']] = array_column($l['telas'], 'href');
    }

    return $saida;
}

it('UC-SHELL-19 · sem o módulo Compras, o lugar abre a lista de compras que a empresa já tinha', function () {
    $pessoa = ramoEntrar($this, ['purchase.view', 'purchase.create', 'purchase.update']);
    $filhos = [['label' => 'Lista de compras', 'href' => '/purchases'], ['label' => 'Adicionar compra', 'href' => '/purchases/create'], ['label' => 'Devoluções', 'href' => '/purchase-return']];
    $compras = ramoLugares(ramoMontar($this, $pessoa, [['label' => 'Compras', 'href' => '#', 'group' => 'estoque', 'children' => $filhos]]))['compras'];
    expect($compras)->toBe(['/purchases', '/purchase-return']);

    $filhos[0]['href'] = '/compras';
    expect(ramoLugares(ramoMontar($this, $pessoa, [['label' => 'Compras', 'href' => '#', 'group' => 'estoque', 'children' => $filhos]]))['compras'][0])->toBe('/compras');
});

it('UC-SHELL-19 · quem só cuida de fornecedor abre a lista deles, e quem só lança compra tem onde lançar', function () {
    $contatos = ['label' => 'Contatos', 'href' => '/contacts?type=all', 'group' => 'cadastro'];
    $menu = ramoLugares(ramoMontar($this, ramoEntrar($this, ['supplier.view']), [$contatos]));
    expect($menu)->toBe(['compras' => ['/cliente?type=supplier']]);

    $lanca = ['label' => 'Compras', 'href' => '#', 'group' => 'estoque', 'children' => [['label' => 'Adicionar compra', 'href' => '/purchases/create']]];
    $menu = ramoMontar($this, ramoEntrar($this, ['purchase.create']), [$lanca]);
    expect(ramoLugares($menu))->toBe(['compras' => ['/purchases/create']])->and($menu['grupos'][0]['lugares'][0]['nome'])->toBe('Nova compra');
});

it('UC-SHELL-19 · sobra do menu de hoje vai para o grupo do assunto, nunca para a Plataforma de um cliente comum', function () {
    $pessoa = ramoEntrar($this, ['all_expense.access', 'account.access']);
    $menu = ramoMontar($this, $pessoa, [
        ['label' => 'Despesas', 'href' => '/expenses', 'group' => 'fin'], ['label' => 'Contas de pagamento', 'href' => '/account/account'], ['label' => 'Outra', 'href' => '/tela-sem-grupo'],
    ]);
    expect(array_map(fn ($g) => [$g['chave'], count($g['lugares'])], $menu['grupos']))->toBe([['financas', 2], ['sistema', 1]]);
});

it('UC-SHELL-19 · a sobra de cada módulo tem o ícone dela e entra na ordem da config, com a saúde logo abaixo do Comercial', function () {
    $pessoa = ramoEntrar($this, ['customer.view', 'sell.view', 'user.view']);
    // Na ordem em que os módulos publicam, com o ícone genérico que o menu de hoje dá.
    $hoje = array_map(fn (array $x) => ['label' => $x[0], 'href' => $x[1], 'group' => $x[2], 'icon' => 'Circle'], [
        ['Usuários', '/users', 'sistema'], ['Históricos recebidos', '/nucleo-paciente/recebimentos', 'saude'], ['Outra da saúde', '/tela-nova', 'saude'], ['Direitos', '/meus-direitos/guia', 'rede'],
        ['Casos', '/juridico/escritorio', 'juridico'], ['Fisioterapia', '/fisio', 'saude'], ['Pacientes', '/pacientes', 'saude'], ['Associação', '/associacoes', 'rede'], ['Contatos', '/contacts?type=all', 'cadastro'],
    ]);
    $grupos = collect(ramoMontar($this, $pessoa, $hoje)['grupos'])->keyBy('chave');
    expect($grupos->keys()->all())->toBe(['cadastro', 'saude', 'juridico', 'rede', 'sistema'])
        ->and(array_column($grupos['saude']['lugares'], 'icone', 'nome'))->toBe(['Pacientes' => 'user-round', 'Fisioterapia' => 'activity', 'Históricos recebidos' => 'inbox', 'Outra da saúde' => 'Circle'])
        ->and(array_column($grupos['rede']['lugares'], 'icone', 'nome'))->toBe(['Associação' => 'building-2', 'Direitos' => 'scale']);
});

it('UC-SHELL-23 · no escritório, "Novo caso" é uma ação do menu e "processo" acha os casos', function () {
    $pessoa = ramoEntrar($this, []);
    $lugar = collect(ramoMontar($this, $pessoa, [['label' => 'Casos', 'href' => '/juridico/escritorio', 'group' => 'juridico']])['grupos'])->firstWhere('chave', 'juridico')['lugares'][0];
    expect($lugar['acoes'][0])->toMatchArray(['nome' => 'Novo caso', 'href' => '/juridico/escritorio?novo=1'])
        ->and($lugar['telas'][0]['busca'])->toContain('processo');
    // Sem a caixa de casos no menu, a ação não aparece.
    expect(ramoEnderecosDoNovo(ramoMontar($this, $pessoa, [['label' => 'Prazos', 'href' => '/juridico/escritorio/prazos', 'group' => 'juridico']])))->not->toHaveKey('/juridico/escritorio?novo=1');
});

it('UC-SHELL-19 · quem cuida das compras com a permissão antiga acha a lista delas, também na empresa com o módulo Compras', function () {
    $hoje = [['label' => 'Compras', 'href' => '/purchases/create', 'group' => 'estoque', 'children' => [['label' => 'Devoluções', 'href' => '/purchase-return']]]];
    $telas = fn (array $pode, array $menu) => array_column(collect(ramoMontar($this, ramoEntrar($this, $pode), $menu)['grupos'])->firstWhere('chave', 'estoque')['lugares'][0]['telas'], 'href', 'nome');
    expect($telas(['purchase.view', 'purchase.create', 'purchase.update'], $hoje))->toMatchArray(['Compras' => '/purchases', 'Devoluções' => '/purchase-return'])
        // Só lança: a rota da lista a barra, e o menu não a oferece.
        ->and($telas(['purchase.create'], $hoje))->not->toHaveKey('Compras')
        // Quem tem a do módulo fica com ela, uma vez só.
        ->and($telas(['purchase.view', 'purchase.create', 'compras.view'], [...$hoje, ['label' => 'Compras', 'href' => '/compras', 'group' => 'estoque']])['Compras'])->toBe('/compras');
});

it('UC-SHELL-22 · a tela aberta de dentro de uma ficha marca o lugar dela: contato, saldo inicial, devolução, compra, NFS-e e conta', function () {
    $tambem = [];
    foreach (config('menu_novo.lugares') as $chave => $lugar) {
        foreach ($lugar['telas'] as $t) {
            foreach ([$t, ...($t['dentro'] ?? [])] as $tela) {
                foreach ($tela['tambem'] ?? [] as $x) {
                    $tambem[$x][] = $chave;
                }
            }
        }
    }
    foreach (['/contacts' => 'clientes', '/opening-stock' => 'produtos', '/sell-return' => 'vendas', '/purchases' => 'compras', '/nfse' => 'fiscal', '/account' => 'banco', '/cash-register' => 'caixa'] as $comeco => $lugar) {
        expect($tambem[$comeco] ?? [])->toContain($lugar);
    }
    // O fechamento é do turno, e não do dia.
    expect(collect(config('menu_novo.lugares.caixa.telas'))->firstWhere(0, 'Caixa do turno')['tambem'])->toContain('/cash-register/register-details', '/cash-register/close-register');
});

it('UC-SHELL-20 · as regras de compra e estoque por empresa ficam no Super Admin, só para o superadmin', function () {
    ramoEntrar($this);
    $grupos = collect(ramoShell()['menu_novo']['grupos']);
    $lugar = collect($grupos->firstWhere('chave', 'plataforma')['lugares'])->firstWhere('nome', 'Super Admin');
    expect(array_column($lugar['telas'], 'href'))->toContain('/suprimentos/regras');
    $this->get('/suprimentos/regras')->assertOk();

    // Administrador da empresa, sem ser da plataforma: nem no menu, nem pela rota.
    ramoEntrar($this);
    config(['constants.administrator_usernames' => 'ninguem']);
    expect(ramoEnderecosDoNovo(ramoShell()['menu_novo']))->not->toHaveKey('/suprimentos/regras');
    $this->get('/suprimentos/regras')->assertForbidden();
});

it('UC-SHELL-22 · o negócio aberto diz ao shell que é do Funil', function () {
    $menu = ramoMontar($this, ramoEntrar($this, []), [['label' => 'CRM', 'href' => '/crm/dashboard', 'group' => 'vender', 'children' => [['label' => 'Funil', 'href' => '/crm/funil']]]]);
    expect(collect($menu['grupos'][0]['lugares'][0]['telas'])->firstWhere('nome', 'Funil')['tambem'])->toBe(['/crm/negocios']);
});

it('UC-SHELL-19 · a tela que o módulo não publica também fica num lugar só', function () {
    $pessoa = ramoEntrar($this, ['access_sell_return', 'business_settings.access']);
    $loja = array_map(fn (string $h) => ['label' => $h, 'href' => $h, 'group' => 'vender'], ['/sells', '/vendas/devolucoes', '/loja/lista-da-vez', '/loja/atendimento', '/loja/pedidos', '/loja/ajustes']);
    $menu = ramoMontar($this, $pessoa, $loja);
    $novo = ramoEnderecosDoNovo($menu);
    expect($novo['/vendas/devolucoes/por-causa'])->toBe(['trocas'])
        ->and(array_filter($novo, fn (array $lugares) => count($lugares) > 1))->toBe([]);
});

it('UC-SHELL-20 · o que o menu de hoje mostra a quem a rota barra não entra no novo', function (string $permissao, string $href, string $pede) {
    $hoje = [['label' => 'X', 'href' => $href, 'group' => 'operar'], ['label' => 'Contatos', 'href' => '/contacts?type=all', 'group' => 'cadastro']];
    $tem = fn (array $permissoes) => isset(ramoEnderecosDoNovo(ramoMontar($this, ramoEntrar($this, $permissoes), $hoje))[$href]);
    expect($tem([$permissao]))->toBeFalse()->and($tem([$permissao, $pede]))->toBeTrue();
})->with([
    ['whatsapp.access', '/atendimento/painel', 'whatsapp.settings.manage'],
    ['whatsapp.access', '/atendimento/canais', 'whatsapp.settings.manage'],
    ['whatsapp.access', '/atendimento/macros', 'whatsapp.settings.manage'],
    ['compras.view', '/purchases/create', 'purchase.create'],
    ['compras.view', '/cliente?type=supplier', 'supplier.view'],
    ['purchase.update', '/purchase-return', 'purchase.view'],
    ['recurringbilling.access', '/recurring-billing/faturas', 'recurringbilling.invoices.view'],
    ['recurringbilling.access', '/recurring-billing/configuracoes', 'recurringbilling.configuracoes.manage'],
    ['oficinaauto.service_order.view', '/oficina-auto/ordens-servico/create', 'oficinaauto.service_order.create'],
    ['oficinaauto.service_order.view', '/oficina-auto/veiculos', 'oficinaauto.vehicle.view'],
    ['asset.view', '/asset/asset-maintenance', 'asset.view_all_maintenance'],
    ['asset.view_all_maintenance', '/asset/assets', 'asset.view'],
    ['jana.chat', '/ia/alertas', 'jana.access'],
    ['oficinaauto.access', '/oficina-auto/ordens-servico/board', 'oficinaauto.service_order.view'],
    ['job_sheet.view_all', '/pos/create?sub_type=repair', 'repair.create'],
]);

it('UC-SHELL-20 · quem pode criar e não pode ver a lista segue com o botão de criar, em toda área', function () {
    $acoes = collect(config('menu_novo.lugares'))->flatMap(fn (array $l) => array_map(fn (array $a) => [$l, $a], $l['acoes'] ?? []));
    expect($acoes)->not->toBeEmpty();
    foreach ($acoes as [$lugar, $acao]) {
        // Como o módulo publica: o item abre a lista (que a rota barra) e o botão dele cria.
        $publica = (string) (((array) ($acao['junto'] ?? []))[0] ?? $acao['prova'] ?? $acao[1]);
        $hoje = [['label' => 'Módulo', 'href' => $lugar['telas'][0][1] ?? '#', 'group' => 'operar', 'primary' => ['label' => $acao[0], 'href' => $publica]]];
        $permissoes = array_map(fn (string $p) => explode('|', $p)[0], (array) ($acao['pede'] ?? []));
        expect(ramoEnderecosDoNovo(ramoMontar($this, ramoEntrar($this, $permissoes), $hoje)))->toHaveKey($acao[1]);
    }
    // Módulo que a config não lista e só publica o botão.
    $so = ramoMontar($this, ramoEntrar($this, []), [['label' => 'Avulso', 'href' => '#', 'group' => 'operar', 'primary' => ['label' => 'Novo avulso', 'href' => '/avulso/novo']]]);
    expect(ramoEnderecosDoNovo($so))->toHaveKey('/avulso/novo');

    $os = ramoMontar($this, ramoEntrar($this, ['oficinaauto.access', 'oficinaauto.service_order.create']), [['label' => 'Oficina Auto', 'href' => '/oficina-auto/ordens-servico/board', 'group' => 'vender',
        'primary' => ['label' => 'Nova OS', 'href' => '/oficina-auto/ordens-servico/create'], 'ghosts' => [['label' => 'Ordens de serviço', 'href' => '/oficina-auto/ordens-servico']]]]);
    expect(ramoEnderecosDoNovo($os))->toBe(['/oficina-auto/ordens-servico/create' => ['os_da_oficina']])
        ->and($os['grupos'][0]['lugares'][0]['nome'])->toBe('Nova OS');
});

it('UC-SHELL-38 · a Jana fica só com a Conversa, sem faixa, e a busca ainda acha as outras telas', function () {
    $pessoa = ramoEntrar($this);
    $lugares = collect(ramoShell()['menu_novo']['topo'])->keyBy('chave');
    $telas = collect($lugares['jana']['telas']);
    $aba = $telas->reject(fn (array $t) => $t['fora'] ?? false)->pluck('nome')->all();

    expect(array_values($aba))->toBe(['Conversa'])
        ->and($telas->where('fora', true)->pluck('nome')->all())->toContain('Alertas', 'Ações', 'Memória', 'Metas', 'Jana Pro')->not->toContain('Painel')
        ->and($telas->pluck('href')->all())->not->toContain('/forja/aprovacoes');
});

it('UC-SHELL-38 · a mesa da equipe fica na Equipe, fora das abas, só para quem a rota deixa entrar', function () {
    $hoje = [['label' => 'Equipe', 'href' => '/forja/trabalho', 'group' => 'plataforma']];
    $mesa = function (array $permissoes) use ($hoje) {
        $menu = ramoMontar($this, ramoEntrar($this, $permissoes), $hoje);
        $lugares = [...$menu['topo'], ...array_merge(...array_column($menu['grupos'], 'lugares'))];

        return collect($lugares)->flatMap(fn (array $l) => array_map(fn ($t) => $t + ['lugar' => $l['chave']], $l['telas']))->firstWhere('href', '/forja/aprovacoes');
    };
    expect($mesa([]))->toBeNull();
    expect($mesa(['jana.mcp.usage.all']))->toMatchArray(['lugar' => 'equipe', 'nome' => 'Aprovar', 'fora' => true]);
});

it('UC-SHELL-23 · as palavras do dia a dia levam à tela certa', function () {
    $palavras = [];
    $anda = function (array $no) use (&$anda, &$palavras): void {
        if (isset($no[0], $no['busca']) && is_string($no[0])) {
            foreach ($no['busca'] as $p) {
                $palavras[$p][] = $no[0];
            }
        }
        array_map($anda, array_filter($no, 'is_array'));
    };
    $anda(config('menu_novo'));
    foreach (['faixa' => 'Orçamento por m²', 'lona' => 'Orçamento por m²', 'fechar caixa' => 'Caixa do dia', 'abrir caixa' => 'Caixa do dia', 'troco' => 'Caixa do dia', 'receber' => 'Lançamentos', 'fiado' => 'Todas as vendas', 'imprimir' => 'Todas as vendas'] as $palavra => $tela) {
        expect($palavras[$palavra] ?? [])->toContain($tela);
    }
});

it('UC-SHELL-38 · tarefa não tem segundo lugar no menu: as telas do Essenciais saem do RH e a busca ainda acha', function () {
    ramoEntrar($this);
    $menu = ramoShell()['menu_novo'];
    $doEssenciais = ['/essentials/todo', '/essentials/reminder', '/essentials/messages', '/essentials/document'];
    $rh = collect($menu['grupos'])->firstWhere('chave', 'pessoas')['lugares'] ?? [];
    expect($rh)->not->toBeEmpty()
        ->and(array_intersect($doEssenciais, collect($rh)->flatMap(fn (array $l) => array_column($l['telas'], 'href'))->all()))->toBe([]);

    $telas = collect(collect($menu['topo'])->keyBy('chave')['visao_geral']['telas']);
    expect($telas->reject(fn (array $t) => $t['fora'] ?? false)->pluck('nome')->values()->all())->toBe(['Visão geral', 'Calendário'])
        ->and($telas->where('fora', true)->pluck('href')->values()->all())->toEqualCanonicalizing($doEssenciais);
});

/** As abas do Fiscal para o que o módulo publicaria. @param  list<string>  $publicadas  @return array<string, list<string>> assunto => endereços da segunda linha */
function ramoFiscal(object $test, User $pessoa, array $publicadas): array
{
    $menu = ramoMontar($test, $pessoa, [['label' => 'Fiscal', 'href' => '/fiscal', 'inertia' => true, 'ghosts' => array_map(fn (string $h) => ['label' => $h, 'href' => $h], $publicadas)]]);
    $lugar = collect(array_merge(...array_column($menu['grupos'], 'lugares')))->firstWhere('chave', 'fiscal');

    return collect($lugar['telas'])->mapWithKeys(fn (array $t) => [$t['nome'] => [$t['href'], ...array_column($t['dentro'] ?? [], 'href')]])->all();
}

it('UC-SHELL-43 · o Fiscal tem quatro assuntos, sem nada em Mais, e as telas de cada um na segunda linha', function () {
    $pessoa = ramoEntrar($this);
    $todas = ['/fiscal/nfe', '/fiscal/nfse', '/fiscal/transporte', '/fiscal/rascunhos', '/fiscal/eventos', '/fiscal/dfe', '/fiscal/config', '/nfe-brasil/tributacao', '/fiscal/sped', '/fiscal/das'];
    expect(ramoFiscal($this, $pessoa, $todas))->toBe([
        'Notas emitidas' => ['/fiscal', '/fiscal/nfe', '/fiscal/nfse', '/fiscal/transporte', '/fiscal/rascunhos', '/fiscal/eventos'],
        'Notas recebidas' => ['/fiscal/dfe', '/fiscal/dfe?tab=historico'],
        'Fechamento do mês' => ['/fiscal/sped', '/fiscal/sped', '/fiscal/das'],
        'Configuração' => ['/nfe-brasil/tributacao', '/nfe-brasil/tributacao', '/fiscal/config', '/fiscal/config?tab=series', '/fiscal/config?tab=ambiente', '/fiscal/config?tab=sped'],
    ]);
    expect(collect(config('menu_novo.lugares.fiscal.telas'))->filter(fn (array $t) => ! empty($t['mais'])))->toBeEmpty();
});

it('UC-SHELL-43 · o assunto só traz a tela que o módulo publica para a pessoa, e some quando não sobra nenhuma', function () {
    $pessoa = ramoEntrar($this, ['fiscal.access']);
    // Sem SPED, DAS, recebidas nem configuração: o endereço com `?tab=` não aparece sem a tela dele.
    expect(ramoFiscal($this, $pessoa, ['/fiscal/nfe']))->toBe(['Notas emitidas' => ['/fiscal', '/fiscal/nfe']]);
    // Uma tela só no assunto: ele abre nela, sem segunda linha.
    expect(ramoFiscal($this, $pessoa, ['/fiscal/sped']))->toBe(['Notas emitidas' => ['/fiscal'], 'Fechamento do mês' => ['/fiscal/sped']]);
});

it('UC-CXU-97 · o Atendimento tem três abas: Conversas, Relatórios e Configurar', function () {
    ramoEntrar($this);
    $lugares = collect(ramoShell()['menu_novo']['topo'] ?? [])->keyBy('chave');
    expect($lugares->has('atendimento'))->toBeTrue('o lugar Atendimento não chegou ao menu por ramo');

    $telas = collect($lugares['atendimento']['telas'])->reject(fn (array $t) => $t['nome'] === 'Assistente virtual')->values();
    expect($telas->pluck('nome')->all())->toBe(['Conversas', 'Relatórios', 'Configurar']);

    $dentro = fn (string $aba) => array_column($telas->firstWhere('nome', $aba)['dentro'] ?? [], 'nome');
    expect($dentro('Relatórios'))->toBe(['Painel', 'Métricas', 'Satisfação'])
        ->and($dentro('Configurar'))->toBe(['Canais', 'Filas', 'Modelos da Jana', 'Modelos do WhatsApp', 'Macros']);
});

it('UC-SHELL-20 · tela que o menu de hoje não publica só entra com a permissão da rota dela', function () {
    $enderecos = fn (array $shell) => array_keys(ramoEnderecosDoNovo($shell['menu_novo']));

    ramoEntrar($this, ['customer.view_own', 'sell.view']);
    expect($enderecos(ramoShell()))->toContain('/cliente')->not->toContain('/customer-group')->not->toContain('/contacts/import')->not->toContain('/users');

    ramoEntrar($this, ['customer.view', 'customer.create', 'sell.view']);
    expect($enderecos(ramoShell()))->toContain('/customer-group')->toContain('/contacts/import')->not->toContain('/users');
});

it('UC-SHELL-20 · a tela de um módulo não entra pela porta de outro que usa o mesmo caminho', function () {
    $pessoa = ramoEntrar($this);
    $daAssistencia = '/pos/create?sub_type=repair';
    $doPatrimonio = '/auditoria?subject_type=Modules%5CAssetManagement%5CEntities%5CAsset';
    $com = [['label' => 'PDV', 'href' => '/pos/create'], ['label' => 'Auditoria', 'href' => '/auditoria'], ['label' => 'Vendas', 'href' => '/sells', 'primary' => ['label' => 'Nova venda', 'href' => '/sells/create']], ['label' => 'Apoio', 'href' => '/units']];
    $novo = ramoEnderecosDoNovo(ramoMontar($this, $pessoa, $com));
    // O PDV e a Auditoria não provam a Assistência nem o Patrimônio; as abas de /units e o novo orçamento são da mesma tela.
    expect($novo)->toHaveKeys(['/pos/create', '/auditoria', '/units?aba=marcas', '/sells/create?status=quotation'])
        ->not->toHaveKeys([$daAssistencia])->not->toHaveKeys([$doPatrimonio]);

    $com[] = ['label' => 'Assistência técnica', 'href' => '/repair/dashboard', 'primary' => ['label' => 'Nova OS', 'href' => $daAssistencia]];
    expect(ramoEnderecosDoNovo(ramoMontar($this, $pessoa, $com)))->toHaveKey($daAssistencia);
});

it('UC-SHELL-20 · quem só vende abre tudo o que o menu mostra: nenhuma tela responde 403 ou 404', function () {
    ramoEntrar($this, ['sell.view', 'sell.create', 'direct_sell.view', 'customer.view', 'product.view']);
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

it('UC-SHELL-21 · tela antiga abre a atual, guardando a consulta', function () {
    ramoEntrar($this);
    $this->get('/warranties?x=1')->assertRedirect('/units?aba=garantias&x=1');
    // Pedido de dentro de outra tela (modal, tabela) e quem pede a antiga seguem na antiga.
    expect($this->get('/warranties', ['X-Requested-With' => 'XMLHttpRequest'])->isRedirection())->toBeFalse();
    $volta = $this->get('/warranties?classico=1');
    expect((string) $volta->headers->get('Location'))->not->toContain('/units');
});

it('UC-SHELL-21 · link que pede a tela clássica chega nela, com qualquer um dos dois nomes que as telas usam', function () {
    ramoEntrar($this);
    // Contas de pagamento: depositar, transferir e cadastrar ainda moram na clássica.
    $this->get('/account/account')->assertRedirect('/financeiro/contas-bancarias');
    $this->get('/account/account?legacy=1')->assertOk()->assertViewIs('account.index');

    $porta = app(\App\Http\Middleware\TelaAntigaAbreAAtual::class);
    foreach (array_keys(config('menu_novo.antigas')) as $antiga) {
        foreach (['classico=1', 'legacy=1', 'classico'] as $pedido) {
            $resposta = $porta->handle(\Illuminate\Http\Request::create("{$antiga}?{$pedido}"), fn () => response('<html>antiga</html>'));
            expect($resposta->getStatusCode())->toBe(200, "{$antiga}?{$pedido}");
        }
    }
    // Um terceiro nome criado numa tela cairia na atual sem aviso: aqui ele aparece.
    $links = (string) shell_exec('grep -rhoE '.escapeshellarg('"(/[a-z0-9/_-]+)\?[a-z_]+=1"').' --include=*.tsx '.escapeshellarg(resource_path('js/Pages')).' '.implode(' ', array_map('escapeshellarg', glob(base_path('Modules/*/Resources/js')) ?: [])));
    foreach (array_filter(explode("\n", $links)) as $link) {
        [$caminho, $nome] = explode('?', trim($link, '"'));
        if (isset(config('menu_novo.antigas')[$caminho])) {
            expect(substr($nome, 0, -2))->toBeIn(['classico', 'legacy'], $link);
        }
    }
});

it('UC-SHELL-21 · o aviso de "salvo" ou de erro atravessa a tela antiga e aparece na atual', function (array $aviso, string $onde) {
    ramoEntrar($this);
    Route::middleware('web')->post('/teste-grava', fn () => redirect('/warranties')->with('status', $aviso));

    $this->post('/teste-grava')->assertRedirect('/warranties');
    $this->get('/warranties')->assertRedirect('/units?aba=garantias');
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $atual = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest'])->get('/units?aba=garantias')->assertOk();
    expect($atual->json("props.flash.{$onde}"))->toBe($aviso['msg']);
})->with([
    'erro' => [['success' => 0, 'msg' => 'Algo deu errado'], 'error'],
    'salvo' => [['success' => 1, 'msg' => 'Garantia salva'], 'success'],
]);

it('UC-SHELL-21 · quem salva a compra chega à lista sem recarregar a página; a atual que não está na lista do React recarrega', function () {
    ramoEntrar($this);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $visita = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest'];
    Route::middleware('web')->post('/teste-compra', fn () => redirect('/purchases')->with('status', ['success' => 1, 'msg' => 'Compra salva']));

    $this->post('/teste-compra', [], $visita)->assertRedirect('/purchases');
    $this->get('/purchases', $visita)->assertRedirect('/compras');
    $lista = $this->get('/compras', $visita)->assertOk();
    expect($lista->json('component'))->toBe('Compras/Index')->and($lista->json('props.flash.success'))->toBe('Compra salva');

    expect($this->get('/warranties?x=1', $visita)->assertStatus(409)->headers->get('X-Inertia-Location'))->toContain('/units?aba=garantias&x=1');
    // Toda a que está na lista é destino de verdade.
    expect(array_diff(config('menu_novo.antigas_em_react'), config('menu_novo.antigas')))->toBe([]);
});

it('UC-SHELL-26 · a tela antiga abre com o mesmo menu das novas, e com os links dele para quem não roda o arquivo do menu', function () {
    ramoEntrar($this);
    $html = fn () => (string) $this->flushHeaders()->get('/reports/profit-loss?classico=1')->assertOk()->getContent();
    $ligada = $html();
    preg_match('~id="menu-por-ramo-dados">(.*?)</script>~s', $ligada, $dados);
    $menu = json_decode($dados[1] ?? '', true)['menu'] ?? [];
    expect($ligada)->toContain('id="menu-por-ramo-barra"')->not->toContain('<aside class="side-bar')
        ->and(preg_match('~<nav class="menu-so-links".*?href="/home".*?href="/logout".*?</nav>~s', $ligada))->toBe(1)
        ->and(ramoEnderecosDoNovo($menu))->toHaveKey('/reports/profit-loss')
        ->and(json_decode($dados[1] ?? '', true)['casa'] ?? [])->toHaveKeys(['businessNome', 'businesses', 'usuarioNome', 'usuarioCargo'])
        ->and(json_decode($dados[1] ?? '', true)['numeros'] ?? [])->toHaveKeys(['jana', 'atendimento']);
});

it('UC-SHELL-26 · build sem o arquivo do menu não derruba a tela antiga: ela abre com os links do menu', function () {
    ramoEntrar($this);
    $this->app->instance(\Illuminate\Foundation\Vite::class, new class extends \Illuminate\Foundation\Vite
    {
        public function __invoke($entrypoints, $buildDirectory = null)
        {
            throw_if(in_array('resources/js/menu-na-tela-antiga.tsx', (array) $entrypoints, true), new \Exception('Unable to locate file in Vite manifest'));

            return new \Illuminate\Support\HtmlString('');
        }
    });
    $html = (string) $this->flushHeaders()->get('/reports/profit-loss?classico=1')->assertOk()->getContent();
    expect($html)->toContain('menu-so-links')->toContain('href="/logout"');
});

it('UC-SHELL-21 · quem não tem a tela atual no menu fica na antiga', function () {
    $menu = ['topo' => [], 'grupos' => [], 'conta' => []];
    expect(MenuPorRamo::atualDe('/warranties', $menu))->toBeNull()
        ->and(MenuPorRamo::atualDe('/sells', $menu))->toBeNull();
});

it('UC-SHELL-21 · os artigos do Essenciais saem do menu e o endereço antigo abre a /kb', function () {
    ramoEntrar($this);
    $this->get('/essentials/knowledge-base')->assertRedirect('/kb');
    // Criar um manual e ver a lista antiga seguem possíveis.
    expect($this->get('/essentials/knowledge-base?classico=1')->getStatusCode())->toBe(200)
        ->and($this->get('/essentials/knowledge-base/create')->getStatusCode())->toBe(200);
    expect(ramoEnderecosDoNovo(ramoShell()['menu_novo']))->toHaveKey('/kb')->not->toHaveKey('/essentials/knowledge-base');
});

it('UC-SHELL-21 · quem não tem a /kb no menu continua nos artigos do Essenciais', function () {
    $pessoa = ramoEntrar($this, ['essentials.add_todos']);
    $tarefas = ['label' => 'Tarefas', 'href' => '/essentials/todo', 'group' => 'rh'];
    $kb = ['label' => 'Base de Conhecimento', 'href' => '/kb', 'group' => 'ia'];

    expect(MenuPorRamo::atualDe('/essentials/knowledge-base', ramoMontar($this, $pessoa, [$tarefas])))->toBeNull()
        ->and(MenuPorRamo::atualDe('/essentials/knowledge-base', ramoMontar($this, $pessoa, [$tarefas, $kb])))->toBe('/kb');
});

it('UC-SHELL-18 · conta que não é de pessoa da empresa (portal do contador) não recebe o menu', function () {
    ramoEntrar($this);
    $contador = new class extends \Illuminate\Foundation\Auth\User {};
    $contador->id = 1;
    request()->setLaravelSession(session()->driver());
    request()->setUserResolver(fn () => $contador);

    expect(app(\App\Services\ShellMenuBuilder::class)->porRamo(request()))->toBeNull();
});

it('US-FIN-102 · conserto do filtro por loja · o menu não leva a tela fechada', function (string $tipo) {
    $permissoes = Permission::query()->where('guard_name', 'web')->where('name', 'not like', 'location.%')->where('name', '!=', 'superadmin')->pluck('name')->merge(['access_all_locations', 'recurringbilling.access', 'recurringbilling.invoices.view', 'recurringbilling.contracts.view', 'associacoes.access', 'clinica.financeiro'])->unique()->values()->all();
    $fechadas = ['/recurring-billing/faturas', '/recurring-billing/contratos', '/associacoes/mensalidades'];
    $clinica = function (User $x): bool {
        $geral = config('menu_novo.geral');
        config(['menu_novo.geral' => config('menu_novo.espacos.clinica')]); // o desenho de quem trabalha na clínica
        $menu = ramoEnderecosDoNovo(ramoMontar($this, $x, [['label' => 'Hoje', 'href' => '/clinica', 'group' => 'espaco_clinica']]));
        config(['menu_novo.geral' => $geral]);

        return isset($menu['/clinica/gestao/dinheiro']);
    };
    DB::table('subscriptions')->insert(['business_id' => $this->biz->id, 'package_id' => 1, 'start_date' => now()->subDay(), 'end_date' => now()->addMonth(), 'package_price' => 0, 'package_details' => json_encode(['recurringbilling_module' => 1]),
        'created_id' => $this->biz->owner_id, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
    $pacote = Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $pacote->shouldReceive('isSubscribed', 'hasThePermissionInSubscription')->andReturn(true);
    app()->instance(\App\Utils\ModuleUtil::class, $pacote);
    $achou = function () use ($fechadas): array {
        $menu = json_encode(ramoShell(), JSON_UNESCAPED_SLASHES);

        return array_values(array_filter($fechadas, fn (string $x) => str_contains($menu, $x.'"')));
    };
    $u = ramoEntrar($this, $permissoes);
    expect($achou())->toBe($fechadas)->and($clinica($u))->toBeTrue();
    $da = Tests\Support\PessoaLimitada::limitar($u, $tipo);
    test()->actingAs($da);
    expect($achou())->toBe([])->and($clinica($da))->toBeFalse();
})->with(Tests\Support\PessoaLimitada::TIPOS);
