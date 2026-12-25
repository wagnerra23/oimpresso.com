<?php

declare(strict_types=1);

namespace App\Services\Arquivos;

use App\Media;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Link de arquivo enviado que vai para fora do sistema (ex.: a prova de arte que o cliente aprova sem login).
 *
 * Quem recebe não tem login: o endereço sai assinado e com prazo. Só assina arquivo da própria empresa;
 * qualquer outro endereço volta como veio.
 */
final class LinkDeArquivo
{
    public const DIAS = 7;

    public static function paraQuemRecebe(string $url, int $empresa): string
    {
        if (preg_match('~^(?:https?://([^/]+))?/uploads/(media|documents)/([^/?#]+)~i', $url, $m) !== 1) {
            return $url;
        }
        $casa = array_filter([parse_url((string) config('app.url'), PHP_URL_HOST), request()->getHost()]);
        if ($m[1] !== '' && ! in_array(strtolower((string) preg_replace('/^www\.|:\d+$/i', '', $m[1])), $casa, true)) {
            return $url;
        }
        $arquivo = rawurldecode($m[3]);
        $daEmpresa = $m[2] === 'media'
            ? Media::where('business_id', $empresa)->where('file_name', $arquivo)->exists()
            : DB::table('transactions')->where('business_id', $empresa)->where('document', $arquivo)->exists();

        return $daEmpresa ? URL::temporarySignedRoute('arquivo.enviado', now()->addDays(self::DIAS), ['pasta' => $m[2], 'arquivo' => $arquivo]) : $url;
    }
}
