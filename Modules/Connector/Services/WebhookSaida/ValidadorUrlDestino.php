<?php

declare(strict_types=1);

namespace Modules\Connector\Services\WebhookSaida;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Trava de SSRF do webhook de saída (US-CONN-021): o destino é digitado pelo usuário e quem chama
 * é o nosso servidor, então só vale https para endereço público.
 *
 * Roda no cadastro E em cada envio, porque o DNS pode mudar depois. O envio usa os IPs devolvidos
 * aqui (CURLOPT_RESOLVE): sem isso o cURL consultaria o DNS de novo e poderia receber outro IP.
 */
class ValidadorUrlDestino
{
    /** Faixas que o filtro do PHP não cobre ou que embutem um IPv4 dentro de um IPv6. */
    private const FAIXAS_RECUSADAS = [
        '100.64.0.0/10',   // CGNAT, usada pelo Tailscale (CT 100)
        '192.0.0.0/24',
        '192.88.99.0/24',
        '198.18.0.0/15',
        '224.0.0.0/4',     // multicast
        '240.0.0.0/4',
        '2001::/23',       // inclui Teredo
        '2002::/16',       // 6to4
    ];

    public function __construct(private ResolvedorDns $dns)
    {
    }

    /**
     * @return array{host: string, porta: int, ips: array<int, string>}
     *
     * @throws UrlDestinoRecusada
     */
    public function validar(string $url): array
    {
        $partes = parse_url($url);
        if ($partes === false || strtolower($partes['scheme'] ?? '') !== 'https' || empty($partes['host'])) {
            throw new UrlDestinoRecusada('Use um endereço completo que comece com https://');
        }
        if (isset($partes['user']) || isset($partes['pass']) || preg_match('/[\s\\\\]/', $url)) {
            throw new UrlDestinoRecusada('O endereço não pode ter usuário, senha, espaço ou barra invertida.');
        }

        $host = strtolower(trim($partes['host'], '[]'));
        $porta = (int) ($partes['port'] ?? 443);

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            // Exige nome com domínio (ex.: loja.com.br). Barra "localhost" e as formas numéricas
            // que o cURL entende como IP: 2130706433, 0x7f000001, 127.1.
            if (! preg_match('/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]([a-z0-9-]*[a-z0-9])?$/', $host)) {
                throw new UrlDestinoRecusada('O endereço precisa ter um domínio válido, como loja.com.br.');
            }
            $ips = $this->dns->ips($host);
            if ($ips === []) {
                throw new UrlDestinoRecusada('Não encontramos esse domínio na internet.', podeTentarDeNovo: true);
            }
        }

        foreach ($ips as $ip) {
            if (! $this->publico($ip)) {
                throw new UrlDestinoRecusada('Esse endereço aponta para uma rede interna.');
            }
        }

        return ['host' => $host, 'porta' => $porta, 'ips' => $ips];
    }

    private function publico(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        // IPv6 público de verdade só existe em 2000::/3; fora disso há IPv4 embutido (::ffff:, 64:ff9b::).
        if (str_contains($ip, ':') && ! IpUtils::checkIp($ip, '2000::/3')) {
            return false;
        }

        return ! IpUtils::checkIp($ip, self::FAIXAS_RECUSADAS);
    }
}
