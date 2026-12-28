<?php

declare(strict_types=1);
// Pedido [W] 2026-12-08: "queria que pelo vivafibro só os modulo deles fique disponíveis" — "Sim, esconder".
// Mesma empresa, mesmo usuário: por app.vivafibro.com.br só saúde e associação (menu e rota); por
// oimpresso.com nada muda. Regra em config/uniafibro.php `recortes` (App\Support\Uniafibro\RecorteDaMarca).

use App\Facades\Menu;
use App\Services\ShellMenuBuilder;
use App\Support\Uniafibro\RecorteDaMarca;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

uses(DatabaseTransactions::class);

/**
 * Tenant 98 (ADR 0358), sem flag de espaço no pacote: a empresa vê o sistema inteiro em oimpresso.com.
 * Duas rotas de teste com o dono declarado como um módulo da VivaFibro (Fisio) e um de fora (Vestuario):
 * o recorte lê o dono pelo controller da rota, como nas rotas reais dos módulos.
 *
 * ⚠️ SKIP em SQLite: o espaço da empresa consulta a assinatura (LC-13 — leia assertions).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('subscriptions')) {
        $this->markTestSkipped('Exige MySQL com o schema UltimatePOS e o Superadmin (ADR 0358).');
    }
    $this->t98 = $this->seededTenant();
    $this->user = $this->usuarioComPermissoes([], $this->t98);

    vfRotaDeModulo('recorte-teste-fisio', 'Fisio');
    vfRotaDeModulo('recorte-teste-vestuario', 'Vestuario');
    // Endereço do sistema base, sem módulo dono e fora da lista `sistema`.
    Route::middleware('web')->get('recorte-teste-sistema', fn () => 'ok:sistema');
    RecorteDaMarca::esquecer();
});

afterEach(fn () => RecorteDaMarca::esquecer());

/** Rota cujo dono é o módulo dado: o recorte lê `getActionName()`, que vem da chave `controller`. */
function vfRotaDeModulo(string $uri, string $modulo): void
{
    Route::middleware('web')->get($uri, [
        'uses' => fn () => 'ok:'.$modulo,
        'controller' => "Modules\\{$modulo}\\Http\\Controllers\\RecorteTesteController@index",
    ]);
}

function vfEntrar($t): void
{
    $t->actingAs($t->user);
    session(['user.business_id' => (int) $t->user->business_id]);
}

function vfMenu($t, string $host): array
{
    Menu::create('admin-sidebar-menu', function ($m) {
        $m->url('/home', 'Visão geral');
        $m->url('/sells', 'Vendas');
        $m->url('/products', 'Produtos');
        $m->url('/nfe', 'Notas fiscais');
        $m->url('/users', 'Usuários');
        // Áreas do sistema base que vazavam no menu da WR2 em produção (medido 2026-12-08).
        $m->url('/shipments', 'Remessas');
        $m->url('/bookings', 'Reservas');
        $m->url('/modules/kitchen', 'Cozinha');
        $m->url('/recorte-teste-vestuario', 'Vestuário');
        $m->url('/recorte-teste-fisio', 'Fisioterapia', ['ghosts' => [
            ['key' => 'fisio', 'label' => 'Fisio', 'href' => '/recorte-teste-fisio'],
            ['key' => 'loja', 'label' => 'Loja', 'href' => '/recorte-teste-vestuario'],
        ]]);
    });
    $request = Request::create("https://{$host}/recorte-teste-fisio");
    $request->setUserResolver(fn () => $t->user);

    return app(ShellMenuBuilder::class)->build($request);
}

it('premissa: a rota de teste tem o dono que o recorte lê (premissa do teste)', function () {
    $acao = Route::getRoutes()->match(Request::create('https://oimpresso.com/recorte-teste-vestuario'))->getActionName();

    expect($acao)->toBe('Modules\\Vestuario\\Http\\Controllers\\RecorteTesteController@index');
});

it('UC-VFMOD-01 por app.vivafibro.com.br o menu mostra só os módulos da VivaFibro', function () {
    vfEntrar($this);
    $menu = vfMenu($this, 'app.vivafibro.com.br');
    $rotulos = array_column($menu, 'label');

    expect($rotulos)->toContain('Fisioterapia')->toContain('Usuários')
        ->not->toContain('Vestuário')->not->toContain('Vendas')->not->toContain('Produtos')
        ->not->toContain('Notas fiscais')->not->toContain('Visão geral')
        ->not->toContain('Remessas')->not->toContain('Reservas')->not->toContain('Cozinha');

    // As abas seguem a mesma regra: a do módulo de fora some.
    $fisio = collect($menu)->firstWhere('label', 'Fisioterapia');
    expect(array_column((array) $fisio['ghosts'], 'label'))->toBe(['Fisio']);
});

it('UC-VFMOD-02 por oimpresso.com o mesmo usuário vê o menu inteiro', function () {
    vfEntrar($this);
    $rotulos = array_column(vfMenu($this, 'oimpresso.com'), 'label');

    expect($rotulos)->toContain('Fisioterapia')->toContain('Vestuário')->toContain('Vendas')->toContain('Remessas')
        ->toContain('Produtos')->toContain('Notas fiscais')->toContain('Visão geral');
});

it('UC-VFMOD-03 por app.vivafibro.com.br módulo de fora não abre pelo endereço; o da VivaFibro abre', function () {
    vfEntrar($this);

    $this->get('https://app.vivafibro.com.br/recorte-teste-vestuario')
        ->assertRedirect('/linha-cuidado')
        ->assertSessionHas('info');
    $this->getJson('https://app.vivafibro.com.br/recorte-teste-vestuario')->assertNotFound();

    $this->get('https://app.vivafibro.com.br/recorte-teste-fisio')->assertOk()->assertSee('ok:Fisio');
});

it('UC-VFMOD-04 por app.vivafibro.com.br as áreas do ERP (Vendas, Estoque) também não abrem', function () {
    vfEntrar($this);

    $this->get('https://app.vivafibro.com.br/sells')->assertRedirect('/linha-cuidado')->assertSessionHas('info');
    $this->getJson('https://app.vivafibro.com.br/products')->assertNotFound();
    $this->getJson('https://app.vivafibro.com.br/%73ells')->assertNotFound(); // a mesma resposta em outra grafia
    // A visão geral de vendas leva ao início, sem aviso.
    $this->get('https://app.vivafibro.com.br/home')->assertRedirect('/linha-cuidado')->assertSessionMissing('info');
});

it('UC-VFMOD-05 por oimpresso.com o mesmo usuário abre o módulo que lá some', function () {
    vfEntrar($this);

    $this->get('https://oimpresso.com/recorte-teste-vestuario')->assertOk()->assertSee('ok:Vestuario');
});

it('UC-VFMOD-06 o recorte só existe no endereço com a marca', function () {
    expect(RecorteDaMarca::doHost('app.vivafibro.com.br'))->toBeArray()
        ->and(RecorteDaMarca::doHost('APP.VIVAFIBRO.COM.BR'))->toBeArray()
        ->and(RecorteDaMarca::doHost('oimpresso.com'))->toBeNull()
        ->and(RecorteDaMarca::doHost('vivafibro.com.br'))->toBeNull()
        ->and(RecorteDaMarca::doHost(null))->toBeNull();
});

it('UC-VFMOD-07 por app.vivafibro.com.br tela do sistema base fora da lista volta ao início; JSON dela segue', function () {
    vfEntrar($this);

    $this->get('https://app.vivafibro.com.br/recorte-teste-sistema')
        ->assertRedirect('/linha-cuidado')
        ->assertSessionHas('info');
    // Chamada de componente (JSON) não vira tela: passa, para não quebrar as telas da VivaFibro.
    $this->getJson('https://app.vivafibro.com.br/recorte-teste-sistema')->assertOk()->assertSee('ok:sistema');
    // Por oimpresso.com a tela abre.
    $this->get('https://oimpresso.com/recorte-teste-sistema')->assertOk()->assertSee('ok:sistema');

    $recorte = RecorteDaMarca::doHost('app.vivafibro.com.br');
    expect(RecorteDaMarca::foraDoEndereco($recorte, '/users'))->toBeFalse()
        ->and(RecorteDaMarca::foraDoEndereco($recorte, '/business/settings'))->toBeFalse()
        ->and(RecorteDaMarca::foraDoEndereco($recorte, '/shipments'))->toBeTrue()
        ->and(RecorteDaMarca::foraDoEndereco($recorte, '/update-product-price'))->toBeTrue();
});

it('UC-VFMOD-08 por app.vivafibro.com.br o aceite de cookies (núcleo, em /api) não é barrado', function () {
    vfEntrar($this);
    // Premissa: o trecho `api` também tem rotas de módulos fora da VivaFibro — era isso que dava 404.
    $donosDeApi = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'api/') && preg_match('/^Modules./', $r->getActionName()) === 1)
        ->count();
    expect($donosDeApi)->toBeGreaterThan(0);

    $this->postJson('https://app.vivafibro.com.br/api/consent', ['analytics' => true, 'marketing' => false])
        ->assertNoContent();
});
