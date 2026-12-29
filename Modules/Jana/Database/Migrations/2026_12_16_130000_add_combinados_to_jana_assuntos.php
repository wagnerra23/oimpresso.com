<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "O que combinamos aqui" de cada assunto (UC-JUNICA-56): o que a pessoa pediu para a Jana lembrar
 * dentro do assunto, e que vale só nele. Lista curta de frases, na própria linha do assunto (que já
 * tem `business_id` e `user_id`, Tier 0).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jana_assuntos') || Schema::hasColumn('jana_assuntos', 'combinados')) {
            return;
        }
        Schema::table('jana_assuntos', function (Blueprint $t) {
            $t->json('combinados')->nullable()->after('criado_pela_pessoa');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('jana_assuntos') && Schema::hasColumn('jana_assuntos', 'combinados')) {
            Schema::table('jana_assuntos', function (Blueprint $t) {
                $t->dropColumn('combinados');
            });
        }
    }
};
