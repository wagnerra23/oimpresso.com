<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quando o link de aprovação saiu de verdade pelo WhatsApp. `approval_requested_at` marca só o pedido: sem esta coluna
 * a OS dizia "Link enviado" também quando o cliente não tinha celular. Coluna vazia: nenhuma OS existente muda.
 *
 * @see Modules/OficinaAuto/Jobs/MarcarLinkEnviadoJob.php
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('service_orders') && ! Schema::hasColumn('service_orders', 'approval_link_sent_at')) {
            Schema::table('service_orders', function (Blueprint $table) {
                $table->timestamp('approval_link_sent_at')->nullable()->comment('Hora em que o WhatsApp aceitou o link de aprovação.');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('service_orders', 'approval_link_sent_at')) {
            Schema::table('service_orders', fn (Blueprint $table) => $table->dropColumn('approval_link_sent_at'));
        }
    }
};
