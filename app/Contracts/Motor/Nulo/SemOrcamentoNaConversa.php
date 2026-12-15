<?php

declare(strict_types=1);

namespace App\Contracts\Motor\Nulo;

use App\Contracts\Motor\OrcamentoNaConversa;

/** Padrão quando o módulo Forja não está carregado: ninguém pede orçamento pela conversa. */
final class SemOrcamentoNaConversa implements OrcamentoNaConversa
{
    public function disponivelPara(int $businessId, int $userId): bool
    {
        return false;
    }

    public function montar(int $businessId, int $userId, array $pedido): array
    {
        return [
            'resposta' => 'O orçamento pela conversa não está disponível nesta instalação.',
            'atendida' => false,
            'cartoes'  => [],
        ];
    }
}
