<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Transaction;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * UC-V458 · aponta os orçamentos e vendas cujo total perdeu embalagem, despesa extra, imposto do pedido, ICMS ST ou
 * pontos ao ser salvo na venda nova (só leitura).
 *
 * O conserto é o UC-V457. Antes dele a venda nova gravava o total só de itens, desconto e frete, e os outros valores
 * continuavam gravados ao lado. Por isso dá para achar: o valor está na venda e não está no total. O histórico diz o
 * quanto confiar em cada uma:
 *
 *   confirmada: um salvamento no período mudou o total exatamente nesse valor;
 *   a conferir: o valor está fora do total, mas nenhum salvamento do período mostra a mudança (pode ter nascido assim,
 *               numa importação ou integração, ou ter mudado de item no mesmo salvamento).
 *
 * Não acha o imposto por item, que a venda nova zerava na própria linha, nem a venda que já foi corrigida à mão.
 *
 * Não grava nada e não tem modo de correção. Por padrão saem só a empresa e as contagens; `--detalhe` lista o número de
 * cada uma e a diferença, sem o cliente.
 *
 *   php artisan sells:valor-perdido
 *   php artisan sells:valor-perdido --business=98 --desde=2026-12-13 --detalhe
 */
class SellsValorPerdidoCommand extends Command
{
    protected $signature = 'sells:valor-perdido
        {--business=* : Limita a estes business_id (padrão: todas as empresas)}
        {--desde=2026-12-13 : Procura no histórico a partir deste dia}
        {--detalhe : Lista cada orçamento e venda, com o número e a diferença}
        {--json : Saída em JSON}';

    protected $description = 'Aponta orçamentos e vendas cujo total perdeu embalagem, despesa ou imposto na venda nova (só leitura).';

    /** Metade do maior múltiplo de arredondamento do total (1,00): o arredondamento antigo não fica gravado. */
    private const FOLGA_DO_ARREDONDAMENTO = 0.505;

    public function handle(): int
    {
        $desde = (string) $this->option('desde');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) !== 1) {
            $this->error('Use --desde=AAAA-MM-DD.');

            return self::INVALID;
        }

        $achadas = [];
        $this->comValorForaDosItens()->chunkById(500, function (Collection $vendas) use (&$achadas, $desde): void {
            $fora = $vendas->mapWithKeys(fn (object $v): array => [(int) $v->id => $this->valorForaDoTotal($v)])->filter();
            $mudancas = $this->mudancasDeTotal($fora->keys()->all(), $desde);
            foreach ($vendas->whereIn('id', $fora->keys()) as $v) {
                $falta = $fora[(int) $v->id];
                $achadas[] = [
                    'empresa' => (int) $v->business_id,
                    'id' => (int) $v->id,
                    'numero' => (string) $v->invoice_no,
                    'situacao' => $v->status === 'draft' ? 'orçamento' : 'venda',
                    'evidencia' => collect($mudancas[(int) $v->id] ?? [])
                        ->contains(fn (float $caiu): bool => abs($caiu - $falta) <= self::FOLGA_DO_ARREDONDAMENTO) ? 'confirmada' : 'a conferir',
                    'falta' => round($falta, 2),
                ];
            }
        }, 't.id', 'id');

        $conta = fn (Collection $g, string $situacao, string $evidencia): int => $g->where('situacao', $situacao)->where('evidencia', $evidencia)->count();
        $empresas = collect($achadas)->groupBy('empresa')->sortKeys()->map(fn (Collection $g, int $empresa): array => [
            'empresa' => $empresa,
            'orcamentos_confirmados' => $conta($g, 'orçamento', 'confirmada'),
            'orcamentos_a_conferir' => $conta($g, 'orçamento', 'a conferir'),
            'vendas_confirmadas' => $conta($g, 'venda', 'confirmada'),
            'vendas_a_conferir' => $conta($g, 'venda', 'a conferir'),
        ])->values()->all();

        if ($this->option('json')) {
            $this->line((string) json_encode(['desde' => $desde, 'empresas' => $empresas]
                + ($this->option('detalhe') ? ['detalhe' => $achadas] : []), JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }
        if ($empresas === []) {
            $this->info('Nenhum orçamento ou venda com valor fora do total.');

            return self::SUCCESS;
        }
        $this->info("Orçamentos e vendas com valor fora do total (histórico desde {$desde}):");
        $this->table(['Empresa', 'Orçamentos confirmados', 'Orçamentos a conferir', 'Vendas confirmadas', 'Vendas a conferir'], $empresas);
        if ($this->option('detalhe')) {
            $this->table(['Empresa', 'Id', 'Número', 'Situação', 'Evidência', 'Falta no total'], array_map(
                fn (array $a): array => [...$a, 'falta' => number_format($a['falta'], 2, ',', '.')], $achadas));
        }

        return self::SUCCESS;
    }

    /**
     * Vendas e orçamentos com algum desses valores gravado, e a soma dos itens. Venda com combo ou adicional fica de
     * fora: a venda nova nunca a abriu.
     */
    private function comValorForaDosItens(): \Illuminate\Database\Query\Builder
    {
        $empresas = array_values(array_filter(array_map('intval', (array) $this->option('business'))));

        // SUPERADMIN: medida da plataforma, de todas as empresas; cada linha sai com a empresa.
        return DB::table('transactions as t')->where('t.type', 'sell')->whereIn('t.status', ['draft', 'final'])
            ->when($empresas !== [], fn ($q) => $q->whereIn('t.business_id', $empresas))
            ->whereRaw('(coalesce(t.additional_expense_value_1, 0) != 0 or coalesce(t.additional_expense_value_2, 0) != 0
                or coalesce(t.additional_expense_value_3, 0) != 0 or coalesce(t.additional_expense_value_4, 0) != 0
                or coalesce(t.packing_charge, 0) != 0 or coalesce(t.tax_amount, 0) != 0
                or coalesce(t.rp_redeemed_amount, 0) != 0 or coalesce(t.icms_st_valor, 0) != 0)')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('transaction_sell_lines as f')
                ->whereColumn('f.transaction_id', 't.id')->whereNotNull('f.parent_sell_line_id'))
            ->select(['t.id', 't.business_id', 't.invoice_no', 't.status', 't.final_total', 't.round_off_amount', 't.discount_type', 't.discount_amount',
                't.shipping_charges', 't.types_of_service_id', 't.packing_charge', 't.packing_charge_type', 't.tax_id', 't.tax_amount', 't.rp_redeemed_amount', 't.icms_st_valor',
                't.additional_expense_value_1', 't.additional_expense_value_2', 't.additional_expense_value_3', 't.additional_expense_value_4'])
            ->selectSub(DB::table('transaction_sell_lines as l')->whereColumn('l.transaction_id', 't.id')
                ->selectRaw('coalesce(sum(l.quantity * l.unit_price), 0)'), 'itens');
    }

    /** O que está gravado na venda e não está no total; null quando o total está certo ou não é este o caso. */
    private function valorForaDoTotal(object $v): ?float
    {
        $itens = (float) $v->itens;
        $desconto = $v->discount_type === 'percentage' ? $itens * (float) $v->discount_amount / 100 : (float) $v->discount_amount;
        $embalagem = empty($v->types_of_service_id) ? 0.0
            : ($v->packing_charge_type === 'percent' ? $itens * (float) $v->packing_charge / 100 : (float) $v->packing_charge);
        $valor = $embalagem + (float) $v->additional_expense_value_1 + (float) $v->additional_expense_value_2 + (float) $v->additional_expense_value_3
            + (float) $v->additional_expense_value_4 + (empty($v->tax_id) ? 0.0 : (float) $v->tax_amount) + (float) $v->icms_st_valor - (float) $v->rp_redeemed_amount;
        $semEles = $itens - $desconto + (float) $v->shipping_charges;

        return abs($valor) >= 0.01 && abs((float) $v->final_total - (float) $v->round_off_amount - $semEles) < 0.01 ? $valor : null;
    }

    /**
     * Quanto o total caiu em cada salvamento do período, pelo histórico da venda.
     *
     * @param  list<int>  $ids
     * @return array<int, list<float>>
     */
    private function mudancasDeTotal(array $ids, string $desde): array
    {
        $caiu = [];
        $historico = $ids === [] ? [] : DB::table('activity_log')->where('subject_type', (new Transaction)->getMorphClass())
            ->whereIn('subject_id', $ids)->where('created_at', '>=', $desde.' 00:00:00')->get(['subject_id', 'properties']);
        foreach ($historico as $linha) {
            $p = json_decode((string) $linha->properties, true);
            if (isset($p['old']['final_total'], $p['attributes']['final_total'])) {
                $caiu[(int) $linha->subject_id][] = (float) $p['old']['final_total'] - (float) $p['attributes']['final_total'];
            }
        }

        return $caiu;
    }
}
