<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Remarcação programada pelo giro (UC-VLOJ-470 a 473): as faixas que a loja define e a agenda do que a pessoa aprovou. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_remarcacao_faixas')) {
            Schema::create('loja_remarcacao_faixas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedSmallInteger('dias');      // desde a última entrada
                $t->decimal('giro_ate', 5, 2);         // vendeu até este % do que tinha
                $t->decimal('desconto', 5, 2);         // % sobre o preço cheio
                $t->timestamps();
                $t->unique(['business_id', 'dias', 'giro_ate'], 'loja_remarc_faixa_uq');
            });
        }
        if (! Schema::hasTable('loja_remarcacao_agenda')) {
            Schema::create('loja_remarcacao_agenda', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('nome', 80);
                $t->date('dia');
                $t->string('status', 12)->default('aprovada'); // aprovada | aplicada | cancelada | recusada
                $t->json('itens');                             // variação => [preço de antes, preço novo]
                $t->unsignedInteger('aprovada_por');
                $t->unsignedBigInteger('remarcacao_id')->nullable();
                $t->unsignedInteger('puladas')->default(0);
                $t->string('motivo', 191)->nullable();
                $t->timestamp('aplicada_em')->nullable();
                $t->timestamps();
                $t->index(['status', 'dia'], 'loja_remarc_agenda_dia_idx');
                $t->index(['business_id', 'id'], 'loja_remarc_agenda_biz_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_remarcacao_agenda');
        Schema::dropIfExists('loja_remarcacao_faixas');
    }
};
