<?php

declare(strict_types=1);

namespace App\Contracts\Motor\Nulo;

use App\Contracts\Motor\HistoricoDaConversa;

/** Padrão quando a Jana não está carregada: o motor responde, sem guardar a troca. */
final class SemHistoricoDaConversa implements HistoricoDaConversa
{
    public function guardar(int $businessId, int $userId, string $pergunta, string $resposta, array $fontes, string $redigidoPor, string $paraIa): array
    {
        // Um número só para a tela distinguir as trocas enquanto está aberta.
        return ['id' => random_int(1, PHP_INT_MAX >> 11), 'criada_em' => null];
    }

    public function ultimas(int $businessId, int $userId, int $limite): array
    {
        return [];
    }
}
