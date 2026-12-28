<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Coleção e estação da peça (chave de loja `colecao`). Nulas: produto que já existe não muda. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('products') || Schema::hasColumn('products', 'colecao')) {
            return;
        }
        Schema::table('products', function (Blueprint $table) {
            $table->string('colecao', 60)->nullable();
            $table->string('estacao', 12)->nullable()->comment('verao, inverno, meia, ano_todo');
            $table->index(['business_id', 'colecao'], 'products_business_colecao_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('products') || ! Schema::hasColumn('products', 'colecao')) {
            return;
        }
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_business_colecao_index');
            $table->dropColumn(['colecao', 'estacao']);
        });
    }
};
