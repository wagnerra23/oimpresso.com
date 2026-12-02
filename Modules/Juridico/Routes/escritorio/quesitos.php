<?php

use Illuminate\Support\Facades\Route;
use Modules\Juridico\Http\Controllers\EscritorioController;

/*
 * Lote J2 · onda "quesitos" (LOTE-J2.md). Arquivo próprio para que cada onda toque só o seu: nasce vazio na fundação
 * (US-JURIDICO-013) e é preenchido pela onda dona. Mesmo grupo e prefixo do casos.php.
 *
 * US-JURIDICO-017: ligação prova → quesito na matriz (só inclusão).
 */
Route::post('casos/{id}/matriz', [EscritorioController::class, 'ligar'])->whereNumber('id')->name('casos.matriz.ligar');
