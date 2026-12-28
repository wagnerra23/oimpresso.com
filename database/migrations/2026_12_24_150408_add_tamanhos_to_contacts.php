<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tamanhos que a cliente veste (UC-VLOJ-238). Opcionais, texto livre: "M", "40", "38/39". */
return new class extends Migration
{
    private const CAMPOS = ['tamanho_blusa', 'tamanho_calca', 'tamanho_calcado'];

    public function up(): void
    {
        foreach (self::CAMPOS as $campo) {
            if (! Schema::hasColumn('contacts', $campo)) {
                Schema::table('contacts', fn (Blueprint $t) => $t->string($campo, 10)->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (self::CAMPOS as $campo) {
            if (Schema::hasColumn('contacts', $campo)) {
                Schema::table('contacts', fn (Blueprint $t) => $t->dropColumn($campo));
            }
        }
    }
};
