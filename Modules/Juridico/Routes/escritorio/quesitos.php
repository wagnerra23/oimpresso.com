<?php

use Illuminate\Support\Facades\Route;
use Modules\Juridico\Http\Controllers\EscritorioController;
use Modules\Juridico\Http\Controllers\EscritorioQuesitosController;

/*
 * Lote J2 · onda "quesitos" (LOTE-J2.md). Arquivo próprio para que cada onda toque só o seu: nasce vazio na fundação
 * (US-JURIDICO-013) e é preenchido pela onda dona. Mesmo grupo e prefixo do casos.php.
 *
 * US-JURIDICO-017: ligação prova → quesito na matriz (só inclusão), catálogo de quesitos e sugestão da IA (rascunho
 * até o aceite). US-JURIDICO-018: pedido registrado para fechar uma lacuna (não envia mensagem).
 */
Route::post('casos/{id}/matriz', [EscritorioController::class, 'ligar'])->whereNumber('id')->name('casos.matriz.ligar');

Route::get('quesitos', [EscritorioQuesitosController::class, 'index'])->name('quesitos.index');
Route::post('casos/{id}/matriz/sugestoes', [EscritorioQuesitosController::class, 'sugerir'])->whereNumber('id')->name('casos.matriz.sugerir');
Route::post('casos/{id}/matriz/sugestoes/{sugestao}/aceitar', [EscritorioQuesitosController::class, 'aceitar'])->whereNumber(['id', 'sugestao'])->name('casos.matriz.aceitar');
Route::post('casos/{id}/matriz/sugestoes/{sugestao}/descartar', [EscritorioQuesitosController::class, 'descartar'])->whereNumber(['id', 'sugestao'])->name('casos.matriz.descartar');
Route::post('casos/{id}/lacunas/pedidos', [EscritorioQuesitosController::class, 'pedido'])->whereNumber('id')->name('casos.lacunas.pedido');
