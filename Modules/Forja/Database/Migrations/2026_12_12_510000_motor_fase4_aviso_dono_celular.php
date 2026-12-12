<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — fase 4: aviso ao dono no celular ("você tem N cobranças para aprovar hoje").
 *
 * Uma linha por empresa, dono e dia: é o que garante no máximo um aviso por dia por dono, mesmo
 * com o comando rodando de hora em hora. Guarda só o resumo do que foi avisado (quantas, total,
 * resultado do canal), nunca o link: o link é uma credencial de 12 h e não fica em banco.
 *
 * Tabela POR EMPRESA desde o nascimento (`business_id` indexado; quem lê e grava filtra a empresa
 * em toda consulta). Sem FK física para `business`/`users`, como as outras do motor (lane sqlite).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_motor_avisos_dono')) {
            return;
        }

        Schema::create('forja_motor_avisos_dono', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('user_id');          // users.id do dono avisado
            $t->date('data');                        // dia do aviso em America/Sao_Paulo
            $t->unsignedSmallInteger('quantidade');  // cartões pendentes no momento do aviso
            $t->decimal('total', 14, 2)->default(0); // soma em jogo das cobranças pendentes
            $t->string('resultado', 40);             // enviado | so_log | sem_canal | ...
            $t->timestamps();

            $t->unique(['business_id', 'user_id', 'data'], 'fmad_biz_user_data_uq');
            $t->index('business_id', 'fmad_biz_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_avisos_dono');
    }
};
