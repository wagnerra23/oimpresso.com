<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-FIN-086 — rastro da baixa automática até a cobrança que a pagou.
 *
 * Até aqui a baixa feita quando o banco avisa o pagamento só guardava o vínculo em texto
 * (`observacoes` "cobrança #id" e uma `idempotency_key` derivada por md5). Não dava para ir
 * da baixa até a cobrança, e dela até o evento do banco (`gateway_webhook_events.cobranca_id`),
 * sem ler texto.
 *
 * Coluna só acrescentada, NULL para tudo o que já existe: nenhuma linha muda e nenhum valor é
 * recalculado. Sem FK de propósito: `cobrancas` é do PaymentGateway, e o Financeiro não pode
 * ficar dependente da tabela de outro módulo para gravar baixa. O índice começa pelo
 * `business_id` (ADR 0093).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fin_titulo_baixas') || Schema::hasColumn('fin_titulo_baixas', 'cobranca_id')) {
            return;
        }

        Schema::table('fin_titulo_baixas', function (Blueprint $table) {
            $table->unsignedBigInteger('cobranca_id')->nullable()->after('transaction_payment_id');
            $table->index(['business_id', 'cobranca_id'], 'fin_titulo_baixas_biz_cobranca_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('fin_titulo_baixas') || ! Schema::hasColumn('fin_titulo_baixas', 'cobranca_id')) {
            return;
        }

        Schema::table('fin_titulo_baixas', function (Blueprint $table) {
            $table->dropIndex('fin_titulo_baixas_biz_cobranca_idx');
            $table->dropColumn('cobranca_id');
        });
    }
};
