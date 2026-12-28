<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gestão da empresa e das pessoas: comissão do mês, metas, registros da pessoa, folha para o
 * contador e lucro por cliente. As funções nascem desligadas por empresa
 * (App\Services\Gestao\FuncoesDaGestao); as tabelas vazias não mudam nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        $criar = function (string $tabela, Closure $colunas): void {
            if (Schema::hasTable($tabela)) {
                return;
            }
            Schema::create($tabela, function (Blueprint $t) use ($colunas) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $colunas($t);
                $t->timestamps();
                $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
            });
        };

        // ---- comissão do mês: o que foi fechado não muda; correção entra no mês seguinte ----
        $criar('gestao_comissao_fechamentos', function (Blueprint $t) {
            $t->unsignedInteger('user_id');
            $t->date('mes');
            $t->decimal('base', 22, 4)->default(0);
            $t->decimal('comissao', 22, 4)->default(0);
            $t->decimal('ajustes', 22, 4)->default(0);
            $t->decimal('total', 22, 4)->default(0);
            $t->unsignedInteger('transaction_id')->nullable(); // conta a pagar gerada
            $t->json('regras'); // como a conta foi feita: regras da comissão e venda ou recebimento
            $t->unsignedInteger('fechado_por');
            $t->unique(['business_id', 'mes', 'user_id'], 'gcf_biz_mes_user_uq');
        });
        $criar('gestao_comissao_linhas', function (Blueprint $t) {
            $t->unsignedBigInteger('fechamento_id');
            $t->unsignedInteger('user_id');
            $t->unsignedInteger('venda_id')->nullable();
            $t->string('tipo', 20); // venda | acerto | atrasada | equipe | parceiro | mensalidade | ajuste
            $t->string('papel', 20)->nullable(); // vendedor | gerente | parceiro | mensalidade
            $t->unsignedInteger('de_user_id')->nullable(); // gerente: de quem é a venda
            $t->unsignedBigInteger('fatura_id')->nullable(); // mensalidade paga
            $t->date('de_mes')->nullable(); // acerto e atrasada: o mês fechado que mudou
            $t->string('descricao', 191)->nullable();
            $t->decimal('base', 22, 4)->default(0);
            $t->decimal('percentual', 9, 4)->nullable();
            $t->decimal('comissao', 22, 4)->default(0);
            $t->index(['business_id', 'user_id', 'venda_id'], 'gcl_biz_user_venda_idx');
            $t->foreign('fechamento_id')->references('id')->on('gestao_comissao_fechamentos')->cascadeOnDelete();
        });
        $criar('gestao_comissao_ajustes', function (Blueprint $t) {
            $t->unsignedInteger('user_id');
            $t->date('mes');
            $t->decimal('valor', 22, 4)->nullable(); // nulo enquanto a contestação espera resposta
            $t->string('motivo', 500);
            $t->string('resposta', 500)->nullable();
            $t->string('situacao', 20)->default('aceito'); // pedido | aceito | recusado
            $t->unsignedInteger('criado_por');
            $t->unsignedInteger('decidido_por')->nullable();
            $t->index(['business_id', 'mes', 'user_id'], 'gca_biz_mes_user_idx');
        });
        $criar('gestao_comissao_faixas', function (Blueprint $t) {
            $t->unsignedInteger('user_id')->nullable(); // nulo = vale para todos
            $t->decimal('a_partir_de', 22, 4);
            $t->decimal('percentual', 9, 4);
            $t->index(['business_id', 'user_id'], 'gcx_biz_user_idx');
        });

        // ---- metas ----
        $criar('gestao_metas', function (Blueprint $t) {
            $t->unsignedBigInteger('pai_id')->nullable();
            $t->string('titulo', 150);
            $t->string('indicador', 30)->default('venda'); // venda | novos_clientes | os_entregues | atendimentos | manual
            $t->string('escopo', 20)->default('empresa');  // empresa | loja | setor | pessoa
            $t->unsignedInteger('escopo_id')->nullable();
            $t->date('mes');
            $t->decimal('alvo', 22, 4);
            $t->date('prazo')->nullable();
            $t->unsignedInteger('responsavel_id')->nullable();
            $t->decimal('realizado_final', 22, 4)->nullable(); // gravado quando o mês termina
            $t->unsignedInteger('criado_por');
            $t->index(['business_id', 'mes', 'escopo'], 'gme_biz_mes_idx');
        });
        $criar('gestao_meta_andamentos', function (Blueprint $t) {
            $t->unsignedBigInteger('meta_id');
            $t->decimal('valor', 22, 4);
            $t->string('nota', 500)->nullable();
            $t->unsignedInteger('user_id');
            $t->foreign('meta_id')->references('id')->on('gestao_metas')->cascadeOnDelete();
        });

        // ---- pessoas ----
        $criar('gestao_setor_responsaveis', function (Blueprint $t) {
            $t->unsignedInteger('setor_id'); // categories, category_type hrm_department
            $t->unsignedInteger('user_id');
            $t->unsignedInteger('substituto_id')->nullable();
            $t->date('substituto_de')->nullable();
            $t->date('substituto_ate')->nullable();
            $t->unsignedInteger('setor_pai_id')->nullable();
            $t->unique(['business_id', 'setor_id'], 'gsr_biz_setor_uq');
        });
        $criar('gestao_pessoa_registros', function (Blueprint $t) {
            $t->unsignedInteger('user_id'); // de quem é
            $t->string('tipo', 20); // documento | leitura | treinamento | avaliacao | cargo | entrada | saida | reembolso
            $t->string('titulo', 191);
            $t->text('dados')->nullable(); // JSON cifrado: pode ter salário e nota de avaliação
            $t->date('data')->nullable();
            $t->date('vence_em')->nullable();
            $t->string('arquivo', 191)->nullable();
            $t->string('situacao', 20)->default('aberto'); // aberto | feito | aceito | recusado
            $t->unsignedInteger('responsavel_id')->nullable();
            $t->dateTime('concluido_em')->nullable();
            $t->unsignedInteger('concluido_por')->nullable();
            $t->unsignedInteger('criado_por');
            $t->softDeletes();
            $t->index(['business_id', 'user_id', 'tipo'], 'gpr_biz_user_tipo_idx');
            $t->index(['business_id', 'tipo', 'vence_em'], 'gpr_biz_tipo_vence_idx');
        });
        $criar('gestao_acessos_sensiveis', function (Blueprint $t) {
            $t->unsignedInteger('quem_id');
            $t->unsignedInteger('de_quem_id')->nullable();
            $t->string('o_que', 60);
            $t->index(['business_id', 'de_quem_id'], 'gas_biz_dequem_idx');
        });

        // ---- folha para o contador ----
        $criar('gestao_folha_fechamentos', function (Blueprint $t) {
            $t->date('mes');
            $t->longText('resumo'); // JSON cifrado: as linhas como foram enviadas
            $t->unsignedInteger('fechado_por');
            $t->unique(['business_id', 'mes'], 'gff_biz_mes_uq');
        });

        $criar('gestao_abonos', function (Blueprint $t) {
            $t->unsignedInteger('user_id');
            $t->date('periodo_inicio'); // início do período aquisitivo
            $t->unsignedTinyInteger('dias');
            $t->unsignedInteger('criado_por');
            $t->unique(['business_id', 'user_id', 'periodo_inicio'], 'gab_biz_user_periodo_uq');
        });

        // ---- lucro por cliente ----
        $criar('gestao_custos_cliente', function (Blueprint $t) {
            $t->unsignedInteger('contact_id');
            $t->date('data');
            $t->string('descricao', 191);
            $t->decimal('valor', 22, 4);
            $t->boolean('repete')->default(false); // todo mês a partir da data
            $t->date('repete_ate')->nullable();
            $t->unsignedInteger('criado_por');
            $t->index(['business_id', 'contact_id', 'data'], 'gcc_biz_contact_idx');
        });
        $criar('gestao_horas', function (Blueprint $t) {
            $t->unsignedInteger('user_id');
            $t->unsignedInteger('contact_id')->nullable();
            $t->date('data');
            $t->unsignedInteger('minutos');
            $t->string('descricao', 191)->nullable();
            $t->unsignedInteger('criado_por');
            $t->index(['business_id', 'data', 'contact_id'], 'gho_biz_data_idx');
        });

        // ---- vagas, clima, adiantamento, férias coletivas e painel ----
        $criar('gestao_vagas', function (Blueprint $t) {
            $t->string('titulo', 150);
            $t->unsignedInteger('setor_id')->nullable();
            $t->string('descricao', 1000)->nullable();
            $t->string('situacao', 20)->default('aberta'); // aberta | preenchida | cancelada
            $t->date('prazo')->nullable();
            $t->unsignedInteger('criado_por');
        });
        $criar('gestao_candidatos', function (Blueprint $t) {
            $t->unsignedBigInteger('vaga_id');
            $t->string('nome', 150);
            $t->text('dados')->nullable(); // JSON cifrado: contato e anotações
            $t->string('etapa', 20)->default('novo'); // novo | entrevista | proposta | contratado | recusado
            $t->unsignedInteger('user_id')->nullable(); // depois de contratado
            $t->foreign('vaga_id')->references('id')->on('gestao_vagas')->cascadeOnDelete();
        });
        $criar('gestao_pesquisas', function (Blueprint $t) {
            $t->string('titulo', 150);
            $t->text('perguntas'); // JSON: lista de perguntas, resposta de 0 a 10
            $t->date('encerra_em')->nullable();
            $t->unsignedInteger('criado_por');
        });
        // Quem respondeu e o que foi respondido ficam em tabelas sem ligação entre si, e a resposta não
        // guarda hora: por isso `criar` não serve para ela.
        $criar('gestao_pesquisa_participacoes', function (Blueprint $t) {
            $t->unsignedBigInteger('pesquisa_id');
            $t->unsignedInteger('user_id');
            $t->unique(['pesquisa_id', 'user_id'], 'gpp_pesq_user_uq');
        });
        if (! Schema::hasTable('gestao_pesquisa_respostas')) {
            Schema::create('gestao_pesquisa_respostas', function (Blueprint $t) {
                $t->uuid('id')->primary(); // aleatório: a ordem de chegada não diz quem respondeu
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('pesquisa_id');
                $t->text('respostas');
                $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
                $t->index(['business_id', 'pesquisa_id'], 'gpre_biz_pesq_idx');
            });
        }
        $criar('gestao_painel_usuario', function (Blueprint $t) {
            $t->unsignedInteger('user_id');
            $t->text('cartoes');
            $t->unique(['business_id', 'user_id'], 'gpu_biz_user_uq');
        });
        $criar('gestao_resumos', function (Blueprint $t) {
            $t->string('tipo', 20); // semana | mes
            $t->date('inicio');
            $t->longText('conteudo'); // JSON cifrado
            $t->unique(['business_id', 'tipo', 'inicio'], 'gre_biz_tipo_inicio_uq');
        });
        // Acesso só de leitura para planilha e BI; a chave não fica gravada, só o resumo dela.
        $criar('gestao_acessos_dados', function (Blueprint $t) {
            $t->string('nome', 80);
            $t->text('conjuntos');
            $t->char('chave_resumo', 64)->unique('gad_chave_uq');
            $t->date('expira_em');
            $t->unsignedInteger('criado_por');
            $t->timestamp('usado_em')->nullable();
            $t->timestamp('cortado_em')->nullable();
        });

        // Regra de comissão do parceiro que trouxe o cliente (App\Services\Gestao\ComissaoDoMes).
        if (Schema::hasTable('commission_rules') && ! Schema::hasColumn('commission_rules', 'contact_id')) {
            Schema::table('commission_rules', fn (Blueprint $t) => $t->unsignedInteger('contact_id')->nullable()->after('category_id'));
        }
    }

    public function down(): void
    {
        foreach (['gestao_acessos_dados', 'gestao_abonos', 'gestao_resumos', 'gestao_painel_usuario', 'gestao_pesquisa_respostas', 'gestao_pesquisa_participacoes', 'gestao_pesquisas',
            'gestao_candidatos', 'gestao_vagas', 'gestao_horas', 'gestao_custos_cliente', 'gestao_folha_fechamentos', 'gestao_acessos_sensiveis', 'gestao_pessoa_registros',
            'gestao_setor_responsaveis', 'gestao_meta_andamentos', 'gestao_metas', 'gestao_comissao_faixas', 'gestao_comissao_ajustes',
            'gestao_comissao_linhas', 'gestao_comissao_fechamentos'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasColumn('commission_rules', 'contact_id')) {
            Schema::table('commission_rules', fn (Blueprint $t) => $t->dropColumn('contact_id'));
        }
    }
};
