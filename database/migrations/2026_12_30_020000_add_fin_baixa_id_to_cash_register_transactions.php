<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * De qual recebimento ou pagamento do Financeiro veio a linha do caixa (US-FIN-117). Única: a mesma baixa entra no caixa uma
 * vez só, e desfazer sabe de que caixa o dinheiro sai. Nula em tudo o que já existe.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cash_register_transactions', 'fin_baixa_id')) {
            Schema::table('cash_register_transactions', function (Blueprint $t): void {
                $t->unsignedBigInteger('fin_baixa_id')->nullable();
                $t->unique('fin_baixa_id', 'crt_fin_baixa_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::table('cash_register_transactions', function (Blueprint $t): void {
            $t->dropUnique('crt_fin_baixa_unique');
            $t->dropColumn('fin_baixa_id');
        });
    }
};
