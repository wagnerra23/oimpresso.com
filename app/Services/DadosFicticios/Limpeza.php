<?php

declare(strict_types=1);

namespace App\Services\DadosFicticios;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Apaga só o que a `Carga` marcou. Se algum registro sem a marca usa um cliente, produto ou venda fictícios
 * (uma venda feita à mão no teste, uma nota emitida), para e diz qual é. Ou sai tudo, ou não sai nada.
 *
 * A loja, a unidade, o "Consumidor final", os modelos de recibo e as situações de OS que a carga criou ficam.
 */
class Limpeza
{
    /** Filhos que saem junto com o registro marcado. */
    private const JUNTO = [
        'transaction_id' => ['transaction_payments', 'transaction_sell_lines', 'purchase_lines', 'account_transactions', 'sell_parcelas'],
        'product_id' => ['product_variations', 'variations', 'variation_location_details', 'product_locations'],
        'titulo_id' => ['fin_titulo_baixas'],
    ];

    public function __construct(private readonly int $empresa)
    {
    }

    /** @return array<string, int> registros marcados, por tabela */
    public function marcados(): array
    {
        return array_map(static fn (Builder $q): int => $q->count(), $this->consultas());
    }

    public function apagar(): void
    {
        if (($motivos = (new Trava($this->empresa))->empresa()) !== []) {
            throw new Recusado($motivos);
        }
        try {
            DB::transaction(function (): void {
                $ids = array_map(static fn (Builder $q): array => $q->lockForUpdate()->pluck('id')->all(), $this->consultas());
                if (($uso = $this->usoSemMarca($ids)) !== []) {
                    throw new Recusado($uso);
                }
                $linhas = DB::table('transaction_sell_lines')->whereIn('transaction_id', $ids['transactions'])->pluck('id');
                DB::table('transaction_sell_lines_purchase_lines')->whereIn('sell_line_id', $linhas)->delete();
                foreach (['titulo_id' => 'fin_titulos', 'transaction_id' => 'transactions', 'product_id' => 'products'] as $coluna => $pai) {
                    foreach (array_reverse(self::JUNTO[$coluna]) as $filha) {
                        DB::table($filha)->whereIn($coluna, $ids[$pai])->delete();
                    }
                }
                foreach (array_keys($this->consultas()) as $tabela) {
                    DB::table($tabela)->whereIn('id', $ids[$tabela])->delete();
                }
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) !== 1451) { // 1451 = outra tabela ainda aponta para o registro
                throw $e;
            }
            preg_match('/`([a-z_]+)`, CONSTRAINT/', $e->getMessage(), $m);
            throw new Recusado(['Há registro em '.($m[1] ?? 'outra tabela').' ligado aos dados fictícios. Apague-o antes.']);
        }
    }

    /** Na ordem em que podem ser apagadas. @return array<string, Builder> */
    private function consultas(): array
    {
        $colunas = ['fin_titulos' => null, 'fin_contas_bancarias' => null, 'accounts' => 'account_number', 'repair_job_sheets' => 'job_sheet_no',
            'transactions' => null, 'products' => 'sku', 'contacts' => 'contact_id'];
        $marca = Carga::MARCA.'%';
        $consultas = [];
        foreach ($colunas as $tabela => $coluna) {
            $q = DB::table($tabela)->where('business_id', $this->empresa);
            $consultas[$tabela] = match ($tabela) {
                'transactions' => $q->where(fn ($w) => $w->where('invoice_no', 'like', $marca)->orWhere('ref_no', 'like', $marca)),
                // O título que o sistema gerou de uma venda fictícia recebe número comum, mas sai junto com ela.
                'fin_titulos' => $q->where(fn ($w) => $w->where('numero', 'like', $marca)->orWhere(fn ($v) => $v->where('origem', 'venda')
                    ->whereIn('origem_id', DB::table('transactions')->where('business_id', $this->empresa)->where('invoice_no', 'like', $marca)->select('id')))),
                'fin_contas_bancarias' => $q->whereIn('account_id', DB::table('accounts')->where('business_id', $this->empresa)->where('account_number', 'like', $marca)->select('id')),
                default => $q->where((string) $coluna, 'like', $marca),
            };
        }

        return $consultas;
    }

    /**
     * Procura em toda tabela do banco que guarde o id de um cliente, produto, venda, título ou OS fictício.
     *
     * @param array<string, array<int, int>> $ids
     * @return list<string>
     */
    private function usoSemMarca(array $ids): array
    {
        $pais = ['contact_id' => 'contacts', 'cliente_id' => 'contacts', 'product_id' => 'products', 'transaction_id' => 'transactions',
            'titulo_id' => 'fin_titulos', 'job_sheet_id' => 'repair_job_sheets', 'repair_job_sheet_id' => 'repair_job_sheets', 'account_id' => 'accounts'];
        $colunas = DB::table('information_schema.columns as c')->join('information_schema.tables as t', fn ($j) => $j
            ->on('t.table_schema', '=', 'c.table_schema')->on('t.table_name', '=', 'c.table_name'))
            ->where('c.table_schema', DB::getDatabaseName())->where('t.table_type', 'BASE TABLE')->where('c.table_name', 'not like', '\_bkp\_%')
            ->whereIn('c.data_type', ['int', 'bigint'])->whereIn('c.column_name', array_keys($pais))
            ->selectRaw('c.table_name as tabela, c.column_name as coluna')->get();

        $motivos = [];
        foreach ($colunas as $c) {
            if ($ids[$pais[$c->coluna]] === [] || in_array($c->tabela, self::JUNTO[$c->coluna] ?? [], true)) {
                continue;
            }
            $q = DB::table($c->tabela)->whereIn($c->coluna, $ids[$pais[$c->coluna]]);
            if (isset($ids[$c->tabela])) {
                $q->whereNotIn('id', $ids[$c->tabela]);
            } elseif (in_array($c->tabela, self::JUNTO['transaction_id'], true)) {
                $q->where(fn ($w) => $w->whereNull('transaction_id')->orWhereNotIn('transaction_id', $ids['transactions']));
            }
            if (($n = $q->count()) > 0) {
                $motivos[] = "{$c->tabela}: {$n} registros sem a marca usam os dados fictícios. Apague-os antes.";
            }
        }

        return $motivos;
    }
}
