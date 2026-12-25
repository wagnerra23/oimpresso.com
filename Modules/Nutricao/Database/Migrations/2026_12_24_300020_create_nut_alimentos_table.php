<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabela de alimentos que CADA clínica traz (a que ela tem direito de usar). O sistema não traz
 * nenhuma pronta: a licença é de quem importa. Valores por 100 g da parte comestível.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nut_alimentos')) {
            return;
        }
        Schema::create('nut_alimentos', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->string('nome', 191);
            $t->string('fonte', 60);
            foreach (['kcal', 'carboidrato', 'proteina', 'gordura', 'fibra'] as $c) {
                $t->decimal($c, 9, 3)->nullable()->comment('por 100 g; nulo = a fonte não informa');
            }
            $t->timestamps();
            $t->unique(['business_id', 'nome', 'fonte'], 'nut_alim_biz_nome_uq');
            $t->foreign('business_id')->references('id')->on('business');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nut_alimentos');
    }
};
