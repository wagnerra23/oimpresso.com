<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multa e juros recebidos junto com a dívida da cliente (UC-VLOJ-590 a 595). `amount` segue sendo só o que abate a venda; o
 * que entrou no caixa é a soma das três colunas. Nulo = pagamento sem acréscimo, como todos os que já existem.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaction_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('transaction_payments', 'acrescimo_multa')) {
                $table->decimal('acrescimo_multa', 22, 4)->nullable();
                $table->decimal('acrescimo_juros', 22, 4)->nullable();
                // Parcelas que ficaram em aberto com multa e juros pagos até o dia: apagar o pagamento devolve a data de antes.
                $table->json('acrescimo_detalhe')->nullable();
                // Linha do turno do caixa do que entrou sem venda (o que sobrou da dívida e virou saldo da cliente).
                $table->unsignedInteger('turno_linha_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('transaction_payments', function (Blueprint $table) {
            $table->dropColumn(['acrescimo_multa', 'acrescimo_juros', 'acrescimo_detalhe', 'turno_linha_id']);
        });
    }
};
