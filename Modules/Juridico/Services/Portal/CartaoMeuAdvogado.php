<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Portal;

use Modules\Juridico\Entities\Autorizacao;
use Modules\NucleoPaciente\Contracts\CartaoDoPortal;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Cartão "Meu advogado" no app do paciente (US-JURIDICO-011). Registrado em `nucleopaciente.portal_extensoes`
 * pelo ServiceProvider do Jurídico; o app (NucleoPaciente, ADR 0485 D4) só mostra o link. Some quando a empresa não
 * tem os pacotes, está no modo escritório ou o paciente não tem plano de cuidado aberto. O texto não convida a
 * escolher ninguém: escolher é opcional (OAB).
 */
class CartaoMeuAdvogado implements CartaoDoPortal
{
    public function cartao(Paciente $paciente, string $token): ?array
    {
        $plano = app(PortalDoAssociado::class)->plano($paciente);
        if ($plano === null) {
            return null;
        }
        // SUPERADMIN: app do paciente sem sessão — empresa e plano do paciente, explícitos (ADR 0093).
        $ativas = Autorizacao::withoutGlobalScopes()->ativas()
            ->where('business_id', (int) $plano->business_id)->where('plano_id', (int) $plano->id)->count();

        return [
            'chave' => 'juridico-advogado',
            'titulo' => 'Meu advogado',
            'descricao' => $ativas > 0
                ? 'Veja o que o seu advogado pode ver, peça aviso das datas ou revogue quando quiser.'
                : 'Se quiser, escolha um advogado da associação e o que ele pode ver. Você pode revogar quando quiser.',
            'href' => '/juridico/p/'.rawurlencode($token),
            'alerta' => false,
        ];
    }
}
