<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use App\Contracts\Financeiro\ClientesSemCobranca;
use Illuminate\Support\Facades\DB;

/**
 * Soma à regra do dono ("não cobrar este cliente") a pausa com data e a promessa que ainda não venceu (US-FIN-102).
 * Passada a data, os lembretes voltam sozinhos.
 */
final class ClientesPausados implements ClientesSemCobranca
{
    public function __construct(private readonly ClientesSemCobranca $regraDoDono, private readonly RecursosDoFinanceiro $recursos)
    {
    }

    public function naoCobrar(int $businessId, int $contatoId): bool
    {
        if ($this->regraDoDono->naoCobrar($businessId, $contatoId)) {
            return true;
        }
        if (! $this->recursos->ligado($businessId, 'pausar_lembretes')) {
            return false;
        }
        $hoje = now()->toDateString();

        return DB::table('fin_pausas_regua')->where('business_id', $businessId)->where('cliente_id', $contatoId)->where('ate', '>=', $hoje)->exists()
            || DB::table('fin_promessas as p')->join('fin_titulos as t', 't.id', '=', 'p.titulo_id')->where('p.business_id', $businessId)->where('t.business_id', $businessId)
                ->where('t.cliente_id', $contatoId)->whereIn('t.status', ['aberto', 'parcial'])->where('p.para', '>=', $hoje)->exists();
    }
}
