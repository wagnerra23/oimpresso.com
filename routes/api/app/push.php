<?php

use Illuminate\Support\Facades\Route;

// Aparelho do app para receber push (aviso da Jana ao dono). Contrato: tela-25-decisoes-da-jana.md.
Route::post('/push/dispositivo', [\App\Http\Controllers\Api\App\PushController::class, 'registrar'])
    ->middleware('throttle:30,1')->name('push.registrar');
Route::delete('/push/dispositivo', [\App\Http\Controllers\Api\App\PushController::class, 'desativar'])
    ->middleware('throttle:30,1')->name('push.desativar');
