<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** O que era a venda, a compra ou a despesa no momento em que foi apagada, para poder trazer de volta (UC-SEGU-37). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('acesso_apagados')) {
            return;
        }
        Schema::create('acesso_apagados', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('contact_id')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->string('tipo', 20);
            $t->unsignedInteger('original_id');
            $t->string('numero', 191)->nullable();
            $t->decimal('total', 22, 4)->default(0);
            $t->longText('dados');
            $t->unsignedInteger('voltou_como')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['business_id', 'created_at']);
            $t->index(['business_id', 'contact_id']);
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acesso_apagados');
    }
};
