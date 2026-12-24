<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agenda na web: guarda quando a oficina confirmou a entrada com o cliente (null = ainda não).
 * Coluna à parte do `status` para não criar um estado novo que o app das lojas não conhece.
 * Aditiva e idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('oficina_agendamentos') || Schema::hasColumn('oficina_agendamentos', 'confirmado_em')) {
            return;
        }
        Schema::table('oficina_agendamentos', function (Blueprint $table) {
            $table->dateTime('confirmado_em')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('oficina_agendamentos', 'confirmado_em')) {
            Schema::table('oficina_agendamentos', function (Blueprint $table) {
                $table->dropColumn('confirmado_em');
            });
        }
    }
};
