<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campos que o cadastro de produto precisa para receber os dados do Delphi. Ninguém lê ainda.
 * Decisão: memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md.
 *
 * - `products.tipo_item` (`produto`, `servico`, `materia_prima`, `uso_consumo`, `patrimonio`; nulo =
 *   não informado). Sai do MODELO do Delphi (`PRODUTO_TIPO.CLASSIFICACAO`, 8 opções fixas), nunca do
 *   nome. Composição, Personalizado e Variação entram como `produto`: quem diz que o item é fabricado
 *   é a receita, e quem diz que ele varia é `products.type`.
 *   Não é `products.type` (simples, variável, combo) nem a natureza fiscal (`nfe_naturezas_produto`),
 *   que é decisão do contador e continua mandando na nota.
 * - `products.tipo_origem_nome` e `tipo_origem_modelo`: `DESCRICAO` e `CLASSIFICACAO` do Delphi, sem
 *   tradução. O nome é texto livre do cliente; o modelo pode ter valor fora dos 8 em banco antigo.
 * - `product_codigos_anteriores`: os códigos que o produto já teve. Um produto pode ter vários, e um
 *   código antigo pode hoje ser de outro produto; por isso não é único na empresa.
 * - `product_conferencias`: o que está "a conferir" no produto, um motivo por linha. Conferido =
 *   `conferido_em` preenchido; a linha fica como histórico.
 *
 * Texto curto em vez de enum: a lista de valores vive no código que for ler. Tier 0 (ADR 0093): as
 * duas tabelas têm `business_id` com FK. Só acrescenta: nenhum produto que já existe muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'tipo_item')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('tipo_item', 20)->nullable()
                    ->comment('produto · servico · materia_prima · uso_consumo · patrimonio; nulo = não informado');
            });
        }

        if (! Schema::hasColumn('products', 'tipo_origem_nome')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('tipo_origem_nome', 60)->nullable()
                    ->comment('Nome do tipo no sistema de origem, como o cliente escreveu');
            });
        }

        if (! Schema::hasColumn('products', 'tipo_origem_modelo')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('tipo_origem_modelo', 50)->nullable()
                    ->comment('Modelo do tipo no sistema de origem, sem tradução');
            });
        }

        if (! Schema::hasTable('product_codigos_anteriores')) {
            Schema::create('product_codigos_anteriores', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id');
                $table->unsignedInteger('product_id');
                $table->string('codigo', 191);
                $table->dateTime('trocado_em')->nullable()->comment('Data da troca no sistema de origem');
                $table->timestamps();

                $table->unique(['business_id', 'product_id', 'codigo'], 'prod_cod_ant_biz_prod_cod_uq');
                $table->index(['business_id', 'codigo'], 'prod_cod_ant_biz_cod_idx');
                $table->foreign('business_id', 'prod_cod_ant_business_fk')
                    ->references('id')->on('business')->cascadeOnDelete();
                $table->foreign('product_id', 'prod_cod_ant_product_fk')
                    ->references('id')->on('products')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('product_conferencias')) {
            Schema::create('product_conferencias', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id');
                $table->unsignedInteger('product_id');
                $table->string('motivo', 40)->comment('Ex.: sem_ncm, sem_nome, formula_sem_composicao');
                $table->string('detalhe', 255)->nullable();
                $table->dateTime('conferido_em')->nullable();
                $table->unsignedInteger('conferido_por')->nullable()->comment('users.id de quem conferiu');
                $table->timestamps();

                // Rodar a carga de novo não repete o aviso nem reabre o que já foi conferido.
                $table->unique(['business_id', 'product_id', 'motivo'], 'prod_conf_biz_prod_motivo_uq');
                $table->index(['business_id', 'conferido_em'], 'prod_conf_biz_conferido_idx');
                $table->foreign('business_id', 'prod_conf_business_fk')
                    ->references('id')->on('business')->cascadeOnDelete();
                $table->foreign('product_id', 'prod_conf_product_fk')
                    ->references('id')->on('products')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_conferencias');
        Schema::dropIfExists('product_codigos_anteriores');

        foreach (['tipo_origem_modelo', 'tipo_origem_nome', 'tipo_item'] as $coluna) {
            if (Schema::hasColumn('products', $coluna)) {
                Schema::table('products', fn (Blueprint $table) => $table->dropColumn($coluna));
            }
        }
    }
};
