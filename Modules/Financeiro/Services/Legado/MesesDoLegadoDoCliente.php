<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Legado;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Contracts\MesesCobradosNoLegado;

/**
 * {@see MesesCobradosNoLegado}: os meses de vencimento das contas a receber que o importador do Delphi gravou para o
 * cliente. Não distingue mensalidade de outra conta do Delphi: na dúvida, o mês conta como cobrado (o custo de pular
 * um mês é a pessoa ajustar a data no drawer; o de não pular é cobrar duas vezes).
 */
final class MesesDoLegadoDoCliente implements MesesCobradosNoLegado
{
    public const ORIGEM = 'wr-comercial-delphi';

    public function meses(int $businessId, int $clienteId, string $desdeMes): array
    {
        if ($businessId <= 0 || $clienteId <= 0 || ! preg_match('/^\d{4}-\d{2}$/', $desdeMes) || ! Schema::hasTable('fin_titulos')) {
            return [];
        }

        return DB::table('fin_titulos')->where('business_id', $businessId)->where('cliente_id', $clienteId)
            ->where('tipo', 'receber')->where('status', '<>', 'cancelado')->whereNull('deleted_at')
            ->where('vencimento', '>=', $desdeMes.'-01')
            ->where('metadata->legacy_source', self::ORIGEM)
            ->orderBy('vencimento')->pluck('vencimento')
            ->map(fn ($v) => substr((string) $v, 0, 7))->unique()->values()->all();
    }
}
