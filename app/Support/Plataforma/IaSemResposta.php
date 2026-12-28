<?php

declare(strict_types=1);

namespace App\Support\Plataforma;

use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Laravel\Ai\Exceptions\AiException;

/** A IA de fora caiu, recusou ou demorou: a pessoa lê uma frase, não a página de erro. A causa vai para o registro de erros. */
final class IaSemResposta
{
    public const AVISO = 'A IA não respondeu agora. Nada foi mudado; tente de novo em alguns minutos.';

    /**
     * @template T
     *
     * @param  callable(): T  $pedido
     * @return T
     */
    public static function avisar(callable $pedido): mixed
    {
        try {
            return $pedido();
        } catch (AiException|RequestException|ConnectionException $e) {
            report($e);

            throw new DomainException(self::AVISO, 0, $e);
        }
    }
}
