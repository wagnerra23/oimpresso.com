<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-FIN-099 — quanto do valor da cobrança é multa e juros do atraso (segunda via). Nulo = a cobrança é só o principal. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cobrancas') && ! Schema::hasColumn('cobrancas', 'acrescimo_centavos')) {
            Schema::table('cobrancas', fn (Blueprint $t) => $t->unsignedInteger('acrescimo_centavos')->nullable()->after('valor_pago_centavos'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cobrancas') && Schema::hasColumn('cobrancas', 'acrescimo_centavos')) {
            Schema::table('cobrancas', fn (Blueprint $t) => $t->dropColumn('acrescimo_centavos'));
        }
    }
};
