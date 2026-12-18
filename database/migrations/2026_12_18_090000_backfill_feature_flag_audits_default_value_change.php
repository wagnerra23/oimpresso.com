<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O `flag:default` (#12715) gravou a auditoria com action 'default_set', que não existe no
 * enum da tabela; o MySQL em modo não-estrito guardou ''. As 26 linhas de 2026-12-18 ficaram
 * sem ação. O resumo ("Padrão de <chave>: …") é do próprio setDefaultValue, então identifica
 * só essas linhas. Idempotente: depois do primeiro run não sobra linha com action ''.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('feature_flag_audits')) {
            return;
        }

        DB::table('feature_flag_audits')
            ->where('action', '')
            ->where('diff_summary', 'like', 'Padrão de %')
            ->update(['action' => 'default_value_change']);
    }

    public function down(): void
    {
        // Não desfaz: '' não é valor válido do enum.
    }
};
