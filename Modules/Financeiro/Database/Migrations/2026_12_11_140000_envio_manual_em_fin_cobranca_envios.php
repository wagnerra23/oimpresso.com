<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-RB-062 — a 2ª via mandada pelo atendente entra no mesmo histórico do envio ao emitir.
 *
 * O UNIQUE (cobranca_id, canal) servia para o evento repetido não mandar de novo. Ele também impedia a
 * 2ª via, que é justamente mandar de novo. A trava passa para `chave_auto`, preenchida só no envio
 * automático (`{cobranca_id}:{canal}`); o envio manual grava NULL, e o MySQL aceita vários NULL num
 * UNIQUE. `origem` = ao_emitir | manual; `user_id` = quem mandou a 2ª via.
 *
 * Ordem importa: a FK de `cobranca_id` usa o índice do UNIQUE antigo, então o índice simples nasce antes
 * de o UNIQUE sair.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fin_cobranca_envios') || Schema::hasColumn('fin_cobranca_envios', 'chave_auto')) {
            return;
        }

        Schema::table('fin_cobranca_envios', function (Blueprint $t) {
            $t->string('origem', 20)->default('ao_emitir')->after('canal');
            $t->unsignedInteger('user_id')->nullable()->after('origem');
            $t->string('chave_auto', 40)->nullable()->after('user_id');
            $t->index(['cobranca_id', 'canal'], 'fin_cobranca_envios_cobranca_idx');
        });

        DB::table('fin_cobranca_envios')->update(['chave_auto' => DB::raw("CONCAT(cobranca_id, ':', canal)")]);

        Schema::table('fin_cobranca_envios', function (Blueprint $t) {
            $t->unique('chave_auto', 'fin_cobranca_envios_chave_auto_uq');
            $t->dropUnique('fin_cobranca_envios_cobranca_canal_uq');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('fin_cobranca_envios', 'chave_auto')) {
            return;
        }
        // Volta ao UNIQUE por (cobrança, canal): os envios manuais repetidos não cabem nele.
        DB::table('fin_cobranca_envios')->whereNull('chave_auto')->delete();
        Schema::table('fin_cobranca_envios', function (Blueprint $t) {
            $t->unique(['cobranca_id', 'canal'], 'fin_cobranca_envios_cobranca_canal_uq');
            $t->dropUnique('fin_cobranca_envios_chave_auto_uq');
            $t->dropIndex('fin_cobranca_envios_cobranca_idx');
            $t->dropColumn(['origem', 'user_id', 'chave_auto']);
        });
    }
};
