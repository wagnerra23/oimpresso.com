<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P-259 · parcela migrada vencida há mais de 30 dias entra marcada para revisão do dono.
 *
 * `revisar_migrado_at`: quando o título foi marcado (comando financeiro:marcar-revisao-migrado).
 * `revisar_decidido_by` / `revisar_decidido_at`: quem confirmou que segue em aberto, e quando.
 * Marcado e sem decisão = fora da régua de cobrança e no filtro "a revisar". Baixar ou cancelar
 * também tira o título da revisão, porque ele deixa de estar em aberto (a baixa guarda o autor).
 *
 * Aditiva e nullable; guardada por hasColumn/índice para rodar de novo sem erro.
 */
return new class extends Migration
{
    private const INDICE = 'idx_fin_titulos_revisar_migrado';

    public function up(): void
    {
        if (! Schema::hasTable('fin_titulos')) {
            return;
        }

        if (! Schema::hasColumn('fin_titulos', 'revisar_migrado_at')) {
            Schema::table('fin_titulos', function (Blueprint $table) {
                $table->timestamp('revisar_migrado_at')->nullable()
                    ->comment('P-259: marcado para revisão do dono (parcela migrada vencida)');
                $table->unsignedInteger('revisar_decidido_by')->nullable()
                    ->comment('P-259: quem confirmou que segue em aberto');
                $table->timestamp('revisar_decidido_at')->nullable()
                    ->comment('P-259: quando confirmou');
            });
        }

        if (! Schema::hasIndex('fin_titulos', self::INDICE)) {
            Schema::table('fin_titulos', function (Blueprint $table) {
                $table->index(['business_id', 'revisar_migrado_at'], self::INDICE);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('fin_titulos')) {
            return;
        }

        if (Schema::hasIndex('fin_titulos', self::INDICE)) {
            Schema::table('fin_titulos', function (Blueprint $table) {
                $table->dropIndex(self::INDICE);
            });
        }

        foreach (['revisar_decidido_at', 'revisar_decidido_by', 'revisar_migrado_at'] as $coluna) {
            if (Schema::hasColumn('fin_titulos', $coluna)) {
                Schema::table('fin_titulos', function (Blueprint $table) use ($coluna) {
                    $table->dropColumn($coluna);
                });
            }
        }
    }
};
