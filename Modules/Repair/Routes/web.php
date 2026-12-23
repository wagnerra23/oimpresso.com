<?php

// Wave 3 v3 booster D8.a — throttle endpoint público anti-scraping (R-REPA-008)
// 30 req/min por IP em rota sem auth (consulta OS pública por número + telefone)
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/repair-status', [Modules\Repair\Http\Controllers\CustomerRepairStatusController::class, 'index'])->name('repair-status');
});
Route::middleware('web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu')->prefix('repair')->group(function () {
    Route::get('edit-repair/{id}/status', [Modules\Repair\Http\Controllers\RepairController::class, 'editRepairStatus']);
    Route::post('update-repair-status', [Modules\Repair\Http\Controllers\RepairController::class, 'updateRepairStatus']);
    Route::get('delete-media/{id}', [Modules\Repair\Http\Controllers\RepairController::class, 'deleteMedia']);
    Route::get('print-label/{id}', [Modules\Repair\Http\Controllers\RepairController::class, 'printLabel']);
    Route::get('print-repair/{transaction_id}/customer-copy', [Modules\Repair\Http\Controllers\RepairController::class, 'printCustomerCopy'])->name('repair.customerCopy');
    // "Editar" do Repair/Show: encaminha pra edição de reparo do POS (o `edit` do resource
    // segue excluído — renderizava a view Blade morta repair.edit). 2026-10-01.
    Route::get('/repair/{id}/edit', [Modules\Repair\Http\Controllers\RepairController::class, 'editarVenda'])->whereNumber('id');
    // Só o que o RepairController implementa: store/update/destroy davam 500 (sem método).
    Route::resource('/repair', 'Modules\Repair\Http\Controllers\RepairController')->only(['index', 'show']);
    // O RepairStatusController não tem destroy (dava 500).
    Route::resource('/status', 'Modules\Repair\Http\Controllers\RepairStatusController')->except(['show', 'destroy']);

    Route::resource('/repair-settings', 'Modules\Repair\Http\Controllers\RepairSettingsController')->only('index', 'store');

    Route::get('/install', [Modules\Repair\Http\Controllers\InstallController::class, 'index']);
    Route::post('/install', [Modules\Repair\Http\Controllers\InstallController::class, 'install']);
    Route::match(['get', 'post'], '/install/uninstall', [Modules\Repair\Http\Controllers\InstallController::class, 'uninstall']);
    Route::match(['get', 'post'], '/install/update', [Modules\Repair\Http\Controllers\InstallController::class, 'update']);

    Route::get('get-device-models', [Modules\Repair\Http\Controllers\DeviceModelController::class, 'getDeviceModels']);
    Route::get('models-repair-checklist', [Modules\Repair\Http\Controllers\DeviceModelController::class, 'getRepairChecklists']);
    Route::resource('device-models', 'Modules\Repair\Http\Controllers\DeviceModelController')->except(['show']);
    // Só o painel: create/show/edit renderizavam views que não existem (500) e o resto era stub.
    Route::resource('dashboard', 'Modules\Repair\Http\Controllers\DashboardController')->only(['index']);

    Route::post('job-sheet-post-upload-docs', [Modules\Repair\Http\Controllers\JobSheetController::class, 'postUploadDocs']);
    Route::get('job-sheet/{id}/upload-docs', [Modules\Repair\Http\Controllers\JobSheetController::class, 'getUploadDocs']);
    Route::get('job-sheet/print/{id}', [Modules\Repair\Http\Controllers\JobSheetController::class, 'print']);
    // DELETE (era GET): apagar anexo da OS não pode ser disparado por link/prefetch.
    Route::delete('job-sheet/delete/{id}/image', [Modules\Repair\Http\Controllers\JobSheetController::class, 'deleteJobSheetImage']);
    Route::get('job-sheet/{id}/status', [Modules\Repair\Http\Controllers\JobSheetController::class, 'editStatus']);
    Route::put('job-sheet-update/{id}/status', [Modules\Repair\Http\Controllers\JobSheetController::class, 'updateStatus']);
    Route::get('job-sheet/add-parts/{id}', [Modules\Repair\Http\Controllers\JobSheetController::class, 'addParts']);
    Route::post('job-sheet/save-parts/{id}', [Modules\Repair\Http\Controllers\JobSheetController::class, 'saveParts']);
    Route::post('job-sheet/get-part-row', [Modules\Repair\Http\Controllers\JobSheetController::class, 'jobsheetPartRow']);
    Route::resource('job-sheet', 'Modules\Repair\Http\Controllers\JobSheetController');
    Route::post('update-repair-jobsheet-settings', [Modules\Repair\Http\Controllers\RepairSettingsController::class, 'updateJobsheetSettings']);
    Route::get('job-sheet/print-label/{id}', [Modules\Repair\Http\Controllers\JobSheetController::class, 'printLabel']);

    Route::get('producao-oficina', [Modules\Repair\Http\Controllers\ProducaoOficinaController::class, 'index'])->name('repair.producao-oficina');
    Route::post('producao-oficina/{id}/move', [Modules\Repair\Http\Controllers\ProducaoOficinaController::class, 'move'])->whereNumber('id')->name('repair.producao-oficina.move');

});

// US-REP-FSM-004 — Wire-up FSM canônico (ADR 0129). Espelha SaleFsmActionController.
// Fora do grupo prefix('repair') pra suportar URLs canônicas /api/repair/... e
// /repair/job-sheets/... (Sells usa pattern análogo em routes/web.php).
// Mesmo middleware stack (web+auth+SetSessionData) pra preservar session('user.business_id').
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])->group(function () {
    Route::get('/api/repair/job-sheets/{id}/fsm-actions', [Modules\Repair\Http\Controllers\RepairFsmActionController::class, 'actions'])
        ->whereNumber('id')->name('repair.fsm-actions');
    Route::post('/repair/job-sheets/{id}/fsm-action', [Modules\Repair\Http\Controllers\RepairFsmActionController::class, 'execute'])
        ->whereNumber('id')->name('repair.fsm-execute');
    Route::post('/repair/job-sheets/{id}/fsm-start-pipeline', [Modules\Repair\Http\Controllers\RepairFsmActionController::class, 'startPipeline'])
        ->whereNumber('id')->name('repair.fsm-start-pipeline');
});
