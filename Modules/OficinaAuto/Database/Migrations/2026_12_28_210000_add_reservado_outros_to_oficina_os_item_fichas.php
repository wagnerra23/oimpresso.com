<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A separação de uma peça pode sair de mais de um local (1 + 1 atende 2). `reservado_qtd` segue sendo o total e
 * `reservado_local`, o primeiro local; esta coluna guarda só o que veio dos outros. Vazia = tudo do primeiro local, que é
 * como toda separação existente foi feita: nenhuma ficha muda.
 *
 * @see Modules/OficinaAuto/Services/Recursos/FichaDaOs.php (separado)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('oficina_os_item_fichas') && ! Schema::hasColumn('oficina_os_item_fichas', 'reservado_outros')) {
            Schema::table('oficina_os_item_fichas', function (Blueprint $table) {
                $table->json('reservado_outros')->nullable()->comment('{"local": quantidade} separada fora do reservado_local.');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('oficina_os_item_fichas', 'reservado_outros')) {
            Schema::table('oficina_os_item_fichas', fn (Blueprint $table) => $table->dropColumn('reservado_outros'));
        }
    }
};
