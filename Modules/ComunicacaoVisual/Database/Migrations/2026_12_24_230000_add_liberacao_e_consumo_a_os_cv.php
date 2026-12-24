<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A OS da calculadora anda como o pedido de venda (US-COMVIS-082, 083 e 084): arte aprovada na OS, o que saiu do estoque
 * por ela e os vencimentos combinados no orçamento. Só acrescenta; as funções nascem desligadas em `comvis_recursos`.
 *
 * Multi-tenant Tier 0 (ADR 0093): business_id com FK e índice.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('comvis_os', 'arte_aprovada_em')) {
            Schema::table('comvis_os', function (Blueprint $t) {
                $t->dateTime('arte_aprovada_em')->nullable();
                $t->string('arte_aprovada_por', 120)->nullable()->comment('quem do cliente aprovou');
            });
        }
        if (! Schema::hasColumn('comvis_orcamentos', 'parcelas_dias')) {
            Schema::table('comvis_orcamentos', fn (Blueprint $t) => $t->string('parcelas_dias', 60)->nullable()->comment('vencimentos do saldo, em dias: 30,60,90'));
        }
        if (! Schema::hasTable('comvis_consumos')) {
            Schema::create('comvis_consumos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('os_id');
                $t->unsignedBigInteger('material_id');
                $t->string('origem', 40)->comment('apontamento:{id} ou entrega');
                $t->unsignedInteger('product_id');
                $t->unsignedInteger('variation_id');
                $t->decimal('quantidade', 22, 4)->comment('m²');
                $t->decimal('quantidade_sem_lote', 22, 4)->default(0)->comment('saiu sem compra registrada: sem custo');
                $t->decimal('custo', 22, 4)->default(0)->comment('pelo lote que saiu');
                $t->unsignedInteger('transaction_id')->comment('production_sell do núcleo');
                $t->unsignedInteger('user_id')->nullable();
                $t->timestamps();
                $t->unique(['os_id', 'material_id', 'origem'], 'uq_cv_consumos_origem');
                $t->index(['business_id', 'os_id'], 'idx_cv_consumos_biz_os');
                $t->foreign('business_id', 'fk_comvis_consumos_business')->references('id')->on('business')->onDelete('cascade');
                $t->foreign('os_id', 'fk_cv_consumos_os')->references('id')->on('comvis_os')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('comvis_consumos');
        if (Schema::hasColumn('comvis_orcamentos', 'parcelas_dias')) {
            Schema::table('comvis_orcamentos', fn (Blueprint $t) => $t->dropColumn('parcelas_dias'));
        }
        if (Schema::hasColumn('comvis_os', 'arte_aprovada_em')) {
            Schema::table('comvis_os', fn (Blueprint $t) => $t->dropColumn(['arte_aprovada_em', 'arte_aprovada_por']));
        }
    }
};
