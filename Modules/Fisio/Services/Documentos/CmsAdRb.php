<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Documentos;

use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use RuntimeException;

/**
 * Assinatura CMS destacada no formato da Política AD-RB para PDF da ICP-Brasil
 * (PA_PAdES_AD_RB v1.3, OID 2.16.76.1.7.1.11.1.3 — vigente desde 23/07/2025, DOC-ICP-15.03).
 *
 * A política exige quatro atributos assinados: contentType, messageDigest, signingCertificateV2 e
 * sigPolicyId (lidos do próprio arquivo da política). O `openssl_cms_sign` do PHP não aceita
 * atributo assinado próprio, então a SignedData é montada aqui em DER e só a assinatura RSA/EC é
 * feita pelo OpenSSL (`openssl_sign`, SHA-256). Sem signing-time: no PAdES a hora vai no /M do PDF.
 *
 * O hash da política (`POLITICA_HASH`) é SHA-256 de signPolicyHashAlg + signPolicyInfo, o mesmo
 * valor de signPolicyHash no fim do arquivo .der da política — NÃO o hash do arquivo publicado na
 * LPA (com o da LPA o validador do ITI acusa "resumo criptográfico da política incorreto").
 * Conferido em 2026-12-02 no arquivo baixado de politicas.icpbrasil.gov.br.
 */
final class CmsAdRb
{
    public const POLITICA_OID = '2.16.76.1.7.1.11.1.3';

    public const POLITICA_URL = 'http://politicas.icpbrasil.gov.br/PA_PAdES_AD_RB_v1_3.der';

    public const POLITICA_HASH = '23e4be4b9b362172e4ebb0e72b86a133ece5aad843d8651c6e38a0ba3f08fc60';

    private const OID_DATA = '1.2.840.113549.1.7.1';

    private const OID_SIGNED_DATA = '1.2.840.113549.1.7.2';

    private const OID_SHA256 = '2.16.840.1.101.3.4.2.1';

    private const OID_SHA256_RSA = '1.2.840.113549.1.1.11';

    private const OID_ECDSA_SHA256 = '1.2.840.10045.4.3.2';

    private const OID_CONTENT_TYPE = '1.2.840.113549.1.9.3';

    private const OID_MESSAGE_DIGEST = '1.2.840.113549.1.9.4';

    private const OID_SIGNING_CERT_V2 = '1.2.840.113549.1.9.16.2.47';

    private const OID_SIG_POLICY_ID = '1.2.840.113549.1.9.16.2.15';

    private const OID_SPURI = '1.2.840.113549.1.9.16.5.1';

    /**
     * @param  list<string>  $cadeia  certificados intermediários em PEM
     * @return string CMS SignedData (ContentInfo) em DER
     */
    public static function assinar(string $dados, OpenSSLCertificate|string $cert, OpenSSLAsymmetricKey|string $chave, array $cadeia = []): string
    {
        $certDer = self::pemParaDer($cert);
        [$emissor, $serial] = self::emissorESerial($certDer);
        $ehEc = (openssl_pkey_get_details(openssl_pkey_get_private($chave) ?: throw new RuntimeException('chave'))['type'] ?? null) === OPENSSL_KEYTYPE_EC;

        $sha256 = self::seq(self::oid(self::OID_SHA256));
        $atributos = [
            self::atributo(self::OID_CONTENT_TYPE, self::oid(self::OID_DATA)),
            self::atributo(self::OID_MESSAGE_DIGEST, self::octet(hash('sha256', $dados, true))),
            self::atributo(self::OID_SIGNING_CERT_V2, self::seq(self::seq(self::seq(
                self::octet(hash('sha256', $certDer, true))
                .self::seq(self::seq(self::tlv(0xA4, $emissor)).$serial)
            )))),
            self::atributo(self::OID_SIG_POLICY_ID, self::seq(
                self::oid(self::POLITICA_OID)
                .self::seq($sha256.self::octet((string) hex2bin(self::POLITICA_HASH)))
                .self::seq(self::seq(self::oid(self::OID_SPURI).self::tlv(0x16, self::POLITICA_URL)))
            )),
        ];
        $conjunto = self::conjunto($atributos);

        if (! openssl_sign(self::tlv(0x31, $conjunto), $assinatura, $chave, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('openssl_sign falhou');
        }

        $signerInfo = self::seq(
            self::inteiro("\x01")
            .self::seq($emissor.$serial)
            .$sha256
            .self::tlv(0xA0, $conjunto)
            .self::seq(self::oid($ehEc ? self::OID_ECDSA_SHA256 : self::OID_SHA256_RSA).($ehEc ? '' : "\x05\x00"))
            .self::octet((string) $assinatura)
        );

        $certificados = $certDer;
        foreach ($cadeia as $pem) {
            $certificados .= self::pemParaDer($pem);
        }

        $signedData = self::seq(
            self::inteiro("\x01")
            .self::tlv(0x31, $sha256)
            .self::seq(self::oid(self::OID_DATA))
            .self::tlv(0xA0, $certificados)
            .self::tlv(0x31, $signerInfo)
        );

        return self::seq(self::oid(self::OID_SIGNED_DATA).self::tlv(0xA0, $signedData));
    }

    private static function atributo(string $oid, string $valor): string
    {
        return self::seq(self::oid($oid).self::tlv(0x31, $valor));
    }

    /** SET OF em DER: elementos em ordem crescente dos bytes codificados (X.690 §11.6). */
    private static function conjunto(array $itens): string
    {
        sort($itens, SORT_STRING);

        return implode('', $itens);
    }

    private static function pemParaDer(OpenSSLCertificate|string $cert): string
    {
        if (! openssl_x509_export($cert, $pem)) {
            throw new RuntimeException('certificado ilegível');
        }

        return (string) base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $pem) ?? '', true);
    }

    /**
     * Emissor (Name, DER) e número de série (INTEGER, DER) do tbsCertificate, copiados byte a byte.
     *
     * @return array{0: string, 1: string}
     */
    private static function emissorESerial(string $der): array
    {
        $cert = self::filhos(self::conteudo($der, 0));
        $tbs = self::filhos($cert[0]['conteudo']);
        $i = ord($tbs[0]['bruto'][0]) === 0xA0 ? 1 : 0; // [0] version é opcional

        return [$tbs[$i + 2]['bruto'], $tbs[$i]['bruto']];
    }

    /** @return list<array{bruto: string, conteudo: string}> */
    private static function filhos(string $conteudo): array
    {
        $saida = [];
        $p = 0;
        while ($p < strlen($conteudo)) {
            [$cab, $len] = self::cabecalho($conteudo, $p);
            $saida[] = ['bruto' => substr($conteudo, $p, $cab + $len), 'conteudo' => substr($conteudo, $p + $cab, $len)];
            $p += $cab + $len;
        }

        return $saida;
    }

    private static function conteudo(string $der, int $p): string
    {
        [$cab, $len] = self::cabecalho($der, $p);

        return substr($der, $p + $cab, $len);
    }

    /** @return array{0: int, 1: int} [tamanho do cabeçalho, tamanho do conteúdo] */
    private static function cabecalho(string $der, int $p): array
    {
        $l = ord($der[$p + 1]);
        if ($l < 0x80) {
            return [2, $l];
        }
        $n = $l & 0x7F;

        return [2 + $n, (int) hexdec(bin2hex(substr($der, $p + 2, $n)))];
    }

    private static function tlv(int $tag, string $valor): string
    {
        $n = strlen($valor);
        if ($n < 0x80) {
            $len = chr($n);
        } else {
            $b = ltrim(pack('N', $n), "\x00");
            $len = chr(0x80 | strlen($b)).$b;
        }

        return chr($tag).$len.$valor;
    }

    private static function seq(string $valor): string
    {
        return self::tlv(0x30, $valor);
    }

    private static function octet(string $valor): string
    {
        return self::tlv(0x04, $valor);
    }

    private static function inteiro(string $valor): string
    {
        return self::tlv(0x02, $valor);
    }

    private static function oid(string $oid): string
    {
        $partes = array_map('intval', explode('.', $oid));
        $bytes = chr($partes[0] * 40 + $partes[1]);
        foreach (array_slice($partes, 2) as $v) {
            $grupo = chr($v & 0x7F);
            while ($v >>= 7) {
                $grupo = chr(0x80 | ($v & 0x7F)).$grupo;
            }
            $bytes .= $grupo;
        }

        return self::tlv(0x06, $bytes);
    }
}
