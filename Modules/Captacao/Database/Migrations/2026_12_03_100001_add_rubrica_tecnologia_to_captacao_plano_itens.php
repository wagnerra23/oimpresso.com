<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E1-08 · ADR 0478 — a rubrica de tecnologia é marcada por coluna própria, nunca pela descrição.
 *
 * `origem = 'rubrica_tecnologia'` só é gravada por {@see \Modules\Captacao\Services\RubricaDeTecnologia::incluir()},
 * com o plano e a duração escolhidos; a proposta em PDF recalcula o valor por eles (tabela aprovada).
 * O item comum do plano de trabalho (PrestacaoController::planoStore) nasce com `origem` nula e não
 * pode usar a descrição "Rubrica de tecnologia…".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('captacao_plano_itens') || Schema::hasColumn('captacao_plano_itens', 'origem')) {
            return;
        }
        Schema::table('captacao_plano_itens', function (Blueprint $t) {
            $t->string('origem', 30)->nullable()->after('valor_previsto')->comment('rubrica_tecnologia | null (item comum)');
            $t->string('rubrica_plano', 30)->nullable()->after('origem');
            $t->unsignedSmallInteger('rubrica_meses')->nullable()->after('rubrica_plano');
            $t->index(['business_id', 'projeto_id', 'origem'], 'capt_plano_itens_origem_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('captacao_plano_itens', 'origem')) {
            return;
        }
        Schema::table('captacao_plano_itens', function (Blueprint $t) {
            $t->dropIndex('capt_plano_itens_origem_idx');
            $t->dropColumn(['origem', 'rubrica_plano', 'rubrica_meses']);
        });
    }
};