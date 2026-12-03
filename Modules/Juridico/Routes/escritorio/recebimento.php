<?php

/*
 * Lote J2 · onda "recebimento" (LOTE-J2.md). Arquivo próprio para que cada onda toque só o seu: nasce vazio na fundação
 * (US-JURIDICO-013) e é preenchido pela onda dona. Mesmo grupo e prefixo do casos.php.
 *
 * US-JURIDICO-015: receber o histórico do cliente pelo NucleoPaciente (tela "Importar pacote").
 */

use Illuminate\Support\Facades\Route;
use Modules\Juridico\Http\Controllers\EscritorioRecebimentoController;

Route::get('casos/{id}/importar', [EscritorioRecebimentoController::class, 'show'])->whereNumber('id')->name('casos.importar');
Route::post('casos/{id}/importar/convite', [EscritorioRecebimentoController::class, 'convite'])->whereNumber('id')->name('casos.importar.convite');
Route::post('casos/{id}/importar', [EscritorioRecebimentoController::class, 'importar'])->whereNumber('id')->name('casos.importar.store');
Route::post('casos/{id}/importar/recusar', [EscritorioRecebimentoController::class, 'recusar'])->whereNumber('id')->name('casos.importar.recusar');
