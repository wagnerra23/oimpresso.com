<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Revisão de uma proposta da IA, que só vira regra no aceite do contador (UC-NFTR-111). Só acrescenta coluna: nada gravado muda. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nfe_revisoes_contador') && ! Schema::hasColumn('nfe_revisoes_contador', 'sugestao_id')) {
            Schema::table('nfe_revisoes_contador', function (Blueprint $t) {
                $t->unsignedBigInteger('sugestao_id')->nullable()->comment('proposta da IA em nfe_sugestoes_fiscais: a regra nasce no aceite')->index('nfe_revisoes_contador_sugestao_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nfe_revisoes_contador') && Schema::hasColumn('nfe_revisoes_contador', 'sugestao_id')) {
            DB::table('nfe_revisoes_contador')->whereNotNull('sugestao_id')->whereNull('regra_id')->delete();
            Schema::table('nfe_revisoes_contador', function (Blueprint $t) {
                $t->dropIndex('nfe_revisoes_contador_sugestao_idx');
                $t->dropColumn('sugestao_id');
            });
        }
    }
};
