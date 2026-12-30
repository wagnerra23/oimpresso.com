<?php

declare(strict_types=1);

use App\Facades\Menu;
use App\Services\LegacyMenuAdapter;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Whatsapp\Http\Controllers\DataController;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * R-WA-MENU-PERM · atalho (ghost) do Atendimento não leva a 403.
 *
 * Auditoria Whatsapp, lote 4: o submenu escondia Canais, Templates e Macros de quem não tem
 * `whatsapp.settings.manage`, mas os `ghosts` do mesmo item mostravam os três. Quem só tinha
 * `whatsapp.access` clicava e recebia 403.
 *
 * O esperado sai do middleware `can:` da ROTA de cada atalho, não de uma lista de permissões
 * escrita aqui: se a rota mudar de permissão e o menu não, o teste cai.
 *
 * Lê o menu pelo LegacyMenuAdapter, que é quem monta o `shell.menu` que o React recebe.
 * Tenant 98 (ADR 0358). SKIP em SQLite: usuário e papel Spatie exigem o schema MySQL.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('roles')) {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (usuário e papel Spatie).');
    }
    $this->biz = $this->seededTenant();

    // Com o Superadmin instalado o menu exige o pacote; sem ele a linha é inócua.
    DB::table('subscriptions')->insert([
        'business_id' => $this->biz->id, 'package_id' => 900001,
        'start_date' => now()->toDateString(), 'end_date' => now()->addYear()->toDateString(),
        'package_price' => 0, 'package_details' => json_encode(['name' => 'Fixture Atendimento', 'whatsapp_module' => '1']),
        'created_id' => 1, 'status' => 'approved',
    ]);
});

/** @return array<string, mixed> a entrada "Atendimento" como chega ao React */
function menuAtendimentoPara(User $user): array
{
    test()->actingAs($user);
    session(['business.id' => $user->business_id, 'user.business_id' => $user->business_id]);

    Menu::destroy();
    Menu::create('admin-sidebar-menu', fn () => null);
    (new DataController())->modifyAdminMenu();

    $entrada = collect((new LegacyMenuAdapter())->build())
        ->first(fn ($i) => ($i['label'] ?? '') === 'Atendimento');
    expect($entrada)->not->toBeNull('a entrada Atendimento não chegou ao shell.menu');

    return $entrada;
}

/** Permissões exigidas pela rota do href (`can:x`). */
function permissoesDaRota(string $href): array
{
    $rota = app('router')->getRoutes()->match(Request::create($href, 'GET'));

    return collect($rota->gatherMiddleware())
        ->filter(fn ($m) => is_string($m) && str_starts_with($m, 'can:'))
        ->map(fn ($m) => explode(',', substr($m, 4))[0])
        ->values()->all();
}

function caminhosDoMenu(array $itens): array
{
    return collect($itens)->map(fn ($i) => parse_url((string) $i['href'], PHP_URL_PATH))->values()->all();
}

it('R-WA-MENU-PERM-01 — só com whatsapp.access não aparecem Canais, Templates, Macros nem Métricas', function () {
    $menu = menuAtendimentoPara($this->usuarioComPermissoes(['whatsapp.access'], $this->biz));

    expect(array_column($menu['ghosts'], 'key'))->toBe(['caixa', 'csat']);
});

it('R-WA-MENU-PERM-02 — com whatsapp.settings.manage e whatsapp.metricas.view aparecem oito atalhos, na ordem, com o Painel e as Filas', function () {
    $menu = menuAtendimentoPara($this->usuarioComPermissoes(['whatsapp.access', 'whatsapp.settings.manage', 'whatsapp.metricas.view'], $this->biz));

    expect(array_column($menu['ghosts'], 'key'))->toBe(['caixa', 'painel', 'canais', 'filas', 'templates', 'macros', 'metricas', 'csat']);
});

it('R-WA-MENU-PERM-03 — todo atalho abre para quem o vê, e atalhos e submenu são a mesma lista', function (array $permissoes) {
    $user = $this->usuarioComPermissoes($permissoes, $this->biz);
    $menu = menuAtendimentoPara($user);

    foreach ($menu['ghosts'] as $ghost) {
        $exigidas = permissoesDaRota($ghost['href']);
        expect($exigidas)->not->toBeEmpty();
        foreach ($exigidas as $permissao) {
            expect($user->can($permissao))->toBeTrue("{$ghost['label']} aparece, mas a rota exige {$permissao}");
        }
    }

    expect(array_column($menu['ghosts'], 'href'))->toBe(array_map(fn ($i) => (string) parse_url((string) $i['href'], PHP_URL_PATH).(($q = parse_url((string) $i['href'], PHP_URL_QUERY)) ? '?'.$q : ''), $menu['children']));
})->with([
    'só acesso' => [['whatsapp.access']],
    'acesso e métricas' => [['whatsapp.access', 'whatsapp.metricas.view']],
    'acesso e configuração' => [['whatsapp.access', 'whatsapp.settings.manage']],
    'acesso e modelos do WhatsApp' => [['whatsapp.access', 'whatsapp.templates.manage']],
]);

it('R-WA-MENU-PERM-04 — os modelos do WhatsApp só aparecem com whatsapp.templates.manage, entre os da Jana e as Macros', function () {
    $sem = menuAtendimentoPara($this->usuarioComPermissoes(['whatsapp.access', 'whatsapp.settings.manage'], $this->biz));
    expect(array_column($sem['ghosts'], 'key'))->not->toContain('modelos_whatsapp');

    $com = menuAtendimentoPara($this->usuarioComPermissoes(['whatsapp.access', 'whatsapp.settings.manage', 'whatsapp.templates.manage'], $this->biz));
    expect(array_column($com['ghosts'], 'key'))->toBe(['caixa', 'painel', 'canais', 'filas', 'templates', 'modelos_whatsapp', 'macros', 'csat'])
        ->and(caminhosDoMenu($com['ghosts']))->toBe(caminhosDoMenu($com['children']));

    $so = menuAtendimentoPara($this->usuarioComPermissoes(['whatsapp.access', 'whatsapp.templates.manage'], $this->biz));
    expect(array_column($so['ghosts'], 'key'))->toBe(['caixa', 'modelos_whatsapp', 'csat']);
});

it('R-WA-MENU-PERM-05 — os atalhos usam os mesmos nomes do menu por ramo', function () {
    $menu = menuAtendimentoPara($this->usuarioComPermissoes(['whatsapp.access', 'whatsapp.settings.manage', 'whatsapp.metricas.view', 'whatsapp.templates.manage'], $this->biz));

    expect(array_column($menu['ghosts'], 'label'))
        ->toBe(['Conversas', 'Painel', 'Canais', 'Filas', 'Modelos da Jana', 'Modelos do WhatsApp', 'Macros', 'Métricas', 'Satisfação']);
});
