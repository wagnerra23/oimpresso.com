<?php

declare(strict_types=1);

namespace Modules\Connector\Services\WebhookSaida;

/** Consulta DNS do destino do webhook (IPv4 e IPv6). Separada para o teste não depender da rede. */
class ResolvedorDns
{
    /** @return array<int, string> todos os IPs do nome; vazio quando o nome não resolve */
    public function ips(string $host): array
    {
        $registros = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $ips = array_map(fn (array $r) => $r['ip'] ?? $r['ipv6'] ?? null, $registros);

        return array_values(array_unique(array_filter([...$ips, ...(@gethostbynamel($host) ?: [])])));
    }
}
