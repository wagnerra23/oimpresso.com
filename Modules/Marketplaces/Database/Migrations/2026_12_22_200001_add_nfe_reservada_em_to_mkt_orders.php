<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NF-e do pedido única (auditoria Marketplaces 2026-12-22, L2 PR3): o job reserva a emissão sob
 * `lockForUpdate` no pedido antes de chamar a SEFAZ. Outro job da mesma venda que chegue enquanto a
 * reserva vale não emite. Nula = ninguém emitindo agora.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mkt_orders') || Schema::hasColumn('mkt_orders', 'nfe_reservada_em')) {
            return;
        }

        Schema::table('mkt_orders', function (Blueprint $t) {
            $t->dateTime('nfe_reservada_em')->nullable()->after('processed_at');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('mkt_orders', 'nfe_reservada_em')) {
            return;
        }

        Schema::table('mkt_orders', function (Blueprint $t) {
            $t->dropColumn('nfe_reservada_em');
        });
    }
};
