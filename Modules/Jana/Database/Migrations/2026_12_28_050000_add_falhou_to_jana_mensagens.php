<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O estado da resposta da Jana, gravado com ela. Vazio = linha de antes desta coluna, lida pelo texto
 * (`RespostaQueFalhou`). Linha nova nasce com 0: quem falha diz que falhou.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jana_mensagens') || Schema::hasColumn('jana_mensagens', 'falhou')) {
            return;
        }
        Schema::table('jana_mensagens', fn (Blueprint $t) => $t->boolean('falhou')->nullable());
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE jana_mensagens ALTER COLUMN falhou SET DEFAULT 0'); // só para as próximas: as de antes seguem vazias
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('jana_mensagens', 'falhou')) {
            Schema::table('jana_mensagens', fn (Blueprint $t) => $t->dropColumn('falhou'));
        }
    }
};
