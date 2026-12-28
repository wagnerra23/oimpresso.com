<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Endereço de rede usado nas regras de acesso, no limite de tentativas e no histórico.
 * Os intermediários da hospedagem ficam em `acesso.proxies`.
 */
final class EnderecoDeRede
{
    public static function de(Request $request): string
    {
        $conexao = (string) $request->server('REMOTE_ADDR');
        $proxies = (array) config('acesso.proxies', []);
        if ($proxies === [] || ! filter_var($conexao, FILTER_VALIDATE_IP) || ! IpUtils::checkIp($conexao, $proxies)) {
            return $conexao;
        }

        // Cada intermediário acrescenta à direita: o primeiro endereço que não é dos nossos é o de quem pediu.
        foreach (array_reverse(array_map('trim', explode(',', (string) $request->headers->get('X-Forwarded-For')))) as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP)) {
                break;
            }
            if (! IpUtils::checkIp($ip, $proxies)) {
                return $ip;
            }
        }

        return $conexao;
    }
}
