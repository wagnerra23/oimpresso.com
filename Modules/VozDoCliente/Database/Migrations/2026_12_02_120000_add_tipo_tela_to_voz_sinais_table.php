<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Voz do Cliente · botão "Reclamar ou sugerir" em toda tela (ADR 0105).
 *
 * Aditiva: duas colunas nulas, nenhuma alteração nas que existem.
 * - `tipo`: problema | sugestao | elogio — quem relata escolhe; nulo nos sinais antigos.
 * - `tela`: o `data-screen-label` da tela onde a pessoa estava, capturado pelo front, não
 *   digitado. A URL sozinha não diz qual aba ou gaveta estava aberta.
 *
 * Idempotente (hasColumn) + reversível.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('voz_sinais')) {
            return;
        }

        Schema::table('voz_sinais', function (Blueprint $t) {
            if (! Schema::hasColumn('voz_sinais', 'tipo')) {
                $t->string('tipo', 16)->nullable()->after('canal')
                    ->comment('problema|sugestao|elogio — escolhido por quem relata');
            }
            if (! Schema::hasColumn('voz_sinais', 'tela')) {
                $t->string('tela', 120)->nullable()->after('url_vista')
                    ->comment('data-screen-label da tela no momento do relato (capturado, nao digitado)');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('voz_sinais')) {
            return;
        }

        Schema::table('voz_sinais', function (Blueprint $t) {
            foreach (['tipo', 'tela'] as $coluna) {
                if (Schema::hasColumn('voz_sinais', $coluna)) {
                    $t->dropColumn($coluna);
                }
            }
        });
    }
};
