<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O trabalho da equipe de desenvolvimento, do pedido à versão no ar (US-FORJA-030).
 *
 * Só tabelas novas: nada do que já existe muda, e sem as chaves ligadas ninguém escreve aqui
 * (App\Support\Desenvolvimento\RecursosDoDesenvolvimento).
 *
 * `mcp_task_extras`, `mcp_task_aprovacoes` e as `forja_dev_*` sem empresa são da plataforma, como
 * `mcp_tasks`: a equipe é uma só. As que guardam dado de um cliente levam `business_id` e só são
 * lidas pelos serviços de Services/Desenvolvimento, que recebem a empresa (ADR 0093). Sem FK física para `business` nem `users`, como as do motor
 * (lane sqlite do CI).
 */
return new class extends Migration
{
    private const TABELAS = [
        'mcp_task_extras', 'mcp_task_aprovacoes',
        'forja_dev_pessoas', 'forja_dev_ausencias', 'forja_dev_equipes', 'forja_dev_versoes', 'forja_dev_versao_tarefas',
        'forja_dev_versao_empresas', 'forja_dev_dias_fechados', 'forja_dev_novidades', 'forja_dev_novidade_atualizacoes',
        'forja_dev_novidade_leituras', 'forja_dev_horas', 'forja_dev_meses', 'forja_dev_contratos', 'forja_dev_defeitos',
        'forja_dev_avaliacoes', 'forja_dev_apoios', 'forja_dev_regras',
    ];

    public function up(): void
    {
        $this->criar('mcp_task_extras', function (Blueprint $t) {
            $t->string('task_id', 40)->unique('mcp_task_extras_task_uq');
            $t->string('externo_id', 80)->nullable()->unique('mcp_task_extras_externo_uq')->comment('Número no sistema de onde a tarefa veio');
            $t->text('como_testado')->nullable();
            $t->unsignedInteger('conferida_por')->nullable();
            $t->dateTime('conferida_em')->nullable();
            $t->string('devolvida_motivo', 500)->nullable();
            $t->date('prazo_cliente')->nullable()->comment('O que foi prometido a quem pediu');
            $t->unsignedTinyInteger('gravidade')->nullable()->comment('0 a 4; 4 = o cliente não consegue trabalhar');
            $t->unsignedTinyInteger('impacto')->nullable()->comment('0 a 3; quanto ajuda, dito por quem decide');
            $t->boolean('manutencao')->default(false);
            $t->boolean('sensivel')->default(false)->comment('Pede duas aprovações');
            $t->string('titulo_publico', 160)->nullable()->comment('Como aparece no plano que o cliente vê');
            $t->string('resultado_esperado', 500)->nullable();
            $t->string('resultado_obtido', 500)->nullable();
            $t->dateTime('resultado_em')->nullable();
        });
        $this->criar('mcp_task_aprovacoes', function (Blueprint $t) {
            $t->string('task_id', 40);
            $t->unsignedInteger('user_id');
            $t->unique(['task_id', 'user_id'], 'mcp_task_aprov_uq');
        });

        $this->criar('forja_dev_pessoas', function (Blueprint $t) {
            $t->unsignedInteger('user_id')->unique('fdev_pessoa_uq');
            $t->json('papeis')->nullable()->comment('ver, fazer, decidir, publicar');
            $t->decimal('horas_semana', 5, 1)->nullable();
            $t->decimal('custo_hora', 10, 2)->nullable()->comment('Só o superadmin lê e grava');
            $t->unsignedBigInteger('equipe_id')->nullable()->index('fdev_pessoa_equipe_idx');
        });
        $this->criar('forja_dev_ausencias', function (Blueprint $t) {
            $t->unsignedInteger('user_id')->index('fdev_ausencia_user_idx');
            $t->date('de');
            $t->date('ate');
        });
        $this->criar('forja_dev_equipes', function (Blueprint $t) {
            $t->string('nome', 60)->unique('fdev_equipe_nome_uq');
            $t->json('projetos')->nullable()->comment('Chaves de mcp_jira_projects');
        });

        $this->criar('forja_dev_versoes', function (Blueprint $t) {
            $t->string('produto', 40);
            $t->string('numero', 40);
            $t->string('tipo', 10)->default('normal')->comment('normal|urgente');
            $t->string('situacao', 12)->default('planejada')->comment('planejada|publicada|desfeita');
            $t->date('planejada_para')->nullable();
            $t->dateTime('publicada_em')->nullable();
            $t->unsignedInteger('publicada_por')->nullable()->comment('Nulo quando se registrou sozinha');
            $t->string('commit_sha', 40)->nullable();
            $t->json('conferencia')->nullable();
            $t->json('empresas')->nullable()->comment('Nulo = todas; lista = liberada só para estas');
            $t->dateTime('desfeita_em')->nullable();
            $t->string('desfeita_motivo', 500)->nullable();
            $t->dateTime('normalizada_em')->nullable();
            $t->unsignedBigInteger('corrige_id')->nullable()->comment('Versão que a correção urgente conserta');
            $t->unique(['produto', 'numero'], 'fdev_versao_uq');
            $t->index(['produto', 'publicada_em'], 'fdev_versao_pub_idx');
        });
        $this->criar('forja_dev_versao_tarefas', function (Blueprint $t) {
            $t->unsignedBigInteger('versao_id');
            $t->string('task_id', 40)->index('fdev_versao_task_idx');
            $t->unique(['versao_id', 'task_id'], 'fdev_versao_task_uq');
        });
        $this->criar('forja_dev_versao_empresas', function (Blueprint $t) {
            $t->unsignedInteger('business_id');
            $t->string('produto', 40);
            $t->string('numero', 40);
            $t->dateTime('visto_em');
            $t->unique(['business_id', 'produto'], 'fdev_versao_emp_uq');
        });
        $this->criar('forja_dev_dias_fechados', function (Blueprint $t) {
            $t->date('de');
            $t->date('ate');
            $t->string('motivo', 120);
        });

        $this->criar('forja_dev_novidades', function (Blueprint $t) {
            $t->string('tipo', 12)->default('novidade')->comment('novidade|manutencao|problema');
            $t->string('titulo', 160);
            $t->text('texto');
            $t->json('modulos')->nullable()->comment('Nulo = todos os que usam o sistema');
            $t->json('empresas')->nullable()->comment('Nulo = todas');
            $t->string('situacao', 12)->default('rascunho')->comment('rascunho|publicada|retirada');
            $t->unsignedBigInteger('versao_id')->nullable()->index('fdev_nov_versao_idx');
            $t->dateTime('inicio')->nullable();
            $t->dateTime('fim')->nullable();
            $t->unsignedInteger('autor_id')->nullable();
            $t->unsignedInteger('publicada_por')->nullable();
            $t->dateTime('publicada_em')->nullable();
            $t->dateTime('resolvida_em')->nullable();
            $t->index(['situacao', 'publicada_em'], 'fdev_nov_sit_idx');
        });
        $this->criar('forja_dev_novidade_atualizacoes', function (Blueprint $t) {
            $t->unsignedBigInteger('novidade_id')->index('fdev_nov_atu_idx');
            $t->string('texto', 500);
            $t->unsignedInteger('user_id')->nullable();
        });
        $this->criar('forja_dev_novidade_leituras', function (Blueprint $t) {
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('novidade_id');
            $t->unsignedInteger('user_id');
            $t->unique(['novidade_id', 'user_id'], 'fdev_nov_lei_uq');
            $t->index(['novidade_id', 'business_id'], 'fdev_nov_lei_emp_idx');
        });

        $this->criar('forja_dev_horas', function (Blueprint $t) {
            $t->unsignedInteger('business_id')->comment('O cliente do trabalho; trabalho interno = a própria empresa de software');
            $t->string('task_id', 40)->nullable()->index('fdev_horas_task_idx');
            $t->unsignedInteger('user_id');
            $t->date('dia');
            $t->unsignedSmallInteger('minutos');
            $t->boolean('cobra')->default(true);
            $t->string('nota', 200)->nullable();
            $t->string('situacao', 10)->default('lancada')->comment('lancada|aprovada|devolvida');
            $t->unsignedInteger('decidida_por')->nullable();
            $t->string('devolvida_motivo', 200)->nullable();
            $t->index(['dia', 'business_id'], 'fdev_horas_dia_idx');
            $t->index(['user_id', 'dia'], 'fdev_horas_user_idx');
        });
        $this->criar('forja_dev_meses', function (Blueprint $t) {
            $t->char('mes', 7)->index('fdev_meses_mes_idx')->comment('AAAA-MM; cada linha é um ato, vale o último');
            $t->string('acao', 10)->comment('fechado|reaberto');
            $t->unsignedInteger('user_id');
            $t->string('motivo', 200)->nullable();
        });
        $this->criar('forja_dev_contratos', function (Blueprint $t) {
            $t->unsignedInteger('business_id')->unique('fdev_contrato_emp_uq');
            $t->decimal('valor_mes', 12, 2)->nullable()->comment('Só o superadmin lê e grava');
            $t->unsignedInteger('minutos_mes')->nullable()->comment('Horas incluídas por mês');
            $t->json('prazos')->nullable()->comment('Horas úteis para resolver, por gravidade');
        });

        $this->criar('forja_dev_defeitos', function (Blueprint $t) {
            $t->char('assinatura', 40)->unique('fdev_defeito_uq')->comment('Erro e lugar, iguais em todas as empresas');
            $t->string('task_id', 40)->index('fdev_defeito_task_idx');
            $t->unsignedTinyInteger('gravidade')->default(2);
            $t->dateTime('prazo_em')->nullable();
            $t->dateTime('avisado_em')->nullable()->comment('Aviso de prazo estourado, uma vez só');
            $t->unsignedBigInteger('versao_id')->nullable()->comment('A versão que trouxe o defeito');
            $t->text('o_que_houve')->nullable();
            $t->text('o_que_evita')->nullable();
            $t->dateTime('resolvido_em')->nullable();
            $t->dateTime('voltou_em')->nullable();
        });
        $this->criar('forja_dev_avaliacoes', function (Blueprint $t) {
            $t->unsignedInteger('business_id');
            $t->string('task_id', 40)->index('fdev_aval_task_idx');
            $t->unsignedInteger('user_id');
            $t->unsignedTinyInteger('nota');
            $t->string('texto', 300)->nullable();
            $t->unique(['task_id', 'user_id'], 'fdev_aval_uq');
        });
        $this->criar('forja_dev_apoios', function (Blueprint $t) {
            $t->unsignedInteger('business_id');
            $t->string('task_id', 40);
            $t->unsignedInteger('user_id');
            $t->unique(['task_id', 'user_id'], 'fdev_apoio_uq');
        });
        $this->criar('forja_dev_regras', function (Blueprint $t) {
            $t->string('nome', 120);
            $t->json('quando');
            $t->json('entao');
            $t->boolean('ligada')->default(false);
            $t->unsignedInteger('user_id')->nullable();
        });

        // O projeto das tarefas internas criadas pela tela. `insertOrIgnore`: rodar de novo não zera o número.
        if (Schema::hasTable('mcp_jira_projects')) {
            DB::table('mcp_jira_projects')->insertOrIgnore([
                'key' => 'DEV', 'name' => 'Desenvolvimento', 'description' => 'Tarefas internas criadas pela Equipe.',
                'color' => 'indigo', 'icon' => 'wrench', 'status' => 'active', 'settings' => json_encode([]),
                'default_workflow_id' => Schema::hasTable('mcp_workflows')
                    ? DB::table('mcp_workflows')->whereNull('project_id')->where('is_default', true)->value('id') : null,
                'custom_field_schema' => json_encode([]), 'next_task_number' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABELAS) as $tabela) {
            Schema::dropIfExists($tabela);
        }
        $id = Schema::hasTable('mcp_jira_projects') ? DB::table('mcp_jira_projects')->where('key', 'DEV')->value('id') : null;
        if ($id && ! DB::table('mcp_tasks')->where('project_id', $id)->exists()) {
            DB::table('mcp_jira_projects')->where('id', $id)->delete();
        }
    }

    private function criar(string $tabela, Closure $colunas): void
    {
        if (Schema::hasTable($tabela)) {
            return;
        }
        Schema::create($tabela, function (Blueprint $t) use ($colunas): void {
            $t->bigIncrements('id');
            $colunas($t);
            $t->timestamps();
        });
    }
};
