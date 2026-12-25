<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

/** Sobra ou falta de cada forma no fechamento do caixa (US-FIN-099). Quem implementa é o Financeiro. */
interface ConferenciaDoCaixa
{
    /** A empresa ligou a conferência? Desligada, o fechamento segue como sempre. */
    public function ligada(int $businessId): bool;

    /** @param  array<string, float|null>  $contado  forma => valor contado; o que não veio não é conferido */
    public function conferir(int $businessId, int $turnoId, array $contado, ?string $justificativa, int $userId): int;
}
