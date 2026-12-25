<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * US-RB-072 — IPCA e IGP-M do Banco Central (séries públicas 433 e 189), guardados por mês, e o acumulado de 12 meses
 * que o aniversário do contrato usa. Só calcula: quem reajusta é a tela do reajuste, com prévia e o sim da pessoa.
 */
final class IndicesDeReajuste
{
    private const SERIES = ['ipca' => 433, 'igpm' => 189];

    /** @return int meses gravados */
    public function atualizar(string $indice, int $meses = 24): int
    {
        $serie = self::SERIES[$indice] ?? throw new DomainException("Índice desconhecido: {$indice}");
        $linhas = Http::timeout(20)->acceptJson()->get("https://api.bcb.gov.br/dados/serie/bcdata.sgs.{$serie}/dados", ['formato' => 'json',
            'dataInicial' => now()->subMonths($meses)->startOfMonth()->format('d/m/Y'), 'dataFinal' => now()->format('d/m/Y')])->throw()->json();
        $n = 0;
        foreach ((array) $linhas as $l) {
            if (! is_array($l) || ! preg_match('#^\d{2}/(\d{2})/(\d{4})$#', (string) ($l['data'] ?? ''), $d) || ! is_numeric($l['valor'] ?? null)) {
                continue;
            }
            DB::table('rb_indices')->updateOrInsert(['indice' => $indice, 'mes' => "{$d[2]}-{$d[1]}"],
                ['percentual' => $l['valor'], 'fonte' => "Banco Central, série {$serie}", 'updated_at' => now(), 'created_at' => now()]);
            $n++;
        }

        return $n;
    }

    /**
     * Acumulado dos 12 meses até o mês informado, composto mês a mês. Faltou um mês, não calcula: não se inventa índice.
     *
     * @return array{percentual: float, de: string, ate: string}|null
     */
    public function acumulado(string $indice, string $ate): ?array
    {
        $fim = Carbon::createFromFormat('!Y-m', $ate);
        $meses = array_map(fn (int $i) => $fim->copy()->subMonths($i)->format('Y-m'), range(11, 0));
        $valores = DB::table('rb_indices')->where('indice', $indice)->whereIn('mes', $meses)->pluck('percentual', 'mes');
        if ($valores->count() !== 12) {
            return null;
        }
        $fator = array_reduce($meses, fn (float $f, string $m) => $f * (1 + (float) $valores[$m] / 100), 1.0);

        return ['percentual' => round(($fator - 1) * 100, 2), 'de' => $meses[0], 'ate' => $meses[11]];
    }

    /** Até que mês os dois índices estão guardados. null = nunca buscou. */
    public function ultimoMes(): ?string
    {
        $por = DB::table('rb_indices')->selectRaw('indice, MAX(mes) as mes')->groupBy('indice')->pluck('mes', 'indice');

        return $por->count() === count(self::SERIES) ? (string) $por->min() : null;
    }

    /** O último acumulado que dá para calcular, olhando até três meses para trás: o índice do mês sai no mês seguinte. */
    public function maisRecente(string $indice, Carbon $em): ?array
    {
        for ($i = 1; $i <= 3; $i++) {
            if (($a = $this->acumulado($indice, $em->copy()->subMonthsNoOverflow($i)->format('Y-m'))) !== null) {
                return $a;
            }
        }

        return null;
    }
}
