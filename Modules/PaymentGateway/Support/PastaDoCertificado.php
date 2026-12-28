<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;

/**
 * Onde ficam o certificado e a chave de cada credencial de cobrança.
 *
 * Os novos vão para o disco `cobranca`, em storage/. Os gravados antes no disco `local` continuam valendo
 * onde estão. Um arquivo só serve para a credencial dona da pasta.
 */
final class PastaDoCertificado
{
    public const DISCO = 'cobranca';

    private const DISCOS = [self::DISCO, 'local'];

    /** Grava e devolve o caminho completo, que vai para o `config_json`. */
    public static function guardar(PaymentGatewayCredential $cred, UploadedFile $arquivo, string $nome): string
    {
        $caminho = Storage::disk(self::DISCO)->path((string) $arquivo->storeAs(
            self::relativa($cred), $nome.'.'.$arquivo->getClientOriginalExtension(), self::DISCO
        ));
        if (is_file($caminho)) {
            @chmod($caminho, 0600);
        }

        return $caminho;
    }

    /** O caminho real, só se o arquivo está na pasta desta credencial. */
    public static function daCredencial(PaymentGatewayCredential $cred, string $caminho): ?string
    {
        $real = realpath($caminho);
        if ($real === false || empty($cred->business_id) || empty($cred->id)) {
            return null;
        }
        foreach (self::DISCOS as $disco) {
            $pasta = realpath(Storage::disk($disco)->path(self::relativa($cred)));
            if ($pasta !== false && str_starts_with($real, $pasta.DIRECTORY_SEPARATOR)) {
                return $real;
            }
        }

        return null;
    }

    public static function apagar(PaymentGatewayCredential $cred): void
    {
        foreach (self::DISCOS as $disco) {
            Storage::disk($disco)->deleteDirectory(self::relativa($cred));
        }
    }

    private static function relativa(PaymentGatewayCredential $cred): string
    {
        return 'payment-gateway/'.(int) $cred->business_id.'/'.(int) $cred->id;
    }
}
