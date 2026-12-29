<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Modulos;

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use Illuminate\Contracts\Auth\Access\Authorizable;

/** Acha, entre os módulos conectados, quem mostra este tipo de registro ao lado da conversa (ADR 0501). */
final class FichasAoLado
{
    /**
     * Lê o registro de agora: duas chamadas iguais podem dar resultados diferentes (antes e depois de salvar).
     *
     * @phpstan-impure
     */
    public function abrir(Authorizable $usuario, int $businessId, string $tipo, int $id): ?Ficha
    {
        if ($businessId <= 0 || $id <= 0) {
            return null;
        }
        foreach (app()->tagged(FichaAoLado::TAG) as $f) {
            if ($f instanceof FichaAoLado && $f->tipo() === $tipo) {
                return $f->ficha($usuario, $businessId, $id);
            }
        }

        return null;
    }
}
