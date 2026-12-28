<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Por que o suporte entrou na conta. Aditiva: as linhas antigas ficam sem motivo. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('support_access_logs') && ! Schema::hasColumn('support_access_logs', 'motivo')) {
            Schema::table('support_access_logs', fn (Blueprint $t) => $t->string('motivo', 200)->nullable()->after('action'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('support_access_logs') && Schema::hasColumn('support_access_logs', 'motivo')) {
            Schema::table('support_access_logs', fn (Blueprint $t) => $t->dropColumn('motivo'));
        }
    }
};
