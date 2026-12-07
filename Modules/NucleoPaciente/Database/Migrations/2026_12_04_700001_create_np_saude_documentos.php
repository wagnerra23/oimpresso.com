<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documentos de saúde que a PRÓPRIA pessoa guarda pelo app do paciente (US-ASSOC-041 e 042 · ADR 0487).
 *
 * É da pessoa, no núcleo: a associação e a clínica não leem esta tabela (nenhuma tela de gestão a usa).
 * O arquivo mora no Modules/Arquivos (ADR 0123), ligado a esta linha. Nada se apaga: foto nova de um
 * documento que já existe é uma linha NOVA que aponta a anterior (`anterior_id`); a anterior continua.
 * O resultado de exame é o que a pessoa digitou (`exame_*`), sem faixa de referência nem interpretação.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('np_saude_documentos')) {
            return;
        }

        Schema::create('np_saude_documentos', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('paciente_id');
            $t->string('tipo', 20)->comment('exame | receita | laudo | atestado | cipf | outro');
            $t->unsignedBigInteger('anterior_id')->nullable()->comment('foto anterior do mesmo documento; ela continua guardada');
            $t->string('exame_nome', 120)->nullable()->comment('digitado pela pessoa');
            $t->string('exame_valor', 40)->nullable()->comment('digitado pela pessoa, sem faixa de referência');
            $t->string('exame_unidade', 20)->nullable();
            $t->timestamp('exame_digitado_em')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'paciente_id'], 'np_saude_docs_biz_pac_idx');
            $t->foreign('business_id', 'np_saude_docs_business_fk')->references('id')->on('business');
            $t->foreign('paciente_id', 'np_saude_docs_paciente_fk')->references('id')->on('np_pacientes');
            $t->foreign('anterior_id', 'np_saude_docs_anterior_fk')->references('id')->on('np_saude_documentos');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('np_saude_documentos');
    }
};
