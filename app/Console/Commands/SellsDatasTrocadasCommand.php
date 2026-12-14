<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * UC-SDT-01 · conta as vendas que gravaram com dia e mês trocados (só leitura).
 *
 * Até o #12361 a tela React de venda recebia a data padrão no `date_format` da empresa.
 * Em empresa `m/d/Y` o 14/12/2026 chegava "12/14/2026", o store lia como d/m/Y e o
 * mês 14 virava fevereiro de 2027 (o 05/12 virava 12 de maio). A assinatura que fica
 * no banco: a data da venda é a data de criação com dia e mês trocados.
 *
 * Não grava nada e não tem modo de correção: corrigir é outra decisão, com antes→depois.
 * Sai só contagem por empresa (id e formato), sem nome, valor ou dado de cliente.
 *
 *   php artisan sells:datas-trocadas            (todas as empresas, tabela)
 *   php artisan sells:datas-trocadas --json
 *   php artisan sells:datas-trocadas --business=98
 */
class SellsDatasTrocadasCommand extends Command
{
    protected $signature = 'sells:datas-trocadas
        {--business=* : Limita a estes business_id (padrão: todas as empresas)}
        {--json : Saída em JSON}';

    protected $description = 'Conta vendas gravadas com dia e mês trocados (só leitura, sem correção).';

    /**
     * A data gravada é a data de criação lida ao contrário (dia↔mês)? Tolera ±1 dia na
     * criação, porque created_at e a data padrão podem estar em fusos diferentes.
     */
    public static function foiTrocada(string $dataVenda, string $criadaEm): bool
    {
        $venda = substr($dataVenda, 0, 10);
        $base = new \DateTimeImmutable(substr($criadaEm, 0, 10));

        foreach ([-1, 0, 1] as $delta) {
            $c = $base->modify(($delta >= 0 ? '+' : '').$delta.' day');
            $dia = (int) $c->format('d');
            $mes = (int) $c->format('m');
            if ($dia === $mes) {
                continue;
            }
            // O texto "mm/dd/aaaa" lido como d/m/Y, com o estouro de mês do PHP (14 → fevereiro do ano seguinte).
            $lida = \DateTimeImmutable::createFromFormat('!d/m/Y', sprintf('%02d/%02d/%04d', $mes, $dia, (int) $c->format('Y')));
            if ($lida !== false && $lida->format('Y-m-d') === $venda) {
                return true;
            }
        }

        return false;
    }

    public function handle(): int
    {
        $filtro = array_map('intval', array_filter((array) $this->option('business')));

        $empresas = DB::table('business')
            ->when($filtro !== [], fn ($q) => $q->whereIn('id', $filtro))
            ->orderBy('id')
            ->get(['id', 'date_format']);

        $linhas = [];
        $total = ['vendas' => 0, 'trocadas' => 0, 'no_futuro' => 0];

        foreach ($empresas as $empresa) {
            $r = ['business_id' => (int) $empresa->id, 'date_format' => (string) $empresa->date_format,
                'vendas' => 0, 'trocadas' => 0, 'no_futuro' => 0, 'primeira' => null, 'ultima' => null];

            DB::table('transactions')
                ->where('business_id', $empresa->id)
                ->where('type', 'sell')
                ->whereNotNull('transaction_date')
                ->whereNotNull('created_at')
                ->select(['id', 'transaction_date', 'created_at'])
                ->orderBy('id')
                ->chunkById(5000, function ($vendas) use (&$r) {
                    foreach ($vendas as $v) {
                        $r['vendas']++;
                        if (! self::foiTrocada((string) $v->transaction_date, (string) $v->created_at)) {
                            continue;
                        }
                        $r['trocadas']++;
                        if (substr((string) $v->transaction_date, 0, 10) > substr((string) $v->created_at, 0, 10)) {
                            $r['no_futuro']++;
                        }
                        $dia = substr((string) $v->created_at, 0, 10);
                        $r['primeira'] = $r['primeira'] === null || $dia < $r['primeira'] ? $dia : $r['primeira'];
                        $r['ultima'] = $r['ultima'] === null || $dia > $r['ultima'] ? $dia : $r['ultima'];
                    }
                });

            foreach ($total as $k => $_) {
                $total[$k] += $r[$k];
            }
            if ($r['trocadas'] > 0) {
                $linhas[] = $r;
            }
        }

        $porFormato = [];
        foreach ($linhas as $l) {
            $porFormato[$l['date_format']] = ($porFormato[$l['date_format']] ?? 0) + $l['trocadas'];
        }

        if ($this->option('json')) {
            $this->line((string) json_encode([
                '_meta' => ['schema' => 'sells-datas-trocadas/v1', 'empresas_lidas' => count($empresas)],
                'total' => $total,
                'trocadas_por_formato' => $porFormato,
                'empresas' => $linhas,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->info(sprintf('%d empresas lidas · %d vendas · %d com dia e mês trocados · %d delas no futuro',
            count($empresas), $total['vendas'], $total['trocadas'], $total['no_futuro']));
        if ($linhas !== []) {
            $this->table(array_keys($linhas[0]), $linhas);
        }

        return self::SUCCESS;
    }
}
