<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** O uso por credencial (Conector › Credenciais) soma um mês de chamadas de cada uma. Só índice. */
return new class extends Migration
{
    private const NOME = 'licenca_log_client_id_created_at_index';

    public function up(): void
    {
        if (Schema::hasColumn('licenca_log', 'client_id') && ! Schema::hasIndex('licenca_log', self::NOME)) {
            Schema::table('licenca_log', fn (Blueprint $t) => $t->index(['client_id', 'created_at'], self::NOME));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('licenca_log') && Schema::hasIndex('licenca_log', self::NOME)) {
            Schema::table('licenca_log', fn (Blueprint $t) => $t->dropIndex(self::NOME));
        }
    }
};
