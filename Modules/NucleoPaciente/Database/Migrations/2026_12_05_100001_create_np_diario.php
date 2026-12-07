<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Diário do dia da PESSOA no núcleo (US-ASSOC-039 · ADR 0488 · ADR 0457 camada 2): a dor de 0 a 10, o dia de
 * crise e as respostas opcionais (lista fechada da config). Um registro por paciente e dia (UNIQUE): mandar
 * de novo no mesmo dia troca o registro.
 *
 * Por que aqui e não em `fisio_checkins`: o check-in da Fisio exige ficha da Fisio (FK `fisio_patients`),
 * programa ativo e grava no prontuário e no jogo. O diário do associado vale para quem não tem clínica
 * nenhuma; por isso fica com o dono do paciente (`np_pacientes`). A associação nunca lê esta tabela.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('np_diario')) {
            Schema::create('np_diario', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('paciente_id');
                $t->date('data');
                $t->unsignedTinyInteger('dor')->nullable()->comment('0..10; nula só em dia de crise marcado sem a dor');
                $t->boolean('crise')->default(false);
                $t->json('respostas')->nullable()->comment('perguntas opcionais: chave => opção da lista fechada');
                $t->string('client_key', 64)->nullable()->comment('chave do último envio aplicado (reenvio não duplica)');
                $t->timestamps();
                $t->unique(['paciente_id', 'data'], 'np_diario_pac_data_uq');
                $t->index(['business_id', 'data'], 'np_diario_biz_data_idx');
                $t->foreign('business_id', 'np_diario_business_fk')->references('id')->on('business');
                $t->foreign('paciente_id', 'np_diario_paciente_fk')->references('id')->on('np_pacientes');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('np_diario');
    }
};
