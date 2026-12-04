<?php

declare(strict_types=1);
// @covers-us US-DIREITOS-003
// Cobre UC-DR-00 (resources/js/Pages/Direitos/Index.casos.md).

use App\Facades\Menu;
use App\User;
use App\Utils\ModuleUtil;
use Modules\Direitos\Http\Controllers\DataController;

uses(Tests\TestCase::class);

/**
 * Menu "Direitos" no grupo REDE (ADR 0180 · ADR 0462). Roda o modifyAdminMenu de verdade com a regra REAL
 * (DireitosAcesso); só o pacote (ModuleUtil) e o usuário são trocados e o Menu::modify é interceptado.
 * Sem banco: roda em qualquer driver.
 */
function drMenuFalso(): object
{
    return new class
    {
        public array $itens = [];

        public function url($url, $titulo, $attrs = [])
        {
            $this->itens[] = ['url' => (string) $url, 'titulo' => $titulo, 'attrs' => is_array($attrs) ? $attrs : []];

            return $this;
        }
    };
}

/** @return list<array{url: string, titulo: string, attrs: array}> */
function drMenuPublicado(array $pacotes, array $permissoes): array
{
    $biz = 98;
    session()->put('user.business_id', $biz);
    $util = Mockery::mock(ModuleUtil::class);
    $util->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($b, $p) => (int) $b === $biz && in_array($p, $pacotes, true));
    app()->instance(ModuleUtil::class, $util);

    $user = Mockery::mock(User::class)->makePartial();
    $user->shouldReceive('can')->andReturnUsing(fn ($ab) => in_array($ab, $permissoes, true));
    auth()->setUser($user);

    $menu = drMenuFalso();
    Menu::shouldReceive('modify')->andReturnUsing(function ($nome, $cb) use ($menu) {
        expect($nome)->toBe('admin-sidebar-menu');
        $cb($menu);
    });
    (new DataController())->modifyAdminMenu();

    return $menu->itens;
}

it('UC-DR-00 · com o premium (Direitos + LinhaCuidado) e a permissão: "Direitos" no grupo REDE leva ao dossiê', function () {
    $itens = drMenuPublicado(['direitos_module', 'linhacuidado_module'], ['direitos.access']);
    expect($itens)->toHaveCount(1)
        ->and($itens[0]['titulo'])->toBe('Direitos')
        ->and($itens[0]['attrs']['group'])->toBe('rede')
        ->and(parse_url($itens[0]['url'], PHP_URL_PATH))->toBe('/meus-direitos')
        // [W] 2026-12-03: as telas do premium e o guia são as abas do item.
        ->and(array_column($itens[0]['attrs']['ghosts'], 'href'))->toBe(['/meus-direitos', '/meus-direitos/simulador', '/meus-direitos/guia']);
});

// O Menu::shouldReceive guarda a 1ª expectativa: um cenário por teste (dataset), nunca dois no mesmo.
dataset('dr_menu_guia', [
    'LinhaCuidado sem o premium' => [['linhacuidado_module'], ['direitos.access']],
    'Associações sem o premium' => [['associacoes_module'], []],
    'premium sem a permissão' => [['direitos_module', 'linhacuidado_module'], []],
]);

it('UC-DR-00 · empresa da rede sem o premium (ou sem a permissão): o menu leva ao guia gratuito', function (array $pacotes, array $perms) {
    $itens = drMenuPublicado($pacotes, $perms);
    expect($itens)->toHaveCount(1)
        ->and($itens[0]['attrs']['group'])->toBe('rede')
        ->and(parse_url($itens[0]['url'], PHP_URL_PATH))->toBe('/meus-direitos/guia')
        // sem o premium, a única aba é o guia gratuito — dossiê e simulador não aparecem.
        ->and(array_column($itens[0]['attrs']['ghosts'], 'href'))->toBe(['/meus-direitos/guia']);
})->with('dr_menu_guia');

dataset('dr_menu_fora', [
    'sem pacote algum' => [[]],
    'só o Direitos, sem o LinhaCuidado' => [['direitos_module']],
]);

it('UC-DR-00 · empresa fora da rede (gráfica, oficina): nenhum item', function (array $pacotes) {
    expect(drMenuPublicado($pacotes, ['direitos.access']))->toBe([]);
})->with('dr_menu_fora');

it('UC-DR-00 · o pacote premium vem desligado por padrão', function () {
    $pacotes = (new DataController())->superadmin_package();
    expect($pacotes[0]['name'])->toBe('direitos_module')->and($pacotes[0]['default'])->toBeFalse();
});
