<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolução V3.2 · onda 6 — regime e parâmetros fiscais da NF-e de devolução de COMPRA, guardados
 * NA OCORRÊNCIA (decisão do Luiz em 2026-12-11): finalidade da compra (define o CFOP), motivo, modo
 * do ST retido (outras despesas | destacar como ST | só informar), contribuinte do IPI, estorno de
 * PIS/COFINS no documento (só Lucro Real), devolver acessórios e, quando a pessoa escolhe, o item da
 * nota do fornecedor de cada linha da compra. O regime vem do cadastro na hora de emitir.
 *
 * Só estrutura: nenhuma linha existente muda (null = padrão do DevolucaoCompraService::parametros).
 * Tier 0 (ADR 0093): a tabela já tem `business_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('devolucao_ocorrencias') && ! Schema::hasColumn('devolucao_ocorrencias', 'fiscal_parametros')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->json('fiscal_parametros')->nullable()->after('motivo_geral');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('devolucao_ocorrencias', 'fiscal_parametros')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->dropColumn('fiscal_parametros');
            });
        }
    }
};
