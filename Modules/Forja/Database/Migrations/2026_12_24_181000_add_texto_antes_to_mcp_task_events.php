<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** O texto inteiro que foi trocado. `from_value` guarda 255 letras; o resto se perdia. Coluna nova, vazia no que já existe. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mcp_task_events') && ! Schema::hasColumn('mcp_task_events', 'texto_antes')) {
            Schema::table('mcp_task_events', fn (Blueprint $t) => $t->longText('texto_antes')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mcp_task_events', 'texto_antes')) {
            Schema::table('mcp_task_events', fn (Blueprint $t) => $t->dropColumn('texto_antes'));
        }
    }
};
