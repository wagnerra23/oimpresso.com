<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolução V3.2, onda 4 — refazer pelo módulo do setor (2026-12-09, comparação por setor).
 *
 * Quando a venda veio de uma OS da Oficina ou do Reparo, a refação não abre OS na Produção: abre
 * uma OS nova no próprio módulo, ligada à original (garantia da OS). A ocorrência guarda qual:
 *  - `refacao_os_modulo`: `oficina` | `reparo` (nulo = Produção, por item, como antes);
 *  - `refacao_os_id`: o id da OS nova no módulo (service_orders / repair_job_sheets).
 *
 * Só colunas novas e nulas, sem backfill: ocorrências antigas seguem como estão (empresa 4 intocada).
 * Multi-tenant Tier 0 (ADR 0093): a tabela já tem `business_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('devolucao_ocorrencias') && ! Schema::hasColumn('devolucao_ocorrencias', 'refacao_os_modulo')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->string('refacao_os_modulo', 20)->nullable();
                $t->unsignedBigInteger('refacao_os_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('devolucao_ocorrencias') && Schema::hasColumn('devolucao_ocorrencias', 'refacao_os_modulo')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->dropColumn(['refacao_os_modulo', 'refacao_os_id']);
            });
        }
    }
};
