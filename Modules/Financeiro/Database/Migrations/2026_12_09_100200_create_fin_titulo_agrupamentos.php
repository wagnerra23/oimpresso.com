<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrupamento de parcelas (decisão do Luiz em 2026-12-09, PR #12132): a devolução não abate mais a
 * parcela da venda. Ela gera a nota de entrada e uma parcela A PAGAR ao cliente; o Financeiro junta
 * a parcela a receber e a parcela a pagar numa parcela nova pelo saldo (+300,00 − 50,00 = +250,00).
 *
 * - `fin_titulo_agrupamentos`: o grupo (G-0001), quem agrupou, o saldo e a parcela que nasceu dele.
 *   Desfazer grava quem e quando (`desfeito_em`); a linha nunca é apagada.
 * - `fin_titulo_agrupamento_itens`: a composição — cada parcela de origem, o tipo, o valor que
 *   entrou no grupo e a baixa de compensação que a fechou. É o que deixa saber, depois de agrupar,
 *   quanto de cada venda foi pago (o defeito do agrupamento do sistema antigo).
 *
 * Só tabelas novas: nada antigo muda (empresa 4 intocada). Guardada por hasTable para rodar de novo.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fin_titulo_agrupamentos')) {
            Schema::create('fin_titulo_agrupamentos', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id');
                $table->string('numero', 20)->comment('G-0001, sequência da empresa');
                $table->unsignedBigInteger('cliente_id')->nullable();
                $table->decimal('saldo', 15, 4)->comment('Σ a receber − Σ a pagar no momento do agrupamento');
                $table->unsignedBigInteger('titulo_id')->nullable()->comment('Parcela nova pelo saldo; NULL quando o saldo é zero');
                $table->unsignedInteger('criado_por');
                $table->timestamp('desfeito_em')->nullable();
                $table->unsignedInteger('desfeito_por')->nullable();
                $table->string('motivo_desfazer', 255)->nullable();
                $table->timestamps();

                $table->unique(['business_id', 'numero'], 'fin_agrup_biz_numero_uq');
                $table->index(['business_id', 'titulo_id'], 'fin_agrup_biz_titulo_idx');
            });
        }

        if (! Schema::hasTable('fin_titulo_agrupamento_itens')) {
            Schema::create('fin_titulo_agrupamento_itens', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id');
                $table->unsignedBigInteger('agrupamento_id');
                $table->unsignedBigInteger('titulo_id');
                $table->string('tipo', 10)->comment('receber | pagar, do título de origem');
                $table->decimal('valor', 15, 4)->comment('Aberto do título quando entrou no grupo (sempre positivo)');
                $table->unsignedBigInteger('baixa_id')->nullable()->comment('Baixa de compensação que fechou o título no grupo');
                $table->unsignedBigInteger('estorno_baixa_id')->nullable()->comment('Estorno dessa baixa, ao desfazer');
                $table->timestamps();

                $table->index(['business_id', 'agrupamento_id'], 'fin_agrup_itens_biz_agrup_idx');
                $table->index(['business_id', 'titulo_id'], 'fin_agrup_itens_biz_titulo_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fin_titulo_agrupamento_itens');
        Schema::dropIfExists('fin_titulo_agrupamentos');
    }
};
