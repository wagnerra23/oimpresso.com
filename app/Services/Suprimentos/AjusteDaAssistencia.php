<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O ajuste que nasceu de um aparelho desmontado ou de uma peça do técnico não se exclui na lista de ajustes: o aparelho
 * voltaria ao saldo com as peças dele ainda lá, e a peça perdida voltaria sem o controle saber (US-ESTOQUE-061/062).
 *
 * Só lê e responde a recusa; nulo = livre. Vale também com a regra desligada depois. Tier 0: empresa em toda consulta.
 */
final class AjusteDaAssistencia
{
    public function trava(int $empresa, int $ajusteId): ?string
    {
        if (! Schema::hasTable('assistencia_tecnico_movimentos')) {
            return null;
        }
        if (DB::table('assistencia_desmontagens')->where('business_id', $empresa)->where('saida_id', $ajusteId)->where('status', 'feita')->exists()) {
            return 'Este ajuste é a saída de um aparelho desmontado. Para voltar atrás, use Desfazer em Peças da assistência › Aparelhos desmontados.';
        }

        return DB::table('assistencia_tecnico_movimentos')->where('business_id', $empresa)->where('ajuste_id', $ajusteId)->whereNull('desfeito_em')->exists()
            ? 'Este ajuste é de uma peça que estava com o técnico externo. Para voltar atrás, use Desfazer em Peças da assistência › Com o técnico externo.' : null;
    }
}
