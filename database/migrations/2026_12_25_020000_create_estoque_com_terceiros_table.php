<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-ESTOQUE-014: material nosso que está com cliente ou fornecedor. Continua no saldo e no valor, mas não pode ser
 * vendido. E a ponta da trilha de compras, que acusa quando apagam as últimas linhas. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('compras_trilha_ponta')) {
            Schema::create('compras_trilha_ponta', function (Blueprint $t) {
                $t->unsignedInteger('business_id')->primary();
                $t->unsignedBigInteger('ultima');
                $t->char('selo', 64);
                $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
            });
        }
        if (Schema::hasTable('estoque_com_terceiros')) {
            return;
        }
        Schema::create('estoque_com_terceiros', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('contact_id');
            $t->unsignedInteger('location_id');
            $t->unsignedInteger('variation_id');
            $t->decimal('quantidade', 22, 4);
            $t->decimal('voltou', 22, 4)->default(0);
            $t->string('motivo')->nullable();
            $t->date('saiu_em');
            $t->date('volta_ate')->nullable();
            $t->unsignedInteger('created_by');
            $t->timestamps();
            $t->index(['business_id', 'location_id', 'variation_id'], 'estoque_com_terc_biz_loc_var_idx');
            $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estoque_com_terceiros');
        Schema::dropIfExists('compras_trilha_ponta');
    }
};
