<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — fase 4: conferência das cobranças antes de cobrar. ADR 0496 + ADR 0497 item 2.
 *
 * O motor lista os títulos a receber em aberto que parecem errados (`ConferenciaDeCobrancas`)
 * e não cobra nenhum deles. Quando o dono confere e diz "está certo", grava aqui o par
 * título + motivo: aquele título deixa de ser suspeito por aquele motivo (os outros seguem).
 *
 * Por empresa desde o nascimento (`business_id` indexado; quem lê e grava filtra a empresa
 * em toda consulta). `titulo_id` aponta para `fin_titulos.id` sem FK (o Financeiro é outro
 * módulo e pode não estar instalado). Um par título + motivo só uma vez por empresa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_motor_conferencias')) {
            return;
        }

        Schema::create('forja_motor_conferencias', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('titulo_id');      // fin_titulos.id (FK lógica, mesma empresa)
            $t->string('motivo', 40);              // ConferenciaDeCobrancas::MOTIVOS
            $t->unsignedInteger('conferido_por');  // users.id de quem disse "está certo"
            $t->string('nota', 500)->nullable();
            $t->timestamps();

            $t->unique(['business_id', 'titulo_id', 'motivo'], 'fmcf_biz_titulo_motivo_uq');
            $t->index('business_id', 'fmcf_biz_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_conferencias');
    }
};
