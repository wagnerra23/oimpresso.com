<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Jana;

use App\Contracts\Jana\EncontraAoLado;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * Acha o caixa previsto pelo que a pessoa pediu na conversa da Jana (UC-JUNICA-31): "o caixa da
 * semana", "caixa dos próximos 15 dias", "o caixa do mês".
 *
 * Não é um registro: o id é quantos dias à frente, como na {@see CaixaAoLado}, de 7 a 30. Fora disso
 * não adivinha outro prazo: nada é achado. Sem prazo dito, a semana.
 */
final class CaixaEncontradoAoLado implements EncontraAoLado
{
    public function tipo(): string
    {
        return 'caixa';
    }

    public function comoPedir(): string
    {
        return 'caixa (o caixa previsto, de 7 a 30 dias à frente, como "o caixa da semana" ou "caixa dos próximos 15 dias")';
    }

    public function encontrar(Authorizable $usuario, int $businessId, string $pedido, int $limite): array
    {
        if ($businessId <= 0 || $limite <= 0 || ! $usuario->can('financeiro.dashboard.view')) {
            return [];
        }
        $pedido = mb_strtolower(trim($pedido));
        if (preg_match('/(\d+)\s*(dias?|semanas?)\b/u', $pedido, $m) === 1) {
            $dias = (int) $m[1] * (str_starts_with($m[2], 'semana') ? 7 : 1);
        } elseif (preg_match('/\d/', $pedido) === 1) {
            return [];
        } elseif (preg_match('/\bm[êe]s\b/u', $pedido) === 1) {
            $dias = 30;
        } elseif (preg_match('/\bquinzena\b/u', $pedido) === 1) {
            $dias = 15;
        } else {
            $dias = 7;
        }

        return $dias >= 7 && $dias <= 30 ? [$dias] : [];
    }
}
