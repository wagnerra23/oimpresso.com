<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quem do suporte abriu o cadastro pela conta de uma pessoa da empresa. Vazio = foi a própria pessoa, ou linha antiga. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('acesso_leituras') && ! Schema::hasColumn('acesso_leituras', 'suporte_id')) {
            Schema::table('acesso_leituras', function (Blueprint $t) {
                $t->unsignedInteger('suporte_id')->nullable()->after('user_id');
                $t->string('suporte_nome', 150)->nullable()->after('suporte_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('acesso_leituras', 'suporte_id')) {
            Schema::table('acesso_leituras', fn (Blueprint $t) => $t->dropColumn(['suporte_id', 'suporte_nome']));
        }
    }
};
