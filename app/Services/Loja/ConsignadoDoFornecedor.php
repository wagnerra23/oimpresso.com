<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Transaction;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mercadoria consignada pelo fornecedor (chave `consignado_do_fornecedor`): entra no estoque sem dívida, a loja paga só o que
 * vendeu e devolve o resto.
 *
 * ⚠️ VALOR E ESTOQUE:
 *  - a entrada é uma compra recebida com as peças e o custo delas, e total ZERO: não gera conta a pagar;
 *  - vendido vem do lote de cada venda (`transaction_sell_lines_purchase_lines`), líquido do que a cliente devolveu;
 *  - o acerto é uma compra só de dinheiro, sem itens: Σ peças acertadas × custo. É ela que vira conta a pagar;
 *  - a peça que saiu da loja sem ser vendida aqui (outra loja, perda) não é cobrada sozinha: a pessoa decide no acerto;
 *  - devolver tira do estoque e não gera crédito, porque nada foi pago.
 * Tier 0: tudo pela empresa recebida.
 */
final class ConsignadoDoFornecedor
{
    public const REGRA = 'consignado_do_fornecedor';

    public const ENTRADA = 'consignado';

    public const ACERTO = 'acerto_consignado';

    public function __construct(private readonly GravarCompra $compras, private readonly ProductUtil $produtos, private readonly TransactionUtil $transacoes) {}

    /**
     * @param  array{contact_id: int, location_id: int, acertar_ate: string|null, observacao: string|null}  $dados
     * @param  list<array{product_id: int, variation_id: int, quantidade: float, custo: float}>  $linhas
     */
    public function receber(int $businessId, int $userId, array $dados, array $linhas): Transaction
    {
        return DB::transaction(fn () => $this->compras->gravar($businessId, $userId, [
            'sub_type' => self::ENTRADA, 'contact_id' => $dados['contact_id'], 'location_id' => $dados['location_id'], 'status' => 'received', 'payment_status' => 'paid',
            'due_date' => $dados['acertar_ate'], 'additional_notes' => $dados['observacao'], 'total_before_tax' => 0, 'final_total' => 0,
        ], $linhas));
    }

    /**
     * @param  list<int>  $lojas
     * @return list<array<string, mixed>>
     */
    public function lista(int $businessId, array $lojas): array
    {
        $entradas = DB::table('transactions as t')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->leftJoin('business_locations as l', 'l.id', '=', 't.location_id')
            ->where('t.business_id', $businessId)->where('t.type', 'purchase')->where('t.sub_type', self::ENTRADA)->whereIn('t.location_id', $lojas)->orderByDesc('t.transaction_date')->orderByDesc('t.id')
            ->limit(200)->get(['t.id', 't.ref_no', 't.transaction_date', 't.due_date', 'c.name', 'c.supplier_business_name', 'l.name as loja']);
        $linhas = collect($this->linhas($businessId, $entradas->pluck('id')->all()))->groupBy('compra_id');

        return $entradas->map(function (object $e) use ($linhas) {
            $l = $linhas->get((int) $e->id, collect());
            $emLoja = round((float) $l->sum('em_loja'), 4);
            $aAcertar = round((float) $l->sum(fn ($x) => $x['a_acertar'] * $x['custo']), 2);

            return ['id' => (int) $e->id, 'ref' => (string) $e->ref_no, 'fornecedor' => (string) ($e->supplier_business_name ?: $e->name), 'loja' => (string) $e->loja,
                'data' => substr((string) $e->transaction_date, 0, 10), 'acertar_ate' => $e->due_date === null ? null : substr((string) $e->due_date, 0, 10),
                'recebeu' => (float) $l->sum('recebeu'), 'vendeu' => (float) $l->sum('vendeu'), 'em_loja' => $emLoja, 'a_pagar' => $aAcertar,
                'encerrado' => $emLoja <= 0 && $l->every(fn ($x) => abs($x['a_acertar']) < 0.0001 && $x['saiu'] <= 0)];
        })->all();
    }

    /** @return array{linhas: list<array<string, mixed>>, acertos: list<array{id: int, ref: string, data: string, valor: float}>} */
    public function detalhe(int $businessId, int $compraId): array
    {
        return [
            'linhas' => $this->linhas($businessId, [$compraId]),
            'acertos' => DB::table('transactions')->where('business_id', $businessId)->whereIn('id', fn ($q) => $q->select('acerto_id')->from('loja_consignado_acertos')->where('business_id', $businessId)->where('compra_id', $compraId))
                ->orderBy('id')->get(['id', 'ref_no', 'transaction_date', 'final_total'])
                ->map(fn (object $a) => ['id' => (int) $a->id, 'ref' => (string) $a->ref_no, 'data' => substr((string) $a->transaction_date, 0, 10), 'valor' => (float) $a->final_total])->all(),
        ];
    }

    /** @param  array<int, float>  $quantidades  purchase_line_id => peças a pagar agora */
    public function acertar(int $businessId, int $userId, Transaction $entrada, array $quantidades): Transaction
    {
        return DB::transaction(function () use ($businessId, $userId, $entrada, $quantidades) {
            $linhas = $this->travar($businessId, $entrada);
            $centesimos = 0; // valor em 10⁻⁸, sem float
            $gravar = [];
            foreach ($quantidades as $id => $qtd) {
                $l = $linhas[$id] ?? null;
                $q = (int) round($qtd * 10000);
                if ($l === null) {
                    $this->recusar('Uma das linhas não é deste consignado.');
                }
                if ($q === 0) {
                    continue;
                }
                // Até o que saiu da loja e ainda não foi pago; negativo só para descontar peça devolvida pela cliente.
                $teto = (int) round(($l['a_acertar'] + $l['saiu']) * 10000);
                if ($q > max(0, $teto) || $q < min(0, $teto)) {
                    $this->recusar("{$l['nome']}: dá para acertar até ".max(0, $teto / 10000).' peças.');
                }
                $centesimos += $q * (int) round($l['custo'] * 10000);
                $gravar[] = ['business_id' => $businessId, 'compra_id' => $entrada->id, 'purchase_line_id' => $id, 'quantidade' => $q / 10000, 'custo' => $l['custo'], 'created_at' => now(), 'updated_at' => now()];
            }
            $valor = round($centesimos / 100000000, 2);
            if ($valor <= 0) {
                $this->recusar($valor < 0 ? 'A cliente devolveu mais do que vendeu agora: o desconto fica para o próximo acerto.' : 'Diga quantas peças entram neste acerto.');
            }
            $acerto = $this->compras->gravar($businessId, $userId, [
                'sub_type' => self::ACERTO, 'contact_id' => $entrada->contact_id, 'location_id' => $entrada->location_id, 'status' => 'received',
                'total_before_tax' => $valor, 'final_total' => $valor, 'additional_notes' => "Acerto do consignado {$entrada->ref_no}",
            ], []);
            DB::table('loja_consignado_acertos')->insert(array_map(fn (array $g) => $g + ['acerto_id' => $acerto->id], $gravar));

            return $acerto;
        });
    }

    /** @param  array<int, float>  $quantidades  purchase_line_id => peças que voltam agora */
    public function devolver(int $businessId, int $userId, Transaction $entrada, array $quantidades): float
    {
        return DB::transaction(function () use ($businessId, $userId, $entrada, $quantidades) {
            $linhas = $this->travar($businessId, $entrada);
            $total = 0.0;
            foreach (array_filter($quantidades) as $id => $qtd) {
                $l = $linhas[$id] ?? null;
                if ($l === null) {
                    $this->recusar('Uma das linhas não é deste consignado.');
                }
                if ($qtd < 0 || round($qtd - $l['em_loja'], 4) > 0) {
                    $this->recusar("{$l['nome']}: só há {$l['em_loja']} na loja para devolver.");
                }
                DB::table('purchase_lines')->where('id', $id)->update(['quantity_returned' => round($l['devolveu'] + $qtd, 4), 'updated_at' => now()]);
                $this->produtos->decreaseProductQuantity($l['product_id'], $l['variation_id'], $entrada->location_id, $qtd);
                $total += $qtd;
            }
            if ($total <= 0) {
                $this->recusar('Diga quantas peças voltam para o fornecedor.');
            }
            // O documento da devolução, como o do núcleo (um por compra), para o histórico do estoque mostrar a saída. Vale zero.
            Transaction::query()->firstOrCreate(['business_id' => $businessId, 'type' => 'purchase_return', 'return_parent_id' => $entrada->id], [
                'location_id' => $entrada->location_id, 'contact_id' => $entrada->contact_id, 'status' => 'final', 'payment_status' => 'paid', 'total_before_tax' => 0, 'final_total' => 0,
                'ref_no' => $this->transacoes->generateReferenceNumber('purchase_return', $this->transacoes->setAndGetReferenceCount('purchase_return', $businessId), $businessId),
                'transaction_date' => now()->toDateTimeString(), 'created_by' => $userId, 'essentials_duration' => 0,
            ]);

            return $total;
        });
    }

    /**
     * Por que esta compra não pode ser mudada nas telas comuns de compra; nulo se pode. Vale com a chave desligada: o que
     * nasceu consignado continua amarrado. `$excluir`: a entrada que ninguém mexeu ainda pode ser excluída, e o acerto sempre.
     */
    public static function trava(?Transaction $compra, bool $excluir = false): ?string
    {
        if ($compra?->sub_type === self::ACERTO) {
            return $excluir ? null : 'Este é o acerto de um consignado. Para corrigir, exclua o acerto e faça outro em Consignado do fornecedor.';
        }
        if ($compra?->sub_type === FaccaoDaLoja::MAO_DE_OBRA) {
            return $excluir ? null : 'Esta conta é a mão de obra da facção, calculada no retorno das peças. Se estiver errada, exclua e lance outra.';
        }
        if ($compra?->sub_type !== self::ENTRADA) {
            return null;
        }
        $mexida = DB::table('purchase_lines')->where('transaction_id', $compra->id)->whereRaw('quantity_sold + quantity_adjusted + quantity_returned > 0')->exists();

        return $excluir && ! $mexida ? null : 'Esta mercadoria é consignada: acerte ou devolva em Consignado do fornecedor.';
    }

    /** Entradas com peça na loja ou conta por acertar: são o que segura a chave (UC-VLOJ-545). */
    public function abertos(int $businessId): int
    {
        $entradas = DB::table('transactions')->where('business_id', $businessId)->where('type', 'purchase')->where('sub_type', self::ENTRADA)->pluck('id')->all();

        return collect($this->linhas($businessId, $entradas))->filter(fn (array $l) => $l['em_loja'] > 0 || $l['saiu'] > 0 || abs($l['a_acertar']) >= 0.0001)->unique('compra_id')->count();
    }

    /**
     * recebeu = vendeu + saiu (outra loja, perda) + devolveu + em_loja; a_acertar = vendeu − acertado (o que saiu e já foi
     * pago pela mão da pessoa desconta de `saiu`).
     *
     * @param  list<int>  $compras
     * @return list<array<string, mixed>>
     */
    private function linhas(int $businessId, array $compras): array
    {
        $vendido = DB::table('transaction_sell_lines_purchase_lines as m')->join('transaction_sell_lines as s', 's.id', '=', 'm.sell_line_id')->join('transactions as t', 't.id', '=', 's.transaction_id')
            ->where('t.business_id', $businessId)->where('t.type', 'sell')->whereColumn('m.purchase_line_id', 'pl.id')->selectRaw('COALESCE(SUM(m.quantity - m.qty_returned), 0)');
        $acertado = DB::table('loja_consignado_acertos as a')->where('a.business_id', $businessId)->whereColumn('a.purchase_line_id', 'pl.id')->selectRaw('COALESCE(SUM(a.quantidade), 0)');

        return DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->join('products as p', 'p.id', '=', 'pl.product_id')->join('variations as v', 'v.id', '=', 'pl.variation_id')
            ->where('t.business_id', $businessId)->where('t.sub_type', self::ENTRADA)->whereIn('t.id', $compras)->orderBy('pl.id')
            ->select('pl.*', 'p.name as produto', 'v.name as grade')->selectSub($vendido, 'vendido')->selectSub($acertado, 'acertado')->get()
            ->map(function (object $l) {
                $vendeu = round((float) $l->vendido, 4);
                $outras = round((float) $l->quantity_sold + (float) $l->quantity_adjusted - $vendeu, 4);
                $acertado = round((float) $l->acertado, 4);
                $pagoDasOutras = min($outras, max(0.0, $acertado - $vendeu));

                return ['id' => (int) $l->id, 'compra_id' => (int) $l->transaction_id, 'product_id' => (int) $l->product_id, 'variation_id' => (int) $l->variation_id, 'nome' => $l->grade === 'DUMMY' ? (string) $l->produto : "{$l->produto} {$l->grade}",
                    'custo' => round((float) $l->purchase_price_inc_tax, 4), 'recebeu' => (float) $l->quantity, 'vendeu' => $vendeu,
                    'devolveu' => round((float) $l->quantity_returned, 4), 'acertado' => $acertado, 'a_acertar' => round($vendeu - $acertado + $pagoDasOutras, 4), 'saiu' => round($outras - $pagoDasOutras, 4),
                    'em_loja' => max(0.0, round((float) $l->quantity - (float) $l->quantity_sold - (float) $l->quantity_adjusted - (float) $l->quantity_returned, 4))];
            })->all();
    }

    /** @return array<int, array<string, mixed>> as linhas, com a entrada travada até o fim da gravação */
    private function travar(int $businessId, Transaction $entrada): array
    {
        DB::table('transactions')->where('business_id', $businessId)->where('id', $entrada->id)->lockForUpdate()->first(['id']);
        // O saldo de cada linha vem DESTA leitura, com trava: a leitura comum repete a foto de quando a transação começou, e a
        // segunda pessoa devolvia as peças que a primeira acabou de devolver (UC-VLOJ-622).
        $agora = DB::table('purchase_lines')->where('transaction_id', $entrada->id)->lockForUpdate()
            ->get(['id', 'quantity', 'quantity_sold', 'quantity_adjusted', 'quantity_returned'])->keyBy('id');

        return collect($this->linhas($businessId, [(int) $entrada->id]))->map(function (array $l) use ($agora) {
            $a = $agora[$l['id']];

            return ['devolveu' => round((float) $a->quantity_returned, 4),
                'em_loja' => max(0.0, round((float) $a->quantity - (float) $a->quantity_sold - (float) $a->quantity_adjusted - (float) $a->quantity_returned, 4))] + $l;
        })->keyBy('id')->all();
    }

    private function recusar(string $motivo): never
    {
        throw ValidationException::withMessages(['geral' => $motivo]);
    }
}
