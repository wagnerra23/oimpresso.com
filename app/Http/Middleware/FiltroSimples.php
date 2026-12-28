<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * US-ESTOQUE-007: filtro de lista que chega fora do formato é ignorado, em vez de derrubar a lista com erro 500.
 *
 * Só olha os filtros de valor único destas listas: texto ou número, e data no formato do banco. O que a tabela
 * antiga manda em lista (`columns`, `order`, `search`) passa como veio.
 */
final class FiltroSimples
{
    private const UNICOS = ['location_id', 'supplier_id', 'status', 'payment_status', 'shipping_status', 'created_by', 'q', 'busca'];

    private const DATAS = ['start_date', 'end_date', 'date_start', 'date_end'];

    public function handle(Request $request, Closure $next): mixed
    {
        foreach ([...self::UNICOS, ...self::DATAS] as $filtro) {
            $valor = $request->query($filtro);
            if ($valor === null) {
                continue;
            }
            if (! is_string($valor) || (in_array($filtro, self::DATAS, true) && $valor !== '' && ! $this->data($valor))) {
                $request->query->remove($filtro);
                $request->request->remove($filtro);
            }
        }

        return $next($request);
    }

    private function data(string $valor): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $valor, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
