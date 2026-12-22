<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Uma vez por venda" garantido pelo banco (US-CONN-021). Antes era só um `exists()`: duas
 * gravações simultâneas da mesma venda passavam as duas e duplicavam a entrega.
 *
 * `chave_unica` é nula para evento que pode repetir no mesmo recurso (o MySQL aceita vários nulos
 * no índice único), por isso o índice não é direto em (destino_id, evento, recurso_id).
 */
return new class extends Migration
{
    private const TABELA = 'connector_webhook_entregas';

    private const INDICE = 'conn_wh_ent_dest_chave_uq';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABELA)) {
            return;
        }
        if (! Schema::hasColumn(self::TABELA, 'chave_unica')) {
            Schema::table(self::TABELA, function (Blueprint $t) {
                $t->string('chave_unica', 100)->nullable()->after('recurso_id');
            });
        }
        if (! Schema::hasIndex(self::TABELA, self::INDICE)) {
            Schema::table(self::TABELA, function (Blueprint $t) {
                $t->unique(['destino_id', 'chave_unica'], self::INDICE);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABELA)) {
            return;
        }
        if (Schema::hasIndex(self::TABELA, self::INDICE)) {
            Schema::table(self::TABELA, fn (Blueprint $t) => $t->dropUnique(self::INDICE));
        }
        if (Schema::hasColumn(self::TABELA, 'chave_unica')) {
            Schema::table(self::TABELA, fn (Blueprint $t) => $t->dropColumn('chave_unica'));
        }
    }
};
