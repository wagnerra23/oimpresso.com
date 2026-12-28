<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Trecho da auditoria que teve conteúdo apagado a pedido guarda o selo de antes, para a corrente continuar conferindo (UC-SEGU-27). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('acesso_selos') && ! Schema::hasColumn('acesso_selos', 'selo_original')) {
            Schema::table('acesso_selos', function (Blueprint $t) {
                $t->string('selo_original', 64)->nullable();
                $t->timestamp('refeito_em')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('acesso_selos', 'selo_original')) {
            Schema::table('acesso_selos', fn (Blueprint $t) => $t->dropColumn(['selo_original', 'refeito_em']));
        }
    }
};
