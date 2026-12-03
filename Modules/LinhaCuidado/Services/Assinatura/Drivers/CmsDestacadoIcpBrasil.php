<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Assinatura\Drivers;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\LinhaCuidado\Contracts\AssinadorIcpBrasil;

/**
 * Fornecedor `a1a3` (US-LC-018 · ADR 0472): o profissional assina no assinador dele (token A3 ou
 * certificado A1) o documento exato que a tela entrega e devolve o CMS destacado (.p7s).
 *
 *  1. o CMS precisa conferir com o documento — qualquer byte diferente recusa;
 *  2. o emissor do certificado precisa ser da ICP-Brasil e o certificado estar na validade;
 *  3. com a cadeia da AC Raiz configurada, a cadeia também é conferida. Pela linha de cuidado
 *     (`verificar`) a cadeia é obrigatória e, em produção, não se desliga. O Serviço Social chama
 *     `verificarCom` com a cadeia dele e mantém a regra dele (sem cadeia, `cadeia_verificada = false`).
 *
 * É a conferência que nasceu no Serviço Social (US-SS-002/003), trazida para cá para servir a todos
 * os módulos; o {@see \Modules\ServicoSocial\Services\AssinaturaIcpBrasil} passou a usar esta.
 * O servidor nunca vê a chave privada.
 */
final class CmsDestacadoIcpBrasil implements AssinadorIcpBrasil
{
    private const LIMITE_BYTES = 65536;

    public function fornecedor(): string
    {
        return 'a1a3';
    }

    public function verificar(string $documento, string $assinatura): array
    {
        // Sem a cadeia da AC Raiz, um certificado autoassinado com O=ICP-Brasil passaria. Por isso a
        // linha de cuidado exige a cadeia (padrão); só fora de produção dá para desligar.
        $cadeia = (string) config('linhacuidado.assinatura.cadeia', '');
        $exigir = app()->environment('production') || (bool) config('linhacuidado.assinatura.exigir_cadeia', true);
        if ($exigir && ($cadeia === '' || ! is_file($cadeia))) {
            throw ValidationException::withMessages(['assinatura' => 'A cadeia de certificados da ICP-Brasil não está configurada no servidor: a assinatura não pode ser conferida. Avise o suporte.']);
        }

        return $this->verificarCom(
            $documento,
            $assinatura,
            (string) config('linhacuidado.assinatura.cadeia', ''),
            (string) config('linhacuidado.assinatura.emissor', 'ICP-Brasil'),
        );
    }

    /**
     * @return array{titular: string, emissor: string, serial: string, sha256: string, validade: Carbon, cadeia_verificada: bool}
     */
    public function verificarCom(string $documento, string $cmsBase64, string $cadeia, string $emissorEsperado): array
    {
        $der = base64_decode(preg_replace('/\s+/', '', $cmsBase64) ?? '', true);
        if ($der === false || $der === '' || strlen($der) > self::LIMITE_BYTES) {
            $this->recusar('Envie o arquivo de assinatura (.p7s) gerado pelo seu assinador ICP-Brasil.');
        }

        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lc-icp-'.bin2hex(random_bytes(8));
        @mkdir($dir, 0700, true);
        $doc = $dir.DIRECTORY_SEPARATOR.'documento';
        $sig = $dir.DIRECTORY_SEPARATOR.'assinatura.p7s';
        $signatario = $dir.DIRECTORY_SEPARATOR.'signatario.pem';
        file_put_contents($doc, $documento);
        file_put_contents($sig, $der);

        try {
            $temCadeia = $cadeia !== '' && is_file($cadeia);
            $flags = OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED | ($temCadeia ? 0 : OPENSSL_CMS_NOVERIFY);
            $ok = @openssl_cms_verify($doc, $flags, $signatario, $temCadeia ? [$cadeia] : [], null, null, null, $sig, OPENSSL_ENCODING_DER);
            while (openssl_error_string() !== false) {
                // esvazia a fila de erros do OpenSSL para não vazar para a próxima chamada
            }
            if ($ok !== true || ! is_file($signatario)) {
                $this->recusar($temCadeia
                    ? 'A assinatura não confere com este documento ou o certificado não pertence à cadeia ICP-Brasil.'
                    : 'A assinatura não confere com este documento. Baixe o documento de novo e assine sem alterar.');
            }
            $pem = (string) file_get_contents($signatario);
        } finally {
            foreach ([$doc, $sig, $signatario] as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
            @rmdir($dir);
        }

        $dados = openssl_x509_parse($pem);
        if (! is_array($dados)) {
            $this->recusar('Não foi possível ler o certificado do signatário.');
        }
        $emissor = (array) ($dados['issuer'] ?? []);
        $orgEmissor = implode(' ', array_map('strval', (array) ($emissor['O'] ?? [])));
        if (! str_contains(mb_strtolower($orgEmissor), mb_strtolower($emissorEsperado))) {
            $this->recusar('O certificado não foi emitido na ICP-Brasil.');
        }
        $agora = time();
        if (($dados['validFrom_time_t'] ?? PHP_INT_MAX) > $agora || ($dados['validTo_time_t'] ?? 0) < $agora) {
            $this->recusar('O certificado está fora da validade.');
        }
        $titular = (array) ($dados['subject'] ?? []);

        return [
            'titular' => mb_substr(implode(' ', array_map('strval', (array) ($titular['CN'] ?? ['sem nome']))), 0, 191),
            'emissor' => mb_substr(implode(' ', array_map('strval', (array) ($emissor['CN'] ?? $emissor['O'] ?? []))), 0, 191),
            'serial' => mb_substr((string) ($dados['serialNumberHex'] ?? $dados['serialNumber'] ?? ''), 0, 80),
            'sha256' => (string) openssl_x509_fingerprint($pem, 'sha256'),
            'validade' => Carbon::createFromTimestamp((int) $dados['validTo_time_t']),
            'cadeia_verificada' => $temCadeia,
        ];
    }

    private function recusar(string $msg): never
    {
        throw ValidationException::withMessages(['assinatura' => $msg]);
    }
}