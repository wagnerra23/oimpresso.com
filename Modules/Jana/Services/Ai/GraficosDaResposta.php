<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Ai;

/**
 * O gráfico que vai dentro da resposta da Jana (RUNBOOK-tela-unica, etapa 7 · UC-JUNICA-63).
 *
 * De onde vem: SÓ do RESULTADO de uma ferramenta do turno, na chave `grafico`, nunca do texto da IA.
 * O texto é livre (o modelo pode errar um número); a série é a consulta da própria empresa, feita pela
 * ferramenta com o `business_id` e a permissão da conversa. Mesmo princípio de {@see RegistrosCitados}.
 *
 * Formato: `grafico: {titulo, serie: [{rotulo, valor}]}`, valores em reais. Aqui só se confere o formato;
 * série com menos de 2 pontos não vira gráfico.
 */
final class GraficosDaResposta
{
    /** Gráficos por resposta, no máximo. */
    public const MAXIMO = 2;

    /** Pontos por gráfico, no máximo (o caixa vai até 30 dias à frente, mais hoje). */
    public const PONTOS = 31;

    /**
     * @return list<array{titulo: string, serie: list<array{rotulo: string, valor: float}>}>
     */
    public static function doResultado(mixed $resultado): array
    {
        if (! is_string($resultado)) {
            return [];
        }
        $r = json_decode($resultado, true);
        $g = is_array($r) ? ($r['grafico'] ?? null) : null;
        if (! is_array($g) || ! is_string($g['titulo'] ?? null) || ! is_array($g['serie'] ?? null)) {
            return [];
        }

        $serie = [];
        foreach (array_slice(array_values($g['serie']), 0, self::PONTOS) as $p) {
            if (! is_array($p) || ! is_string($p['rotulo'] ?? null) || ! is_numeric($p['valor'] ?? null)) {
                return [];
            }
            $serie[] = ['rotulo' => mb_substr($p['rotulo'], 0, 20), 'valor' => round((float) $p['valor'], 2)];
        }

        return count($serie) > 1 ? [['titulo' => mb_substr($g['titulo'], 0, 80), 'serie' => $serie]] : [];
    }

    /**
     * Junta os gráficos de uma ferramenta aos que o turno já tinha, sem repetir e sem passar do máximo.
     *
     * @param  list<array<string, mixed>>  $ja
     * @param  list<array<string, mixed>>  $novos
     * @return list<array<string, mixed>>
     */
    public static function juntar(array $ja, array $novos): array
    {
        foreach ($novos as $g) {
            if (count($ja) < self::MAXIMO && ! in_array($g, $ja, true)) {
                $ja[] = $g;
            }
        }

        return $ja;
    }
}
