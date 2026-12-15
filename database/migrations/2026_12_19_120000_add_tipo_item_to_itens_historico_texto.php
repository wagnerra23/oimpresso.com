<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UC-MIG-11 (Maiara 2026-12-15, opção B): o item de compra que veio do Delphi sem produto cadastrado
 * fica só como texto (decisão [W] 2A, 2026-12-15). Ele guarda também o tipo com que foi comprado
 * (matéria-prima, uso e consumo...), o mesmo vocabulário de `products.tipo_item`, para não perder
 * a informação que o Delphi tinha na linha. Item de venda e item com produto não usam a coluna.
 *
 * Coluna nova e nula: nenhum registro que já existe muda. O importador só grava a coluna quando ela
 * existe, então rodar a carga antes desta migration continua funcionando.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('itens_historico_texto') && ! Schema::hasColumn('itens_historico_texto', 'tipo_item')) {
            Schema::table('itens_historico_texto', function (Blueprint $table) {
                $table->string('tipo_item', 20)->nullable()->after('valor_unitario')
                    ->comment('Tipo com que o item foi comprado no sistema de origem (mesmos valores de products.tipo_item); nulo se não veio');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('itens_historico_texto') && Schema::hasColumn('itens_historico_texto', 'tipo_item')) {
            Schema::table('itens_historico_texto', function (Blueprint $table) {
                $table->dropColumn('tipo_item');
            });
        }
    }
};
