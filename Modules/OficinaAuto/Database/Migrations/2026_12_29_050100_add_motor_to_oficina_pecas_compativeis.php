<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-AP-017: a peça certa depende também do motor. Vazio = serve em qualquer motor, que é o que as linhas antigas dizem.
 * A mesma peça pode ter uma linha por motor, então o motor entra na chave única. `created_by` guarda quem cadastrou.
 */
return new class extends Migration
{
    private const TABELA = 'oficina_pecas_compativeis';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABELA) || Schema::hasColumn(self::TABELA, 'engine')) {
            return;
        }
        Schema::table(self::TABELA, function (Blueprint $t) {
            $t->string('engine', 40)->default('');
            $t->unsignedInteger('created_by')->nullable();
            $t->unique(['business_id', 'product_id', 'brand', 'model', 'engine'], 'oficina_pecas_compat_motor_uq');
            $t->dropUnique('oficina_pecas_compat_uq');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABELA) || ! Schema::hasColumn(self::TABELA, 'engine')) {
            return;
        }
        // Sem o motor, "serve no 1.0" viraria "serve em todos": a linha presa a um motor sai junto com a coluna.
        DB::table(self::TABELA)->where('engine', '!=', '')->delete();
        Schema::table(self::TABELA, function (Blueprint $t) {
            $t->unique(['business_id', 'product_id', 'brand', 'model'], 'oficina_pecas_compat_uq');
            $t->dropUnique('oficina_pecas_compat_motor_uq');
        });
        Schema::table(self::TABELA, fn (Blueprint $t) => $t->dropColumn(['engine', 'created_by']));
    }
};
