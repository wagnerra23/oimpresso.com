<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lote 3.1 do Repair — o id do sujeito FSM só identifica a reserva junto com o tipo.
 *
 * `stock_reservations.transaction_id` guarda o id do sujeito da ação FSM. A venda é o sujeito comum,
 * mas a OS de reparo (`repair_job_sheets`) e a ordem de produção da Comunicação Visual também rodam
 * ReservarEstoque/ConsumirEstoque/LiberarReserva. Sem o tipo, a OS 123 consumia ou liberava a reserva
 * da venda 123 da mesma empresa (regra mestre de estoque).
 *
 * Nulo = a reserva é de uma venda (`transactions`), que é o que todas as linhas existentes são.
 * Preenchido = classe do sujeito que não é venda. Não precisa de backfill. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stock_reservations') || Schema::hasColumn('stock_reservations', 'subject_type')) {
            return;
        }
        Schema::table('stock_reservations', function (Blueprint $t) {
            $t->string('subject_type', 150)->nullable()->after('transaction_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('stock_reservations') || ! Schema::hasColumn('stock_reservations', 'subject_type')) {
            return;
        }
        Schema::table('stock_reservations', function (Blueprint $t) {
            $t->dropColumn('subject_type');
        });
    }
};
