<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-FIN-107 — o prazo que o cliente tem depois da aprovação e o pedido de negativação feito ao Asaas. Só acrescenta colunas. */
return new class extends Migration
{
    private const COLUNAS = ['negativar_em', 'cobranca_id', 'pedido'];

    public function up(): void
    {
        if (! Schema::hasTable('fin_protestos') || Schema::hasColumn('fin_protestos', 'negativar_em')) {
            return;
        }
        Schema::table('fin_protestos', function (Blueprint $t) {
            $t->date('negativar_em')->nullable();
            $t->unsignedBigInteger('cobranca_id')->nullable();
            $t->string('pedido', 80)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('fin_protestos') && Schema::hasColumn('fin_protestos', 'negativar_em')) {
            Schema::table('fin_protestos', fn (Blueprint $t) => $t->dropColumn(self::COLUNAS));
        }
    }
};
