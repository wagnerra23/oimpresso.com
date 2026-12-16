<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolução V3.2, onda 4: quando a venda devolvida veio de uma OS da oficina (`transactions.
 * repair_job_sheet_id`), o item "Refazer" vira uma OS NOVA do Repair, ligada à OS original, e não
 * uma OS da Produção (`Modules\Repair\Services\OsDeGarantiaDaDevolucao`).
 *
 * - `garantia_de_id`: a OS original (`repair_job_sheets.id`) que esta OS refaz.
 * - `devolucao_ocorrencia_id`: a ocorrência da devolução que pediu a refação; única por empresa
 *   (idempotência: pedir duas vezes não cria duas OS). O índice único do MySQL não compara nulos,
 *   então as OS de sempre (sem ocorrência) não colidem.
 * - `retrabalho_tipo`: garantia | cobravel.
 * - `retrabalho_motivo`: o motivo da refação escolhido na devolução.
 *
 * Só acrescenta colunas nulas: nenhuma OS existente muda, sem backfill (há dado real de cliente em
 * produção). Tier 0: `business_id` já existe e abre os dois índices.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('repair_job_sheets')) {
            return; // ambiente Pest inline pode não ter a tabela
        }

        Schema::table('repair_job_sheets', function (Blueprint $t) {
            if (! Schema::hasColumn('repair_job_sheets', 'garantia_de_id')) {
                $t->unsignedInteger('garantia_de_id')->nullable();
                $t->index(['business_id', 'garantia_de_id'], 'repair_js_biz_garantia_idx');
            }
            if (! Schema::hasColumn('repair_job_sheets', 'devolucao_ocorrencia_id')) {
                $t->unsignedBigInteger('devolucao_ocorrencia_id')->nullable();
                $t->unique(['business_id', 'devolucao_ocorrencia_id'], 'repair_js_biz_dev_ocorr_uq');
            }
            if (! Schema::hasColumn('repair_job_sheets', 'retrabalho_tipo')) {
                $t->string('retrabalho_tipo', 20)->nullable();
            }
            if (! Schema::hasColumn('repair_job_sheets', 'retrabalho_motivo')) {
                $t->string('retrabalho_motivo')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('repair_job_sheets')) {
            return;
        }

        Schema::table('repair_job_sheets', function (Blueprint $t) {
            if (Schema::hasColumn('repair_job_sheets', 'devolucao_ocorrencia_id')) {
                $t->dropUnique('repair_js_biz_dev_ocorr_uq');
                $t->dropColumn('devolucao_ocorrencia_id');
            }
            if (Schema::hasColumn('repair_job_sheets', 'garantia_de_id')) {
                $t->dropIndex('repair_js_biz_garantia_idx');
                $t->dropColumn('garantia_de_id');
            }
            foreach (['retrabalho_tipo', 'retrabalho_motivo'] as $coluna) {
                if (Schema::hasColumn('repair_job_sheets', $coluna)) {
                    $t->dropColumn($coluna);
                }
            }
        });
    }
};
