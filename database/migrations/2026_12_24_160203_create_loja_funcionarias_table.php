<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Compra da funcionária (UC-VLOJ-363 a 367): quem é, com que cadastro de cliente compra, o desconto e o limite. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loja_funcionarias')) {
            return;
        }
        Schema::create('loja_funcionarias', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('user_id');
            $t->unsignedInteger('contact_id');
            $t->decimal('desconto_pct', 5, 2)->default(0);
            $t->decimal('limite', 22, 4)->default(0)->comment('quanto pode ficar em aberto para a folha');
            $t->unsignedInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'user_id']);
            $t->unique(['business_id', 'contact_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loja_funcionarias');
    }
};
