<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chamamento público (MROSC) e gestão dos projetos (Modules/Captacao · ADR 0470).
 *
 *  - `captacao_projetos` ganha o instrumento do MROSC (Lei 13.019/2014: termo de fomento, termo de
 *    colaboração ou acordo de cooperação), o número do termo e o prazo de inscrição do edital.
 *    Tudo anulável: projeto antigo continua válido; a exigência é da tela.
 *  - `captacao_projeto_etapas`: cronograma do projeto (título, responsável, prazo, concluída, ordem).
 *  - `captacao_projeto_exigencias`: checklist dos documentos que o edital pede. O arquivo vai para
 *    o Modules/Arquivos (`arquivo_id`), no mesmo idioma dos comprovantes da prestação de contas.
 *  - Toda tabela tem `business_id` NOT NULL, indexado e com FK (ADR 0093). Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('captacao_projetos')) {
            Schema::table('captacao_projetos', function (Blueprint $t) {
                if (! Schema::hasColumn('captacao_projetos', 'instrumento')) {
                    $t->string('instrumento', 30)->nullable()->after('tipo')
                        ->comment('MROSC: termo_fomento|termo_colaboracao|acordo_cooperacao');
                }
                if (! Schema::hasColumn('captacao_projetos', 'numero_termo')) {
                    $t->string('numero_termo', 60)->nullable()->after('instrumento')->comment('número do termo assinado');
                }
                if (! Schema::hasColumn('captacao_projetos', 'prazo_inscricao')) {
                    $t->date('prazo_inscricao')->nullable()->after('situacao_desde')->comment('prazo de inscrição no edital');
                }
            });
        }

        if (! Schema::hasTable('captacao_projeto_etapas')) {
            Schema::create('captacao_projeto_etapas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('projeto_id');
                $t->string('titulo', 191);
                $t->unsignedInteger('responsavel_contact_id')->nullable()->comment('contato do núcleo, como o líder do projeto');
                $t->date('prazo')->nullable();
                $t->date('concluida_em')->nullable();
                $t->unsignedSmallInteger('ordem')->default(0);
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'projeto_id', 'ordem'], 'capt_etapa_biz_proj_ordem_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('projeto_id')->references('id')->on('captacao_projetos');
                $t->foreign('responsavel_contact_id')->references('id')->on('contacts');
            });
        }

        if (! Schema::hasTable('captacao_projeto_exigencias')) {
            Schema::create('captacao_projeto_exigencias', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('projeto_id');
                $t->string('descricao', 255);
                $t->boolean('obrigatoria')->default(true);
                $t->unsignedBigInteger('arquivo_id')->nullable()->comment('documento no Modules/Arquivos');
                $t->dateTime('atendida_em')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'projeto_id'], 'capt_exig_biz_proj_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('projeto_id')->references('id')->on('captacao_projetos');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('captacao_projeto_exigencias');
        Schema::dropIfExists('captacao_projeto_etapas');
        if (Schema::hasTable('captacao_projetos')) {
            foreach (['instrumento', 'numero_termo', 'prazo_inscricao'] as $coluna) {
                if (Schema::hasColumn('captacao_projetos', $coluna)) {
                    Schema::table('captacao_projetos', fn (Blueprint $t) => $t->dropColumn($coluna));
                }
            }
        }
    }
};