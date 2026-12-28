<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vale-presente (UC-VLOJ-220 a 226): saldo por código e o extrato de cada um. Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vales_presente')) {
            Schema::create('vales_presente', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('codigo', 20);
                $t->decimal('valor', 22, 4);
                $t->decimal('saldo', 22, 4);
                $t->date('validade')->nullable();
                $t->string('para', 120)->nullable();
                $t->unsignedInteger('contact_id')->nullable(); // quem comprou, quando quis dizer
                $t->unsignedInteger('location_id')->nullable();
                $t->unsignedInteger('transaction_payment_id')->nullable(); // o dinheiro que entrou na venda do vale
                $t->unsignedInteger('created_by')->nullable();
                $t->dateTime('cancelado_em')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'codigo'], 'vales_presente_codigo_uq');
                $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('vale_presente_movimentos')) {
            Schema::create('vale_presente_movimentos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('vale_id');
                $t->string('tipo', 20); // emissao | uso | estorno | cancelamento
                $t->decimal('valor', 22, 4); // com sinal: a soma dos movimentos é o saldo
                $t->unsignedInteger('transaction_id')->nullable();
                $t->unsignedInteger('transaction_payment_id')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'vale_id'], 'vale_presente_mov_ix');
                // Um uso e um estorno por pagamento: repetir o evento não mexe no saldo duas vezes.
                $t->unique(['transaction_payment_id', 'tipo'], 'vale_presente_mov_pag_uq');
                $t->foreign('vale_id')->references('id')->on('vales_presente')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vale_presente_movimentos');
        Schema::dropIfExists('vales_presente');
    }
};
