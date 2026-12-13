<?php

declare(strict_types=1);

namespace App\Contracts\Atendimento\Nulo;

use App\Contracts\Atendimento\CanalDoUsuarioWhatsapp;

/**
 * Padrão enquanto nenhum módulo manda WhatsApp a usuário interno: o aviso só iria para o log
 * ({@see SoRegistraAvisoAoUsuario}), então o canal nunca está pronto.
 */
final class SemCanalDoUsuario implements CanalDoUsuarioWhatsapp
{
    public function situacao(int $businessId, int $userId): array
    {
        return ['pronto' => false, 'motivo' => 'so_log'];
    }

    public function reservar(int $businessId, int $userId): array
    {
        return $this->situacao($businessId, $userId);
    }

    public function celularSugerido(int $businessId, int $userId): ?string
    {
        return null;
    }

    public function confirmarCelular(int $businessId, int $userId, string $celular): array
    {
        return $this->situacao($businessId, $userId);
    }
}
