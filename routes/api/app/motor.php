<?php

use Illuminate\Support\Facades\Route;

// Carregado dentro do grupo auth:api + prefixo app + nome app. de routes/api.php.
// Decisões da Jana no app (cartões do motor): só o dono da empresa; mesma DecisaoDoDono da web.
Route::get('/motor/cartoes', [\Modules\Forja\Http\Controllers\Motor\AppMotorController::class, 'cartoes'])->name('motor.cartoes');
Route::post('/motor/{tarefa}/decidir', [\Modules\Forja\Http\Controllers\Motor\AppMotorController::class, 'decidirNoApp'])
    ->whereNumber('tarefa')->middleware('throttle:60,1')->name('motor.decidir');
Route::get('/motor/historico', [\Modules\Forja\Http\Controllers\Motor\AppMotorController::class, 'historico'])->name('motor.historico');
Route::post('/motor/{tarefa}/desfazer', [\Modules\Forja\Http\Controllers\Motor\AppMotorController::class, 'desfazerNoApp'])
    ->whereNumber('tarefa')->middleware('throttle:60,1')->name('motor.desfazer');
