<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\ContasDaLoja;

/**
 * O que está em aberto na empresa, a receber e a pagar: tudo, o que atrasou e o que vence no dia. Uma conta só, usada pelo
 * caixa na conversa com a Jana e pelo aviso da manhã (US-FIN-102).
 */
final class ContasDoDia
{
    /**
     * @param  User|null  $quem  quem vai ler; null = o sistema, a empresa inteira
     * @return array{receber: array{total: float, atrasado: float, hoje: float, quantas_hoje: int, quantas_atrasadas: int}, pagar: array{total: float, atrasado: float, hoje: float, quantas_hoje: int, quantas_atrasadas: int}}
     */
    public function ver(int $businessId, string $dia, ?User $quem): array
    {
        $l = DB::table('fin_titulos')->where('business_id', $businessId)
            ->when(app(ContasDaLoja::class)->restricao($businessId, $quem), fn ($q, string $so) => $q->whereRaw("({$so})")) // a parte de quem vai ler (US-FIN-102)
            ->whereNull('deleted_at')->whereIn('status', ['aberto', 'parcial'])->whereIn('tipo', ['receber', 'pagar'])
            ->groupBy('tipo')->selectRaw('tipo, SUM(valor_aberto) total, SUM(CASE WHEN vencimento < ? THEN valor_aberto ELSE 0 END) atrasado, SUM(CASE WHEN vencimento = ? THEN valor_aberto ELSE 0 END) hoje, SUM(vencimento = ?) quantas_hoje, SUM(vencimento < ?) quantas_atrasadas', [$dia, $dia, $dia, $dia])
            ->get()->keyBy('tipo');
        $um = fn (string $t): array => ['total' => round((float) ($l[$t]->total ?? 0), 2), 'atrasado' => round((float) ($l[$t]->atrasado ?? 0), 2), 'hoje' => round((float) ($l[$t]->hoje ?? 0), 2),
            'quantas_hoje' => (int) ($l[$t]->quantas_hoje ?? 0), 'quantas_atrasadas' => (int) ($l[$t]->quantas_atrasadas ?? 0)];

        return ['receber' => $um('receber'), 'pagar' => $um('pagar')];
    }
}
