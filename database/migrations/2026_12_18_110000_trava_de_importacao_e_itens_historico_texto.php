<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Decisão [W] 2026-12-15 ("1A e 2A"), proposta em
 * memory/decisions/proposals/2026-12-14-mesmo-produto-repetido-na-venda-decisao-w.md.
 *
 * 1A — o mesmo produto pode aparecer em mais de uma linha da venda (ex.: a mesma lona em duas
 *      medidas). Sai a trava `uk_tsl_dup_prevent` (venda + produto + variação), que nasceu só para o
 *      importador do Delphi rodar de novo sem duplicar (ADR 0203). No lugar dela, `uk_tsl_legacy_item`
 *      barra só o mesmo item do sistema de origem gravado duas vezes na mesma venda. Linha criada
 *      no oimpresso tem `legacy_codigo` nulo, e o MySQL não compara nulos numa trava única.
 *
 * 2A — item de venda ou compra cujo produto não existe mais fica só como texto, em
 *      `itens_historico_texto`, fora dos itens normais: não mexe em estoque, custo nem relatório.
 *
 * Nenhuma venda que já existe muda. Voltar atrás só é possível enquanto nenhuma venda tiver
 * produto repetido: o down() recusa com mensagem clara se já houver.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transaction_sell_lines')) {
            if (Schema::hasIndex('transaction_sell_lines', 'uk_tsl_dup_prevent')) {
                Schema::table('transaction_sell_lines', function (Blueprint $table) {
                    $table->dropUnique('uk_tsl_dup_prevent');
                });
            }

            if (! Schema::hasColumn('transaction_sell_lines', 'legacy_codigo')) {
                Schema::table('transaction_sell_lines', function (Blueprint $table) {
                    $table->string('legacy_codigo', 40)->nullable()
                        ->comment('Código do item no sistema de origem (Delphi VENDA_PRODUTO.CODIGO); nulo em linha criada no oimpresso');
                    $table->unique(['transaction_id', 'legacy_codigo'], 'uk_tsl_legacy_item');
                });
            }
        }

        if (! Schema::hasTable('itens_historico_texto')) {
            Schema::create('itens_historico_texto', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id');
                $table->unsignedInteger('transaction_id')->comment('Venda ou compra a que o item pertencia');
                $table->string('legacy_codigo', 40)->comment('Código do item no sistema de origem');
                $table->string('codigo_produto', 191)->nullable()->comment('Código do produto como estava no sistema de origem');
                $table->string('descricao', 255);
                $table->decimal('quantidade', 22, 4)->default(0);
                $table->string('unidade', 20)->nullable();
                $table->decimal('valor_unitario', 22, 4)->nullable();
                $table->timestamps();

                // Rodar a carga de novo não repete o item.
                $table->unique(['transaction_id', 'legacy_codigo'], 'itens_hist_txt_tx_legacy_uq');
                $table->index(['business_id', 'transaction_id'], 'itens_hist_txt_biz_tx_idx');
                $table->foreign('business_id', 'itens_hist_txt_business_fk')
                    ->references('id')->on('business')->cascadeOnDelete();
                $table->foreign('transaction_id', 'itens_hist_txt_transaction_fk')
                    ->references('id')->on('transactions')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('itens_historico_texto');

        if (! Schema::hasTable('transaction_sell_lines')) {
            return;
        }

        if (Schema::hasColumn('transaction_sell_lines', 'legacy_codigo')) {
            Schema::table('transaction_sell_lines', function (Blueprint $table) {
                $table->dropUnique('uk_tsl_legacy_item');
                $table->dropColumn('legacy_codigo');
            });
        }

        if (! Schema::hasIndex('transaction_sell_lines', 'uk_tsl_dup_prevent')) {
            $repetidas = DB::table('transaction_sell_lines')
                ->select('transaction_id')
                ->groupBy('transaction_id', 'product_id', 'variation_id')
                ->havingRaw('COUNT(*) > 1')
                ->limit(1)
                ->exists();
            if ($repetidas) {
                throw new RuntimeException(
                    'Há vendas com o mesmo produto em mais de uma linha: a trava uk_tsl_dup_prevent não pode voltar sem juntar essas linhas antes.'
                );
            }

            Schema::table('transaction_sell_lines', function (Blueprint $table) {
                $table->unique(['transaction_id', 'product_id', 'variation_id'], 'uk_tsl_dup_prevent');
            });
        }
    }
};
