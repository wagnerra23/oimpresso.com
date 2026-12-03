<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PR U2 (usabilidade da clínica · ADR 0474). Duas tabelas da própria clínica, ambas com business_id
 * e FK (ADR 0093):
 *
 *  - clinica_consultas → a agenda da recepção: paciente, profissional, início e duração. Cancelar não
 *                        apaga (situação `cancelada`), para o "Desfazer" devolver a consulta;
 *  - clinica_rascunhos → o atendimento que ficou pela metade: um por pessoa × paciente, CIFRADO
 *                        (cast `encrypted`), só o autor lê; some quando o atendimento é registrado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('clinica_consultas')) {
            Schema::create('clinica_consultas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id')->comment('o paciente, na clínica');
                $t->unsignedInteger('profissional_user_id')->nullable()->comment('quem atende; null = a definir');
                $t->dateTime('inicio');
                $t->unsignedSmallInteger('duracao_min')->default(50);
                $t->string('situacao', 12)->default('marcada')->comment('marcada | cancelada');
                $t->unsignedInteger('marcada_por');
                $t->timestamp('cancelada_em')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'inicio'], 'clinica_cons_biz_inicio_idx');
                $t->index(['business_id', 'profissional_user_id', 'inicio'], 'clinica_cons_biz_prof_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('contact_id')->references('id')->on('contacts');
                $t->foreign('profissional_user_id')->references('id')->on('users');
                $t->foreign('marcada_por')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('clinica_rascunhos')) {
            Schema::create('clinica_rascunhos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id')->comment('o autor — o único que lê');
                $t->unsignedInteger('contact_id');
                $t->text('evolucao')->nullable()->comment('cifrada (cast encrypted)');
                $t->text('nota_privada')->nullable()->comment('cifrada; só o autor lê');
                $t->timestamps();
                $t->unique(['business_id', 'user_id', 'contact_id'], 'clinica_rasc_biz_user_pac_uq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('user_id')->references('id')->on('users');
                $t->foreign('contact_id')->references('id')->on('contacts');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('clinica_rascunhos');
        Schema::dropIfExists('clinica_consultas');
    }
};
