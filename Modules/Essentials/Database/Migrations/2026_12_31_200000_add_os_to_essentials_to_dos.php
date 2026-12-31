<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tarefa ligada a uma Ordem de Serviço (US-ESS-024, decisão [W] 2026-12-31).
 *
 * A empresa pode ter OS em quatro tabelas (Oficina, Repair, Comunicação Visual e Produção), por isso a ligação é o
 * par `os_tipo` + `os_id`, sem FK. `os_tipo` usa as chaves de App\Contracts\Producao\OrdemDaTarefa::TIPOS.
 * Tarefa sem OS fica com os dois nulos; nenhuma tarefa existente muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('essentials_to_dos', 'os_id')) {
            return;
        }
        Schema::table('essentials_to_dos', function (Blueprint $table) {
            $table->string('os_tipo', 20)->nullable();
            $table->unsignedBigInteger('os_id')->nullable();
            $table->index(['business_id', 'os_tipo', 'os_id'], 'ess_todos_biz_os_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('essentials_to_dos', 'os_id')) {
            return;
        }
        Schema::table('essentials_to_dos', function (Blueprint $table) {
            $table->dropIndex('ess_todos_biz_os_idx');
            $table->dropColumn(['os_tipo', 'os_id']);
        });
    }
};
