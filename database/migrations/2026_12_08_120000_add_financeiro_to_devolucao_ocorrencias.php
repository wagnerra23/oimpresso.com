<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolução V3.2 · onda 3 — o que fazer com o valor de cada ocorrência de devolução de venda.
 *
 * 1. `devolucao_ocorrencias.financeiro_*`: a escolha feita na tela (abater, crédito com validade,
 *    vale-troca, parcela a pagar, estorno na adquirente, cobrar normalmente), os detalhes dela
 *    (forma, vencimento, autorização) e o que ela gravou: o pagamento na devolução da venda e o
 *    título a pagar do Financeiro. Ocorrência sem escolha (as de antes da onda 3, a API e o
 *    caminho antigo) continua como sempre: o Financeiro abate o que ficar devido.
 *
 * 2. `cliente_creditos` e `cliente_credito_usos`: o crédito com validade (decisão 6, "as duas na
 *    tela": crédito que vence nos meses da empresa e vale-troca que não vence). O saldo continua
 *    em `contacts.balance`, o mesmo que o caixa lê; estas tabelas só sabem quanto de cada crédito
 *    foi usado (o uso consome primeiro o crédito que vence antes) e quanto venceu.
 *
 * Só estrutura: nenhuma linha existente muda. Tier 0 (ADR 0093): `business_id` em todas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('devolucao_ocorrencias', 'financeiro_opcao')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                // abater | credito | vale | parcela | estorno | cobrar; null = como antes da onda 3
                $t->string('financeiro_opcao', 20)->nullable()->after('estado');
                $t->json('financeiro_dados')->nullable()->after('financeiro_opcao');
                $t->timestamp('financeiro_aplicado_em')->nullable()->after('financeiro_dados');
                $t->unsignedInteger('financeiro_pagamento_id')->nullable()->after('financeiro_aplicado_em');
                $t->unsignedBigInteger('financeiro_titulo_id')->nullable()->after('financeiro_pagamento_id');
            });
        }

        if (! Schema::hasTable('cliente_creditos')) {
            Schema::create('cliente_creditos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id');
                $t->unsignedBigInteger('ocorrencia_id')->nullable();
                $t->unsignedInteger('sell_return_id')->nullable();
                // O pagamento (adiantamento) na devolução que subiu o saldo do cliente.
                $t->unsignedInteger('transaction_payment_id')->nullable();
                $t->decimal('valor', 22, 4);
                $t->decimal('usado', 22, 4)->default(0);
                $t->decimal('vencido', 22, 4)->default(0);
                $t->date('vence_em');
                $t->timestamp('vencido_em')->nullable();
                $t->timestamp('cancelado_em')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();

                $t->index(['business_id', 'contact_id', 'vence_em'], 'clicred_biz_contato_vence_idx');
                $t->index(['business_id', 'ocorrencia_id'], 'clicred_biz_ocorrencia_idx');
            });
        }

        if (! Schema::hasTable('cliente_credito_usos')) {
            Schema::create('cliente_credito_usos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('credito_id');
                // O pagamento da venda feito com o saldo (método "advance").
                $t->unsignedInteger('transaction_payment_id');
                $t->decimal('valor', 22, 4);
                $t->timestamp('desfeito_em')->nullable();
                $t->timestamps();

                $t->index(['business_id', 'credito_id'], 'clicreduso_biz_credito_idx');
                $t->index(['business_id', 'transaction_payment_id'], 'clicreduso_biz_pagamento_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cliente_credito_usos');
        Schema::dropIfExists('cliente_creditos');

        if (Schema::hasColumn('devolucao_ocorrencias', 'financeiro_opcao')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->dropColumn([
                    'financeiro_opcao',
                    'financeiro_dados',
                    'financeiro_aplicado_em',
                    'financeiro_pagamento_id',
                    'financeiro_titulo_id',
                ]);
            });
        }
    }
};
