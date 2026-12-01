<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prestação de contas do Modules/Captacao (ADR 0452 onda 4 · US-CAPT-004).
 *
 * Regras do MROSC (Lei 13.019/2014) que o banco sustenta:
 *  - Plano de trabalho por projeto (`captacao_plano_itens`): cada item tem meta e valor previsto,
 *    e guarda o resultado alcançado para o relatório de execução do objeto.
 *  - A despesa (`captacao_comprovantes`) aponta o item do plano que ela executa, o número da nota
 *    e o fornecedor em texto (sem CPF — D8). O arquivo do comprovante continua no Modules/Arquivos.
 *  - O projeto guarda quando as contas foram entregues, para o alerta de prazo (D6) parar.
 *  - Nada se apaga: item do plano sai da lista com `removido_em` + motivo, como aporte e despesa.
 *  - Colunas novas nascem anuláveis: despesa antiga continua válida; a exigência é da tela.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('captacao_plano_itens')) {
            Schema::create('captacao_plano_itens', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('projeto_id');
                $t->unsignedSmallInteger('numero')->comment('ordem do item no plano de trabalho do projeto');
                $t->string('descricao', 255);
                $t->text('meta')->nullable()->comment('meta ou resultado esperado do item');
                $t->decimal('valor_previsto', 22, 4)->default(0);
                $t->text('resultado')->nullable()->comment('o que foi alcançado, para o relatório de execução do objeto');
                $t->date('resultado_em')->nullable();
                $t->dateTime('removido_em')->nullable();
                $t->string('removido_motivo', 255)->nullable();
                $t->unsignedInteger('removido_por')->nullable();
                $t->timestamps();
                $t->unique(['projeto_id', 'numero'], 'capt_plano_proj_num_unique');
                $t->index(['business_id', 'projeto_id'], 'capt_plano_biz_proj_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('projeto_id')->references('id')->on('captacao_projetos');
            });
        }

        Schema::table('captacao_comprovantes', function (Blueprint $t) {
            if (! Schema::hasColumn('captacao_comprovantes', 'plano_item_id')) {
                $t->unsignedBigInteger('plano_item_id')->nullable()->after('aporte_id')->comment('item do plano de trabalho que a despesa executa');
                $t->foreign('plano_item_id', 'capt_compr_plano_fk')->references('id')->on('captacao_plano_itens');
            }
            if (! Schema::hasColumn('captacao_comprovantes', 'numero_nota')) {
                $t->string('numero_nota', 60)->nullable()->after('rubrica')->comment('número da nota fiscal ou do recibo');
            }
            if (! Schema::hasColumn('captacao_comprovantes', 'fornecedor')) {
                $t->string('fornecedor', 191)->nullable()->after('numero_nota');
                $t->string('fornecedor_cnpj', 18)->nullable()->after('fornecedor');
            }
        });

        Schema::table('captacao_projetos', function (Blueprint $t) {
            if (! Schema::hasColumn('captacao_projetos', 'prestacao_entregue_em')) {
                $t->date('prestacao_entregue_em')->nullable()->after('prestacao_contas_ate')->comment('quando a prestação de contas foi entregue ao órgão');
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('captacao_projetos', 'prestacao_entregue_em')) {
            Schema::table('captacao_projetos', fn (Blueprint $t) => $t->dropColumn('prestacao_entregue_em'));
        }
        if (Schema::hasColumn('captacao_comprovantes', 'plano_item_id')) {
            Schema::table('captacao_comprovantes', function (Blueprint $t) {
                $t->dropForeign('capt_compr_plano_fk');
                $t->dropColumn(['plano_item_id', 'numero_nota', 'fornecedor', 'fornecedor_cnpj']);
            });
        }
        Schema::dropIfExists('captacao_plano_itens');
    }
};