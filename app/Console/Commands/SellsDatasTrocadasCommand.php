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
 *   php artisan sells:datas-trocadas --json --detalhe   (lista cada venda trocada, até 50 por empresa)
 *
 * O detalhe serve para separar o erro da tela de um lote importado ou de uma data
 * digitada: hora gravada × hora de criação, origem (importação, API, tela) e quantas
 * vendas a empresa criou no mesmo dia. Só ids, datas, status e marcadores; sem cliente nem valor.
 */
class SellsDatasTrocadasCommand extends Command
{
    protected $signature = 'sells:datas-trocadas
        {--business=* : Limita a estes business_id (padrão: todas as empresas)}
        {--json : Saída em JSON}
        {--detalhe : Lista cada venda trocada (até 50 por empresa), sem cliente nem valor}';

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

    /**
     * Minutos entre a hora gravada na venda e a hora de criação (criação − venda), no
     * intervalo −720..720. No erro da tela a hora gravada é a de quando a tela abriu, então
     * a diferença é de poucos minutos (ou o fuso, se created_at estiver em outro fuso).
     */
    public static function minutosEntreHoras(string $dataVenda, string $criadaEm): int
    {
        $m = fn (string $d) => (int) substr($d, 11, 2) * 60 + (int) substr($d, 14, 2);
        $dif = $m($criadaEm) - $m($dataVenda);
        if ($dif > 720) {
            $dif -= 1440;
        } elseif ($dif < -720) {
            $dif += 1440;
        }

        return $dif;
    }

    public function handle(): int
    {
        $detalhe = (bool) $this->option('detalhe');
        $extras = array_values(array_filter(
            ['invoice_no', 'status', 'sub_type', 'is_direct_sale', 'is_created_from_api', 'import_batch', 'source', 'created_by'],
            fn ($c) => \Illuminate\Support\Facades\Schema::hasColumn('transactions', $c)
        ));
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
            $lista = [];

            DB::table('transactions')
                ->where('business_id', $empresa->id)
                ->where('type', 'sell')
                ->whereNotNull('transaction_date')
                ->whereNotNull('created_at')
                ->select(['id', 'transaction_date', 'created_at'])
                ->orderBy('id')
                ->chunkById(5000, function ($vendas) use (&$r, &$lista, $detalhe) {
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
                        if ($detalhe && count($lista) < 50) {
                            $lista[] = (int) $v->id;
                        }
                    }
                });

            foreach ($total as $k => $_) {
                $total[$k] += $r[$k];
            }
            if ($r['trocadas'] > 0) {
                if ($detalhe) {
                    $r['detalhe'] = $this->detalhar((int) $empresa->id, $lista, $extras);
                }
                $linhas[] = $r;
            }
        }

        if ($detalhe && ! $this->option('json')) {
            foreach ($linhas as $l) {
                $this->line('Empresa '.$l['business_id'].': '.json_encode($l['detalhe'], JSON_UNESCAPED_SLASHES));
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
            $semDetalhe = array_map(fn ($l) => array_diff_key($l, ['detalhe' => 1]), $linhas);
            $this->table(array_keys($semDetalhe[0]), $semDetalhe);
        }

        return self::SUCCESS;
    }

    /**
     * Cada venda trocada com os marcadores de origem, e as vendas que a empresa criou
     * nos mesmos dias (para ver se o dia inteiro saiu trocado ou só um lote).
     *
     * @param  list<int>  $ids
     * @param  list<string>  $extras
     * @return array<string, mixed>
     */
    private function detalhar(int $businessId, array $ids, array $extras): array
    {
        $vendas = DB::table('transactions')
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get(array_merge(['id', 'transaction_date', 'created_at', 'updated_at'], $extras));

        $itens = [];
        $dias = [];
        foreach ($vendas as $v) {
            $item = ['id' => (int) $v->id, 'gravada' => (string) $v->transaction_date, 'criada' => (string) $v->created_at,
                'alterada' => (string) $v->updated_at,
                'min_criacao_menos_gravada' => self::minutosEntreHoras((string) $v->transaction_date, (string) $v->created_at)];
            foreach ($extras as $c) {
                $item[$c] = $v->{$c};
            }
            $itens[] = $item;
            $dias[substr((string) $v->created_at, 0, 10)] = true;
        }

        $mesmoDia = [];
        foreach (array_keys($dias) as $dia) {
            $doDia = DB::table('transactions')
                ->where('business_id', $businessId)
                ->where('type', 'sell')
                ->whereDate('created_at', $dia)
                ->get(['transaction_date', 'created_at']);
            $mesmoDia[$dia] = [
                'vendas_criadas' => $doDia->count(),
                'trocadas' => $doDia->filter(fn ($v) => self::foiTrocada((string) $v->transaction_date, (string) $v->created_at))->count(),
                'gravadas_no_proprio_dia' => $doDia->filter(fn ($v) => substr((string) $v->transaction_date, 0, 10) === $dia)->count(),
            ];
        }

        return ['vendas' => $itens, 'mesmo_dia' => $mesmoDia];
    }
}
