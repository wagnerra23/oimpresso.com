<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R-NFE-052: como este kit sai na nota — `kit` (só o kit), `pecas` (as peças) ou nulo (segue a empresa, na função
 * `kit_em_pecas` do Fiscal). Nasce nula em todos: nenhuma nota muda até alguém escolher.
 *
 * `products` já carrega `business_id` (Tier 0, ADR 0093): a coluna é atributo do produto.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('products', 'kit_na_nota')) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            $table->string('kit_na_nota', 10)->nullable()->comment('Kit na nota: kit, pecas ou nulo (segue a empresa)');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('products', 'kit_na_nota')) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('kit_na_nota');
        });
    }
};
