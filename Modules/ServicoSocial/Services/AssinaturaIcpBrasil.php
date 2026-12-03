<?php

namespace Modules\ServicoSocial\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\LinhaCuidado\Services\Assinatura\Drivers\CmsDestacadoIcpBrasil;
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
     * Conferência do CMS com o documento: a de toda a linha de cuidado
     * ({@see CmsDestacadoIcpBrasil}, ADR 0472), com a cadeia e o emissor configurados no Serviço Social.
     *
     * @return array{titular: string, emissor: string, serial: string, sha256: string, validade: \Illuminate\Support\Carbon, cadeia_verificada: bool}
     */
    public function verificar(string $documento, string $cmsBase64): array
    {
        return app(CmsDestacadoIcpBrasil::class)->verificarCom(
            $documento,
            $cmsBase64,
            (string) config('servicosocial.icp.cadeia', ''),
            (string) config('servicosocial.icp.emissor', 'ICP-Brasil'),
        );
    }
}