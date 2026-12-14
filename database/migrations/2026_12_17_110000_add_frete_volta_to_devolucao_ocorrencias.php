<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolução V3.2 · onda 7 (Compras) — se o frete da compra volta no acerto desta devolução (há fornecedor
 * que não devolve o frete). Null = não perguntado: volta, na proporção do que é devolvido.
 *
 * Só estrutura: nenhuma linha existente muda. Tier 0: a coluna é da ocorrência, que já tem `business_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('devolucao_ocorrencias') && ! Schema::hasColumn('devolucao_ocorrencias', 'frete_volta')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->boolean('frete_volta')->nullable()->after('saida_manual');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('devolucao_ocorrencias', 'frete_volta')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->dropColumn('frete_volta');
            });
        }
    }
};
