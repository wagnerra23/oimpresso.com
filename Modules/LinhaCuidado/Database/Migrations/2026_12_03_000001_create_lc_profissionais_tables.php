<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profissionais da linha de cuidado (lote C3 do VivaFibro · ADR 0472 · US-LC-016/017/018).
 *
 *  - lc_vinculos_profissionais → um login em várias associações: o usuário que o profissional
 *    tem NESTA empresa (`user_id`) aponta para o login com que ele entra (`origem_user_id`).
 *    O usuário desta empresa nasce para o vínculo (não é um usuário que já existia), então o vínculo
 *    nunca serve para assumir a conta de outra pessoa. Quem convida e remove é a própria empresa;
 *    a 1ª entrada do profissional aceita o convite; remover corta o acesso no próximo request;
 *  - lc_registros_conselho     → registro do conselho (CRM, CRP, CRN, CREFITO, CREF, CRESS) com UF,
 *    situação e a data e a fonte da conferência na consulta pública do conselho;
 *  - lc_assinaturas            → assinatura ICP-Brasil de documento clínico (prontuário e laudo
 *    conjunto) com o hash do documento e a versão. Documento alterado depois → assinatura invalidada
 *    e nova versão exigida. Só inclusão de versão: a linha não se apaga.
 *
 * Toda tabela tem business_id com FK (ADR 0093). Nenhum texto clínico mora aqui: só hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lc_vinculos_profissionais')) {
            Schema::create('lc_vinculos_profissionais', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->comment('empresa (associação) onde o profissional atende');
                $t->unsignedInteger('user_id')->comment('usuário do profissional NESTA empresa');
                $t->unsignedInteger('origem_user_id')->comment('login com que o profissional entra');
                $t->boolean('ativo')->default(true);
                $t->timestamp('aceito_em')->nullable()->comment('1ª entrada do profissional pelo seletor = aceite do convite');
                $t->timestamp('removido_em')->nullable();
                $t->unsignedInteger('removido_por')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'origem_user_id'], 'lc_vinc_biz_origem_uq');
                $t->index(['origem_user_id', 'ativo'], 'lc_vinc_origem_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('user_id')->references('id')->on('users');
                $t->foreign('origem_user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('lc_registros_conselho')) {
            Schema::create('lc_registros_conselho', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id');
                $t->string('conselho', 10)->comment('CRM|CRP|CRN|CREFITO|CREF|CRESS');
                $t->string('numero', 30);
                $t->char('uf', 2);
                $t->string('situacao', 16)->default('pendente')->comment('pendente|ativo|suspenso|cancelado|nao_encontrado');
                $t->timestamp('conferido_em')->nullable()->comment('data da conferência na consulta pública');
                $t->string('fonte', 255)->nullable()->comment('consulta pública usada na conferência');
                $t->string('conferido_via', 30)->nullable()->comment('driver da consulta (manual, fake, ...)');
                $t->unsignedInteger('conferido_por')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'user_id', 'conselho'], 'lc_regcons_biz_user_cons_uq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('user_id')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('lc_assinaturas')) {
            Schema::create('lc_assinaturas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->string('alvo', 40)->comment('tipo do documento assinado, ex.: nutricao.registro');
                $t->unsignedBigInteger('alvo_id');
                $t->unsignedInteger('versao');
                $t->char('documento_hash', 64)->comment('sha256 do documento exato que foi assinado');
                $t->unsignedInteger('user_id');
                $t->string('conselho', 10)->nullable();
                $t->string('registro', 30)->nullable();
                $t->char('uf', 2)->nullable();
                $t->string('fornecedor', 30)->comment('driver credenciado: a1a3 | nuvem | fake');
                $t->string('certificado_titular', 191);
                $t->string('certificado_emissor', 191);
                $t->string('certificado_serial', 80);
                $t->timestamp('certificado_validade')->nullable();
                $t->boolean('cadeia_verificada')->default(false)->comment('cadeia da AC Raiz ICP-Brasil conferida na assinatura');
                $t->mediumText('assinatura')->comment('CMS/PAdES devolvido pelo fornecedor (base64)');
                $t->timestamp('invalidada_em')->nullable()->comment('documento mudou depois de assinado');
                $t->timestamps();
                $t->unique(['business_id', 'alvo', 'alvo_id', 'versao'], 'lc_assin_alvo_versao_uq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('user_id')->references('id')->on('users');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lc_assinaturas');
        Schema::dropIfExists('lc_registros_conselho');
        Schema::dropIfExists('lc_vinculos_profissionais');
    }
};