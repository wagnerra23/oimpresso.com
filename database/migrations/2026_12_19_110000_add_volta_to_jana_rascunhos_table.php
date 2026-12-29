<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Desfazer depois de salvar (UC-JUNICA-38): quando o módulo sabe voltar o que a pessoa salvou, guarda aqui o
 * valor de antes, junto do rascunho salvo. Nulo quando não há volta (o Salvar mudou mais do que o rascunho).
 * O estado ganha `desfeito`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jana_rascunhos') || Schema::hasColumn('jana_rascunhos', 'volta')) {
            return;
        }
        Schema::table('jana_rascunhos', function (Blueprint $t) {
            $t->json('volta')->nullable()->after('estado');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('jana_rascunhos') && Schema::hasColumn('jana_rascunhos', 'volta')) {
            Schema::table('jana_rascunhos', function (Blueprint $t) {
                $t->dropColumn('volta');
            });
        }
    }
};
