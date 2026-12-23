<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Spreadsheet\Notifications\SpreadsheetShared;

uses(Tests\TestCase::class);

/**
 * Código morto do scaffold nWidart removido em 2026-12-22 (auditoria do Spreadsheet, lote 3.4).
 *
 * - `GET /api/spreadsheet` devolvia o usuário autenticado inteiro (`$request->user()`) e não tinha
 *   nenhum chamador no repo. A rota não pode voltar sem decisão.
 * - A notificação de planilha compartilhada só vai pelo canal `database`; o `toMail()` de exemplo
 *   ("The introduction to the notification…") saiu.
 */

it('não registra mais GET /api/spreadsheet', function () {
    $rota = collect(Route::getRoutes()->getRoutes())
        ->first(fn ($r) => $r->uri() === 'api/spreadsheet' && in_array('GET', $r->methods(), true));

    expect($rota)->toBeNull();
});

it('a notificação de planilha compartilhada vai só para o banco, com o id da planilha', function () {
    $aviso = new SpreadsheetShared(123);

    expect($aviso->via(null))->toBe(['database']);
    expect($aviso->toArray(null))->toBe(['sheet_id' => 123]);
    expect(method_exists($aviso, 'toMail'))->toBeFalse();
});
