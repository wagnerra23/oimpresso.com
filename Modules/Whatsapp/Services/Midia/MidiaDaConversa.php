<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Midia;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Onde mora a mídia das conversas (US-WA-072): foto, áudio e documento de cliente ficam em disco
 * privado, fora do webroot. `messages.media_url` guarda só o caminho relativo
 * `whatsapp/{empresa}/{ano-mês}/{uuid}.{ext}`, igual nos dois discos.
 *
 * Grava sempre no privado. Lê do privado e, se não achar, do público: é onde está a mídia
 * anterior a esta mudança, até `whatsapp:midia-privada` movê-la.
 */
final class MidiaDaConversa
{
    public const DISCO_PRIVADO = 'whatsapp_midia';

    public const DISCO_ANTIGO = 'public';

    /** `WHATSAPP_MEDIA_DISK=public` num .env antigo não pode trazer a mídia de volta ao público. */
    public static function disco(): string
    {
        $disco = (string) config('whatsapp.media.disk', self::DISCO_PRIVADO);

        return in_array($disco, ['', self::DISCO_ANTIGO], true) ? self::DISCO_PRIVADO : $disco;
    }

    /** Falha alto: mensagem apontando para arquivo que não foi gravado é mídia perdida em silêncio. */
    public static function gravar(string $caminho, string $conteudo): void
    {
        if (! Storage::disk(self::disco())->put($caminho, $conteudo)) {
            throw new RuntimeException('Não foi possível gravar a mídia no disco '.self::disco().'.');
        }
    }

    /** Disco em que o arquivo está hoje, ou null quando não existe em nenhum. */
    public static function discoDe(string $caminho): ?string
    {
        foreach ([self::disco(), self::DISCO_ANTIGO] as $disco) {
            if (Storage::disk($disco)->exists($caminho)) {
                return $disco;
            }
        }

        return null;
    }

    /** Apaga dos dois discos: arquivo no meio da mudança pode estar em ambos. Diz se havia algo. */
    public static function apagar(string $caminho): bool
    {
        $apagou = false;
        foreach (array_unique([self::disco(), self::DISCO_ANTIGO]) as $disco) {
            if (Storage::disk($disco)->exists($caminho)) {
                $apagou = Storage::disk($disco)->delete($caminho) || $apagou;
            }
        }

        return $apagou;
    }

    /** Caminho absoluto no servidor, para quem precisa do arquivo (transcrição). */
    public static function caminhoLocal(string $caminho): ?string
    {
        $disco = self::discoDe($caminho);

        return $disco === null ? null : Storage::disk($disco)->path($caminho);
    }

    /** Quem chama já conferiu a empresa. `no-store`: nenhum cache no meio do caminho guarda a mídia. */
    public static function responder(string $caminho): StreamedResponse
    {
        $disco = self::discoDe($caminho);
        abort_if($disco === null, 404, 'Media not found');

        return Storage::disk($disco)->response($caminho, null, ['Cache-Control' => 'private, no-store']);
    }

    /**
     * Link que o provedor usa para baixar a mídia na hora do envio: assinado, preso a uma mensagem
     * e com prazo curto. Cada tentativa do job gera outro. A assinatura cobre o caminho e não o
     * domínio, então vale igual quando quem gera é a fila (que só conhece o APP_URL).
     */
    public static function linkParaProvedor(int $mensagemId): string
    {
        $minutos = max(1, (int) config('whatsapp.media.link_provedor_minutos', 15));

        return url(URL::temporarySignedRoute(
            'atendimento.midia.provedor',
            now()->addMinutes($minutos),
            ['mensagem' => $mensagemId],
            absolute: false,
        ));
    }
}
