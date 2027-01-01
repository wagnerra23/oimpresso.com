<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Exceptions;

use RuntimeException;
use Throwable;

/** O cliente foi corrigido e a nota nova não saiu: leva o motivo e o botão que resolve (UC-FNFE-153). */
final class ReenvioRecusadoException extends RuntimeException
{
    /** @param array{error:string,message:string,acao?:array<string,mixed>} $recusa de {@see \Modules\NfeBrasil\Support\RecusaDaNota::de()} */
    public function __construct(public readonly array $recusa, Throwable $causa)
    {
        parent::__construct('Cliente corrigido. ' . $recusa['message'], 0, $causa);
    }
}
