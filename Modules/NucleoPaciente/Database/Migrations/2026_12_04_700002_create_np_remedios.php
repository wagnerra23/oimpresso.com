<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Meus remédios" da própria pessoa, no app do paciente (US-ASSOC-041 · ADR 0487 item 1).
 *
 * É só a lista, para levar ao médico: o app não confere dose, interação nem contraindicação. Fica no
 * núcleo, separada da lista da clínica (`fisio_patient_medications`, que o profissional digita e a ficha
 * mostra): a associação não vê esta. `origem` = `digitado` (a pessoa escreveu) ou `receita` (lido da foto
 * e conferido item a item por ela, com a foto em `documento_id`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('np_remedios')) {
            return;
        }

        Schema::create('np_remedios', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('paciente_id');
            $t->string('nome', 120);
            $t->string('como_toma', 160)->nullable()->comment('como a pessoa escreveu (dose e horário)');
            $t->string('origem', 12)->default('digitado')->comment('digitado | receita');
            $t->unsignedBigInteger('documento_id')->nullable()->comment('foto da receita, quando lido da foto');
            $t->timestamps();
            $t->index(['business_id', 'paciente_id'], 'np_remedios_biz_pac_idx');
            $t->foreign('business_id', 'np_remedios_business_fk')->references('id')->on('business');
            $t->foreign('paciente_id', 'np_remedios_paciente_fk')->references('id')->on('np_pacientes');
            $t->foreign('documento_id', 'np_remedios_documento_fk')->references('id')->on('np_saude_documentos');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('np_remedios');
    }
};
