<?php

/*
 * Lote J2 · onda "dossie" (LOTE-J2.md). Arquivo próprio para que cada onda toque só o seu: nasce vazio na fundação
 * (US-JURIDICO-013) e é preenchido pela onda dona. Mesmo grupo e prefixo do casos.php.
 *
 * US-JURIDICO-019: prévia do dossiê da perícia, geração do PDF (versão nova a cada geração) e download de uma versão.
 */

use Illuminate\Support\Facades\Route;
use Modules\Juridico\Http\Controllers\EscritorioDossieController;

Route::get('casos/{id}/dossie', [EscritorioDossieController::class, 'show'])->whereNumber('id')->name('casos.dossie.show');
Route::post('casos/{id}/dossie', [EscritorioDossieController::class, 'gerar'])->whereNumber('id')->name('casos.dossie.gerar');
Route::get('casos/{id}/dossie/{dossie}/pdf', [EscritorioDossieController::class, 'baixar'])->whereNumber(['id', 'dossie'])->name('casos.dossie.baixar');
