<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Segurança e carga conferidas em cada ida (US-COMVIS-064): a conferência de uma equipe não vale para a outra. Só cria coluna vazia. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cv_instalacoes') && ! Schema::hasColumn('cv_instalacoes', 'conferencia_json')) {
            Schema::table('cv_instalacoes', fn (Blueprint $t) => $t->json('conferencia_json')->nullable()->comment('pendencia conferida nesta ida: quem e quando'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cv_instalacoes') && Schema::hasColumn('cv_instalacoes', 'conferencia_json')) {
            Schema::table('cv_instalacoes', fn (Blueprint $t) => $t->dropColumn('conferencia_json'));
        }
    }
};
