<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolução de venda: por que a devolução saiu com desconto MENOR que o da venda (2026-12-23).
 *
 * Caso da Rota Livre (DV-0005): a venda teve desconto à vista e a troca devolve o valor pago. Quem
 * registra pode devolver mais (pelo preço da peça), mas precisa dizer por quê; o motivo fica aqui e
 * quem decidiu é o `created_by` da ocorrência (DescontoDaVendaNaDevolucao).
 *
 * Só estrutura: nenhuma linha existente muda. Tier 0: a coluna é da ocorrência, que já tem `business_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('devolucao_ocorrencias') && ! Schema::hasColumn('devolucao_ocorrencias', 'desconto_motivo')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->string('desconto_motivo', 255)->nullable()->after('desconto_valor');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('devolucao_ocorrencias', 'desconto_motivo')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->dropColumn('desconto_motivo');
            });
        }
    }
};
