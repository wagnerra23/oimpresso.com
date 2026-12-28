<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Confirmação do retorno CNAB (auditoria PaymentGateway 2026-11-19, item 4.3).
 *
 * O arquivo enviado só é aplicado depois que alguém vê a prévia e confirma.
 * Os envios que já existem foram despachados na hora do upload, então entram
 * como confirmados: sem isso eles reapareceriam pedindo confirmação.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('cnab_retorno_uploads', 'confirmado_em')) {
            return;
        }

        Schema::table('cnab_retorno_uploads', function (Blueprint $table) {
            $table->timestamp('confirmado_em')->nullable()->after('arquivo_tamanho_bytes');
            $table->unsignedBigInteger('confirmado_por_user_id')->nullable()->after('confirmado_em');
        });

        DB::table('cnab_retorno_uploads')->update([
            'confirmado_em'          => DB::raw('created_at'),
            'confirmado_por_user_id' => DB::raw('processado_por_user_id'),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasColumn('cnab_retorno_uploads', 'confirmado_em')) {
            return;
        }

        Schema::table('cnab_retorno_uploads', function (Blueprint $table) {
            $table->dropColumn(['confirmado_em', 'confirmado_por_user_id']);
        });
    }
};
