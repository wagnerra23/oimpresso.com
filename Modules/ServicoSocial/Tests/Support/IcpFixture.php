<?php

namespace Modules\ServicoSocial\Tests\Support;

/**
 * Certificados de teste para a assinatura ICP-Brasil (US-SS-002/003). Gera uma chave e um
 * certificado autoassinado cujo emissor tem O=<organização> e assina o documento em CMS
 * destacado (DER), como faz o assinador do profissional. Só para testes: nada aqui é ICP real.
 */
final class IcpFixture
{
    /** @var array<string, array{cert: string, key: string}> */
    private static array $pares = [];

    public static function assinar(string $documento, string $organizacao = 'ICP-Brasil', string $titular = 'PROFISSIONAL FIXTURE:00000000000'): string
    {
        $par = self::par($organizacao, $titular);
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ss-icp-teste-'.bin2hex(random_bytes(6));
        mkdir($dir, 0700, true);
        file_put_contents("{$dir}/c.pem", $par['cert']);
        file_put_contents("{$dir}/k.pem", $par['key']);
        file_put_contents("{$dir}/doc", $documento);
        $ok = openssl_cms_sign("{$dir}/doc", "{$dir}/sig.der", "file://{$dir}/c.pem", "file://{$dir}/k.pem", null,
            OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY, OPENSSL_ENCODING_DER);
        $der = $ok ? (string) file_get_contents("{$dir}/sig.der") : '';
        foreach (['c.pem', 'k.pem', 'doc', 'sig.der'] as $f) {
            @unlink("{$dir}/{$f}");
        }
        @rmdir($dir);

        return base64_encode($der);
    }

    /** @return array{cert: string, key: string} */
    private static function par(string $organizacao, string $titular): array
    {
        $chave = $organizacao.'|'.$titular;
        if (! isset(self::$pares[$chave])) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            $csr = openssl_csr_new(['countryName' => 'BR', 'organizationName' => $organizacao, 'commonName' => $titular], $key, ['digest_alg' => 'sha256']);
            $x509 = openssl_csr_sign($csr, null, $key, 30, ['digest_alg' => 'sha256'], random_int(1, PHP_INT_MAX));
            openssl_x509_export($x509, $cert);
            openssl_pkey_export($key, $pem);
            self::$pares[$chave] = ['cert' => $cert, 'key' => $pem];
        }

        return self::$pares[$chave];
    }
}
