<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — avisos ao dono no WhatsApp dele (US-FORJA-014).
 *
 * - `forja_motor_avisos_dono` passa a guardar mais de um aviso por dia: `tipo` (`resumo` da manhã,
 *   `checkin` de 3 em 3 horas, `resposta` quando o dono escreve) e `janela` (o início do bloco de
 *   3 horas do check-in, "09:00"; vazio no resumo). A chave única vira empresa + dono + dia + tipo +
 *   janela: um resumo por dia e um check-in por bloco, mesmo com o comando rodando de 15 em 15 min.
 *   As linhas que já existem são do aviso diário antigo e ficam como `resumo`.
 * - `forja_motor_tarefas.avisada_dono_em`: quando o cartão urgente foi mandado ao dono no WhatsApp.
 *   É o que impede repetir o mesmo cartão em outro check-in.
 *
 * Nunca guarda o link (credencial de 12 h). Tier 0 (ADR 0093): `business_id` em toda chave.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_motor_avisos_dono') && ! Schema::hasColumn('forja_motor_avisos_dono', 'tipo')) {
            Schema::table('forja_motor_avisos_dono', function (Blueprint $t) {
                $t->string('tipo', 12)->default('resumo');   // resumo | checkin | resposta
                $t->string('janela', 5)->default('');        // "09:00" no check-in; vazio no resumo
                $t->json('tarefas')->nullable();             // ids dos cartões mandados neste aviso
            });
            Schema::table('forja_motor_avisos_dono', function (Blueprint $t) {
                $t->dropUnique('fmad_biz_user_data_uq');
                $t->unique(['business_id', 'user_id', 'data', 'tipo', 'janela'], 'fmad_biz_user_data_tipo_uq');
            });
        }

        if (Schema::hasTable('forja_motor_tarefas') && ! Schema::hasColumn('forja_motor_tarefas', 'avisada_dono_em')) {
            Schema::table('forja_motor_tarefas', function (Blueprint $t) {
                $t->timestamp('avisada_dono_em')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('forja_motor_tarefas') && Schema::hasColumn('forja_motor_tarefas', 'avisada_dono_em')) {
            Schema::table('forja_motor_tarefas', function (Blueprint $t) {
                $t->dropColumn('avisada_dono_em');
            });
        }
        if (Schema::hasTable('forja_motor_avisos_dono') && Schema::hasColumn('forja_motor_avisos_dono', 'tipo')) {
            // A chave antiga é uma linha por dia: os check-ins e respostas saem antes de ela voltar.
            DB::table('forja_motor_avisos_dono')->where('tipo', '!=', 'resumo')->delete();
            Schema::table('forja_motor_avisos_dono', function (Blueprint $t) {
                $t->dropUnique('fmad_biz_user_data_tipo_uq');
            });
            Schema::table('forja_motor_avisos_dono', function (Blueprint $t) {
                $t->dropColumn(['tipo', 'janela', 'tarefas']);
            });
            Schema::table('forja_motor_avisos_dono', function (Blueprint $t) {
                $t->unique(['business_id', 'user_id', 'data'], 'fmad_biz_user_data_uq');
            });
        }
    }
};
