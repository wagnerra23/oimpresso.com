<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Desconto concedido (decisão [W] 2026-12-22): a parte do título a receber que o cliente não pagou
 * por desconto dado no recebimento é quitada por uma baixa `desconto`, sem conta bancária, e vira a
 * dedução "Descontos concedidos" na DRE (TituloBaixa::MEIO_DESCONTO). Só ACRESCENTA o valor ao fim
 * do enum, mantendo os atuais — linhas existentes não mudam. Mesmo formato da migration da perda.
 *
 * MySQL-only (enum físico); em outro driver não há enum a alterar.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fin_titulo_baixas') || DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE fin_titulo_baixas MODIFY COLUMN meio_pagamento ENUM('dinheiro','pix','boleto','cartao_credito','cartao_debito','transferencia','cheque','compensacao','outro','retencao','perda','desconto') NOT NULL");
    }

    public function down(): void
    {
        // Append-only: tirar o valor do enum falharia com baixa de desconto gravada.
    }
};
