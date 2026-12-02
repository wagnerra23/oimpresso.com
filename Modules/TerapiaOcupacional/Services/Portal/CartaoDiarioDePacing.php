<?php

namespace Modules\TerapiaOcupacional\Services\Portal;

use Modules\Fisio\Contracts\CartaoDoPortal;
use Modules\Fisio\Entities\Patient;
use Modules\TerapiaOcupacional\Services\Telessaude\TermosDeTelessaude;

/**
 * Cartão "Diário de energia e dor" no portal do paciente (US-TO-004/005). Registrado em
 * `fisio.portal_extensoes` pelo ServiceProvider do TerapiaOcupacional; o Fisio só mostra o link.
 * Some quando o paciente não tem plano ativo com TO ou a empresa não tem os pacotes.
 */
class CartaoDiarioDePacing implements CartaoDoPortal
{
    public function cartao(Patient $paciente, string $token): ?array
    {
        $portal = app(PortalDaTo::class);
        $plano = $portal->planoDaTo($paciente);
        if ($plano === null) {
            return null;
        }
        $termo = app(TermosDeTelessaude::class)->doPlano((int) $plano->business_id, (int) $plano->id);
        $pendente = $termo !== null && $termo->situacao() === 'pendente';

        return [
            'chave' => 'to-pacing',
            'titulo' => 'Diário de energia e dor',
            'descricao' => $pendente ? 'Sua terapeuta ocupacional pediu o seu aceite do termo de telessaúde.' : 'Anote energia, dor e atividade de cada período do dia.',
            'href' => '/terapia-ocupacional/p/'.rawurlencode($token),
            'alerta' => $pendente,
        ];
    }
}