<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** NFS-e que substitui outra (grupo `subst` da DPS): a linha nova aponta a antiga. Nada muda nas gravadas. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nfse_emissoes') && ! Schema::hasColumn('nfse_emissoes', 'substitui_id')) {
            Schema::table('nfse_emissoes', fn (Blueprint $t) => $t->unsignedBigInteger('substitui_id')->nullable()->index());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nfse_emissoes') && Schema::hasColumn('nfse_emissoes', 'substitui_id')) {
            Schema::table('nfse_emissoes', fn (Blueprint $t) => $t->dropColumn('substitui_id'));
        }
    }
};
