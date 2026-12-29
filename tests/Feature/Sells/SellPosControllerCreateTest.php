<?php

declare(strict_types=1);

/**
 * Pest test — nova venda abre sempre a tela React `Sells/Create` (V2).
 *
 * Até 2026-12-17 `SellPosController@create` e `SellController@create` tinham resposta dupla
 * (US-SELL-002): flag `useV2SellsCreate` ligada → Inertia; desligada → Blade
 * `sale_pos.create` / `sell.create`. A flag valia `true` para todas as empresas desde
 * 2026-05-27 (fallback do FeatureFlagService), então a Blade não era alcançável. Decisão [W]
 * 2026-12-17, "Apagar agora": as Blades de criação saíram e a flag deixou de ser lida.
 *
 * Este teste trava as duas pontas: a tela React continua sendo a resposta, e nem a flag nem a
 * Blade voltam por engano.
 */

dataset('controllers de nova venda', [
    'SellPosController (/pos/create)' => ['app/Http/Controllers/SellPosController.php', 'sale_pos.create'],
    'SellController (/sells/create)' => ['app/Http/Controllers/SellController.php', 'sell.create'],
]);

it('create() responde com a tela React Sells/Create', function (string $arquivo, string $blade) {
    $source = file_get_contents(base_path($arquivo));

    expect(str_contains($source, "Inertia::render('Sells/Create'"))->toBeTrue();
})->with('controllers de nova venda');

it('create() não volta a consultar a flag useV2SellsCreate', function (string $arquivo, string $blade) {
    $source = file_get_contents(base_path($arquivo));

    expect(str_contains($source, "isOn('useV2SellsCreate'"))->toBeFalse();
})->with('controllers de nova venda');

it('create() não devolve mais a Blade de criação', function (string $arquivo, string $blade) {
    $source = file_get_contents(base_path($arquivo));

    expect(str_contains($source, "return view('{$blade}')"))->toBeFalse();
})->with('controllers de nova venda');

it('as Blades de nova venda não existem mais no repo', function (string $view) {
    expect(file_exists(resource_path("views/{$view}.blade.php")))->toBeFalse();
})->with([
    'sale_pos/create',
    'sale_pos/create_old',
    'sell/create',
    'sale_pos/partials/pos_form',
]);
