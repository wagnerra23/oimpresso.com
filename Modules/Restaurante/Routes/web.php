<?php

use Illuminate\Support\Facades\Route;
use Modules\Restaurante\Http\Controllers\BookingController;
use Modules\Restaurante\Http\Controllers\InstallController;
use Modules\Restaurante\Http\Controllers\KitchenController;
use Modules\Restaurante\Http\Controllers\ModifierSetsController;
use Modules\Restaurante\Http\Controllers\OrderController;
use Modules\Restaurante\Http\Controllers\TableController;
use Modules\Restaurante\Http\Middleware\RestauranteLiberado;

/*
 * Rotas Install 1-clique (ADR 0024). Ficam fora do gate do pacote: instalar acontece antes
 * de qualquer empresa ter o pacote.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('restaurante')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

/*
 * Telas do restaurante (ADR 0503), com as URLs que tinham no núcleo. Atrás do pacote
 * restaurante_module + restaurante.access (RestauranteLiberado); cada controller segue
 * conferindo a própria permissão e a chave de "Recursos do negócio".
 */
Route::middleware(['web', 'setData', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', RestauranteLiberado::class])
    ->group(function () {
        Route::prefix('modules')->group(function () {
            Route::resource('tables', TableController::class);
            Route::resource('modifiers', ModifierSetsController::class);

            Route::get('/kitchen', [KitchenController::class, 'index']);
            Route::get('/kitchen/mark-as-cooked/{id}', [KitchenController::class, 'markAsCooked']);
            Route::post('/refresh-orders-list', [KitchenController::class, 'refreshOrdersList']);
            Route::post('/refresh-line-orders-list', [KitchenController::class, 'refreshLineOrdersList']);

            Route::get('/orders', [OrderController::class, 'index']);
            Route::get('/orders/mark-as-served/{id}', [OrderController::class, 'markAsServed']);
            Route::get('/orders/mark-line-order-as-served/{id}', [OrderController::class, 'markLineOrderAsServed']);
            Route::get('/print-line-order', [OrderController::class, 'printLineOrder']);
        });

        Route::get('bookings/get-todays-bookings', [BookingController::class, 'getTodaysBookings']);
        Route::resource('bookings', BookingController::class);
    });
