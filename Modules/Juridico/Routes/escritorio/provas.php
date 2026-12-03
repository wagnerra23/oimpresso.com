<?php

/*
 * Lote J2 · onda "provas" (LOTE-J2.md). Arquivo próprio para que cada onda toque só o seu: nasce vazio na fundação
 * (US-JURIDICO-013) e é preenchido pela onda dona. Mesmo grupo e prefixo do casos.php.
 */

use Illuminate\Support\Facades\Route;
use Modules\Juridico\Http\Controllers\EscritorioProvasController;

// US-JURIDICO-016: envio e download das provas do caso do escritório.
Route::post('casos/{id}/provas', [EscritorioProvasController::class, 'store'])->whereNumber('id')->name('casos.provas.store');
Route::get('casos/{id}/provas/{prova}/arquivo', [EscritorioProvasController::class, 'arquivo'])->whereNumber(['id', 'prova'])->name('casos.provas.arquivo');
