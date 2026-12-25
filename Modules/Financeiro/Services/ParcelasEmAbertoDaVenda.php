<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** O que o cliente ainda deve de uma venda, parcela por parcela. Só lê; quem usa é a fatura da nota fiscal. */
final class ParcelasEmAbertoDaVenda
{
    /** @return Collection<int,\stdClass> com `vencimento` e `valor_aberto`, na ordem do vencimento */
    public static function ler(int $businessId, int $vendaId): Collection
    {
        return DB::table('fin_titulos')->where('business_id', $businessId)->where('tipo', 'receber')
            ->where('origem', 'venda')->where('origem_id', $vendaId)->whereIn('status', ['aberto', 'parcial'])
            ->whereNull('deleted_at')->orderBy('vencimento')->orderBy('id')->get(['vencimento', 'valor_aberto']);
    }
}
