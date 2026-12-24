<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Http\Controllers\Publico;

use App\Http\Controllers\Controller;
use App\Scopes\ScopeByBusiness;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Services\Midia\MidiaDaConversa;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /atendimento/midia-provedor/{mensagem} — o provedor de WhatsApp baixa aqui a mídia que
 * vamos enviar (US-WA-072).
 *
 * Sem login de propósito: quem chama é o daemon no CT 100. A porta é o middleware `signed`: o
 * link vale para uma única mensagem e expira em minutos. Só serve mídia que a empresa está
 * enviando, e só do diretório da empresa dona da mensagem.
 */
class MidiaParaProvedorController extends Controller
{
    public function __invoke(int $mensagem): StreamedResponse
    {
        // SUPERADMIN: rota sem sessão, o escopo por empresa não atua. O id vem da URL assinada
        // por nós, e o caminho é conferido contra a empresa da própria mensagem logo abaixo.
        $m = Message::query()
            ->withoutGlobalScope(ScopeByBusiness::class)
            ->where('direction', 'outbound')
            ->findOrFail($mensagem);

        $caminho = (string) $m->media_url;
        abort_unless(
            str_starts_with($caminho, "whatsapp/{$m->business_id}/") && ! str_contains($caminho, '..'),
            404,
        );

        return MidiaDaConversa::responder($caminho);
    }
}
