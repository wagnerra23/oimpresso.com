<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lembretes do app que a PESSOA liga (US-ASSOC-047 · UC-AACONTA-02/03): `diario` e `remedio`. Sem linha, ou
 * com `ligado` falso, nada é enviado. Desligar vale na hora: o envio relê esta tabela. `enviado_em` guarda
 * o dia do último envio, para não repetir no mesmo dia.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('np_lembretes')) {
            Schema::create('np_lembretes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('tipo', 20)->comment('diario | remedio');
                $t->boolean('ligado')->default(false);
                $t->date('enviado_em')->nullable()->comment('dia do último envio');
                $t->timestamps();
                $t->unique(['paciente_id', 'tipo'], 'np_lembretes_pac_tipo_uq');
                $t->index(['business_id', 'tipo', 'ligado'], 'np_lembretes_biz_tipo_idx');
                $t->foreign('business_id', 'np_lembretes_business_fk')->references('id')->on('business');
                $t->foreign('paciente_id', 'np_lembretes_paciente_fk')->references('id')->on('np_pacientes');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('np_lembretes');
    }
};
