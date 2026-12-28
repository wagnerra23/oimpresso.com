<?php

use Illuminate\Http\Request;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});

// App das lojas (oimpresso-app, telas próprias — decisão [W] 2026-10-01, D5/D13). Token Passport
// do próprio app; tenant = business do usuário do token. Contrato:
// memory/requisitos/AppMobile/API-CONTRATO-v1.md.
// Plano vencido, com a regra ligada pela plataforma: o aplicativo lê e não grava, como as telas. Módulo fora do plano, idem: não abre.
Route::middleware([\App\Http\Middleware\VersaoDoApp::class, 'auth:api', \App\Http\Middleware\SomenteLeituraSemAssinatura::class.':plano', \App\Http\Middleware\ModuloDoPlano::class, \App\Http\Middleware\LojaPermitida::class, \App\Http\Middleware\EscondeCampos::class])->prefix('app')->name('app.')->group(function () {
    // Uma área por arquivo em routes/api/app/ (ordem alfabética); nada de rota solta aqui,
    // para os PRs do app não disputarem as mesmas linhas.
    foreach (glob(__DIR__ . '/api/app/*.php') as $arquivo) {
        require $arquivo;
    }
});
