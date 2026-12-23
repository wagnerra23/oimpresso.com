<?php

// use App\Http\Controllers\Modules;
// use Illuminate\Support\Facades\Route;

// CheckUserLogin (stack canônica): usuário sem login (allow_login=0) ou que não é `user` não entra
// no HRM nem no Essentials, como no resto do app (auditoria Essentials 2026-12-22, D15).
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'])->group(function () {
    Route::prefix('essentials')->group(function () {
        Route::get('/dashboard', [Modules\Essentials\Http\Controllers\DashboardController::class, 'essentialsDashboard']);
        Route::post('/install', [Modules\Essentials\Http\Controllers\InstallController::class, 'index']);
        Route::get('/install', [Modules\Essentials\Http\Controllers\InstallController::class, 'index']);
        Route::match(['get', 'post'], '/install/update', [Modules\Essentials\Http\Controllers\InstallController::class, 'update']);
        Route::match(['get', 'post'], '/install/uninstall', [Modules\Essentials\Http\Controllers\InstallController::class, 'uninstall']);

        Route::get('/', [Modules\Essentials\Http\Controllers\EssentialsController::class, 'index']);

        //document controller
        // D8 Security Wave 15 — throttle upload anti-DOS: 30 store / 60 download por minuto.
        Route::post('document', [Modules\Essentials\Http\Controllers\DocumentController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('document.store');
        Route::resource('document', 'Modules\Essentials\Http\Controllers\DocumentController')->only(['index', 'destroy', 'show']);
        Route::get('document/download/{id}', [Modules\Essentials\Http\Controllers\DocumentController::class, 'download'])
            ->middleware('throttle:60,1');

        //document share controller
        Route::resource('document-share', 'Modules\Essentials\Http\Controllers\DocumentShareController')->only(['edit', 'update']);

        //todo controller
        Route::resource('todo', 'ToDoController');

        // D8 Security Wave 15 — throttle 60/min em endpoints que aceitam comment/upload livre.
        Route::post('todo/add-comment', [Modules\Essentials\Http\Controllers\ToDoController::class, 'addComment'])
            ->middleware('throttle:60,1');
        // Exclusão só por DELETE (com CSRF): GET que apaga dado é disparado por prefetch, link
        // colado ou clique de crawler. As URLs seguem as mesmas; GET agora responde 405.
        Route::delete('todo/delete-comment/{id}', [Modules\Essentials\Http\Controllers\ToDoController::class, 'deleteComment']);
        Route::delete('todo/delete-document/{id}', [Modules\Essentials\Http\Controllers\ToDoController::class, 'deleteDocument']);
        Route::post('todo/upload-document', [Modules\Essentials\Http\Controllers\ToDoController::class, 'uploadDocument'])
            ->middleware('throttle:30,1');
        // Anexo de tarefa sai por aqui (confere o acesso), nao por URL de public/uploads (A5).
        Route::get('todo/anexo/{id}', [Modules\Essentials\Http\Controllers\ToDoController::class, 'baixarAnexo'])
            ->whereNumber('id')
            ->middleware('throttle:60,1');
        Route::get('view-todo-{id}-share-docs', [Modules\Essentials\Http\Controllers\ToDoController::class, 'viewSharedDocs']);

        //reminder controller
        Route::resource('reminder', 'Modules\Essentials\Http\Controllers\ReminderController')->only(['index', 'store', 'edit', 'update', 'destroy', 'show']);

        //message controller
        Route::get('get-new-messages', [Modules\Essentials\Http\Controllers\EssentialsMessageController::class, 'getNewMessages']);
        // D8 Security Wave 15 — throttle anti-spam chat (60 msg/min por user)
        Route::post('messages', [Modules\Essentials\Http\Controllers\EssentialsMessageController::class, 'store'])
            ->middleware('throttle:60,1')
            ->name('messages.store');
        Route::resource('messages', 'Modules\Essentials\Http\Controllers\EssentialsMessageController')->only(['index', 'destroy']);

        //Allowance and deduction controller
        Route::resource('allowance-deduction', 'Modules\Essentials\Http\Controllers\EssentialsAllowanceAndDeductionController');

        Route::resource('knowledge-base', 'Modules\Essentials\Http\Controllers\KnowledgeBaseController');

        Route::get('user-sales-targets', [Modules\Essentials\Http\Controllers\DashboardController::class, 'getUserSalesTargets']);
    });

    Route::prefix('hrm')->group(function () {
        Route::get('/dashboard', [Modules\Essentials\Http\Controllers\DashboardController::class, 'hrmDashboard'])->name('hrmDashboard');
        Route::resource('/leave-type', 'Modules\Essentials\Http\Controllers\EssentialsLeaveTypeController');
        Route::resource('/leave', 'Modules\Essentials\Http\Controllers\EssentialsLeaveController');
        Route::post('/change-status', [Modules\Essentials\Http\Controllers\EssentialsLeaveController::class, 'changeStatus']);
        Route::get('/leave/activity/{id}', [Modules\Essentials\Http\Controllers\EssentialsLeaveController::class, 'activity']);
        Route::get('/user-leave-summary', [Modules\Essentials\Http\Controllers\EssentialsLeaveController::class, 'getUserLeaveSummary']);

        Route::get('/settings', [Modules\Essentials\Http\Controllers\EssentialsSettingsController::class, 'edit']);
        Route::post('/settings', [Modules\Essentials\Http\Controllers\EssentialsSettingsController::class, 'update']);

        // Presença web do HRM CEDE ao Ponto (D1 [W] 2026-09-05; ADR 0014 emenda). As 11 rotas de
        // attendance viram 301 para o destino no Ponto, pra não deixar link morto em quem guardou
        // favorito ou tem a tela antiga aberta. O AttendanceController e as views saíram
        // (Essentials lote 8, inalcançáveis); o DADO de essentials_attendances fica e migra em PR
        // próprio (dupla prova, proibicoes.md VALOR).
        Route::permanentRedirect('/import-attendance', '/ponto/importacoes');
        Route::permanentRedirect('/attendance', '/ponto/espelho');
        Route::permanentRedirect('/attendance/{qualquer}', '/ponto/espelho')->where('qualquer', '.*');
        Route::permanentRedirect('/clock-in-clock-out', '/ponto');
        Route::permanentRedirect('/validate-clock-in-clock-out', '/ponto');
        Route::permanentRedirect('/get-attendance-by-shift', '/ponto/espelho');
        Route::permanentRedirect('/get-attendance-by-date', '/ponto/espelho');
        Route::permanentRedirect('/get-attendance-row/{user_id}', '/ponto/espelho');
        Route::permanentRedirect('/user-attendance-summary', '/ponto/espelho');

        Route::get('/location-employees', [Modules\Essentials\Http\Controllers\PayrollController::class, 'getEmployeesBasedOnLocation']);
        Route::get('/my-payrolls', [Modules\Essentials\Http\Controllers\PayrollController::class, 'getMyPayrolls']);
        Route::get('/get-allowance-deduction-row', [Modules\Essentials\Http\Controllers\PayrollController::class, 'getAllowanceAndDeductionRow']);
        Route::get('/payroll-group-datatable', [Modules\Essentials\Http\Controllers\PayrollController::class, 'payrollGroupDatatable']);
        Route::get('/view/{id}/payroll-group', [Modules\Essentials\Http\Controllers\PayrollController::class, 'viewPayrollGroup']);
        Route::get('/edit/{id}/payroll-group', [Modules\Essentials\Http\Controllers\PayrollController::class, 'getEditPayrollGroup']);
        Route::post('/update-payroll-group', [Modules\Essentials\Http\Controllers\PayrollController::class, 'getUpdatePayrollGroup']);
        Route::get('/payroll-group/{id}/add-payment', [Modules\Essentials\Http\Controllers\PayrollController::class, 'addPayment']);
        Route::post('/post-payment-payroll-group', [Modules\Essentials\Http\Controllers\PayrollController::class, 'postAddPayment']);
        Route::resource('/payroll', 'Modules\Essentials\Http\Controllers\PayrollController');
        Route::resource('/holiday', 'EssentialsHolidayController');

        // Escala / horário contratual é do Ponto (D4 [W] 2026-09-29; ADR 0014, emenda 2026-09-29).
        // O cadastro de turno do HRM (resource + assign-users) vira 301 para '/ponto/escalas',
        // como as rotas de presença acima. O ShiftController saiu (Essentials lote 8,
        // inalcançável); o dado de essentials_shifts NÃO é apagado aqui: é outro PR, com dupla prova.
        Route::permanentRedirect('/shift', '/ponto/escalas');
        Route::permanentRedirect('/shift/{qualquer}', '/ponto/escalas')->where('qualquer', '.*');
        Route::get('/sales-target', [Modules\Essentials\Http\Controllers\SalesTargetController::class, 'index']);
        Route::get('/set-sales-target/{id}', [Modules\Essentials\Http\Controllers\SalesTargetController::class, 'setSalesTarget']);
        Route::post('/save-sales-target', [Modules\Essentials\Http\Controllers\SalesTargetController::class, 'saveSalesTarget']);
    });
});
