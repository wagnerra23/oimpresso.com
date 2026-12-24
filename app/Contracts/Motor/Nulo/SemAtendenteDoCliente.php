<?php

declare(strict_types=1);

namespace App\Contracts\Motor\Nulo;

use App\Contracts\Motor\AtendenteDoCliente;

/** Sem módulo de ramo: o assistente virtual nunca está ligado e tudo segue com as pessoas. */
final class SemAtendenteDoCliente implements AtendenteDoCliente
{
    public function ativo(int $businessId, int $canalId): bool
    {
        return false;
    }

    public function responder(int $businessId, ?string $telefone, array $conversa): array
    {
        return ['texto' => 'Vou chamar uma pessoa para te atender.', 'desfecho' => 'pessoa', 'motivo' => 'sem_assistente', 'dados' => []];
    }

    public function apresentacao(int $businessId): string
    {
        return '';
    }
}
