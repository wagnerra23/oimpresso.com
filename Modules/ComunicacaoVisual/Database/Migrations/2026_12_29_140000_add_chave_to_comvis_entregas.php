<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** O número do envio que registrou a entrega (US-COMVIS-087): o mesmo envio repetido não grava de novo. Só cria coluna vazia. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('comvis_entregas') && ! Schema::hasColumn('comvis_entregas', 'chave')) {
            Schema::table('comvis_entregas', function (Blueprint $t) {
                $t->uuid('chave')->nullable()->comment('envio da tela que criou a linha');
                $t->unique(['business_id', 'os_id', 'chave'], 'uq_cv_entregas_chave');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('comvis_entregas') && Schema::hasColumn('comvis_entregas', 'chave')) {
            Schema::table('comvis_entregas', function (Blueprint $t) {
                $t->dropUnique('uq_cv_entregas_chave');
                $t->dropColumn('chave');
            });
        }
    }
};
