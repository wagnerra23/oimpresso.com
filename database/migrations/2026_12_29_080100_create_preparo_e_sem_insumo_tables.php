<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-ESTOQUE-050 e 051. Só tabelas novas, usadas depois que a empresa liga a regra.
 *
 *  - `mfg_preparos`: hora do preparo, validade calculada (com a hora) e quem finalizou a ordem. Guardar o que foi calculado
 *    separa a data do sistema da digitada, e mudar o prazo do produto depois não muda a etiqueta antiga.
 *  - `estoque_sem_insumo`: o que se vende sem ficha de propósito (taxa, serviço), para o relatório não pedir ficha.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mfg_preparos')) {
            Schema::create('mfg_preparos', function (Blueprint $t): void {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('transaction_id');
                $t->dateTime('preparado_em');
                $t->dateTime('validade_em')->nullable();
                $t->string('lote', 191)->nullable();
                $t->unsignedInteger('feito_por')->nullable();
                $t->timestamps();
                $t->unique('transaction_id', 'mfg_preparos_ordem_uq');
                $t->index('business_id', 'mfg_preparos_biz_idx');
                $t->foreign('business_id', 'mfg_preparos_biz_fk')->references('id')->on('business')->onDelete('cascade');
                $t->foreign('transaction_id', 'mfg_preparos_ordem_fk')->references('id')->on('transactions')->onDelete('cascade');
            });
        }
        if (! Schema::hasTable('estoque_sem_insumo')) {
            Schema::create('estoque_sem_insumo', function (Blueprint $t): void {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('variation_id');
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'variation_id'], 'est_sem_insumo_uq');
                $t->foreign('business_id', 'est_sem_insumo_biz_fk')->references('id')->on('business')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('estoque_sem_insumo');
        Schema::dropIfExists('mfg_preparos');
    }
};
