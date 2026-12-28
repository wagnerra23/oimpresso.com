<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-RB-075 — separa a licença criada depois da decisão de [W] (24/12/2026) da que já existia. A coluna nasce nula em
 * todas as linhas de hoje: nenhuma licença gravada muda. Só a nova recebe 1, na criação.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('subscriptions') && ! Schema::hasColumn('subscriptions', 'regras_novas')) {
            Schema::table('subscriptions', fn (Blueprint $t) => $t->boolean('regras_novas')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('subscriptions') && Schema::hasColumn('subscriptions', 'regras_novas')) {
            Schema::table('subscriptions', fn (Blueprint $t) => $t->dropColumn('regras_novas'));
        }
    }
};
