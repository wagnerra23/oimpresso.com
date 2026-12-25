<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Meta de venda de cada loja no mês (UC-VLOJ-227 a 230). A da vendedora segue em `essentials_user_sales_targets`. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_metas')) {
            return;
        }
        Schema::create('loja_metas', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('location_id');
            $t->char('mes', 7); // AAAA-MM
            $t->decimal('valor', 22, 4);
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'location_id', 'mes'], 'loja_metas_mes_uq');
            $t->foreign('location_id')->references('id')->on('business_locations')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_metas');
    }
};
