<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Whatsapp\Services\BotMenu\AssistenteVirtual;

/** Responde uma mensagem recebida como assistente virtual (US-WA-333). Leva a empresa, porque a fila não tem sessão. */
class ResponderComoAssistenteJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Uma tentativa: repetir poderia responder tarde; quem falha segue com uma pessoa. */
    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public readonly int $businessId, public readonly int $mensagemId) {}

    public function handle(AssistenteVirtual $assistente): void
    {
        $assistente->responder($this->businessId, $this->mensagemId);
    }
}
