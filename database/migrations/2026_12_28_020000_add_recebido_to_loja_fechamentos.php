<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quanto a loja tinha recebido quando o dia foi assinado (UC-VLOJ-810). Nulo no que foi assinado antes. Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('loja_fechamentos', 'recebido')) {
            Schema::table('loja_fechamentos', fn (Blueprint $t) => $t->decimal('recebido', 22, 4)->nullable()->after('total'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('loja_fechamentos', 'recebido')) {
            Schema::table('loja_fechamentos', fn (Blueprint $t) => $t->dropColumn('recebido'));
        }
    }
};
