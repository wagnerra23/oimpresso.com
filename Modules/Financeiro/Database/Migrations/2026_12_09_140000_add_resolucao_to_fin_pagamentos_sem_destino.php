<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-FIN-089 PR 3 — resolver o pagamento sem título.
 *
 * - valor_restante: quanto do pagamento ainda falta destinar. Nulo = nada destinado ainda
 *   (vale o valor_pago). Baixar em outro título com aberto menor que o pago deixa o resto aqui.
 * - destino_titulo_id / destino_baixa_id: para onde o dinheiro foi (título baixado ou título a
 *   pagar da devolução, e a baixa gravada). O histórico completo fica no activity_log.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fin_pagamentos_sem_destino')) {
            return;
        }

        Schema::table('fin_pagamentos_sem_destino', function (Blueprint $t) {
            if (! Schema::hasColumn('fin_pagamentos_sem_destino', 'valor_restante')) {
                $t->decimal('valor_restante', 22, 4)->nullable()->after('valor_pago');
            }
            if (! Schema::hasColumn('fin_pagamentos_sem_destino', 'destino_titulo_id')) {
                $t->unsignedInteger('destino_titulo_id')->nullable()->after('resolucao');
            }
            if (! Schema::hasColumn('fin_pagamentos_sem_destino', 'destino_baixa_id')) {
                $t->unsignedBigInteger('destino_baixa_id')->nullable()->after('destino_titulo_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('fin_pagamentos_sem_destino')) {
            return;
        }

        Schema::table('fin_pagamentos_sem_destino', function (Blueprint $t) {
            foreach (['destino_baixa_id', 'destino_titulo_id', 'valor_restante'] as $col) {
                if (Schema::hasColumn('fin_pagamentos_sem_destino', $col)) {
                    $t->dropColumn($col);
                }
            }
        });
    }
};
