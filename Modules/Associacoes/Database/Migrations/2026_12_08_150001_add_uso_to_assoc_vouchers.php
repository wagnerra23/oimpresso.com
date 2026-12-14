<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O parceiro marca o voucher como usado (US-ASSOC-049).
 *
 *  - `codigo_uso`: 6 números que só o associado vê (no app e no voucher impresso). O parceiro, sem
 *    login, digita esse código na página do QR para marcar o uso. Quem só viu o QR não consegue marcar.
 *  - `usado_em`: quando o parceiro marcou. Voucher usado não volta a valer.
 *  - `tentativas_uso`: código errado conta; depois de 10, a página manda falar com a associação.
 *
 * Vouchers já existentes ganham o código aqui. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assoc_vouchers') || Schema::hasColumn('assoc_vouchers', 'codigo_uso')) {
            return;
        }
        Schema::table('assoc_vouchers', function (Blueprint $t) {
            $t->string('codigo_uso', 6)->nullable()->after('codigo')->comment('6 números que o associado informa ao parceiro');
            $t->dateTime('usado_em')->nullable()->after('valido_ate');
            $t->unsignedTinyInteger('tentativas_uso')->default(0)->after('usado_em');
        });
        DB::table('assoc_vouchers')->whereNull('codigo_uso')->orderBy('id')->select('id')->chunkById(500, function ($linhas) {
            foreach ($linhas as $l) {
                DB::table('assoc_vouchers')->where('id', $l->id)->update(['codigo_uso' => str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT)]);
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('assoc_vouchers') && Schema::hasColumn('assoc_vouchers', 'codigo_uso')) {
            Schema::table('assoc_vouchers', function (Blueprint $t) {
                $t->dropColumn(['codigo_uso', 'usado_em', 'tentativas_uso']);
            });
        }
    }
};
