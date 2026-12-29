<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Balcão de peças (US-AP-016 a 019): peças que se substituem, casco cobrado na venda e pedido que a loja não tinha.
 * Tudo atrás de regra por empresa em RegrasDeSuprimentos. Aditiva e idempotente.
 *
 * Casco cobrado e venda perdida não têm FK para a venda: excluir a venda não pode apagar o registro do dinheiro.
 */
return new class extends Migration
{
    public function up(): void
    {
        // O par vale nos dois sentidos: `variation_a` é sempre o menor número, e o mesmo par não entra duas vezes.
        $this->criar('produtos_similares', function (Blueprint $t) {
            $t->unsignedInteger('variation_a');
            $t->unsignedInteger('variation_b');
            $t->unique(['business_id', 'variation_a', 'variation_b'], 'prod_similar_par_uq');
            $t->index(['business_id', 'variation_b'], 'prod_similar_b_idx');
            $t->foreign('variation_a', 'prod_similar_a_fk')->references('id')->on('variations')->cascadeOnDelete();
            $t->foreign('variation_b', 'prod_similar_b_fk')->references('id')->on('variations')->cascadeOnDelete();
        });

        $this->criar('cascos_das_pecas', function (Blueprint $t) {
            $t->unsignedInteger('variation_id');
            $t->decimal('valor', 22, 2);
            $t->unique(['business_id', 'variation_id'], 'casco_peca_uq');
            $t->foreign('variation_id', 'casco_peca_var_fk')->references('id')->on('variations')->cascadeOnDelete();
        });

        $this->criar('cascos_cobrados', function (Blueprint $t) {
            $t->unsignedInteger('location_id');
            $t->unsignedInteger('transaction_id');
            $t->string('venda', 60)->nullable(); // o número da venda, que continua legível se ela for excluída
            $t->unsignedInteger('contact_id')->nullable();
            $t->unsignedInteger('variation_id');
            $t->decimal('quantidade', 22, 4);
            $t->decimal('valor_unitario', 22, 2);
            $t->decimal('valor_total', 22, 2);
            $t->string('metodo', 60);
            $t->date('devolver_ate')->nullable();
            $t->decimal('quantidade_devolvida', 22, 4)->default(0);
            $t->decimal('valor_devolvido', 22, 2)->default(0);
            $t->decimal('quantidade_recusada', 22, 4)->default(0);
            $t->unique(['business_id', 'transaction_id', 'variation_id'], 'casco_cobrado_venda_uq');
            $t->index(['business_id', 'location_id', 'created_at'], 'casco_cobrado_loc_idx');
        });

        // Só acrescenta: cada entrada, devolução e recusa, com o pagamento que a acompanhou.
        $this->criar('casco_movimentos', function (Blueprint $t) {
            $t->unsignedBigInteger('casco_id');
            $t->string('tipo', 12); // cobrado | devolvido | recusado | desfeito
            $t->decimal('quantidade', 22, 4);
            $t->decimal('valor', 22, 2)->default(0); // positivo entrou, negativo saiu
            $t->string('motivo')->nullable();
            $t->unsignedInteger('transaction_payment_id')->nullable();
            $t->index(['business_id', 'casco_id'], 'casco_mov_casco_idx');
            $t->foreign('casco_id', 'casco_mov_casco_fk')->references('id')->on('cascos_cobrados')->cascadeOnDelete();
        });

        $this->criar('vendas_perdidas', function (Blueprint $t) {
            $t->unsignedInteger('location_id');
            $t->unsignedInteger('variation_id')->nullable();
            $t->string('descricao')->nullable(); // peça que nem está no cadastro
            $t->unsignedInteger('contact_id')->nullable();
            $t->decimal('quantidade', 22, 4);
            $t->decimal('preco', 22, 4)->nullable();
            $t->decimal('custo', 22, 4)->nullable();
            $t->unsignedInteger('vezes')->default(1);
            $t->string('chave', 64); // o mesmo cliente, a mesma peça e o mesmo mês contam uma vez
            $t->unsignedInteger('requisicao_id')->nullable();
            $t->unique(['business_id', 'chave'], 'venda_perdida_chave_uq');
            $t->index(['business_id', 'location_id', 'created_at'], 'venda_perdida_loc_idx');
        });
    }

    public function down(): void
    {
        foreach (['vendas_perdidas', 'casco_movimentos', 'cascos_cobrados', 'cascos_das_pecas', 'produtos_similares'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
    }

    private function criar(string $tabela, \Closure $colunas): void
    {
        if (Schema::hasTable($tabela)) {
            return;
        }
        Schema::create($tabela, function (Blueprint $t) use ($colunas, $tabela) {
            $t->id();
            $t->unsignedInteger('business_id');
            $colunas($t);
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->index('business_id', $tabela.'_biz_idx');
            $t->foreign('business_id', $tabela.'_biz_fk')->references('id')->on('business')->cascadeOnDelete();
        });
    }
};
