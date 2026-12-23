<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/
// Wave R — throttle anti-bot em rotas públicas do site CMS (60 req/min por IP)
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/', [Modules\Cms\Http\Controllers\CmsController::class, 'index']);
    // Fallback Blade (template UltimatePOS legado) — remover após validar a Inertia em produção
    Route::get('/old', [Modules\Cms\Http\Controllers\CmsController::class, 'indexLegacy']);
    // PR3: /c/page/{slug}, /c/blogs e /c/blog/{slug}-{id} agora rendem Inertia.
    // Mantidos atrás de /old enquanto a transição valida em produção.
    Route::get('c/page/{page}/old', [Modules\Cms\Http\Controllers\CmsPageController::class, 'showPageLegacy']);
    Route::get('c/page/{page}', [Modules\Cms\Http\Controllers\CmsPageController::class, 'showPage']);
    Route::get('c/blogs/old', [Modules\Cms\Http\Controllers\CmsController::class, 'getBlogListLegacy']);
    Route::get('c/blogs', [Modules\Cms\Http\Controllers\CmsController::class, 'getBlogList']);
    Route::get('c/blog/{slug}-{id}/old', [Modules\Cms\Http\Controllers\CmsController::class, 'viewBlogLegacy']);
    Route::get('c/blog/{slug}-{id}', [Modules\Cms\Http\Controllers\CmsController::class, 'viewBlog']);
    Route::get('c/contact-us', [Modules\Cms\Http\Controllers\CmsController::class, 'contactUs'])->name('cms.contact.us');
    // Cada envio dispara um e-mail: 5 por minuto por IP. O 3º parâmetro dá contador próprio; sem ele
    // a contagem é a mesma do grupo acima, e quem abriu 5 páginas do site já não conseguiria enviar.
    Route::post('c/submit-contact-form', [Modules\Cms\Http\Controllers\CmsController::class, 'postContactForm'])
        ->middleware('throttle:5,1,cms-contato')
        ->name('cms.submit.contact.form');
});

// Wave 10 D8 — throttle 60 req/min/user nas rotas administrativas do CMS (anti-brute + anti-abuse).
// Settings/cms-page sao endpoints de configuracao do site publico — proteger contra spam mass-update.
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'superadmin', 'throttle:60,1'])->prefix('cms')->group(function () {
    Route::get('install', [\Modules\Cms\Http\Controllers\InstallController::class, 'index']);
    Route::post('install', [\Modules\Cms\Http\Controllers\InstallController::class, 'install']);
    Route::match(['get', 'post'], 'install/uninstall', [\Modules\Cms\Http\Controllers\InstallController::class, 'uninstall']);
    Route::match(['get', 'post'], 'install/update', [\Modules\Cms\Http\Controllers\InstallController::class, 'update']);

    Route::resource('cms-page', \Modules\Cms\Http\Controllers\CmsPageController::class)->except(['show']);
    // A tela é uma só: abre em index e salva em store. As outras ações do resource não têm tela.
    Route::resource('site-details', \Modules\Cms\Http\Controllers\SettingsController::class)->only(['index', 'store']);
});
