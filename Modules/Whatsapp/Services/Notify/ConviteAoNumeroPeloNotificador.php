<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Notify;

use App\Contracts\Atendimento\EnviaConviteWhatsapp;

/**
 * Liga o contrato do núcleo `EnviaConviteWhatsapp` (ADR 0474 D2) ao {@see NotificadorClienteWhatsapp}:
 * mesmo canal de saída padrão, mesma fila e mesmas travas de canal e celular; só não exige contato,
 * porque o número é de quem ainda não é cliente (o profissional indicado pelo paciente).
 */
final class ConviteAoNumeroPeloNotificador implements EnviaConviteWhatsapp
{
    private const MOTIVO = [
        'sem_numero_configurado' => 'sem_canal',
        'sem_celular' => 'sem_celular',
    ];

    public function __construct(private readonly NotificadorClienteWhatsapp $notificador) {}

    public function enviar(int $businessId, string $celular, string $nome, string $texto): array
    {
        $r = $this->notificador->notificarNumero($businessId, $celular, $nome, $texto);

        return ['enviado' => $r->enviado(), 'motivo' => $r->enviado() ? null : (self::MOTIVO[$r->value] ?? $r->value)];
    }
}