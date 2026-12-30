<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;

/**
 * Liga a proposta com opções, a entrega em partes e o faturar por entrega (US-COMVIS-087, decisão [W] 2026-12-29:
 * "pode fazer todos e ligar, tem que ser configurável por empresa"). Entra junto com o conserto que faltava às três.
 *
 * Só nas empresas com o pacote da Comunicação Visual que nunca escolheram. Quem já ligou ou desligou fica como está, e
 * cada uma troca quando quiser na tela Materiais. Faturar por entrega só aparece onde a venda da OS já está ligada.
 */
return new class extends Migration
{
    private const FUNCOES = ['proposta_com_opcoes', 'entregas', 'faturar_partes'];

    private const ORIGEM = ['ligada_por' => 'US-COMVIS-087'];

    public function up(): void
    {
        if (! Schema::hasTable('comvis_recursos') || ! Schema::hasColumn('comvis_recursos', 'config_json')) {
            return;
        }
        foreach (DB::table('business')->orderBy('id')->pluck('id') as $empresa) {
            if (! ComunicacaoVisualLiberado::pacoteAtivo((int) $empresa)) {
                continue;
            }
            foreach (self::FUNCOES as $funcao) {
                DB::table('comvis_recursos')->insertOrIgnore(['business_id' => (int) $empresa, 'recurso' => $funcao, 'ligado' => true,
                    'config_json' => json_encode(self::ORIGEM), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** Tira só o que esta migration ligou e ninguém mexeu depois. */
    public function down(): void
    {
        if (Schema::hasTable('comvis_recursos') && Schema::hasColumn('comvis_recursos', 'config_json')) {
            DB::table('comvis_recursos')->whereIn('recurso', self::FUNCOES)->where('config_json->ligada_por', self::ORIGEM['ligada_por'])
                ->where('ligado', true)->whereNull('user_id')->delete();
        }
    }
};
