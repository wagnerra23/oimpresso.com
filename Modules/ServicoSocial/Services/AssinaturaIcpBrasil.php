<?php

namespace Modules\ServicoSocial\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Modules\ServicoSocial\Entities\Assinatura;

/**
 * Assinatura ICP-Brasil (US-SS-002/003). O profissional assina no assinador dele (token A3 ou
 * certificado A1) o documento exato que a tela entrega e devolve o CMS destacado (.p7s). Aqui:
 *
 *  1. o CMS precisa conferir com o documento — qualquer byte diferente recusa;
 *  2. o emissor do certificado precisa ser da ICP-Brasil e o certificado estar na validade;
 *  3. com a cadeia da AC Raiz configurada (`servicosocial.icp.cadeia`), a cadeia também é conferida;
 *     sem ela, a assinatura vale e fica marcada `cadeia_verificada = false` [a conferir com o CRESS-SC].
 *
 * O servidor nunca vê a chave privada do profissional.
 */
class AssinaturaIcpBrasil
{
    private const LIMITE_BYTES = 65536;

    /**
     * @param  array{conselho: string, registro: ?string, uf: ?string}  $profissional
     */
    public function assinar(int $businessId, string $alvo, int $alvoId, ?string $profissao, Authenticatable $user, array $profissional, string $documento, string $cmsBase64): Assinatura
    {
        return $this->registrar($businessId, $alvo, $alvoId, $profissao, $user, $profissional, $documento, $cmsBase64, $this->verificar($documento, $cmsBase64));
    }

    /**
     * Grava a assinatura já conferida por {@see self::verificar()}.
     *
     * @param  array{conselho: string, registro: ?string, uf: ?string}  $profissional
     * @param  array{titular: string, emissor: string, serial: string, sha256: string, validade: \Illuminate\Support\Carbon, cadeia_verificada: bool}  $cert
     */
    public function registrar(int $businessId, string $alvo, int $alvoId, ?string $profissao, Authenticatable $user, array $profissional, string $documento, string $cmsBase64, array $cert): Assinatura
    {
        return Assinatura::query()->create([
            'business_id' => $businessId,
            'alvo' => $alvo,
            'alvo_id' => $alvoId,
            'profissao' => $profissao,
            'user_id' => (int) $user->getAuthIdentifier(),
            'conselho' => $profissional['conselho'],
            'registro' => $profissional['registro'],
            'uf' => $profissional['uf'],
            'documento_hash' => hash('sha256', $documento),
            'certificado_titular' => $cert['titular'],
            'certificado_emissor' => $cert['emissor'],
            'certificado_serial' => $cert['serial'],
            'certificado_sha256' => $cert['sha256'],
            'certificado_validade' => $cert['validade'],
            'cadeia_verificada' => $cert['cadeia_verificada'],
            'assinatura_cms' => trim($cmsBase64),
        ]);
    }

    /**
     * @return array{titular: string, emissor: string, serial: string, sha256: string, validade: \Illuminate\Support\Carbon, cadeia_verificada: bool}
     */
    public function verificar(string $documento, string $cmsBase64): array
    {
        $der = base64_decode(preg_replace('/\s+/', '', $cmsBase64) ?? '', true);
        if ($der === false || $der === '' || strlen($der) > self::LIMITE_BYTES) {
            $this->recusar('Envie o arquivo de assinatura (.p7s) gerado pelo seu assinador ICP-Brasil.');
        }

        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ss-icp-'.bin2hex(random_bytes(8));
        @mkdir($dir, 0700, true);
        $doc = $dir.DIRECTORY_SEPARATOR.'documento';
        $sig = $dir.DIRECTORY_SEPARATOR.'assinatura.p7s';
        $signatario = $dir.DIRECTORY_SEPARATOR.'signatario.pem';
        file_put_contents($doc, $documento);
        file_put_contents($sig, $der);

        try {
            $cadeia = (string) config('servicosocial.icp.cadeia', '');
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
        if (! str_contains(mb_strtolower($orgEmissor), mb_strtolower((string) config('servicosocial.icp.emissor', 'ICP-Brasil')))) {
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
            'validade' => \Illuminate\Support\Carbon::createFromTimestamp((int) $dados['validTo_time_t']),
            'cadeia_verificada' => $temCadeia,
        ];
    }

    private function recusar(string $msg): never
    {
        throw ValidationException::withMessages(['assinatura' => $msg]);
    }
}
