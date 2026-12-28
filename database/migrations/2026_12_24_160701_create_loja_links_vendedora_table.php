<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Link do catálogo de cada vendedora (UC-VLOJ-560 e 561). Só acrescenta. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_links_vendedora')) {
            return;
        }
        Schema::create('loja_links_vendedora', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('user_id');
            $t->string('codigo', 8)->unique('loja_links_vend_cod_uq'); // sorteado: não diz quem é nem quantas são
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'user_id'], 'loja_links_vend_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_links_vendedora');
    }
};
