<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolução V3.2, onda 4 — rastreabilidade pedida pelo Wagner na revisão do PR #12132.
 *
 * 1. Item dividido em partes: o mesmo item da venda pode entrar várias vezes na ocorrência, cada
 *    parte com quantidade, resolução, motivo e CAUSA. `parte` numera as partes do mesmo item
 *    (1, 2, 3...). `causa` é o setor responsável (Produção, Arte, Comercial, Transporte, Cliente),
 *    separado do motivo (o que aconteceu).
 *
 * 2. Razão da devolução (`devolucao_lancamentos`): cada efeito de cada parte grava uma linha —
 *    devolução de vendas, abatimento concedido, retrabalho em garantia (perda de qualidade) ou
 *    refação cobrável (receita nova) — com motivo, causa, valor, a conta contábil proposta, se abate
 *    do cliente, o destino financeiro (a escolha da ocorrência) e o documento (NF-e, Nota de
 *    Crédito, OS, venda nova). Append-only: o cancelamento grava a linha de estorno (valor
 *    negativo, `estorno_de_id`), não apaga.
 *
 * Sem backfill: ocorrências e baixas antigas ficam como estão (empresa 4 intocada); o razão só
 * tem o que for efetivado de hoje em diante. A origem da baixa no Financeiro (`fin_titulo_baixas.
 * devolucao_ocorrencia_id`) vem na migração do módulo Financeiro.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` em toda linha e à frente dos índices.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('devolucao_ocorrencia_itens') && ! Schema::hasColumn('devolucao_ocorrencia_itens', 'causa')) {
            Schema::table('devolucao_ocorrencia_itens', function (Blueprint $t) {
                $t->unsignedSmallInteger('parte')->default(1);
                $t->string('causa', 20)->nullable();
            });
        }

        if (! Schema::hasTable('devolucao_lancamentos')) {
            Schema::create('devolucao_lancamentos', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('ocorrencia_id');
                $t->unsignedBigInteger('ocorrencia_item_id')->nullable();
                $t->unsignedInteger('transaction_sell_line_id')->nullable();
                $t->unsignedSmallInteger('parte')->default(1);
                // devolucao | abatimento | retrabalho_garantia | refacao_cobravel
                $t->string('efeito', 30);
                $t->string('motivo', 60)->nullable();
                $t->string('causa', 20)->nullable();
                $t->decimal('quantidade', 22, 4)->default(0);
                $t->decimal('percentual', 5, 2)->nullable();
                // Valor que sai da venda (devolução e abatimento); 0 na refação (o custo vem da OS).
                $t->decimal('valor', 22, 4)->default(0);
                // devolucao_vendas | abatimento_concedido | perda_qualidade | receita_vendas [validar com o contador]
                $t->string('conta', 30);
                $t->boolean('abate_cliente')->default(false);
                // A escolha financeira da ocorrência (abater, credito, vale, parcela, estorno, cobrar)
                // ou `automatico` (sem escolha: o Financeiro abate o devido, como sempre).
                $t->string('destino_financeiro', 20)->nullable();
                // nfe_devolucao | nota_credito | financeiro | os | venda
                $t->string('documento_tipo', 20)->nullable();
                $t->unsignedBigInteger('documento_id')->nullable();
                $t->string('documento_numero', 40)->nullable();
                $t->unsignedBigInteger('estorno_de_id')->nullable();
                $t->date('data');
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();

                $t->index(['business_id', 'ocorrencia_id'], 'devlanc_biz_ocorrencia_idx');
                $t->index(['business_id', 'data', 'causa'], 'devlanc_biz_data_causa_idx');
                $t->index(['business_id', 'efeito', 'data'], 'devlanc_biz_efeito_data_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('devolucao_lancamentos');
        if (Schema::hasTable('devolucao_ocorrencia_itens') && Schema::hasColumn('devolucao_ocorrencia_itens', 'causa')) {
            Schema::table('devolucao_ocorrencia_itens', function (Blueprint $t) {
                $t->dropColumn(['parte', 'causa']);
            });
        }
    }
};
