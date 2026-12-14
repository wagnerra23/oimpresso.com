<?php

declare(strict_types=1);

namespace App\Contracts\Motor\Nulo;

use App\Contracts\Motor\ConversaDoMotor;

/** Padrão quando o módulo Forja não está carregado: ninguém tem o motor de decisão. */
final class SemConversaDoMotor implements ConversaDoMotor
{
    public function disponivelPara(int $businessId, int $userId): bool
    {
        return false;
    }

    public function precisaDeRespostaDeAgora(string $pergunta): bool
    {
        return false;
    }

    public function perguntar(int $businessId, int $userId, string $pergunta): array
    {
        return [
            'resposta' => 'O motor de decisão não está disponível nesta instalação, então não tenho como responder por ele.',
            'acoes'    => [],
            'atendida' => false,
        ];
    }
}
