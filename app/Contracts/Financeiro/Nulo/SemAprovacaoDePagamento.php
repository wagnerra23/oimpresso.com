<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro\Nulo;

use App\Contracts\Financeiro\AprovacaoDePagamento;

/** Padrão quando o módulo Financeiro não está carregado: nada pendente, nada se aprova. */
final class SemAprovacaoDePagamento implements AprovacaoDePagamento
{
    public function pendentes(int $businessId, int $limite): array
    {
        return [];
    }

    public function titulo(int $businessId, int $tituloId): ?array
    {
        return null;
    }

    public function aprovar(int $businessId, int $tituloId, int $userId): array
    {
        return ['aprovado' => false, 'motivo' => 'O Financeiro não está ligado nesta instalação.', 'encontrado' => false];
    }
}
