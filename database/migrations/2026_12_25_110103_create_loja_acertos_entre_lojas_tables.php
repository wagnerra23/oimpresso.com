<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quanto uma loja deve à outra, período a período (UC-VLOJ-670 a 679). Registro gerencial: sem dinheiro e sem título. Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('loja_acertos_entre_lojas')) {
            Schema::create('loja_acertos_entre_lojas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->date('de');
                $t->date('ate');
                $t->unsignedInteger('created_by')->nullable();
                $t->dateTime('desfeito_em')->nullable();
                $t->unsignedInteger('desfeito_por')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'desfeito_em', 'ate'], 'loja_ael_biz_ix');
            });
        }
        if (! Schema::hasTable('loja_acerto_entre_lojas_itens')) {
            Schema::create('loja_acerto_entre_lojas_itens', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('acerto_id')->index('loja_ael_item_acerto_ix');
                $t->string('chave', 80); // a operação e as duas lojas: não conta duas vezes
                $t->string('tipo', 12);
                $t->date('dia');
                $t->unsignedInteger('deve');
                $t->unsignedInteger('recebe');
                $t->decimal('valor', 22, 2); // negativo = correção de um período já acertado
                $t->string('documento', 120);
                $t->timestamps();
                $t->unique(['acerto_id', 'chave'], 'loja_ael_item_un');
                $t->index(['business_id', 'chave'], 'loja_ael_item_chave_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_acerto_entre_lojas_itens');
        Schema::dropIfExists('loja_acertos_entre_lojas');
    }
};
