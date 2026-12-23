<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Notify;

/**
 * Desfecho de `NotificadorClienteWhatsapp::notificar()` (US-WA-319).
 *
 * Só `Enviado` enfileirou mensagem. Os demais dizem por que não saiu, para quem chamou decidir o
 * caminho alternativo (e-mail, link manual) sem precisar repetir as checagens.
 */
enum ResultadoNotificacao: string
{
    case Enviado = 'enviado';
    case SemNumeroConfigurado = 'sem_numero_configurado';
    case ContatoNaoEncontrado = 'contato_nao_encontrado';
    case RecusouWhatsapp = 'recusou_whatsapp';
    case SemCelular = 'sem_celular';
    /** Trava do envio automático a cliente ligada (config/envio_cliente.php) e número fora da lista. */
    case BarradoPelaTrava = 'trava_de_envio';

    public function enviado(): bool
    {
        return $this === self::Enviado;
    }
}
