<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Ponto\Tests\Feature\PontoTestCase;

uses(PontoTestCase::class);

/**
 * Rotas mortas que saíram do Ponto em 2026-12-22 (auditoria do Ponto, lote 1.5).
 *
 * 1. `/ponto/react` → `Ponto/Welcome`: piloto do pipeline React/Inertia que convivia com a
 *    home real (`/ponto`, DashboardController). [W], decisão W8: *"Tirar a rota"*. Até esta data
 *    este arquivo provava o UC-PWEL-01 (a porta de entrada não carregava dado de ponto); a tela,
 *    o charter e o casos.md saíram juntos, e o histórico fica no git. Agora ele prova que a rota
 *    não existe mais — apagar o teste deixaria a rota voltar sem ninguém notar.
 *
 * 2. `DELETE /ponto/intercorrencias/{id}`: o resource registrava `destroy`, mas o
 *    IntercorrenciaController nunca teve o método, e o DELETE dava 500. Saiu do resource.
 *    Intercorrência sai por `cancelar`, que preserva o histórico.
 *
 * Sem `RefreshDatabase` — a lane ponto-pest proíbe. Não toca banco.
 */

it('a rota piloto /ponto/react não existe mais: 404, e nenhum nome de rota aponta para ela', function () {
    $this->actAsAdmin();

    $this->get('/ponto/react')->assertStatus(404);
    expect(Route::has('ponto.react.welcome'))->toBeFalse();

    // Controle: a home do módulo segue no ar — o 404 acima é da rota removida, não do módulo.
    $this->inertiaGet('/ponto')->assertStatus(200);
});

it('DELETE em intercorrência não é rota: 405, não 500', function () {
    $this->actAsAdmin();

    expect(Route::has('ponto.intercorrencias.destroy'))->toBeFalse();
    $this->deleteJson('/ponto/intercorrencias/00000000-0000-4000-8000-000000000000')->assertStatus(405);
});
