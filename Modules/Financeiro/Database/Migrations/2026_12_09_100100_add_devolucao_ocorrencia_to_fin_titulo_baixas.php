<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolução V3.2, onda 4 · origem da baixa de abatimento por devolução (revisão do Wagner no PR
 * #12132: "o administrador perde a rastreabilidade quando o abatimento chega no Financeiro").
 *
 * `devolucao_ocorrencia_id`: a ocorrência (DV-xxxx) que causou a baixa `compensacao`. Até aqui a
 * baixa só tinha a chave `dv_{sell_return}` — a devolução da venda inteira, não a ocorrência. Com
 * a coluna, o Financeiro mostra o selo "DV-0012 · item" com link de volta, e o estorno de uma
 * ocorrência cancelada leva a mesma origem.
 *
 * Aditiva e nullable, sem backfill: as baixas antigas ficam NULL (empresa 4 intocada). Guardada
 * por hasTable/hasColumn/índice para rodar de novo sem erro.
 */
return new class extends Migration
{
    private const INDICE = 'fin_titulo_baixas_biz_devocor_idx';

    public function up(): void
    {
        if (! Schema::hasTable('fin_titulo_baixas')) {
            return;
        }
        if (! Schema::hasColumn('fin_titulo_baixas', 'devolucao_ocorrencia_id')) {
            Schema::table('fin_titulo_baixas', function (Blueprint $table) {
                $table->unsignedBigInteger('devolucao_ocorrencia_id')->nullable()
                    ->comment('Ocorrência de devolução (devolucao_ocorrencias.id) que causou a baixa de compensação');
            });
        }
        if (! Schema::hasIndex('fin_titulo_baixas', self::INDICE)) {
            Schema::table('fin_titulo_baixas', function (Blueprint $table) {
                $table->index(['business_id', 'devolucao_ocorrencia_id'], self::INDICE);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('fin_titulo_baixas')) {
            return;
        }
        if (Schema::hasIndex('fin_titulo_baixas', self::INDICE)) {
            Schema::table('fin_titulo_baixas', function (Blueprint $table) {
                $table->dropIndex(self::INDICE);
            });
        }
        if (Schema::hasColumn('fin_titulo_baixas', 'devolucao_ocorrencia_id')) {
            Schema::table('fin_titulo_baixas', function (Blueprint $table) {
                $table->dropColumn('devolucao_ocorrencia_id');
            });
        }
    }
};
