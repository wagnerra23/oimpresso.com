<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Baixa por perda (decisão [W] 2026-12-18): o título a receber que nunca será pago é quitado por
 * uma baixa `perda`, sem conta bancária, e vira despesa "Perdas com clientes" na DRE. Não é
 * dinheiro: fica fora de todo recebido/pago (TituloBaixa::MEIOS_SEM_CAIXA). Só ACRESCENTA o valor
 * ao fim do enum, mantendo os atuais (inclusive `retencao`) — linhas existentes não mudam.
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

        DB::statement("ALTER TABLE fin_titulo_baixas MODIFY COLUMN meio_pagamento ENUM('dinheiro','pix','boleto','cartao_credito','cartao_debito','transferencia','cheque','compensacao','outro','retencao','perda') NOT NULL");
    }

    public function down(): void
    {
        // Append-only: tirar o valor do enum falharia com baixa de perda gravada.
    }
};
