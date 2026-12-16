<?php

declare(strict_types=1);

namespace App\Contracts\Atendimento\Nulo;

use App\Contracts\Atendimento\AvisaFuncionarioWhatsapp;
use Illuminate\Support\Facades\Log;

/**
 * Padrão enquanto nenhum módulo manda WhatsApp a funcionário: não envia nada, só registra no log
 * que haveria uma mensagem (sem o texto, que pode citar cliente ou pedido).
 */
final class SoRegistraAvisoAoFuncionario implements AvisaFuncionarioWhatsapp
{
    public function avisarFuncionario(int $businessId, int $userId, string $texto): array
    {
        Log::info('aviso.funcionario.whatsapp.so_log', [
            'business_id' => $businessId,
            'user_id'     => $userId,
            'caracteres'  => mb_strlen($texto),
        ]);

        return ['enviado' => false, 'motivo' => 'so_log'];
    }
}
