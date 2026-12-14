<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use App\Contracts\Motor\LeitorDeSinais;
use Carbon\CarbonImmutable;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Fontes da onda D: o dado mora no módulo dono e chega pelo contrato `SinaisDoModulo` (núcleo),
 * nunca por `DB::table` da Forja na tabela do outro módulo (catraca de acoplamento por tabela).
 *
 * Sem o módulo ligado, o sinal não existe e a fonte fica vazia (e a medida, sem resultado).
 * Erro de verdade dentro do sinal sobe: o ciclo registra a fonte que falhou e segue com as outras.
 */
trait LeSinalDoModuloDono
{
    /**
     * @param  array<string, scalar|null>  $parametros
     * @return list<array{referencia: string, dados: array<string, mixed>}>
     */
    private function fatosDoSinal(string $sinal, ContextoDoCiclo $ctx, array $parametros): array
    {
        $implementacao = app(LeitorDeSinais::class)->porNome($sinal);

        return $implementacao === null ? [] : $implementacao->fatos($ctx->businessId, $ctx->hoje, $parametros);
    }

    /** @return array<string, mixed>|null */
    private function situacaoDoSinal(string $sinal, int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        if ($businessId <= 0 || $referencia === '') {
            return null;
        }
        $implementacao = app(LeitorDeSinais::class)->porNome($sinal);

        return $implementacao?->situacao($businessId, $referencia, $hoje);
    }

    /** Dia do ciclo + janela da fonte: até quando o resultado ainda conta. */
    private function limiteDaJanela(string $cicloData): string
    {
        return CarbonImmutable::parse($cicloData)->startOfDay()->addDays($this->janelaDias())->toDateString();
    }

    private static function reais(float $valor): string
    {
        return number_format($valor, 2, ',', '.');
    }

    private static function diaMes(string $data): string
    {
        return CarbonImmutable::parse($data)->format('d/m');
    }

    private static function plural(int $n, string $um, string $varios): string
    {
        return $n === 1 ? $um : $varios;
    }
}
