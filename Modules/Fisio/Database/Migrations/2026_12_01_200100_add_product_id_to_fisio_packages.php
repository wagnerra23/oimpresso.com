<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-FISIO-022 — o pacote lembra qual serviço do núcleo é vendido nele.
 *
 * "Renovar pacote" abre a venda do núcleo (`/sells/create?contact_id=&product_id=&origem=`,
 * US-SELL-080) com o paciente e este produto. Guarda só o id: o preço continua sendo o da
 * venda. NULL = pacote sem serviço escolhido (todo pacote de antes desta migration): a venda
 * abre só com o paciente. Sem FK (o produto é do núcleo); o Fisio confere a empresa ao gravar.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fisio_packages') || Schema::hasColumn('fisio_packages', 'product_id')) {
            return;
        }

        Schema::table('fisio_packages', function (Blueprint $table) {
            $table->unsignedInteger('product_id')->nullable()->after('transaction_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('fisio_packages') || ! Schema::hasColumn('fisio_packages', 'product_id')) {
            return;
        }

        Schema::table('fisio_packages', function (Blueprint $table) {
            $table->dropColumn('product_id');
        });
    }
};