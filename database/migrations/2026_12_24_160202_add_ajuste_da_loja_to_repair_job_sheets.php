<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ajuste e bainha (UC-VLOJ-358 a 362): a ordem do módulo Repair que nasce da peça vendida. Só acrescenta. */
return new class extends Migration
{
    private const COLUNAS = ['loja_linha_id', 'loja_executor', 'loja_servico_id', 'loja_entregue_em', 'loja_cobranca_id'];

    public function up(): void
    {
        if (! Schema::hasTable('repair_job_sheets') || Schema::hasColumn('repair_job_sheets', 'loja_linha_id')) {
            return;
        }
        Schema::table('repair_job_sheets', function (Blueprint $t) {
            $t->unsignedInteger('loja_linha_id')->nullable()->comment('transaction_sell_lines: a peça vendida que foi ajustar');
            $t->string('loja_executor', 120)->nullable()->comment('costureira de fora, sem usuário');
            $t->unsignedInteger('loja_servico_id')->nullable()->comment('variations: o serviço cobrado; nulo = cortesia');
            $t->dateTime('loja_entregue_em')->nullable();
            $t->unsignedInteger('loja_cobranca_id')->nullable()->comment('transactions: a venda do serviço');
            $t->index(['business_id', 'loja_linha_id'], 'repair_js_biz_loja_linha_idx');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('repair_job_sheets', 'loja_linha_id')) {
            Schema::table('repair_job_sheets', function (Blueprint $t) {
                $t->dropIndex('repair_js_biz_loja_linha_idx');
                $t->dropColumn(self::COLUNAS);
            });
        }
    }
};
