<?php

declare(strict_types=1);

namespace Modules\Compras\Services;

use Illuminate\Support\Facades\DB;

/**
 * Custo médio ponderado móvel por variação (US-PROD-024 fase 2).
 *
 * A cada compra recebida, por variação:
 *
 *   qtd antes   = estoque da empresa agora − quantidade desta compra (o estoque já subiu); nunca < 0
 *   custo antes = o custo médio guardado; sem linha guardada, a semente (custo do estoque restante)
 *   depois      = (custo antes × qtd antes + valor da entrada) / (qtd antes + qtd entrada)
 *
 * Valor da entrada = Σ quantidade × `purchase_price_inc_tax` das linhas da compra (por unidade base,
 * imposto incluso, como `dpp_inc_tax`). Sem estoque antes (ou sem custo antes) o médio é o custo da
 * entrada. Arredondamento: 4 casas, como `variations`.
 *
 * Difere do método `medio` do CustoDoInsumoService (média de TODAS as compras até a data): aqui o
 * que já saiu do estoque deixa de pesar. Ex.: compra 10 a 10,00, vende 10, compra 10 a 20,00 →
 * móvel 20,00; média das compras 15,00.
 *
 * Só escreve nas tabelas próprias (`compras_custo_medio*`). Não muda `variations`, preço nem estoque.
 * Idempotente: a mesma (compra, variação) não entra duas vezes enquanto o movimento estiver ativo.
 *
 * Compra recebida que é cancelada ou excluída sai da conta (estornarEntrada): o custo fica como se
 * ela não tivesse existido, e a margem de venda lida depois (noMomento) também. Venda não muda o
 * custo médio, então venda no meio do caminho não atrapalha. Quando as unidades canceladas já
 * tinham saído antes da entrada seguinte, a conta exata pediria estoque negativo: a entrada seguinte
 * passa a valer só pelo próprio custo. A devolução ao fornecedor tira a mercadoria pelo custo do lote
 * devolvido, e corrigir quantidade ou preço de uma compra recebida refaz a conta dali em diante. O custo recalculado usa `custo_entrada`, de 4 casas, e pode
 * diferir do original na 4ª casa.
 *
 * Tier 0 (ADR 0093): variação só da empresa da compra (join em `products.business_id`); estoque
 * somado só nos locais da empresa.
 */
final class CustoMedioMovel implements \App\Contracts\Compras\CustoMedio
{
    /** Na instalação inteira pela configuração, ou só na empresa que ligou a regra. */
    public function ligado(?int $empresa = null): bool
    {
        return (bool) config('compras.custo_medio_movel', false)
            || ($empresa !== null && app(\App\Services\Suprimentos\RegrasDeSuprimentos::class)->ligada($empresa, 'custo_medio_movel'));
    }

    /** @return list<array<string, mixed>> os recálculos feitos */
    public function registrarEntrada(int $transactionId): array
    {
        return $this->sincronizar($transactionId);
    }

    /**
     * Deixa o histórico igual ao documento como ele está agora: compra recebida entra, devolução ao fornecedor sai (pelo
     * custo do lote devolvido), e o que mudou de quantidade ou preço refaz a conta dali em diante, na ordem em que
     * aconteceu. Chamar de novo sem mudança não faz nada. `$soSeJaConta`: documento de antes do histórico, que nunca entrou
     * na conta, não entra agora só porque foi mexido (um pagamento, uma observação).
     *
     * @return list<array<string, mixed>>
     */
    public function sincronizar(int $transactionId, bool $soSeJaConta = false): array
    {
        $tx = DB::table('transactions')->where('id', $transactionId)->first(['id', 'business_id', 'type', 'status', 'return_parent_id']);
        if ($tx === null || ! in_array($tx->type, ['purchase', 'purchase_return'], true)) {
            return [];
        }
        $biz = (int) $tx->business_id;
        $deveria = $this->movimentado($tx);
        $ativos = DB::table('compras_custo_medio_movimentos')->where('business_id', $biz)->where('transaction_id', $transactionId)->where('ativo', 1)->get()->keyBy('variation_id');
        if ($soSeJaConta && $ativos->isEmpty()) {
            return [];
        }

        $feito = [];
        foreach ($ativos->diffKeys($deveria) as $variacao => $_) {
            $feito[] = DB::transaction(fn () => $this->estornarVariacao($biz, (int) $variacao, $transactionId));
        }
        foreach ($deveria as $variacao => [$qtd, $valor]) {
            $m = $ativos[$variacao] ?? null;
            if ($m === null) {
                $feito[] = DB::transaction(fn () => $this->recalcular($biz, (int) $variacao, $transactionId, $qtd, $valor));
            } elseif (abs((float) $m->qtd_entrada - $qtd) >= 0.00005 || abs((float) $m->custo_entrada - $valor / $qtd) >= 0.00005) {
                $feito[] = DB::transaction(fn () => $this->refazer($biz, (int) $variacao, (int) $m->id, $qtd, round($valor / $qtd, 4)));
            }
        }

        return array_values(array_filter($feito));
    }

    /** @return array<int, array{float, float}> variação => [quantidade com sinal, valor com sinal] */
    private function movimentado(\stdClass $tx): array
    {
        if ($tx->type === 'purchase' && $tx->status !== 'received') {
            return [];
        }
        // A devolução de uma compra fica nas linhas da própria compra; a avulsa tem linhas dela.
        $devolucao = $tx->type === 'purchase_return';
        $coluna = $devolucao ? 'pl.quantity_returned' : 'pl.quantity';
        $sinal = $devolucao ? -1 : 1;

        return DB::table('purchase_lines as pl')->join('variations as v', 'v.id', '=', 'pl.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('pl.transaction_id', $devolucao && $tx->return_parent_id ? $tx->return_parent_id : $tx->id)->where('p.business_id', $tx->business_id)
            ->groupBy('pl.variation_id')->havingRaw("SUM({$coluna}) > 0")
            ->selectRaw("pl.variation_id, SUM({$coluna}) as qtd, SUM({$coluna} * pl.purchase_price_inc_tax) as valor")->get()
            ->mapWithKeys(fn ($l) => [(int) $l->variation_id => [$sinal * (float) $l->qtd, $sinal * (float) $l->valor]])->all();
    }

    /** @return array<string, mixed>|null */
    private function recalcular(int $biz, int $variationId, int $transactionId, float $qtd, float $valor): ?array
    {
        $ja = DB::table('compras_custo_medio_movimentos')
            ->where('business_id', $biz)->where('transaction_id', $transactionId)->where('variation_id', $variationId)
            ->where('ativo', 1)
            ->exists();
        if ($ja) {
            return null;
        }

        $atual = DB::table('compras_custo_medio')
            ->where('business_id', $biz)->where('variation_id', $variationId)
            ->lockForUpdate()->first(['id', 'custo_medio']);

        // Conferência no recebimento: a devolução é gravada junto com a compra, então o estoque de agora já saiu com ela.
        $devolvidoJunto = $qtd > 0 ? $this->devolvidoSemMovimento($biz, $variationId, $transactionId) : 0.0;
        $qtdAntes = max(0.0, $this->estoque($biz, $variationId) + $devolvidoJunto - $qtd);
        $custoAntes = $atual !== null ? (float) $atual->custo_medio : $this->semente($biz, $variationId, $transactionId);
        $custoEntrada = round($valor / $qtd, 4);

        if ($qtd < 0 && $atual === null) {
            return null; // sem custo guardado não há o que corrigir: a semente da próxima entrada já olha o que resta
        }
        $depois = $this->ponderar($custoAntes, $qtdAntes, $qtd, $custoEntrada);

        $agora = now();
        $this->gravar($biz, $variationId, $depois, $atual?->id);
        DB::table('compras_custo_medio_movimentos')->insert([
            'business_id' => $biz, 'variation_id' => $variationId, 'transaction_id' => $transactionId,
            'origem' => $qtd < 0 ? 'devolucao' : 'entrada', 'qtd_antes' => $qtdAntes, 'custo_antes' => $custoAntes,
            'qtd_entrada' => $qtd, 'custo_entrada' => $custoEntrada, 'custo_depois' => $depois,
            'registrado_em' => $agora, 'created_at' => $agora, 'updated_at' => $agora,
        ]);

        return [
            'variation_id' => $variationId, 'qtd_antes' => $qtdAntes, 'custo_antes' => $custoAntes,
            'qtd_entrada' => $qtd, 'custo_entrada' => $custoEntrada, 'custo_depois' => $depois,
        ];
    }

    /**
     * Tira a compra da conta do custo médio, em todas as variações dela. Sem movimento ativo da
     * compra nesta empresa, não faz nada.
     *
     * @return list<array<string, mixed>> os estornos feitos
     */
    public function estornarEntrada(int $biz, int $transactionId): array
    {
        $variacoes = DB::table('compras_custo_medio_movimentos')
            ->where('business_id', $biz)->where('transaction_id', $transactionId)->where('ativo', 1)
            ->pluck('variation_id');

        $feito = [];
        foreach ($variacoes as $variationId) {
            $feito[] = DB::transaction(fn () => $this->estornarVariacao($biz, (int) $variationId, $transactionId));
        }

        return array_values(array_filter($feito));
    }

    /** @return array<string, mixed>|null */
    public function estornarVariacao(int $biz, int $variationId, int $transactionId): ?array
    {
        $atual = DB::table('compras_custo_medio')
            ->where('business_id', $biz)->where('variation_id', $variationId)
            ->lockForUpdate()->first(['id', 'custo_medio']);

        $movimentos = DB::table('compras_custo_medio_movimentos')
            ->where('business_id', $biz)->where('variation_id', $variationId)->where('ativo', 1)
            ->orderBy('id')->get();
        $alvo = $movimentos->firstWhere('transaction_id', $transactionId);
        if ($alvo === null) {
            return null;
        }

        DB::table('compras_custo_medio_movimentos')->where('id', $alvo->id)->update([
            'ativo' => null, 'estornado_em' => now(), 'updated_at' => now(),
        ]);

        $seguintes = $movimentos->where('id', '>', $alvo->id);
        $custo = $this->seguir($seguintes, $alvo->custo_antes !== null ? (float) $alvo->custo_antes : null, -(float) $alvo->qtd_entrada);

        $eraOPrimeiro = (int) $movimentos->min('id') === (int) $alvo->id;
        if ($eraOPrimeiro && $seguintes->isEmpty()) {
            $custo = null;
            DB::table('compras_custo_medio')->where('business_id', $biz)->where('variation_id', $variationId)->delete();
        } elseif ($custo !== null) {
            $this->gravar($biz, $variationId, $custo, $atual?->id);
        }

        return ['variation_id' => $variationId, 'custo_antes_do_estorno' => $atual?->custo_medio, 'custo_depois_do_estorno' => $custo];
    }

    /** A compra ou a devolução mudou depois de gravada: corrige o movimento dela e os seguintes. @return array<string, mixed> */
    private function refazer(int $biz, int $variationId, int $movimentoId, float $qtd, float $custoEntrada): array
    {
        $atual = DB::table('compras_custo_medio')->where('business_id', $biz)->where('variation_id', $variationId)->lockForUpdate()->first(['id', 'custo_medio']);
        $movimentos = DB::table('compras_custo_medio_movimentos')->where('business_id', $biz)->where('variation_id', $variationId)->where('ativo', 1)->where('id', '>=', $movimentoId)->orderBy('id')->get();
        $m = $movimentos->shift();
        $antes = $m->custo_antes !== null ? (float) $m->custo_antes : null;
        $depois = $this->ponderar($antes, (float) $m->qtd_antes, $qtd, $custoEntrada);
        DB::table('compras_custo_medio_movimentos')->where('id', $movimentoId)->update(['qtd_entrada' => $qtd, 'custo_entrada' => $custoEntrada, 'custo_depois' => $depois, 'updated_at' => now()]);
        $custo = $this->seguir($movimentos, $depois, $qtd - (float) $m->qtd_entrada);
        $this->gravar($biz, $variationId, (float) $custo, $atual?->id);

        return ['variation_id' => $variationId, 'qtd_antes' => (float) $m->qtd_antes, 'custo_antes' => $antes, 'qtd_entrada' => $qtd, 'custo_entrada' => $custoEntrada, 'custo_depois' => $custo];
    }

    /**
     * Refaz os movimentos seguintes a partir de um custo novo, com `$diferenca` a mais (ou a menos) no estoque de antes.
     *
     * @param  iterable<\stdClass>  $movimentos
     */
    private function seguir(iterable $movimentos, ?float $custo, float $diferenca): ?float
    {
        foreach ($movimentos as $m) {
            $qtdAntes = max(0.0, (float) $m->qtd_antes + $diferenca);
            $depois = match ($m->origem) {
                'semente' => (float) $m->custo_depois,
                // Despesa: valor somado sem entrar mercadoria. O valor é o mesmo; muda por quantas unidades se divide.
                'despesa' => $qtdAntes > 0 && $custo !== null
                    ? max(0.0, round($custo + ((float) $m->custo_depois - (float) $m->custo_antes) * (float) $m->qtd_antes / $qtdAntes, 4)) : (float) $custo,
                default => $this->ponderar($custo, $qtdAntes, (float) $m->qtd_entrada, (float) $m->custo_entrada),
            };
            DB::table('compras_custo_medio_movimentos')->where('id', $m->id)->update(['qtd_antes' => $qtdAntes, 'custo_antes' => $custo, 'custo_depois' => $depois, 'updated_at' => now()]);
            $custo = $depois;
        }

        return $custo;
    }

    /** Quantidade negativa é saída pelo custo do lote. Saída que zera o estoque deixa o último custo. */
    private function ponderar(?float $custoAntes, float $qtdAntes, float $qtd, float $custo): float
    {
        if ($custoAntes === null || $qtdAntes <= 0) {
            return $qtd > 0 || $custoAntes === null ? $custo : $custoAntes;
        }
        $resta = $qtdAntes + $qtd;

        return $resta < 0.00005 ? $custoAntes : max(0.0, round(($custoAntes * $qtdAntes + $custo * $qtd) / $resta, 4));
    }

    private function devolvidoSemMovimento(int $biz, int $variationId, int $compraId): float
    {
        $registrada = DB::table('compras_custo_medio_movimentos as m')->join('transactions as d', 'd.id', '=', 'm.transaction_id')
            ->where('m.business_id', $biz)->where('m.variation_id', $variationId)->where('m.ativo', 1)->where('d.return_parent_id', $compraId)->exists();

        return $registrada ? 0.0 : (float) DB::table('purchase_lines')->where('transaction_id', $compraId)->where('variation_id', $variationId)->sum('quantity_returned');
    }

    /**
     * Custo do estoque que ainda resta nos lotes: Σ restante × custo / Σ restante, nas compras
     * recebidas, saldo inicial, produção e transferências da empresa. Restante = quantidade −
     * vendida − ajustada − devolvida − usada na fabricação. Nulo se não resta nada.
     */
    public function semente(int $biz, int $variationId, ?int $excetoTransaction = null): ?float
    {
        $restante = '(pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned - pl.mfg_quantity_used)';
        $r = DB::table('purchase_lines as pl')
            ->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $biz)
            ->where('pl.variation_id', $variationId)
            ->where(function ($q) {
                $q->where(fn ($p) => $p->where('t.type', 'purchase')->where('t.status', 'received'))
                    ->orWhereIn('t.type', ['opening_stock', 'production_purchase', 'purchase_transfer']);
            })
            ->when($excetoTransaction !== null, fn ($q) => $q->where('t.id', '!=', $excetoTransaction))
            ->whereRaw("$restante > 0")
            ->selectRaw("SUM($restante) as qtd, SUM($restante * pl.purchase_price_inc_tax) as valor")
            ->first();

        $qtd = (float) ($r->qtd ?? 0);

        return $qtd > 0 ? round((float) $r->valor / $qtd, 4) : null;
    }

    /** Estoque da variação somado nos locais da empresa. */
    public function estoque(int $biz, int $variationId): float
    {
        return (float) DB::table('variation_location_details as vld')
            ->join('business_locations as bl', 'bl.id', '=', 'vld.location_id')
            ->where('bl.business_id', $biz)
            ->where('vld.variation_id', $variationId)
            ->sum('vld.qty_available');
    }

    /** Custo médio vigente num momento: o último recálculo até ele. Nulo se não havia nenhum. */
    public function noMomento(int $biz, int $variationId, string $momento): ?float
    {
        $c = DB::table('compras_custo_medio_movimentos')
            ->where('business_id', $biz)->where('variation_id', $variationId)->where('ativo', 1)
            ->where('registrado_em', '<=', $momento)
            ->orderByDesc('registrado_em')->orderByDesc('id')
            ->value('custo_depois');

        return $c !== null ? (float) $c : null;
    }

    /** Grava a semente de uma variação sem custo guardado (comando compras:custo-medio-semear). */
    public function semear(int $biz, int $variationId, float $custo): bool
    {
        return DB::transaction(function () use ($biz, $variationId, $custo) {
            $existe = DB::table('compras_custo_medio')->where('business_id', $biz)->where('variation_id', $variationId)->lockForUpdate()->exists();
            if ($existe) {
                return false;
            }
            $agora = now();
            $this->gravar($biz, $variationId, round($custo, 4), null);
            DB::table('compras_custo_medio_movimentos')->insert([
                'business_id' => $biz, 'variation_id' => $variationId, 'transaction_id' => null,
                'origem' => 'semente', 'qtd_antes' => $this->estoque($biz, $variationId), 'custo_antes' => null,
                'qtd_entrada' => 0, 'custo_entrada' => null, 'custo_depois' => round($custo, 4),
                'registrado_em' => $agora, 'created_at' => $agora, 'updated_at' => $agora,
            ]);

            return true;
        });
    }

    public function recomecar(int $biz): int
    {
        $mudou = 0;
        foreach (DB::table('compras_custo_medio')->where('business_id', $biz)->orderBy('id')->pluck('variation_id') as $variacao) {
            $mudou += (int) DB::transaction(function () use ($biz, $variacao): bool {
                $atual = DB::table('compras_custo_medio')->where('business_id', $biz)->where('variation_id', $variacao)->lockForUpdate()->first(['id', 'custo_medio']);
                $custo = $this->semente($biz, (int) $variacao);
                if ($atual === null || $custo === null || abs($custo - (float) $atual->custo_medio) < 0.00005) {
                    return false; // sem mercadoria, a próxima entrada já vale pelo próprio custo
                }
                $this->gravar($biz, (int) $variacao, $custo, (int) $atual->id);
                DB::table('compras_custo_medio_movimentos')->insert([
                    'business_id' => $biz, 'variation_id' => $variacao, 'transaction_id' => null, 'origem' => 'semente', 'qtd_antes' => $this->estoque($biz, (int) $variacao), 'custo_antes' => $atual->custo_medio,
                    'qtd_entrada' => 0, 'custo_entrada' => null, 'custo_depois' => $custo, 'registrado_em' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);

                return true;
            });
        }

        return $mudou;
    }

    /**
     * Soma (ou tira) valor do estoque que ainda existe, sem entrar mercadoria: a despesa que chegou depois da compra
     * (US-ESTOQUE-012). Fica no histórico como movimento de quantidade zero. Sem estoque ou sem custo guardado, nada muda.
     */
    public function acrescentarValor(int $biz, int $variationId, float $valor): void
    {
        $atual = DB::table('compras_custo_medio')->where('business_id', $biz)->where('variation_id', $variationId)->lockForUpdate()->first(['id', 'custo_medio']);
        $estoque = $this->estoque($biz, $variationId);
        if ($atual === null || $estoque <= 0 || abs($valor) < 0.00005) {
            return;
        }
        $depois = max(0.0, round((float) $atual->custo_medio + $valor / $estoque, 4));
        $this->gravar($biz, $variationId, $depois, (int) $atual->id);
        DB::table('compras_custo_medio_movimentos')->insert([
            'business_id' => $biz, 'variation_id' => $variationId, 'transaction_id' => null, 'origem' => 'despesa', 'qtd_antes' => $estoque, 'custo_antes' => $atual->custo_medio,
            'qtd_entrada' => 0, 'custo_entrada' => null, 'custo_depois' => $depois, 'registrado_em' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function gravar(int $biz, int $variationId, float $custo, ?int $id): void
    {
        if ($id !== null) {
            DB::table('compras_custo_medio')->where('id', $id)->update(['custo_medio' => $custo, 'updated_at' => now()]);

            return;
        }
        DB::table('compras_custo_medio')->insert([
            'business_id' => $biz, 'variation_id' => $variationId, 'custo_medio' => $custo,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
