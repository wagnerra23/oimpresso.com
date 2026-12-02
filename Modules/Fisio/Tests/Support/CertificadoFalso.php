<?php

declare(strict_types=1);

namespace Modules\Fisio\Tests\Support;

use Modules\Fisio\Contracts\CertificadoDaEmpresa;

/**
 * A1 de teste para a assinatura dos documentos (US-FISIO-090): par de chaves e certificado
 * autoassinado gerados na hora pelo OpenSSL do PHP, exportados como PFX com senha. Só para a
 * empresa indicada; as outras ficam sem certificado (como em produção sem A1 no fiscal).
 *
 * Não é ICP-Brasil (a cadeia não fecha na AC Raiz): o teste prova a mecânica — campo de assinatura,
 * /ByteRange e CMS que confere com o certificado — não a confiança na cadeia.
 */
final class CertificadoFalso implements CertificadoDaEmpresa
{
    public const TITULAR = 'CLINICA FIXTURE LTDA';

    public string $pfx;

    public string $certPem;

    public function __construct(public readonly int $businessId, string $titular = self::TITULAR)
    {
        $chave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => $titular, 'countryName' => 'BR'], $chave);
        $cert = openssl_csr_sign($csr, null, $chave, 30);
        openssl_pkcs12_export($cert, $pfx, $chave, 'senha-teste');
        openssl_x509_export($cert, $pem);
        $this->pfx = (string) $pfx;
        $this->certPem = (string) $pem;
    }

    public function carregar(int $businessId): ?array
    {
        return $businessId === $this->businessId ? ['pfx' => $this->pfx, 'senha' => 'senha-teste'] : null;
    }
}
