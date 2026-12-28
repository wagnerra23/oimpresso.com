<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Empresa de demonstração: dado fictício, sem senha, sem cobrança e fora dos números da plataforma. Nenhuma empresa existente muda. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('business', 'demonstracao')) {
            Schema::table('business', fn (Blueprint $t) => $t->boolean('demonstracao')->default(false));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('business', 'demonstracao')) {
            Schema::table('business', fn (Blueprint $t) => $t->dropColumn('demonstracao'));
        }
    }
};
