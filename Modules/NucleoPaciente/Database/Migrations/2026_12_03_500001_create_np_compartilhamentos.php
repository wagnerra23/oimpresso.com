<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compartilhamento autorizado pelo paciente com o profissional que ele indicou (PR C4 · ADR 0474).
 * As três tabelas moram na empresa de ORIGEM (a do paciente: a associação) — é lá que mora a ordem
 * do titular. A clínica (destino) nunca grava aqui; quem grava é o NucleoPaciente, porta única.
 *
 *  - np_convites_profissional → o link que o paciente manda ao profissional: só o hash do token,
 *    uso único, validade, contato só mascarado (o número/e-mail inteiro só passa pelo envio);
 *  - np_compartilhamentos     → a autorização, profissional por profissional, com as 4 permissões
 *    (ver documentos, ver etapas do laudo, ver evolução da equipe, escrever no plano). Mudar uma
 *    permissão vale na próxima leitura; revogar preenche `revogado_em` e não volta;
 *  - np_contribuicoes         → o que a clínica escreveu no plano do paciente (só o fato: data,
 *    profissão, título). Texto clínico nunca: a evolução fica no prontuário da clínica. Só inclusão.
 *
 * Toda tabela tem business_id com FK (ADR 0093). Sem dado real: tabelas novas e vazias.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('np_convites_profissional')) {
            Schema::create('np_convites_profissional', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->comment('empresa do paciente (origem)');
                $t->unsignedInteger('contact_id')->comment('o paciente, na empresa de origem');
                $t->char('token_hash', 64)->unique()->comment('sha256 do token; o token puro nunca é gravado');
                $t->string('canal', 10)->comment('whatsapp | email');
                $t->string('contato_mascara', 60)->comment('para o paciente reconhecer; o contato inteiro não fica');
                $t->string('nome_profissional', 120);
                $t->string('nome_paciente', 120)->comment('o nome que o próprio paciente manda junto, para a clínica abrir a ficha dele');
                $t->json('permissoes')->comment('as 4 permissões que o paciente marcou no convite');
                $t->timestamp('expira_em');
                $t->timestamp('usado_em')->nullable();
                $t->timestamp('revogado_em')->nullable();
                $t->unsignedBigInteger('compartilhamento_id')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'contact_id'], 'np_convprof_biz_contato_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }

        if (! Schema::hasTable('np_compartilhamentos')) {
            Schema::create('np_compartilhamentos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->comment('empresa do paciente (origem)');
                $t->unsignedInteger('contact_id')->comment('o paciente, na empresa de origem');
                $t->unsignedBigInteger('convite_id')->nullable();
                $t->unsignedInteger('destino_business_id')->comment('a clínica do profissional');
                $t->unsignedInteger('destino_user_id')->comment('o profissional, na clínica');
                $t->unsignedInteger('destino_contact_id')->comment('o paciente, na clínica');
                $t->boolean('ver_documentos')->default(false);
                $t->boolean('ver_etapas')->default(false);
                $t->boolean('ver_evolucao')->default(false);
                $t->boolean('escrever_plano')->default(false);
                $t->timestamp('aceito_em');
                $t->timestamp('revogado_em')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'contact_id'], 'np_comp_biz_contato_idx');
                $t->index(['destino_business_id', 'destino_user_id'], 'np_comp_destino_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('destino_business_id')->references('id')->on('business');
                $t->foreign('destino_user_id')->references('id')->on('users');
                $t->foreign('convite_id')->references('id')->on('np_convites_profissional');
            });
        }

        if (! Schema::hasTable('np_contribuicoes')) {
            Schema::create('np_contribuicoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->comment('empresa do paciente (origem)');
                $t->unsignedBigInteger('compartilhamento_id');
                $t->unsignedInteger('contact_id');
                $t->string('tipo', 20)->comment('atendimento');
                $t->string('profissao', 30);
                $t->string('titulo', 120)->comment('o fato, sem texto clínico');
                $t->date('ocorrido_em');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'contact_id', 'ocorrido_em'], 'np_contrib_biz_contato_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('compartilhamento_id')->references('id')->on('np_compartilhamentos');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['UPDATE', 'DELETE'] as $op) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_np_contribuicoes_no_{$op}");
                DB::unprepared("CREATE TRIGGER trg_np_contribuicoes_no_{$op} BEFORE {$op} ON np_contribuicoes FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'np_contribuicoes so aceita inclusao (ADR 0474).'");
            }
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_compartilhamentos_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_np_compartilhamentos_no_DELETE BEFORE DELETE ON np_compartilhamentos FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'np_compartilhamentos nao se apaga: revogue (ADR 0474).'");
            DB::unprepared('DROP TRIGGER IF EXISTS trg_np_compartilhamentos_guarda_UPDATE');
            DB::unprepared("CREATE TRIGGER trg_np_compartilhamentos_guarda_UPDATE BEFORE UPDATE ON np_compartilhamentos FOR EACH ROW
                BEGIN
                    IF NOT (NEW.business_id <=> OLD.business_id) OR NOT (NEW.contact_id <=> OLD.contact_id)
                        OR NOT (NEW.destino_business_id <=> OLD.destino_business_id) OR NOT (NEW.destino_user_id <=> OLD.destino_user_id)
                        OR (OLD.revogado_em IS NOT NULL) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'np_compartilhamentos: destino fixo e revogado nao volta (ADR 0474).';
                    END IF;
                END");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['trg_np_contribuicoes_no_UPDATE', 'trg_np_contribuicoes_no_DELETE', 'trg_np_compartilhamentos_no_DELETE', 'trg_np_compartilhamentos_guarda_UPDATE'] as $trg) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$trg}");
            }
        }
        Schema::dropIfExists('np_contribuicoes');
        Schema::dropIfExists('np_compartilhamentos');
        Schema::dropIfExists('np_convites_profissional');
    }
};