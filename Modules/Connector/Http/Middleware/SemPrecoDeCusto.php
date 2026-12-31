<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Middleware;

use App\Http\Middleware\ConfereLeitura;
use App\Services\Estoque\CustoSoParaQuemVe;
use App\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Com a regra `conferir_leituras` ou `custo_so_para_quem_ve`, quem não vê preço de compra nas telas recebe esses campos vazios na API. */
final class SemPrecoDeCusto
{
    public function handle(Request $request, Closure $next): mixed
    {
        $resposta = $next($request);
        $u = $request->user();
        // Resposta sem nenhum desses campos não tem o que esvaziar: nem a regra nem a permissão são lidas.
        if ($resposta instanceof JsonResponse && $u instanceof User && Str::contains((string) $resposta->getContent(), array_map(fn (string $c): string => '"'.$c.'"', CustoSoParaQuemVe::CAMPOS)) && $this->esconde($u)) {
            $dados = $resposta->getData();
            $this->esvaziar($dados);
            $resposta->setData($dados);
        }

        return $resposta;
    }

    /** O usuário central do programa de mesa atende todas as empresas e fica de fora das duas regras. */
    private function esconde(User $u): bool
    {
        $central = in_array((int) $u->id, array_map('intval', (array) config('connector.delphi_master_user_ids', [])), true);

        return ! $u->can('view_purchase_price') && (ConfereLeitura::vale($u) || (! $central && ! app(CustoSoParaQuemVe::class)->ve((int) $u->business_id, $u)));
    }

    private function esvaziar(mixed &$dado): void
    {
        if (! is_array($dado) && ! $dado instanceof \stdClass) {
            return;
        }
        foreach ($dado as $campo => &$valor) {
            if (is_string($campo) && in_array($campo, CustoSoParaQuemVe::CAMPOS, true)) {
                $valor = null;
            } else {
                $this->esvaziar($valor);
            }
        }
    }
}
