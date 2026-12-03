<?php

namespace Modules\Juridico\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Modules\Juridico\Entities\Assinatura;
use Modules\Juridico\Entities\Documento;
use Modules\ServicoSocial\Services\AssinaturaIcpBrasil;

/**
 * Assinatura ICP-Brasil da procuração e do contrato (US-JURIDICO-003). Cada parte assina, no assinador dela
 * (token A3 ou certificado A1), o texto exato que a tela entrega, e devolve o CMS destacado (.p7s). A
 * conferência — o CMS confere com o texto, o emissor é ICP-Brasil, o certificado está na validade e, com a
 * cadeia configurada, a cadeia — é a do ServicoSocial ({@see AssinaturaIcpBrasil::verificar()}): uma regra só
 * para o sistema. O servidor nunca vê a chave privada de ninguém.
 */
class AssinaturasDoCaso
{
    public function __construct(private readonly AssinaturaIcpBrasil $icp) {}

    public function assinar(Documento $documento, string $papel, string $cmsBase64, Authenticatable $user): Assinatura
    {
        if (! in_array($papel, $documento->assinantes(), true)) {
            throw ValidationException::withMessages(['papel' => 'Esta parte não assina este documento.']);
        }
        if (Assinatura::query()->where('documento_id', $documento->id)->where('papel', $papel)->exists()) {
            throw ValidationException::withMessages(['papel' => 'Esta parte já assinou. Para trocar, gere o documento de novo.']);
        }
        $cert = $this->icp->verificar($documento->texto, $cmsBase64);

        return Assinatura::query()->create([
            'business_id' => $documento->business_id,
            'documento_id' => $documento->id,
            'papel' => $papel,
            'documento_hash' => $documento->texto_hash,
            'certificado_titular' => $cert['titular'],
            'certificado_emissor' => $cert['emissor'],
            'certificado_serial' => $cert['serial'],
            'certificado_sha256' => $cert['sha256'],
            'certificado_validade' => $cert['validade'],
            'cadeia_verificada' => $cert['cadeia_verificada'],
            'assinatura_cms' => trim($cmsBase64),
            'enviada_por' => (int) $user->getAuthIdentifier(),
        ]);
    }
}
