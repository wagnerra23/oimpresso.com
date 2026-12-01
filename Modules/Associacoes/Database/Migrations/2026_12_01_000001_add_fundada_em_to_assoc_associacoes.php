<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data de fundação da associação (data de abertura do CNPJ), para a prontidão do painel:
 * a Lei 13.019/2014, art. 33, V, a, pede 1 ano de existência para parceria com a prefeitura e
 * 3 anos para estado e União. [W] 2026-11-30. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assoc_associacoes') && ! Schema::hasColumn('assoc_associacoes', 'fundada_em')) {
            Schema::table('assoc_associacoes', function (Blueprint $t) {
                $t->date('fundada_em')->nullable()->after('cnpj')->comment('abertura do CNPJ (Lei 13.019/2014, art. 33, V, a)');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('assoc_associacoes', 'fundada_em')) {
            Schema::table('assoc_associacoes', function (Blueprint $t) {
                $t->dropColumn('fundada_em');
            });
        }
    }
};
