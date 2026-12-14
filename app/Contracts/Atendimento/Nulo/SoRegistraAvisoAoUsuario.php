<?php

declare(strict_types=1);

namespace App\Contracts\Atendimento\Nulo;

use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use Illuminate\Support\Facades\Log;

/**
 * Padrão enquanto nenhum módulo manda WhatsApp a usuário interno: não envia nada, só registra no
 * log que haveria um aviso, com o texto GRAVADO (sem link nem outro dado sigiloso).
 */
final class SoRegistraAvisoAoUsuario implements AvisaUsuarioWhatsapp
{
    public function avisarUsuario(int $businessId, int $userId, string $texto, string $gravado): array
    {
        Log::info('aviso.usuario.whatsapp.so_log', [
            'business_id' => $businessId,
            'user_id'     => $userId,
            'texto'       => $gravado,
        ]);

        return ['enviado' => false, 'motivo' => 'so_log'];
    }
}
