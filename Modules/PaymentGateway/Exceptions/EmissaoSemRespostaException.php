<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Exceptions;

use Modules\PaymentGateway\Models\Cobranca;

/**
 * Já houve um pedido de boleto desta dívida e o banco não respondeu: ele pode ter saído. Até o banco
 * confirmar, nada novo é emitido, e a tela não diz que há boleto.
 */
class EmissaoSemRespostaException extends GatewayUnavailableException
{
    public function __construct(public readonly Cobranca $cobranca, bool $bancoTemConsulta = true)
    {
        parent::__construct($bancoTemConsulta
            ? 'O pedido anterior deste boleto ficou sem resposta do banco. Para não sair em dobro, nada foi emitido. Tente de novo em 15 minutos: o sistema confere no banco antes.'
            : "O pedido anterior deste boleto (cobrança #{$cobranca->getKey()}) ficou sem resposta, e este banco não tem consulta por aqui. Confira no banco se ele saiu antes de gerar outro.");
    }
}
