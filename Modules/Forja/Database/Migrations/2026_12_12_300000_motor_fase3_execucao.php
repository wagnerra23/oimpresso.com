<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — fase 3 (ações executáveis, envio DESLIGADO). ADR 0496 + ADR 0497 (proposta).
 *
 * - `forja_motor_tarefas.preparado`: a mensagem/rascunho exato que SAIRIA (texto, destinatário,
 *   canal, campos do banco e o hash do que foi mostrado). Montado por regra.
 * - `forja_motor_tarefas.executada_em`: quando o executor fechou a tarefa (enviada, preparada sem
 *   envio, rascunho criado, bloqueada). Preenchida = nunca roda de novo (idempotência).
 * - `forja_motor_tarefas.execucao`: o resultado curto (status, motivo, canal, classificação da
 *   resposta do cliente). Nunca copia mais de 200 caracteres da mensagem do cliente.
 * - `forja_motor_politicas.envio_cliente`: chave POR EMPRESA do envio ao cliente final,
 *   desligada por padrão (a fase 1 já criou; aqui só garante em base antiga).
 *
 * Sem tabela nova: as duas já nascem com `business_id` e escopo global.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_motor_tarefas')) {
            Schema::table('forja_motor_tarefas', function (Blueprint $t) {
                if (! Schema::hasColumn('forja_motor_tarefas', 'preparado')) {
                    $t->json('preparado')->nullable();
                }
                if (! Schema::hasColumn('forja_motor_tarefas', 'executada_em')) {
                    $t->timestamp('executada_em')->nullable();
                }
                if (! Schema::hasColumn('forja_motor_tarefas', 'execucao')) {
                    $t->json('execucao')->nullable();
                }
            });
            Schema::table('forja_motor_tarefas', function (Blueprint $t) {
                // O executor busca "aprovadas e ainda não executadas" por empresa; o leitor busca
                // "executadas nos últimos 14 dias" por empresa.
                $t->index(['business_id', 'executada_em'], 'fmt_biz_executada_idx');
            });
        }

        if (Schema::hasTable('forja_motor_politicas') && ! Schema::hasColumn('forja_motor_politicas', 'envio_cliente')) {
            Schema::table('forja_motor_politicas', function (Blueprint $t) {
                $t->boolean('envio_cliente')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('forja_motor_tarefas')) {
            Schema::table('forja_motor_tarefas', function (Blueprint $t) {
                $t->dropIndex('fmt_biz_executada_idx');
            });
            Schema::table('forja_motor_tarefas', function (Blueprint $t) {
                foreach (['preparado', 'executada_em', 'execucao'] as $c) {
                    if (Schema::hasColumn('forja_motor_tarefas', $c)) {
                        $t->dropColumn($c);
                    }
                }
            });
        }
        // `envio_cliente` é da fase 1: não se derruba aqui.
    }
};
