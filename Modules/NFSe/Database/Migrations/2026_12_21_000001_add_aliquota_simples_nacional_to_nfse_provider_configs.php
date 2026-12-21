<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alíquota efetiva do Simples Nacional da empresa (%), para a NFS-e do optante ME/EPP.
 * A DPS do ME/EPP não pode mandar `indTotTrib` ("não informar"); manda `pTotTribSN`, o percentual
 * aproximado do total dos tributos pela alíquota do Simples (TSDec2V2, até 99,99). Quem informa
 * é a empresa (vem do contador) em Fiscal › Configuração; nulo = ainda não informada, e a
 * emissão do ME/EPP recusa antes de enviar. Decisão [W] 2026-12-21 ("Aprovo a opção (a)").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nfse_provider_configs', function (Blueprint $table) {
            if (! Schema::hasColumn('nfse_provider_configs', 'aliquota_simples_nacional')) {
                $table->decimal('aliquota_simples_nacional', 4, 2)->nullable()->after('ibscbs_cindop');
            }
        });
    }

    public function down(): void
    {
        Schema::table('nfse_provider_configs', function (Blueprint $table) {
            if (Schema::hasColumn('nfse_provider_configs', 'aliquota_simples_nacional')) {
                $table->dropColumn('aliquota_simples_nacional');
            }
        });
    }
};
