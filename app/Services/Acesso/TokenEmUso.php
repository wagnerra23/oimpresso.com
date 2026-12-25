<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Token;

/**
 * O acesso de API que a chamada atual usa. O Passport entrega um `AccessToken` lido do cabeçalho, com
 * nomes próprios (`oauth_*`), ou um `Token` do banco quando foi posto à mão.
 */
final class TokenEmUso
{
    /** @return array{id: ?string, client: int} */
    public static function de(User $pessoa): array
    {
        $t = $pessoa->token();

        return match (true) {
            $t instanceof AccessToken => ['id' => (string) $t->oauth_access_token_id, 'client' => (int) $t->oauth_client_id],
            $t instanceof Token => ['id' => (string) $t->getAttribute('id'), 'client' => (int) $t->getAttribute('client_id')],
            default => ['id' => null, 'client' => 0],
        };
    }
}
