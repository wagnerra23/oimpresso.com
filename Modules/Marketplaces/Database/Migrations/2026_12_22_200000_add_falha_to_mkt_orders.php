<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Falha definitiva visível no pedido (auditoria Marketplaces 2026-12-22, L2 PR2): o pedido que não
 * virou venda, ou cuja NF-e não saiu, guarda a etapa, o motivo (sem dado pessoal) e quando. A tela
 * de Pedidos (L4) lê estas colunas. Nulas = sem falha pendente. Sem reprocesso automático ainda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mkt_orders') || Schema::hasColumn('mkt_orders', 'falha_motivo')) {
            return;
        }

        Schema::table('mkt_orders', function (Blueprint $t) {
            $t->string('falha_etapa', 20)->nullable()->after('processed_at')->comment('venda|nfe');
            $t->string('falha_motivo', 255)->nullable()->after('falha_etapa');
            $t->dateTime('falha_em')->nullable()->after('falha_motivo');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('mkt_orders', 'falha_motivo')) {
            return;
        }

        Schema::table('mkt_orders', function (Blueprint $t) {
            $t->dropColumn(['falha_etapa', 'falha_motivo', 'falha_em']);
        });
    }
};
