<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca do Receita Saúde para o que foi recebido pelo Financeiro (US-FISIO-023). A tabela irmã
 * `fisio_health_receipts` guarda a marca do pagamento lançado na venda; o recebimento feito na tela do
 * Financeiro é uma baixa de título e não tem `transaction_payments`. Valor e data seguem lidos da origem.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fisio_health_receipts_baixas')) {
            Schema::create('fisio_health_receipts_baixas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedInteger('titulo_baixa_id')->comment('fin_titulo_baixas.id do Financeiro');
                $t->enum('marca', ['enviado', 'retificar']);
                $t->string('receipt_number', 40)->nullable();
                $t->unsignedInteger('marked_by');
                $t->timestamp('marked_at');
                $t->timestamps();
                $t->unique(['business_id', 'titulo_baixa_id'], 'fisio_hr_baixas_biz_baixa_uq');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fisio_health_receipts_baixas');
    }
};
