<?php

declare(strict_types=1);

namespace App\Contracts\Producao\Nulo;

use App\Contracts\Producao\ProducaoDaVenda;

/** Padrão quando o módulo Producao não está carregado: a venda não tem OS do PCP e a gaveta não mostra o painel. */
final class SemProducaoDaVenda implements ProducaoDaVenda
{
    public function ordens(int $businessId, int $transactionId): array
    {
        return [];
    }

    public function placar(int $businessId, int $transactionId): array
    {
        return ['total' => 0, 'prontas' => 0];
    }

    public function painel(int $businessId, int $transactionId): array
    {
        return [
            'disponivel' => false,
            'ordens' => [],
            'entregue' => ['bloqueado' => false, 'total' => 0, 'prontas' => 0, 'motivo' => null],
        ];
    }
}
