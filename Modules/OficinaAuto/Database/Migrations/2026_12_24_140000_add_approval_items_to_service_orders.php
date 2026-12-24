<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lista de itens que o cliente aprovou (UC-OBD-17). Só acrescenta uma coluna vazia: nenhuma OS existente muda.
 *
 * @see Modules/OficinaAuto/Services/AprovacaoDosItens.php
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('service_orders') && ! Schema::hasColumn('service_orders', 'approval_items')) {
            Schema::table('service_orders', function (Blueprint $table) {
                $table->json('approval_items')->nullable()->comment('Itens e valores que o cliente aprovou (id do item => produto e total).');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('service_orders', 'approval_items')) {
            Schema::table('service_orders', fn (Blueprint $table) => $table->dropColumn('approval_items'));
        }
    }
};
