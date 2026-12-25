<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conferência de acessos por empresa. Nada disto muda o que alguém pode fazer.
 *
 * - `acesso_revisoes`: revisão periódica, com a decisão por pessoa e o selo de quem fechou.
 * - `acesso_uso`: em que dia a pessoa usou cada área, para sugerir função mais enxuta. Um registro por dia.
 * - `acesso_leituras`: quem abriu cadastro sensível, só com a regra `auditar_leitura` ligada.
 * - `acesso_selos`: selo diário da auditoria; mudar ou apagar linha antiga quebra a conta do dia.
 *
 * Tier 0 (ADR 0093): `business_id` em toda linha. `acesso_selos` é da plataforma e não guarda dado de empresa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('acesso_revisoes')) {
            Schema::create('acesso_revisoes', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->unsignedInteger('aberta_por')->nullable();
                $t->timestamp('aberta_em')->useCurrent();
                $t->unsignedInteger('fechada_por')->nullable();
                $t->string('fechada_por_nome', 150)->nullable();
                $t->timestamp('fechada_em')->nullable();
                $t->json('itens');
                $t->char('selo', 64)->nullable();
                $t->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
            });
        }
        if (! Schema::hasTable('acesso_uso')) {
            Schema::create('acesso_uso', function (Blueprint $t) {
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id');
                $t->string('area', 30);
                $t->date('dia');
                $t->primary(['user_id', 'area', 'dia']);
                $t->index(['business_id', 'dia'], 'acesso_uso_biz_dia_idx');
                $t->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
                $t->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            });
        }
        if (! Schema::hasTable('acesso_leituras')) {
            Schema::create('acesso_leituras', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id');
                $t->string('o_que', 30);
                $t->unsignedBigInteger('registro_id')->nullable();
                $t->string('ip', 45)->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'created_at'], 'acesso_leituras_biz_quando_idx');
                $t->index(['business_id', 'o_que', 'registro_id'], 'acesso_leituras_registro_idx');
                $t->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
            });
        }
        if (! Schema::hasTable('acesso_selos')) {
            Schema::create('acesso_selos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('de_id');
                $t->unsignedBigInteger('ate_id')->unique();
                $t->unsignedInteger('linhas');
                $t->char('selo', 64);
                $t->timestamp('arquivado_em')->nullable();
                $t->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        foreach (['acesso_selos', 'acesso_leituras', 'acesso_uso', 'acesso_revisoes'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
