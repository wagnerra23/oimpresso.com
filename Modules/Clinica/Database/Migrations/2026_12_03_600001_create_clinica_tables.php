<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clínica do profissional (PR C4 · ADR 0474). Cada clínica é uma empresa (business); estas tabelas
 * moram na própria clínica e todas têm business_id com FK (ADR 0093).
 *
 *  - clinica_clinicas     → a ficha da clínica na empresa dela: origem (convite do paciente ou site),
 *                           plano (`gratis`), responsável técnico e o aceite do cadastro;
 *  - clinica_membros      → a equipe: profissão de cada pessoa e, para o supervisionado, o supervisor.
 *                           O NÍVEL de acesso é papel do Spatie (NiveisDaClinica), não coluna daqui;
 *  - clinica_atendimentos → o prontuário da clínica: evolução e nota privada CIFRADAS (cast
 *                           `encrypted`); supervisionado nasce `pendente` até o aceite do supervisor;
 *  - clinica_interesses   → lista de interesse nos planos pagos (nenhum preço, nenhuma cobrança).
 *
 * O paciente da clínica é o `contact` da própria clínica (ADR 0466: pessoa = contact).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('clinica_clinicas')) {
            Schema::create('clinica_clinicas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->unique();
                $t->string('nome', 191);
                $t->string('origem', 10)->comment('convite | site');
                $t->string('plano', 20)->default('gratis');
                $t->unsignedInteger('responsavel_user_id');
                $t->string('aceite_versao', 40);
                $t->timestamp('aceite_em');
                $t->timestamps();
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('responsavel_user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('clinica_membros')) {
            Schema::create('clinica_membros', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id');
                $t->string('profissao', 30)->nullable()->comment('null = não atende (recepção)');
                $t->unsignedInteger('supervisor_user_id')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'user_id'], 'clinica_membros_biz_user_uq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('clinica_atendimentos')) {
            Schema::create('clinica_atendimentos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id')->comment('o paciente, na clínica');
                $t->unsignedInteger('user_id')->comment('quem escreveu');
                $t->string('profissao', 30);
                $t->date('atendido_em');
                $t->text('evolucao')->comment('cifrada (cast encrypted)');
                $t->text('nota_privada')->nullable()->comment('cifrada; só o autor lê');
                $t->string('situacao', 10)->default('valido')->comment('valido | pendente (supervisionado)');
                $t->unsignedInteger('aceito_por')->nullable();
                $t->timestamp('aceito_em')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'contact_id', 'atendido_em'], 'clinica_atend_biz_pac_idx');
                $t->index(['business_id', 'situacao'], 'clinica_atend_biz_sit_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('contact_id')->references('id')->on('contacts');
                $t->foreign('user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('clinica_interesses')) {
            Schema::create('clinica_interesses', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id');
                $t->string('plano', 20);
                $t->string('recurso', 20)->nullable()->comment('o recurso que a pessoa tentou abrir');
                $t->timestamps();
                $t->unique(['business_id', 'plano'], 'clinica_interesses_biz_plano_uq');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('clinica_interesses');
        Schema::dropIfExists('clinica_atendimentos');
        Schema::dropIfExists('clinica_membros');
        Schema::dropIfExists('clinica_clinicas');
    }
};