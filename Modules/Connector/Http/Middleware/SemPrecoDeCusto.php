<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Middleware;

use App\Http\Middleware\ConfereLeitura;
use App\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Com a regra `conferir_leituras`, quem não vê preço de compra nas telas recebe esses campos vazios na API. */
final class SemPrecoDeCusto
{
    private const CAMPOS = ['default_purchase_price' => 1, 'dpp_inc_tax' => 1, 'purchase_price' => 1, 'purchase_price_inc_tax' => 1,
        'pp_inc_tax' => 1, 'pp_without_discount' => 1, 'profit_percent' => 1, 'last_purchased_price' => 1, 'stock_price' => 1, 'mfg_production_cost' => 1];

    public function handle(Request $request, Closure $next): mixed
    {
        $resposta = $next($request);
        $u = $request->user();
        if ($resposta instanceof JsonResponse && $u instanceof User && ConfereLeitura::vale($u) && ! $u->can('view_purchase_price')) {
            $dados = $resposta->getData();
            $this->esvaziar($dados);
            $resposta->setData($dados);
        }

        return $resposta;
    }

    private function esvaziar(mixed &$dado): void
    {
        if (! is_array($dado) && ! $dado instanceof \stdClass) {
            return;
        }
        foreach ($dado as $campo => &$valor) {
            if (is_string($campo) && isset(self::CAMPOS[$campo])) {
                $valor = null;
            } else {
                $this->esvaziar($valor);
            }
        }
    }
}
