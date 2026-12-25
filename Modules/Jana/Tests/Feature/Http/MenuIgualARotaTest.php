<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Jana\Http\Controllers\DataController;

uses(Tests\TestCase::class);

/**
 * Jana — o menu aparece para quem consegue abrir o destino (auditoria Jana 2026-12-22, lote L2,
 * P6.1 e P6.2).
 *
 * Antes, o menu aparecia com `superadmin` ou `jana.chat`, mas todo o grupo `/ia` exige
 * `can:jana.access`: quem tinha só um deles via o item e tomava 403. E o item "Metas" pedia
 * `jana.metas.manage`, embora a lista de metas abra com `jana.access`.
 *
 * O gate de cada destino é lido do REGISTRY de rotas (`gatherMiddleware()`), não do texto do
 * routes.php: se o grupo mudar de permissão e o menu não, este teste cai. Mesmo desenho do
 * `tests/Feature/Governance/MenuPermissaoContratoTest`. Roda sem banco.
 */

/** Os `can:` que a rota exige, do grupo e dela mesma. */
function menuRotaGates(string $nome): array
{
    $rota = Route::getRoutes()->getByName($nome);
    expect($rota)->not->toBeNull("rota {$nome} não registrada");

    return array_values(array_filter(
        $rota->gatherMiddleware(),
        fn ($m) => is_string($m) && str_starts_with($m, 'can:'),
    ));
}

it('só com jana.chat, ou só com superadmin, o menu NÃO aparece', function () {
    expect(DataController::podeVerMenu(fn (string $p): bool => $p === 'jana.chat'))->toBeFalse();
    expect(DataController::podeVerMenu(fn (string $p): bool => $p === 'superadmin'))->toBeFalse();
    expect(DataController::podeVerMenu(fn (): bool => false))->toBeFalse();
});

it('com jana.access o menu aparece', function () {
    expect(DataController::podeVerMenu(fn (string $p): bool => $p === 'jana.access'))->toBeTrue();
});

it('a permissão do menu é a que o grupo /ia exige nos destinos do menu', function () {
    // Os destinos do dropdown: tela única, metas, alertas, ações e a área de plataforma.
    $destinos = ['jana.unica', 'jana.metas.index', 'jana.alertas.index', 'jana.acoes.index'];

    foreach ($destinos as $nome) {
        expect(menuRotaGates($nome))->toContain('can:'.DataController::PERMISSAO_DO_MENU);
    }
});

it('a lista de Metas abre só com a permissão do menu, então o item não pede jana.metas.manage', function () {
    // Se a rota de leitura ganhar outra permissão, o item volta a precisar de um gate próprio.
    expect(menuRotaGates('jana.metas.index'))->toBe(['can:'.DataController::PERMISSAO_DO_MENU]);
});
