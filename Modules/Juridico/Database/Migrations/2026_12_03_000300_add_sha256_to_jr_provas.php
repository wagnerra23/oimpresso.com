<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hash do arquivo da prova (US-JURIDICO-016): prova que o documento juntado ao dossiê é o mesmo que entrou.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('jr_provas') && ! Schema::hasColumn('jr_provas', 'sha256')) {
            Schema::table('jr_provas', function (Blueprint $t) {
                $t->char('sha256', 64)->nullable()->after('arquivo');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('jr_provas', 'sha256')) {
            Schema::table('jr_provas', function (Blueprint $t) {
                $t->dropColumn('sha256');
            });
        }
    }
};
