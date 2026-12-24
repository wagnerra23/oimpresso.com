<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Tests\Support;

/**
 * Certificado falso do Inter para teste, um por processo.
 *
 * O `InterBankingClient` grava o PEM em `/tmp/inter_{crt,key}_{md5}.pem`. A lane Unit roda em 4 processos
 * com o mesmo `/tmp`: contar ou apagar por `inter_key_*.pem` enxerga o arquivo do vizinho e reprova ao
 * acaso (23/12/2026). Aqui o conteúdo leva o número do processo, e cada teste só olha e só apaga o seu.
 */
final class CertInterDeTeste
{
    public static function crt(): string
    {
        return "-----BEGIN CERTIFICATE-----\nfake-".getmypid()."\n-----END CERTIFICATE-----\n";
    }

    public static function key(): string
    {
        return "-----BEGIN PRIVATE KEY-----\nFAKE-".getmypid()."\n-----END PRIVATE KEY-----\n";
    }

    public static function caminhoCrt(): string
    {
        return sys_get_temp_dir().DIRECTORY_SEPARATOR.'inter_crt_'.md5(self::crt()).'.pem';
    }

    public static function caminhoKey(): string
    {
        return sys_get_temp_dir().DIRECTORY_SEPARATOR.'inter_key_'.md5(self::key()).'.pem';
    }

    public static function apaga(): void
    {
        foreach ([self::caminhoCrt(), self::caminhoKey()] as $arquivo) {
            if (is_file($arquivo)) {
                unlink($arquivo);
            }
        }
    }
}
