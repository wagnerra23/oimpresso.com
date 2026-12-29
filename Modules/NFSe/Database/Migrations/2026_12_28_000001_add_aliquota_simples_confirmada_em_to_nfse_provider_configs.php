<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quando a alíquota do Simples foi confirmada com o contador. Nulo = provisória: serve para testar em
 * homologação e segura a produção do ME/EPP. O que já está gravado nasce nulo: ninguém confirmou ainda.
 * Quem confirmou fica no registro de atividades (`nfse.aliquota_simples_confirmada`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nfse_provider_configs', function (Blueprint $table) {
            if (! Schema::hasColumn('nfse_provider_configs', 'aliquota_simples_confirmada_em')) {
                $table->timestamp('aliquota_simples_confirmada_em')->nullable()->after('aliquota_simples_nacional');
            }
        });
    }

    public function down(): void
    {
        Schema::table('nfse_provider_configs', function (Blueprint $table) {
            if (Schema::hasColumn('nfse_provider_configs', 'aliquota_simples_confirmada_em')) {
                $table->dropColumn('aliquota_simples_confirmada_em');
            }
        });
    }
};
