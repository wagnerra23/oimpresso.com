<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Condicional da loja de roupa (UC-VLOJ-100 a 115): um TIPO da remessa que já existe, não um módulo novo.
 *
 *   - `tipo`: `consignacao` (padrão, tudo o que já existe) ou `condicional`;
 *   - `devolver_ate`: prazo combinado com o cliente (só na condicional);
 *   - `vendedora_id`: quem atendeu; é a comissionada da venda do que ficou;
 *   - `chave_envio`: identifica o envio da tela. A mesma requisição repetida não cria outra saída nem outra venda.
 *
 * Só acrescenta coluna: nenhuma linha existente muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('consignacao_remessas') && ! Schema::hasColumn('consignacao_remessas', 'tipo')) {
            Schema::table('consignacao_remessas', function (Blueprint $t) {
                $t->string('tipo', 15)->default('consignacao')->after('business_id');
                $t->date('devolver_ate')->nullable()->after('saida_em');
                $t->unsignedInteger('vendedora_id')->nullable()->after('contact_id');
                $t->string('chave_envio', 64)->nullable();
                $t->index(['business_id', 'tipo', 'estado', 'devolver_ate'], 'csrem_biz_tipo_idx');
                $t->unique(['business_id', 'chave_envio'], 'csrem_biz_chave_uq');
            });
        }
        if (Schema::hasTable('devolucao_ocorrencias') && ! Schema::hasColumn('devolucao_ocorrencias', 'chave_envio')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->string('chave_envio', 64)->nullable();
                $t->unique(['business_id', 'chave_envio'], 'devoc_biz_chave_uq');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('devolucao_ocorrencias', 'chave_envio')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->dropUnique('devoc_biz_chave_uq');
                $t->dropColumn('chave_envio');
            });
        }
        if (Schema::hasColumn('consignacao_remessas', 'tipo')) {
            Schema::table('consignacao_remessas', function (Blueprint $t) {
                $t->dropUnique('csrem_biz_chave_uq');
                $t->dropIndex('csrem_biz_tipo_idx');
                $t->dropColumn(['tipo', 'devolver_ate', 'vendedora_id', 'chave_envio']);
            });
        }
    }
};
