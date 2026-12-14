<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Onda C · o gerente lê o e-mail e a agenda do dono (US-FORJA-018, UC-MOTOR-270 a 279).
 *
 * - `forja_motor_contas_email`: a conexão do DONO com o Google (Gmail e Agenda) ou a Microsoft
 *   (Outlook e calendário), só leitura. Uma por empresa, dono e provedor. Tokens guardados
 *   criptografados pelo model (cast `encrypted`): por isso `text`. Desconectar apaga a linha.
 * - `forja_motor_emails`: o MÍNIMO de cada e-mail para o sinal "cliente sem resposta": remetente,
 *   assunto, data, id da mensagem, conversa e se teve resposta. Nunca o corpo. Some depois de
 *   `projectmgmt.motor.email_dias_guardar` (padrão 14) dias.
 * - `forja_motor_compromissos`: compromissos de hoje e amanhã da agenda do dono (título e horário),
 *   para o resumo da manhã e o aviso de compromisso próximo.
 *
 * Tier 0 (ADR 0093): `business_id` em toda tabela e em toda chave.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('forja_motor_contas_email')) {
            Schema::create('forja_motor_contas_email', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->unsignedInteger('user_id');                       // o dono que conectou
                $t->string('provedor', 12);                           // google | microsoft
                $t->string('conta', 190)->nullable();                 // e-mail da conta conectada
                $t->text('access_token')->nullable();                 // criptografado (cast encrypted)
                $t->text('refresh_token')->nullable();                // criptografado (cast encrypted)
                $t->timestamp('token_expira_em')->nullable();
                $t->string('escopos', 500)->nullable();               // o que o provedor concedeu
                $t->string('estado', 16)->default('ativa');           // ativa | reconectar
                $t->json('cursores')->nullable();                     // historyId, deltaLink, janela da agenda
                $t->boolean('aviso_compromisso')->default(false);     // aviso de compromisso próximo: desligado
                $t->timestamp('conectada_em')->nullable();
                $t->timestamp('ultima_leitura_em')->nullable();
                $t->string('ultimo_erro', 120)->nullable();
                $t->timestamp('reconectar_avisado_em')->nullable();   // aviso de reconectar: uma vez
                $t->timestamps();
                $t->unique(['business_id', 'user_id', 'provedor'], 'fmce_biz_user_prov_uq');
            });
        }

        if (! Schema::hasTable('forja_motor_emails')) {
            Schema::create('forja_motor_emails', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('conta_id');
                $t->string('mensagem_id', 255);                       // id da mensagem no provedor
                $t->char('mensagem_hash', 40);                        // sha1 do id: chave única curta
                $t->char('conversa', 40);                             // sha1 da conversa (threadId / conversationId)
                $t->string('direcao', 8);                             // entrada | saida
                $t->string('remetente', 190)->nullable();             // e-mail de quem mandou (entrada)
                $t->string('remetente_nome', 120)->nullable();
                $t->string('assunto', 200)->nullable();               // só na entrada; dado de fora
                $t->timestamp('data');
                $t->timestamp('respondido_em')->nullable();           // a primeira resposta do dono na conversa
                $t->timestamps();
                $t->unique(['business_id', 'conta_id', 'mensagem_hash'], 'fme_biz_conta_msg_uq');
                $t->index(['business_id', 'conta_id', 'conversa'], 'fme_biz_conta_conv_idx');
            });
        }

        if (! Schema::hasTable('forja_motor_compromissos')) {
            Schema::create('forja_motor_compromissos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('conta_id');
                $t->char('evento_hash', 40);                          // sha1 do id do evento no provedor
                $t->string('titulo', 200)->nullable();                // dado de fora
                $t->timestamp('inicio');
                $t->timestamp('fim')->nullable();
                $t->boolean('dia_inteiro')->default(false);
                $t->timestamp('avisado_em')->nullable();              // aviso de compromisso próximo já saiu
                $t->timestamps();
                $t->unique(['business_id', 'conta_id', 'evento_hash'], 'fmco_biz_conta_ev_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_compromissos');
        Schema::dropIfExists('forja_motor_emails');
        Schema::dropIfExists('forja_motor_contas_email');
    }
};
