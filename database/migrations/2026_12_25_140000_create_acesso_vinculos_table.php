<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Logins da mesma pessoa em empresas diferentes. Cada linha é um login, na empresa dele (Tier 0, ADR 0093);
 * o que junta é `pessoa`. `senha` é a marca da senha no dia da ligação: trocou a senha, liga de novo.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('acesso_vinculos')) {
            Schema::create('acesso_vinculos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->char('pessoa', 26)->index();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id')->unique();
                $t->char('senha', 64);
                $t->timestamp('created_at')->useCurrent();
                $t->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
                $t->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('acesso_vinculos');
    }
};
