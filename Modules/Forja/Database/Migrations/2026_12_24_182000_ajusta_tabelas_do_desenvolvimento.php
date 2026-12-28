<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabelas da Equipe que ainda não têm dado: o custo da hora fica gravado no mês fechado; a nota pode
 * perder o autor a pedido dele; e o computador que não disse quando abriu não ganha data inventada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_dev_horas') && ! Schema::hasColumn('forja_dev_horas', 'custo_hora')) {
            Schema::table('forja_dev_horas', fn (Blueprint $t) => $t->decimal('custo_hora', 10, 2)->nullable()->comment('Custo da pessoa quando o mês fechou; só o superadmin lê'));
        }
        if (Schema::hasTable('forja_dev_avaliacoes')) {
            Schema::table('forja_dev_avaliacoes', fn (Blueprint $t) => $t->unsignedInteger('user_id')->nullable()->change());
        }
        if (Schema::hasTable('forja_dev_versao_empresas')) {
            Schema::table('forja_dev_versao_empresas', fn (Blueprint $t) => $t->dateTime('visto_em')->nullable()->change());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('forja_dev_horas', 'custo_hora')) {
            Schema::table('forja_dev_horas', fn (Blueprint $t) => $t->dropColumn('custo_hora'));
        }
    }
};
