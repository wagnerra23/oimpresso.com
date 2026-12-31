<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;

/** Rotina que só mostra (US-FIN-101): a prévia é o relatório, e não há o que confirmar. */
abstract class Consulta extends Rotina
{
    final public function paraFazer(): array
    {
        return [];
    }

    final public function fazer(int $biz, array $d, User $quem): string
    {
        throw new \DomainException('Esta rotina só mostra.');
    }
}
