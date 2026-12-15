<?php

declare(strict_types=1);

namespace App\Contracts\Notificacao\Nulo;

use App\Contracts\Notificacao\PushNoApp;

/** Padrão sem o módulo que guarda os aparelhos: ninguém tem aparelho e nada sai. */
final class SemPushNoApp implements PushNoApp
{
    public function registrar(int $businessId, int $userId, string $token, string $plataforma): void {}

    public function desativar(int $businessId, int $userId, string $token): int
    {
        return 0;
    }

    public function temAparelho(int $businessId, int $userId): bool
    {
        return false;
    }

    public function enviar(int $businessId, int $userId, string $titulo, string $corpo, array $dados = []): array
    {
        return ['enviados' => 0, 'motivo' => 'sem_aparelho'];
    }
}
