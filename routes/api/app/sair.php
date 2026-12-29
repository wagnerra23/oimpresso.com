<?php

use Illuminate\Support\Facades\Route;

// Carregado dentro do grupo auth:api + prefixo app + nome app. de routes/api.php.
// Um arquivo por área do app, para cada PR tocar só o seu (contrato: memory/requisitos/AppMobile/).

// Sai também o aplicativo antigo demais para o resto: encerrar o acesso nunca depende de atualizar.
Route::post('/sair', \App\Http\Controllers\Api\App\SairController::class)->withoutMiddleware(\App\Http\Middleware\VersaoDoApp::class)->name('sair');
