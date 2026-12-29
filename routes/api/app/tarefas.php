<?php

use Illuminate\Support\Facades\Route;

// Carregado dentro do grupo auth:api + prefixo app + nome app. de routes/api.php.
// Um arquivo por área do app, para cada PR tocar só o seu (contrato: memory/requisitos/AppMobile/).

Route::get('/tarefas', [\App\Http\Controllers\Api\App\TarefasController::class, 'index'])->name('tarefas.index');
// Tarefa nova pela conversa da Jana (ADR 0440: o usuário confirma, o sistema grava).
Route::get('/tarefas/responsaveis', [\App\Http\Controllers\Api\App\TarefasController::class, 'responsaveis'])->name('tarefas.responsaveis');
Route::post('/tarefas', [\App\Http\Controllers\Api\App\TarefasController::class, 'criar'])->middleware('throttle:30,1')->name('tarefas.criar');
Route::get('/tarefas/todo/{id}', [\App\Http\Controllers\Api\App\TarefasController::class, 'todo'])->whereNumber('id')->name('tarefas.todo.show');
Route::post('/tarefas/todo/{id}/concluir', [\App\Http\Controllers\Api\App\TarefasController::class, 'concluirTodo'])->whereNumber('id')->name('tarefas.todo.concluir');
