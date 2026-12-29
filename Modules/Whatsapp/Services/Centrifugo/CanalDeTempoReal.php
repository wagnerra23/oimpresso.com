<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Centrifugo;

/**
 * Nome do canal de tempo real das mensagens (US-WA-069): um por canal de atendimento.
 *
 * O aviso leva o corpo da mensagem, então o nome precisa separar quem pode ler. Quem publica e
 * quem emite o token usam este método: nome montado à mão num dos lados deixa a tela muda.
 */
final class CanalDeTempoReal
{
    public static function nome(int $businessId, int $canalId): string
    {
        return "omnichannel:business:{$businessId}:channel:{$canalId}";
    }

    /** Avisos da equipe: só a própria pessoa escuta. */
    public static function daPessoa(int $businessId, int $userId): string
    {
        return "omnichannel:business:{$businessId}:user:{$userId}";
    }
}
