<?php

declare(strict_types=1);

namespace Modules\Jana\Drivers\Sql;

/**
 * As consultas que uma meta pode usar, por nome. A conversa e as sugestões escolhem um nome daqui; texto de SQL vindo
 * de lá nunca é guardado nem executado (UC-JMETA-01).
 *
 * Meta nova com conta nova: acrescente aqui, com o filtro da empresa. O recorte é o do `SellsCockpitAggregator`.
 */
final class CatalogoDeConsultas
{
    /**
     * `< data_fim + 1 dia`, não `BETWEEN`: `transaction_date` tem hora, e o BETWEEN perderia as vendas do último dia.
     */
    private const VENDAS = "FROM transactions
        WHERE business_id = :business_id
              AND type = 'sell'
              AND status = 'final'
              AND transaction_date >= :data_ini
              AND transaction_date < DATE_ADD(:data_fim, INTERVAL 1 DAY)";

    /** @var array<string, string> nome => o que se calcula */
    private const VALORES = [
        'faturamento'        => 'COALESCE(SUM(final_total), 0)',
        'ticket_medio'       => 'COALESCE(SUM(final_total) / NULLIF(COUNT(*), 0), 0)',
        'vendas'             => 'COUNT(*)',
        'clientes_atendidos' => 'COUNT(DISTINCT contact_id)',
    ];

    /** @return list<string> */
    public static function nomes(): array
    {
        return array_keys(self::VALORES);
    }

    /** A consulta do nome, ou null quando o nome não existe. */
    public static function sql(?string $nome): ?string
    {
        $valor = self::VALORES[(string) $nome] ?? null;

        return $valor === null ? null : "SELECT {$valor} AS valor\n        ".self::VENDAS;
    }
}
