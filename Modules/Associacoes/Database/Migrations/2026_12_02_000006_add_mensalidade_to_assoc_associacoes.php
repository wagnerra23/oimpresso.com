<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mensalidade das associadas (ADR 0470): valor e dia de vencimento combinados pela associação.
 *
 * Não é razão financeiro nova: a cobrança vira plano + assinatura na Cobrança Recorrente e os
 * títulos caem no Financeiro (MensalidadesDaAssociada). Aqui só mora o combinado. Anulável:
 * associação sem valor = sem mensalidade. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assoc_associacoes')) {
            return;
        }
        Schema::table('assoc_associacoes', function (Blueprint $t) {
            if (! Schema::hasColumn('assoc_associacoes', 'mensalidade_valor')) {
                $t->decimal('mensalidade_valor', 22, 4)->nullable()->comment('valor mensal combinado para a associada; vazio = sem mensalidade');
            }
            if (! Schema::hasColumn('assoc_associacoes', 'mensalidade_dia')) {
                $t->unsignedTinyInteger('mensalidade_dia')->nullable()->comment('dia do vencimento (1 a 28)');
            }
        });
    }

    public function down(): void
    {
        foreach (['mensalidade_valor', 'mensalidade_dia'] as $coluna) {
            if (Schema::hasColumn('assoc_associacoes', $coluna)) {
                Schema::table('assoc_associacoes', fn (Blueprint $t) => $t->dropColumn($coluna));
            }
        }
    }
};