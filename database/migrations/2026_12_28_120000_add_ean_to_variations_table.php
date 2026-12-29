<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EAN (código de barras do fabricante) da variação, separado do SKU. Fica na variação porque cada
 * tamanho ou cor tem o seu. Nulo: nenhum produto que já existe muda, e a regra de
 * App\Domain\Produto\CodigoDeBarras segue usando o SKU quando ele já é um EAN.
 *
 * Sem unicidade no banco: `variations` não tem `business_id`, e duas empresas vendem o mesmo EAN. Quem
 * recusa o repetido na mesma empresa é o cadastro (ProductController::validarEans).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('variations') || Schema::hasColumn('variations', 'ean')) {
            return;
        }
        Schema::table('variations', function (Blueprint $table) {
            $table->string('ean', 14)->nullable()->after('sub_sku')->comment('EAN/GTIN do fabricante; nulo = vale o SKU, se for um EAN');
            $table->index('ean', 'variations_ean_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('variations') || ! Schema::hasColumn('variations', 'ean')) {
            return;
        }
        Schema::table('variations', function (Blueprint $table) {
            $table->dropIndex('variations_ean_index');
            $table->dropColumn('ean');
        });
    }
};
