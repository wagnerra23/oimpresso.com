<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - `acesso_credenciais`: o que cada credencial de API pode. Credencial sem linha segue como sempre.
 * - `acesso_exportacoes`: pedidos de cópia dos dados da empresa; o arquivo some quando vence.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('acesso_credenciais')) {
            Schema::create('acesso_credenciais', function (Blueprint $t) {
                $t->unsignedBigInteger('client_id')->primary();
                $t->unsignedInteger('business_id')->index();
                $t->boolean('so_leitura')->default(false);
                $t->json('areas')->nullable();
                $t->json('redes')->nullable();
                $t->unsignedSmallInteger('por_minuto')->nullable();
                $t->timestamp('vale_ate')->nullable();
                $t->timestamps();
                $t->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
            });
        }
        if (! Schema::hasTable('acesso_exportacoes')) {
            Schema::create('acesso_exportacoes', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id')->nullable();
                $t->string('situacao', 12)->default('fazendo');
                $t->unsignedBigInteger('tamanho')->nullable();
                $t->timestamp('vence_em')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'created_at'], 'acesso_exportacoes_biz_idx');
                $t->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
                $t->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('acesso_exportacoes');
        Schema::dropIfExists('acesso_credenciais');
    }
};
