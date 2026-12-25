<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-FIN-104: o pago com crédito de devolução quita o título por uma baixa `vale`, fora do recebido (TituloBaixa::MEIO_VALE).
 * Só ACRESCENTA o valor ao fim do enum: linhas existentes não mudam. Mesmo formato das migrations da perda e do desconto.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fin_titulo_baixas') || DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE fin_titulo_baixas MODIFY COLUMN meio_pagamento ENUM('dinheiro','pix','boleto','cartao_credito','cartao_debito','transferencia','cheque','compensacao','outro','retencao','perda','desconto','vale') NOT NULL");
    }

    public function down(): void
    {
        // Append-only: tirar o valor do enum falharia com baixa de vale gravada.
    }
};
