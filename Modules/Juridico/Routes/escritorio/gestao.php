<?php

/*
 * Lote J2 · gestão do escritório (US-JURIDICO-020/021 · LOTE-J2.md). Mesmo grupo e prefixo do casos.php.
 *
 *  - plano:     plano e cobrança — lê o pacote e a assinatura do Superadmin e encaminha para a tela de assinatura;
 *  - equipe:    usuários e papéis da empresa (Spatie, papéis com sufixo #biz) e o acesso de cada um ao Jurídico;
 *  - auditoria: registro de acesso (jr_acessos) do escritório, só leitura, com exportação em CSV.
 */

use Illuminate\Support\Facades\Route;
use Modules\Juridico\Http\Controllers\EscritorioGestaoController;

Route::get('plano', [EscritorioGestaoController::class, 'plano'])->name('gestao.plano');
Route::get('equipe', [EscritorioGestaoController::class, 'equipe'])->name('gestao.equipe');
Route::get('auditoria', [EscritorioGestaoController::class, 'auditoria'])->name('gestao.auditoria');
Route::get('auditoria/exportar', [EscritorioGestaoController::class, 'exportarAuditoria'])->name('gestao.auditoria.exportar');
