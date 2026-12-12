<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — fase 2 (cinco objetivos e resumo da manhã). ADR 0496.
 *
 * - `forja_motor_politicas`: quais objetivos estão ligados por empresa e a hora do resumo.
 * - `forja_motor_resumos`: o resumo da manhã de cada empresa (um por dia), com as
 *   3 decisões do topo. Por empresa desde o nascimento (`business_id` + escopo global).
 *   O texto é montado por regra; a IA só reescreve se ligada, e nunca muda número.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_motor_politicas')) {
            Schema::table('forja_motor_politicas', function (Blueprint $t) {
                if (! Schema::hasColumn('forja_motor_politicas', 'objetivos')) {
                    $t->json('objetivos')->nullable(); // null = todos os objetivos
                }
                if (! Schema::hasColumn('forja_motor_politicas', 'hora_resumo')) {
                    $t->string('hora_resumo', 5)->default('06:00');
                }
            });
        }

        if (! Schema::hasTable('forja_motor_resumos')) {
            Schema::create('forja_motor_resumos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->date('data');
                $t->text('texto');
                $t->json('tarefas');                     // ids e números das decisões do topo
                $t->json('numeros')->nullable();         // sinais da empresa usados no texto
                $t->string('redigido_por', 10)->default('regra'); // regra | ia
                $t->timestamp('notificado_em')->nullable(); // aviso no sino do dono (dentro do sistema)
                $t->timestamp('lido_em')->nullable();
                $t->timestamps();

                $t->unique(['business_id', 'data'], 'fmrs_biz_data_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_resumos');
        if (Schema::hasTable('forja_motor_politicas')) {
            Schema::table('forja_motor_politicas', function (Blueprint $t) {
                foreach (['objetivos', 'hora_resumo'] as $c) {
                    if (Schema::hasColumn('forja_motor_politicas', $c)) {
                        $t->dropColumn($c);
                    }
                }
            });
        }
    }
};
