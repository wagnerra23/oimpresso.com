<?php

namespace Modules\NFSe\Exceptions;

class CertificadoInvalidoException extends NfseException
{
    public function __construct(string $detalhe = '', ?\Throwable $previous = null)
    {
        parent::__construct(
            'Certificado A1 inválido ou expirado. Envie o certificado novo em Fiscal › Configuração › Certificado e regime.',
            'CERT_INVALIDO',
            $detalhe,
            $previous,
        );
    }
}
