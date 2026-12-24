<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Listeners;

use Modules\Whatsapp\Events\OmnichannelMessageReceived;
use Modules\Whatsapp\Services\BotMenu\AssistenteVirtual;
use Modules\Whatsapp\Services\BotMenu\MenuDeAtendimento;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/**
 * Mensagem recebida → bot de menu (US-WA-324). A decisão de responder ou não é toda do
 * `MenuDeAtendimento` (flag, menu ativo no canal, conversa sem atendente, mensagem nova).
 */
class ResponderMenuDeAtendimento
{
    public function handle(OmnichannelMessageReceived $event): void
    {
        if ($event->soNota) {
            return;
        }
        if (app(AssistenteVirtual::class)->assume($event->message)) {
            return; // US-WA-333: o canal é do assistente virtual
        }
        // Em qualquer canal, o menu só fala na empresa que ligou a função. O assistente tem a chave dele.
        if (app(RecursosDoAtendimento::class)->ligado((int) $event->message->business_id, 'respostas_automaticas')) {
            app(MenuDeAtendimento::class)->processar($event->message);
        }
    }
}
