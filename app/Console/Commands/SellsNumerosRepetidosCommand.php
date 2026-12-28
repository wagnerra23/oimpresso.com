<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * UC-VNUM-02 · conta, por empresa, as vendas já gravadas com o mesmo número de outra (só leitura).
 *
 * Até o UC-VNUM-01, duas vendas fechadas no mesmo instante saíam com o mesmo número. As que nasceram com até um minuto
 * uma da outra apontam para isso; as distantes costumam ter outra causa (duas lojas com a mesma sequência, importação,
 * numeração aleatória ou contador mexido na configuração).
 *
 * Não grava nada e não tem modo de correção. Saem a empresa, as contagens e, de exemplo, números e códigos de venda:
 * nenhum nome de cliente e nenhum valor.
 *
 *   php artisan sells:numeros-repetidos
 *   php artisan sells:numeros-repetidos --business=98 --exemplos=10 --json
 */
class SellsNumerosRepetidosCommand extends Command
{
    private const JUNTAS_EM_SEGUNDOS = 60;

    protected $signature = 'sells:numeros-repetidos
        {--business=* : Limita a estes business_id (padrão: todas as empresas)}
        {--exemplos=3 : Quantos exemplos mostrar por empresa, dos mais novos}
        {--json : Saída em JSON}';

    protected $description = 'Conta as vendas com número repetido, por empresa (só leitura).';

    public function handle(): int
    {
        $empresas = array_values(array_filter(array_map('intval', (array) $this->option('business'))));
        $quantos = max(0, (int) $this->option('exemplos'));

        // SUPERADMIN: medida da plataforma, de todas as empresas; a repetição só conta dentro da mesma empresa.
        $repetidos = DB::table('transactions')->where('type', 'sell')->where('status', '!=', 'draft')->whereNotNull('invoice_no')->where('invoice_no', '!=', '')
            ->when($empresas !== [], fn ($q) => $q->whereIn('business_id', $empresas))
            ->groupBy('business_id', 'invoice_no')->havingRaw('count(*) > 1')->select('business_id', 'invoice_no');
        $vendas = DB::table('transactions as t')->joinSub($repetidos, 'r', fn ($j) => $j->on('r.business_id', '=', 't.business_id')->on('r.invoice_no', '=', 't.invoice_no'))
            ->where('t.type', 'sell')->where('t.status', '!=', 'draft')->orderBy('t.business_id')->orderBy('r.invoice_no')->orderBy('t.created_at')->orderBy('t.id')
            ->select('t.id', 't.business_id', 'r.invoice_no', 't.created_at')->cursor();

        $linhas = [];
        $antes = null;
        foreach ($vendas as $v) {
            $e = (int) $v->business_id;
            $linhas[$e] ??= ['empresa' => $e, 'numeros' => 0, 'vendas' => 0, 'juntas' => 0, 'ultima' => '', 'exemplos' => []];
            $linhas[$e]['vendas']++;
            if ($antes === null || (int) $antes->business_id !== $e || $antes->invoice_no !== $v->invoice_no) {
                $linhas[$e]['numeros']++;
                $contado = false;
            } elseif (! $contado && strtotime((string) $v->created_at) - strtotime((string) $antes->created_at) <= self::JUNTAS_EM_SEGUNDOS) {
                $linhas[$e]['juntas']++;
                $contado = true;
            }
            $linhas[$e]['ultima'] = max($linhas[$e]['ultima'], (string) $v->created_at);
            $linhas[$e]['exemplos'][$v->invoice_no][] = (int) $v->id;
            $antes = $v;
        }
        $linhas = array_values(array_map(function (array $l) use ($quantos): array {
            uasort($l['exemplos'], fn (array $a, array $b) => max($b) <=> max($a));
            $l['exemplos'] = array_map(fn (string|int $numero, array $ids) => ['numero' => (string) $numero, 'vendas' => $ids],
                array_keys($recentes = array_slice($l['exemplos'], 0, $quantos, true)), $recentes);

            return $l;
        }, $linhas));

        if ($this->option('json')) {
            $this->line((string) json_encode(['juntas_em_segundos' => self::JUNTAS_EM_SEGUNDOS, 'empresas' => $linhas], JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }
        if ($linhas === []) {
            $this->info('Nenhuma venda com número repetido.');

            return self::SUCCESS;
        }
        $this->info('Vendas com número repetido dentro da mesma empresa ("juntas" = nasceram com até um minuto uma da outra):');
        $this->table(['Empresa', 'Números', 'Vendas', 'Juntas', 'Última', 'Exemplos: número (códigos das vendas)'], array_map(fn (array $l) => [$l['empresa'], $l['numeros'], $l['vendas'], $l['juntas'], $l['ultima'],
            implode('; ', array_map(fn (array $x) => "{$x['numero']} (".implode(', ', $x['vendas']).')', $l['exemplos']))], $linhas));

        return self::SUCCESS;
    }
}
