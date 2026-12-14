<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B1 da auditoria de uso (2026-12-06): a OS concluída aponta para a venda do core que ela gerou
 * (Services/OsViraVenda). Coluna nula e aditiva: OS antiga fica sem venda, e é ela que garante que
 * concluir a OS duas vezes não cria duas vendas. Sem FK de propósito: apagar a venda no core não
 * apaga a OS. Idempotente: só cria o que faltar.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('comvis_os') || Schema::hasColumn('comvis_os', 'transaction_id')) {
            return;
        }
        Schema::table('comvis_os', function (Blueprint $t) {
            $t->unsignedInteger('transaction_id')->nullable()->after('valor_total');
            $t->index(['business_id', 'transaction_id'], 'idx_comvis_os_biz_transaction');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('comvis_os') && Schema::hasColumn('comvis_os', 'transaction_id')) {
            Schema::table('comvis_os', function (Blueprint $t) {
                $t->dropIndex('idx_comvis_os_biz_transaction');
                $t->dropColumn('transaction_id');
            });
        }
    }
};
