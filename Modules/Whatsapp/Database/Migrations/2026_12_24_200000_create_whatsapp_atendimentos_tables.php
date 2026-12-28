<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O registro de cada atendimento e o que gira em volta dele (US-WA-335). Só tabelas novas: nada do
 * que já está gravado muda. Uma conversa tem vários atendimentos: cada vez que o cliente volta.
 *
 * Multi-tenant (ADR 0093): `business_id` em todas, sempre no começo do índice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->criar('whatsapp_atendimentos', function (Blueprint $t) {
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('conversation_id');
            $t->unsignedBigInteger('channel_id')->nullable();
            $t->unsignedInteger('contact_id')->nullable();
            $t->string('fila', 40)->nullable();
            $t->unsignedInteger('responsavel_id')->nullable();
            $t->unsignedTinyInteger('nivel')->default(1);
            $t->dateTime('aberto_em');
            $t->dateTime('primeira_resposta_em')->nullable();
            $t->unsignedInteger('primeira_resposta_por')->nullable();
            $t->dateTime('esperando_cliente_desde')->nullable();
            $t->unsignedInteger('segundos_esperando_cliente')->default(0);
            // Prazo da resposta que a equipe deve agora; nulo = nada pendente.
            $t->dateTime('responder_ate')->nullable();
            $t->unsignedInteger('prazo_minutos')->nullable();
            $t->dateTime('avisado_em')->nullable();
            $t->dateTime('estourou_em')->nullable();
            $t->boolean('cumpriu_prazo')->nullable();
            $t->dateTime('aviso_de_parada_em')->nullable();
            $t->dateTime('resolvido_em')->nullable();
            $t->unsignedInteger('resolvido_por')->nullable();
            $t->string('assunto', 80)->nullable();
            $t->text('solucao')->nullable();
            $t->json('respostas_do_formulario')->nullable();
            $t->unsignedBigInteger('chamado_id')->nullable();
            $t->index(['business_id', 'conversation_id', 'resolvido_em'], 'wa_atd_conversa');
            $t->index(['business_id', 'aberto_em'], 'wa_atd_aberto');
            $t->index(['business_id', 'resolvido_em'], 'wa_atd_resolvido');
            $t->index(['responder_ate', 'estourou_em'], 'wa_atd_prazo');
        });

        $this->criar('whatsapp_avisos', function (Blueprint $t) {
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('user_id');
            $t->string('tipo', 30);
            $t->unsignedBigInteger('conversation_id')->nullable();
            $t->string('texto', 240);
            $t->dateTime('lido_em')->nullable();
            $t->index(['business_id', 'user_id', 'lido_em'], 'wa_avisos_pessoa');
        });

        $this->criar('whatsapp_presencas', function (Blueprint $t) {
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('user_id');
            $t->boolean('ausente')->default(false);
            $t->string('motivo', 80)->nullable();
            $t->dateTime('visto_em')->nullable();
            $t->unique(['business_id', 'user_id'], 'wa_presencas_pessoa');
        });

        $this->criar('whatsapp_mensagens_agendadas', function (Blueprint $t) {
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('conversation_id');
            $t->unsignedInteger('user_id');
            $t->text('texto');
            $t->dateTime('enviar_em');
            $t->string('situacao', 20)->default('agendada'); // agendada | enviada | falhou | cancelada
            $t->unsignedBigInteger('message_id')->nullable();
            $t->string('erro', 240)->nullable();
            $t->index(['situacao', 'enviar_em'], 'wa_agendadas_hora');
            $t->index(['business_id', 'conversation_id'], 'wa_agendadas_conversa');
        });

        $this->criar('whatsapp_dados_do_cliente', function (Blueprint $t) {
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('contact_id');
            $t->string('tipo', 20); // telefone | acesso_remoto
            $t->string('rotulo', 60)->nullable();
            $t->string('valor', 120);
            $t->unsignedInteger('criado_por')->nullable();
            $t->unique(['business_id', 'tipo', 'valor', 'contact_id'], 'wa_dados_cliente_uq');
            $t->index(['business_id', 'contact_id'], 'wa_dados_cliente');
        });

        $this->criar('whatsapp_revisoes', function (Blueprint $t) {
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('atendimento_id');
            $t->unsignedInteger('revisor_id');
            $t->unsignedTinyInteger('nota');
            $t->string('comentario', 500)->nullable();
            $t->unique(['business_id', 'atendimento_id'], 'wa_revisoes_uq');
        });

        $this->criar('whatsapp_contratos_de_suporte', function (Blueprint $t) {
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('contact_id');
            $t->string('nome', 80);
            $t->unsignedInteger('minutos_por_mes')->nullable(); // nulo = sem franquia de horas
            $t->unsignedInteger('prazo_minutos')->nullable();   // nulo = vale o prazo da fila
            $t->date('inicio');
            $t->date('fim')->nullable();
            $t->boolean('ativo')->default(true);
            $t->index(['business_id', 'contact_id', 'ativo'], 'wa_contratos_cliente');
        });

        $this->criar('whatsapp_apontamentos', function (Blueprint $t) {
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('atendimento_id');
            $t->unsignedInteger('contact_id')->nullable();
            $t->unsignedInteger('user_id');
            $t->date('dia');
            $t->unsignedInteger('minutos');
            $t->boolean('a_parte')->default(false); // fora do contrato: cobra-se separado
            $t->string('descricao', 240)->nullable();
            $t->index(['business_id', 'contact_id', 'dia'], 'wa_apontamentos_cliente');
        });

        // Horário, plantão, limite, supervisor e conhecimento da fila. Opcional: nasce vazia.
        if (Schema::hasTable('whatsapp_queues') && ! Schema::hasColumn('whatsapp_queues', 'regras')) {
            Schema::table('whatsapp_queues', fn (Blueprint $t) => $t->json('regras')->nullable()->after('members'));
        }
    }

    private function criar(string $tabela, callable $colunas): void
    {
        if (Schema::hasTable($tabela)) {
            return;
        }
        Schema::create($tabela, function (Blueprint $t) use ($colunas) {
            $t->bigIncrements('id');
            $colunas($t);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['whatsapp_apontamentos', 'whatsapp_contratos_de_suporte', 'whatsapp_revisoes', 'whatsapp_dados_do_cliente',
            'whatsapp_mensagens_agendadas', 'whatsapp_presencas', 'whatsapp_avisos', 'whatsapp_atendimentos'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasColumn('whatsapp_queues', 'regras')) {
            Schema::table('whatsapp_queues', fn (Blueprint $t) => $t->dropColumn('regras'));
        }
    }
};
