<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ISS dos serviços que não são o padrão da empresa: {"13.05": "0.0300"}. Nulo = ninguém preencheu; a nota desse serviço
 * não sai com a alíquota do padrão quando o ISS segue a tabela da cidade (UC-NFSEM-19). Não mexe em linha gravada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nfse_provider_configs', function (Blueprint $table) {
            if (! Schema::hasColumn('nfse_provider_configs', 'aliquotas_por_servico')) {
                $table->json('aliquotas_por_servico')->nullable()->after('aliquota_iss');
            }
        });
    }

    public function down(): void
    {
        Schema::table('nfse_provider_configs', function (Blueprint $table) {
            if (Schema::hasColumn('nfse_provider_configs', 'aliquotas_por_servico')) {
                $table->dropColumn('aliquotas_por_servico');
            }
        });
    }
};
