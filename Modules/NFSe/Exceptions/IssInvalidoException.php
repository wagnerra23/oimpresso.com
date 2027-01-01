<?php

namespace Modules\NFSe\Exceptions;

class IssInvalidoException extends NfseException
{
    public function __construct(string $detalhe = '', ?\Throwable $previous = null)
    {
        parent::__construct(
            'Valor do ISS inválido (código E501). Confira a alíquota em Fiscal › Configuração › Ambiente e certificado.',
            'ISS_INVALIDO',
            $detalhe,
            $previous,
        );
    }
}
