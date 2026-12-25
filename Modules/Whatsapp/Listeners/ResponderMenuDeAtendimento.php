<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Listeners;

use Modules\Whatsapp\Events\OmnichannelMessageReceived;
use Modules\Whatsapp\Services\BotMenu\AssistenteVirtual;
use Modules\Whatsapp\Services\BotMenu\MenuDeAtendimento;

/**
 * Mensagem recebida → bot de menu (US-WA-324). A decisão de responder ou não é toda do
 * `MenuDeAtendimento` (flag, menu ativo no canal, conversa sem atendente, mensagem nova).
 */
class ResponderMenuDeAtendimento
{
    public function handle(OmnichannelMessageReceived $event): void
    {
        if (app(AssistenteVirtual::class)->assume($event->message)) {
            return; // US-WA-333: o canal é do assistente virtual
        }
        app(MenuDeAtendimento::class)->processar($event->message);
    }
}
