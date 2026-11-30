<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Classificação do serviço padrão da empresa para a NFS-e do leiaute RTC (reforma tributária):
 * cTribNac e NBS do serviço e o grupo IBSCBS da DPS (CST, cClassTrib, cIndOp — XSD v1.01,
 * TCRTCInfoIBSCBS). Vale quando a nota usa o serviço padrão (`lc116_codigo_default`).
 * Tudo opcional: sem preencher, a DPS sai como antes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nfse_provider_configs', function (Blueprint $table) {
            if (! Schema::hasColumn('nfse_provider_configs', 'ctrib_nac_default')) {
                $table->string('ctrib_nac_default', 6)->nullable()->after('lc116_codigo_default');
            }
            if (! Schema::hasColumn('nfse_provider_configs', 'nbs_default')) {
                $table->string('nbs_default', 9)->nullable()->after('ctrib_nac_default');
            }
            if (! Schema::hasColumn('nfse_provider_configs', 'ibscbs_cst')) {
                $table->string('ibscbs_cst', 3)->nullable()->after('nbs_default');
            }
            if (! Schema::hasColumn('nfse_provider_configs', 'ibscbs_cclasstrib')) {
                $table->string('ibscbs_cclasstrib', 6)->nullable()->after('ibscbs_cst');
            }
            if (! Schema::hasColumn('nfse_provider_configs', 'ibscbs_cindop')) {
                $table->string('ibscbs_cindop', 6)->nullable()->after('ibscbs_cclasstrib');
            }
        });
    }

    public function down(): void
    {
        Schema::table('nfse_provider_configs', function (Blueprint $table) {
            foreach (['ctrib_nac_default', 'nbs_default', 'ibscbs_cst', 'ibscbs_cclasstrib', 'ibscbs_cindop'] as $c) {
                if (Schema::hasColumn('nfse_provider_configs', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
