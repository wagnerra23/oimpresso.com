<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OS de garantia aberta pela devolução de venda (Devolução V3.2, onda 4, 2026-12-09).
 *
 * Quando a venda devolvida veio de uma OS da oficina, os itens "refazer" viram uma OS NOVA da
 * oficina ligada à original (não uma OS da Produção). Colunas novas em `service_orders`:
 *   - `garantia_de_id`          → id da OS original (a que gerou a venda devolvida).
 *   - `devolucao_ocorrencia_id` → ocorrência da devolução que abriu esta OS. Único por empresa:
 *                                 uma OS por ocorrência (idempotência de OsDeGarantiaDaDevolucao).
 *   - `retrabalho_tipo`         → 'garantia' | 'cobravel'.
 *   - `retrabalho_motivo`       → motivo da refação, como veio da ocorrência.
 *
 * Só ACRESCENTA colunas nulas e índices. Nenhuma linha de `service_orders` é lida ou gravada: sem
 * backfill, as OS que já existem ficam com tudo nulo (há dado real de cliente em produção). O índice
 * único aceita vários NULL no MySQL, então não conflita com as OS antigas.
 *
 * @see Modules/OficinaAuto/Services/OsDeGarantiaDaDevolucao.php
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('service_orders')) {
            return;
        }

        Schema::table('service_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('service_orders', 'garantia_de_id')) {
                $table->unsignedBigInteger('garantia_de_id')->nullable()
                    ->comment('OS original (service_orders.id) desta OS de garantia/retrabalho.');
                $table->index(['business_id', 'garantia_de_id'], 'idx_so_business_garantia_de');
            }

            if (! Schema::hasColumn('service_orders', 'devolucao_ocorrencia_id')) {
                $table->unsignedBigInteger('devolucao_ocorrencia_id')->nullable()
                    ->comment('Ocorrência da devolução de venda que abriu esta OS de retrabalho.');
                $table->unique(['business_id', 'devolucao_ocorrencia_id'], 'uq_so_business_devolucao_ocorrencia');
            }

            if (! Schema::hasColumn('service_orders', 'retrabalho_tipo')) {
                $table->string('retrabalho_tipo', 20)->nullable()
                    ->comment('garantia | cobravel (refação da devolução).');
            }

            if (! Schema::hasColumn('service_orders', 'retrabalho_motivo')) {
                $table->string('retrabalho_motivo')->nullable()
                    ->comment('Motivo da refação informado na devolução.');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('service_orders')) {
            return;
        }

        Schema::table('service_orders', function (Blueprint $table) {
            if (Schema::hasColumn('service_orders', 'devolucao_ocorrencia_id')) {
                $table->dropUnique('uq_so_business_devolucao_ocorrencia');
            }
            if (Schema::hasColumn('service_orders', 'garantia_de_id')) {
                $table->dropIndex('idx_so_business_garantia_de');
            }
        });

        Schema::table('service_orders', function (Blueprint $table) {
            foreach (['retrabalho_motivo', 'retrabalho_tipo', 'devolucao_ocorrencia_id', 'garantia_de_id'] as $col) {
                if (Schema::hasColumn('service_orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
