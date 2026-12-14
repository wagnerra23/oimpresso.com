<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gestão, parcerias e extras do associado (onda D do app do associado).
 *
 *  - `assoc_atividades.plano_item`: o item do plano de trabalho (a meta) que a atividade cumpre, no
 *    projeto da Captação já ligado (US-ASSOC-011/012). Só o número do item: a Captação é dona do
 *    plano, e a associação lê pelo contrato (ADR 0485 D5).
 *  - `assoc_carteirinhas.argus_lancado_*`: a pessoa da associação marca que lançou no Argus, sem
 *    integração (US-ASSOC-010).
 *  - `assoc_pesquisas` + `assoc_pesquisa_respostas`: pesquisa da associação, resposta opcional e
 *    retirável; a associação só lê totais (US-ASSOC-045).
 *  - `assoc_parceiros_exame`: exames com desconto dos parceiros da associação (US-ASSOC-044).
 *  - `assoc_aulas`, `assoc_aula_inscricoes`, `assoc_aula_avaliacoes`: aulas em grupo do Premium,
 *    turma de até 6 e avaliação antes da primeira aula (US-ASSOC-046 · ADR 0483/0486). A avaliação
 *    guarda só a data em que foi feita; o conteúdo fica no prontuário de quem avaliou.
 *  - `assoc_contrato_operador_aceites`: aceite do termo de operador LGPD por associação, com a versão
 *    e o hash do texto aceito (US-ASSOC-006 · ADR 0463 D1 · ADR 0469).
 *
 * Toda tabela nova tem `business_id` NOT NULL, indexado e com FK (ADR 0093). Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assoc_atividades') && ! Schema::hasColumn('assoc_atividades', 'plano_item')) {
            Schema::table('assoc_atividades', function (Blueprint $t) {
                $t->unsignedSmallInteger('plano_item')->nullable()->after('captacao_projeto_id')
                    ->comment('número do item do plano de trabalho (meta) no projeto da Captação');
            });
        }

        if (Schema::hasTable('assoc_carteirinhas') && ! Schema::hasColumn('assoc_carteirinhas', 'argus_lancado_em')) {
            Schema::table('assoc_carteirinhas', function (Blueprint $t) {
                $t->dateTime('argus_lancado_em')->nullable()->comment('a associação marcou que lançou no Argus (sem integração)');
                $t->unsignedInteger('argus_lancado_por')->nullable();
            });
        }

        if (! Schema::hasTable('assoc_pesquisas')) {
            Schema::create('assoc_pesquisas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('associacao_id');
                $t->string('pergunta', 255);
                $t->json('opcoes')->comment('lista de 2 a 6 respostas possíveis');
                $t->date('aberta_ate')->nullable();
                $t->dateTime('encerrada_em')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'associacao_id'], 'assoc_pesq_biz_assoc_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
            });
        }

        if (! Schema::hasTable('assoc_pesquisa_respostas')) {
            Schema::create('assoc_pesquisa_respostas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('pesquisa_id');
                $t->unsignedBigInteger('associada_id');
                $t->unsignedTinyInteger('opcao');
                $t->timestamps();
                $t->unique(['pesquisa_id', 'associada_id'], 'assoc_pesqresp_pesq_assoc_uniq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('pesquisa_id')->references('id')->on('assoc_pesquisas');
                $t->foreign('associada_id')->references('id')->on('assoc_associadas');
            });
        }

        if (! Schema::hasTable('assoc_parceiros_exame')) {
            Schema::create('assoc_parceiros_exame', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('associacao_id');
                $t->string('parceiro', 191);
                $t->string('exame', 191);
                $t->decimal('preco_desconto', 22, 4)->nullable();
                $t->string('como_usar', 255)->nullable();
                $t->boolean('sus_cobre')->default(false);
                $t->text('caminho_sus')->nullable();
                $t->dateTime('coleta_em')->nullable()->comment('coleta em grupo marcada');
                $t->string('coleta_local', 191)->nullable();
                $t->boolean('ativo')->default(true);
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'associacao_id', 'ativo'], 'assoc_parcex_biz_assoc_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
            });
        }

        if (! Schema::hasTable('assoc_aulas')) {
            Schema::create('assoc_aulas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('associacao_id');
                $t->dateTime('inicio');
                $t->string('titulo', 191);
                $t->string('profissional', 120)->nullable()->comment('fisioterapeuta que conduz');
                $t->unsignedTinyInteger('vagas')->default(6)->comment('até 6 (ADR 0486 D1)');
                $t->dateTime('cancelada_em')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'associacao_id', 'inicio'], 'assoc_aulas_biz_assoc_ini_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
            });
        }

        if (! Schema::hasTable('assoc_aula_inscricoes')) {
            Schema::create('assoc_aula_inscricoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('aula_id');
                $t->unsignedBigInteger('associada_id');
                $t->timestamps();
                $t->unique(['aula_id', 'associada_id'], 'assoc_aulainsc_aula_assoc_uniq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('aula_id')->references('id')->on('assoc_aulas');
                $t->foreign('associada_id')->references('id')->on('assoc_associadas');
            });
        }

        if (! Schema::hasTable('assoc_aula_avaliacoes')) {
            Schema::create('assoc_aula_avaliacoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('associada_id');
                $t->date('avaliada_em');
                $t->unsignedInteger('registrada_por')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'associada_id'], 'assoc_aulaaval_biz_assoc_uniq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('associada_id')->references('id')->on('assoc_associadas');
            });
        }

        if (! Schema::hasTable('assoc_contrato_operador_aceites')) {
            Schema::create('assoc_contrato_operador_aceites', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('associacao_id');
                $t->string('versao', 20);
                $t->char('texto_sha256', 64)->comment('hash do texto aceito, para provar qual versão');
                $t->unsignedInteger('aceito_por');
                $t->string('aceito_por_nome', 191);
                $t->dateTime('aceito_em');
                $t->timestamps();
                $t->unique(['business_id', 'associacao_id', 'versao'], 'assoc_controp_biz_assoc_ver_uniq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assoc_contrato_operador_aceites');
        Schema::dropIfExists('assoc_aula_avaliacoes');
        Schema::dropIfExists('assoc_aula_inscricoes');
        Schema::dropIfExists('assoc_aulas');
        Schema::dropIfExists('assoc_parceiros_exame');
        Schema::dropIfExists('assoc_pesquisa_respostas');
        Schema::dropIfExists('assoc_pesquisas');
        if (Schema::hasTable('assoc_carteirinhas') && Schema::hasColumn('assoc_carteirinhas', 'argus_lancado_em')) {
            Schema::table('assoc_carteirinhas', function (Blueprint $t) {
                $t->dropColumn(['argus_lancado_em', 'argus_lancado_por']);
            });
        }
        if (Schema::hasTable('assoc_atividades') && Schema::hasColumn('assoc_atividades', 'plano_item')) {
            Schema::table('assoc_atividades', function (Blueprint $t) {
                $t->dropColumn('plano_item');
            });
        }
    }
};
