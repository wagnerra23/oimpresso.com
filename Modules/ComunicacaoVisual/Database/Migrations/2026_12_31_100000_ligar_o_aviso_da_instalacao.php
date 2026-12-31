<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;

/**
 * O WhatsApp da instalação marcada e da concluída passa a ter função própria, `aviso_instalacao` (US-COMVIS-090). Ele já
 * saía sozinho em toda empresa com número de saída, então nasce ligado em quem tem o pacote, e nada muda para ela. Quem já
 * escolheu não mandar o aviso de pronto fica sem este também: não quer mensagem saindo sozinha para o cliente.
 */
return new class extends Migration
{
    private const FUNCOES = ['aviso_instalacao'];

    private const ORIGEM = ['ligada_por' => 'US-COMVIS-090:aviso-da-instalacao'];

    public function up(): void
    {
        if (! Schema::hasTable('comvis_recursos') || ! Schema::hasColumn('comvis_recursos', 'config_json')) {
            return;
        }
        $semAviso = DB::table('comvis_recursos')->where('recurso', 'aviso_pronto')->where('ligado', false)->pluck('business_id')->map(fn ($id) => (int) $id)->all();
        foreach (DB::table('business')->orderBy('id')->pluck('id') as $empresa) {
            $ficaSem = in_array((int) $empresa, $semAviso, true);
            if (! $ficaSem && ! ComunicacaoVisualLiberado::pacoteAtivo((int) $empresa)) {
                continue;
            }
            $agora = now();
            DB::table('comvis_recursos')->insertOrIgnore(array_map(fn (string $funcao) => ['business_id' => (int) $empresa, 'recurso' => $funcao,
                'ligado' => ! $ficaSem, 'config_json' => json_encode(self::ORIGEM), 'created_at' => $agora, 'updated_at' => $agora], self::FUNCOES));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('comvis_recursos')) {
            DB::table('comvis_recursos')->whereIn('recurso', self::FUNCOES)->delete();
        }
    }
};
