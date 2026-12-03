<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Carrega o catálogo de quesitos-guia v1 (US-JURIDICO-017). É referência global, sem dado de empresa nem de
 * cliente; por isso vai por migration (roda no deploy) e não por seeder. Idempotente: só insere o que falta.
 * Texto novo é versão nova, em outra migration — esta nunca muda depois de aplicada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jr_quesitos')) {
            return;
        }
        $catalogo = require __DIR__.'/../Data/quesitos-guia-v1.php';
        $agora = now();
        foreach ($catalogo as $modelo => $quesitos) {
            $ordem = 0;
            foreach ($quesitos as $codigo => $texto) {
                $ordem++;
                $existe = DB::table('jr_quesitos')->where('modelo', $modelo)->where('codigo', $codigo)->where('versao', 1)->exists();
                if (! $existe) {
                    DB::table('jr_quesitos')->insert([
                        'modelo' => $modelo, 'codigo' => $codigo, 'texto' => $texto, 'origem' => 'guia',
                        'versao' => 1, 'ordem' => $ordem, 'created_at' => $agora, 'updated_at' => $agora,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Ligações da matriz apontam para estes ids (FK): só sai o que nenhuma prova usa.
        if (! Schema::hasTable('jr_quesitos')) {
            return;
        }
        DB::table('jr_quesitos')->where('origem', 'guia')->where('versao', 1)
            ->whereNotIn('id', DB::table('jr_prova_quesito')->select('quesito_id'))->delete();
    }
};
