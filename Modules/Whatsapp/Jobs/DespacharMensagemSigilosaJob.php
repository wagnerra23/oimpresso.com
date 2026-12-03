<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Jobs;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Services\Notify\EcoSigiloso;

/**
 * Mensagem do sistema com segredo (PIN): a linha em `messages` guarda o corpo MASCARADO (o que a
 * Caixa Unificada mostra); o texto real só viaja aqui, no payload cifrado da fila, e vai ao daemon.
 * E1 · ADR 0478 ({@see \App\Contracts\Atendimento\AvisaClienteWhatsappSigiloso}).
 */
class DespacharMensagemSigilosaJob extends DespacharMensagemDoSistemaJob implements ShouldBeEncrypted
{
    public function __construct(int $businessId, int $messageId, public string $texto)
    {
        parent::__construct($businessId, $messageId);
    }

    protected function textoDoEnvio(Message $mensagem): string
    {
        // O eco "enviado por mim" que o canal devolve chega com o texto inteiro: marca antes de
        // enviar para o webhook gravar o corpo mascarado ({@see EcoSigiloso}).
        EcoSigiloso::marcar($this->businessId, $this->texto, (string) $mensagem->body);

        return $this->texto;
    }
}