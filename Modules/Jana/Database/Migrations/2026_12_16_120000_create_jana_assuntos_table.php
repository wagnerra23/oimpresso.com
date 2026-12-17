<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Assuntos da tela única da Jana (UC-JUNICA-55, etapa 6): conversas por assunto, de cada pessoa em
 * cada empresa. Cada assunto tem a sua conversa em `jana_conversas` (status `assunto`), por onde a
 * conversa normal da Jana já passa: nada muda no envio das mensagens. Os de partida vêm dos módulos
 * da empresa (`modulo` preenchido); os criados pela pessoa têm `criado_pela_pessoa` e só eles se apagam.
 *
 * Tier 0 (ADR 0093): `business_id` em toda linha, indexado. Sem FK física, como `jana_conversas`
 * nos testes da tela única (sqlite :memory:).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('jana_assuntos')) {
            return;
        }
        Schema::create('jana_assuntos', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('user_id');
            $t->unsignedBigInteger('conversa_id');
            $t->string('nome', 24);
            $t->string('modulo', 40)->nullable();
            $t->boolean('criado_pela_pessoa')->default(false);
            $t->timestamps();
            $t->index(['business_id', 'user_id'], 'jana_assuntos_biz_user_idx');
            $t->unique(['business_id', 'user_id', 'nome'], 'jana_assuntos_biz_user_nome_uq');
            $t->index('conversa_id', 'jana_assuntos_conversa_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jana_assuntos');
    }
};
