<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\PurchaseLine;
use App\Transaction;
use App\TransactionSellLine;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Receber a transferência conferindo peça por peça (casos M03, chave `receber_conferindo`, UC-VLOJ-400 a 404).
 *
 * O que chegou entra no destino. O que faltou vira uma transferência à parte ("…-F1"), em trânsito e já fora da origem,
 * até a gerente decidir: voltou à origem, perdeu (ajuste de estoque com motivo) ou apareceu no destino. Assim, em todo
 * momento, origem + destino + faltas + perdas = o que havia antes.
 *
 * Tier 0: tudo pela empresa recebida.
 */
final class RecebimentoDaTransferencia
{
    public const CHAVE = 'receber_conferindo';

    public function __construct(
        private readonly EstoqueEmTransito $transito,
        private readonly MovimentoEntreLojas $movimento,
        private readonly ProductUtil $produtos,
        private readonly TransactionUtil $transacoes,
    ) {}

    /**
     * As que estão a caminho das lojas da pessoa, com as peças.
     *
     * @param  list<int>  $lojas
     * @return list<array<string, mixed>>
     */
    public function chegando(int $biz, array $lojas): array
    {
        $cabecas = DB::table('transactions as s')->join('transactions as e', 'e.transfer_parent_id', '=', 's.id')
            ->join('business_locations as o', 'o.id', '=', 's.location_id')->join('business_locations as d', 'd.id', '=', 'e.location_id')
            ->where('s.business_id', $biz)->where('s.type', 'sell_transfer')->where('s.status', 'in_transit')->where('e.type', 'purchase_transfer')->whereIn('e.location_id', $lojas)
            ->whereNotIn('s.id', DB::table('transferencia_faltas')->where('business_id', $biz)->whereNotNull('falta_transferencia_id')->select('falta_transferencia_id'))
            ->orderBy('s.transaction_date')->limit(100)->get(['s.id', 's.ref_no', 's.transaction_date', 'o.name as origem', 'd.name as destino']);
        $linhas = $this->linhas($cabecas->pluck('id')->all());

        return $cabecas->map(fn (object $c) => ['id' => (int) $c->id, 'ref' => (string) $c->ref_no, 'data' => substr((string) $c->transaction_date, 0, 10),
            'origem' => (string) $c->origem, 'destino' => (string) $c->destino, 'linhas' => $linhas[(int) $c->id] ?? []])->values()->all();
    }

    /**
     * @param  list<int>  $lojas
     * @return list<array<string, mixed>> primeiro as que esperam decisão
     */
    public function faltas(int $biz, array $lojas): array
    {
        return DB::table('transferencia_faltas as f')->join('products as p', 'p.id', '=', 'f.product_id')->join('variations as v', 'v.id', '=', 'f.variation_id')
            ->join('business_locations as o', 'o.id', '=', 'f.origem_id')->join('business_locations as d', 'd.id', '=', 'f.destino_id')
            ->leftJoin('users as u', 'u.id', '=', 'f.decidida_por')
            ->where('f.business_id', $biz)->where(fn ($q) => $q->whereIn('f.origem_id', $lojas)->orWhereIn('f.destino_id', $lojas))
            ->orderByRaw('f.decisao IS NOT NULL')->orderByDesc('f.id')->limit(100)
            ->get(['f.*', 'p.name as produto', 'p.type as tipo', 'v.name as grade', 'v.sub_sku as sku', 'o.name as origem', 'd.name as destino', 'u.first_name as quem'])
            ->map(fn (object $f) => ['id' => (int) $f->id, 'ref' => (string) $f->transferencia_ref, 'produto' => (string) $f->produto,
                'grade' => $f->tipo === 'variable' ? (string) $f->grade : '', 'sku' => (string) $f->sku, 'origem' => (string) $f->origem, 'destino' => (string) $f->destino,
                'enviada' => (float) $f->enviada, 'recebida' => (float) $f->recebida, 'falta' => (float) $f->falta, 'decisao' => $f->decisao,
                'motivo' => MotivoDoAjuste::comObservacao($f->motivo, $f->observacao), 'quem' => $f->quem, 'quando' => substr((string) ($f->decidida_em ?? $f->created_at), 0, 10)])
            ->values()->all();
    }

    /**
     * @param  array<int, float>  $conferidas  linha da transferência => quantidade contada; toda linha tem de vir
     * @param  list<int>  $lojas  as da pessoa: só quem está no destino recebe
     * @return array{recebidas: float, faltas: float}
     */
    public function receber(int $biz, int $id, array $conferidas, array $lojas, int $userId): array
    {
        return DB::transaction(function () use ($biz, $id, $conferidas, $lojas, $userId) {
            [$saida, $entrada] = $this->travar($biz, $id);
            if (! in_array((int) $entrada->location_id, $lojas, true)) {
                abort(404);
            }
            $linhas = TransactionSellLine::where('transaction_id', $saida->id)->orderBy('id')->get();
            $faltas = [];
            $recebidas = 0.0;
            foreach ($linhas as $l) {
                $chegou = $conferidas[(int) $l->id] ?? null;
                if ($chegou === null) {
                    throw new LojaException('Conte todas as peças antes de receber. O que não chegou fica com zero.');
                }
                if ($chegou < 0 || $chegou > (float) $l->quantity + 0.00001) {
                    throw new LojaException('Chegou mais do que a loja de origem mandou em uma das peças. Peça à origem para corrigir a transferência antes de receber.');
                }
                $recebidas += $chegou;
                if (round((float) $l->quantity - $chegou, 4) > 0) {
                    $faltas[] = ['linha' => $l, 'recebida' => $chegou, 'falta' => round((float) $l->quantity - $chegou, 4)];
                }
            }
            if ($recebidas <= 0) {
                throw new LojaException('Nenhuma peça chegou: deixe a transferência em trânsito, ou devolva à origem na lista de transferências.');
            }

            // A origem recebe de volta e solta de novo, já separado no que chegou e no que faltou: cada parte fica com os seus lotes.
            $this->transito->voltar($saida);
            foreach ($faltas as $n => $f) {
                $this->separar($saida, $entrada, $f, $n + 1, $userId);
            }
            $this->transito->sair($saida->refresh(), $this->movimento->metodoContabil($biz));
            $this->concluir($saida, $entrada);

            return ['recebidas' => $recebidas, 'faltas' => array_sum(array_column($faltas, 'falta'))];
        });
    }

    /**
     * O destino da falta: `origem` (voltou), `perda` (com motivo) ou `chegou` (apareceu na loja de destino).
     *
     * @param  list<int>  $lojas
     */
    public function decidir(int $biz, int $faltaId, string $decisao, ?string $motivo, ?string $observacao, array $lojas, int $userId): void
    {
        DB::transaction(function () use ($biz, $faltaId, $decisao, $motivo, $observacao, $lojas, $userId) {
            $f = DB::table('transferencia_faltas')->where('business_id', $biz)->where('id', $faltaId)->lockForUpdate()->first();
            abort_if($f === null || array_intersect([(int) $f->origem_id, (int) $f->destino_id], $lojas) === [], 404);
            if ($f->decisao !== null) {
                throw new LojaException('Esta falta já foi resolvida.');
            }
            if ($decisao === 'perda' && $motivo === null) {
                throw new LojaException('Diga o motivo da perda.');
            }
            [$saida, $entrada] = $this->travar($biz, (int) $f->falta_transferencia_id);
            $ajuste = null;
            if ($decisao === 'chegou') {
                $this->concluir($saida, $entrada);
            } else {
                $this->transito->voltar($saida);
                $entrada->delete();
                $saida->delete();
                if ($decisao === 'perda') {
                    $nota = 'Falta da transferência '.$f->transferencia_ref.($observacao === null ? '' : ': '.$observacao);
                    $ajuste = $this->movimento->perder($biz, (int) $f->origem_id, (int) $f->variation_id, (float) $f->falta, $motivo, $nota, $userId);
                }
            }
            DB::table('transferencia_faltas')->where('id', $f->id)->update(['decisao' => $decisao, 'motivo' => $decisao === 'perda' ? $motivo : null, 'observacao' => $observacao,
                'ajuste_id' => $ajuste?->id, 'falta_transferencia_id' => $decisao === 'chegou' ? $f->falta_transferencia_id : null,
                'decidida_por' => $userId, 'decidida_em' => now(), 'updated_at' => now()]);
        });
    }

    /** A falta aberta não se conclui, edita nem exclui pela lista de transferências: o registro ficaria sem dono. */
    public static function trava(int $biz, int $transferenciaId): ?string
    {
        $aberta = Schema::hasTable('transferencia_faltas') && DB::table('transferencia_faltas')->where('business_id', $biz)->where('falta_transferencia_id', $transferenciaId)->whereNull('decisao')->exists();

        return $aberta ? 'Esta é a falta de uma transferência já recebida. Dê o destino dela em Receber transferência.' : null;
    }

    /** @return array{0: Transaction, 1: Transaction} */
    private function travar(int $biz, int $id): array
    {
        $saida = Transaction::query()->where('business_id', $biz)->where('type', 'sell_transfer')->lockForUpdate()->findOrFail($id);
        if ($saida->getAttribute('status') !== 'in_transit') {
            throw new LojaException('Esta transferência já foi recebida ou ainda não saiu da origem.');
        }
        $entrada = Transaction::query()->where('business_id', $biz)->where('type', 'purchase_transfer')->where('transfer_parent_id', $id)->firstOrFail();

        return [$saida, $entrada];
    }

    /** @param  array{linha: TransactionSellLine, recebida: float, falta: float}  $f */
    private function separar(Transaction $saida, Transaction $entrada, array $f, int $n, int $userId): void
    {
        $l = $f['linha'];
        $ref = $saida->ref_no.'-F'.$n;
        $valor = round($f['falta'] * (float) $l->unit_price, 4);
        $cabeca = ['ref_no' => $ref, 'status' => 'in_transit', 'sub_status' => null, 'shipping_charges' => 0, 'total_before_tax' => $valor, 'final_total' => $valor,
            'additional_notes' => 'Falta na conferência da transferência '.$saida->ref_no, 'created_by' => $userId, 'transaction_date' => now()->format('Y-m-d H:i:s')];
        $novaSaida = $saida->replicate()->fill($cabeca);
        $novaSaida->save();
        $novaEntrada = $entrada->replicate()->fill($cabeca + ['transfer_parent_id' => $novaSaida->id]);
        $novaEntrada->transfer_parent_id = $novaSaida->id;
        $novaEntrada->save();

        $linhaDaFalta = $l->replicate();
        $linhaDaFalta->transaction_id = $novaSaida->id;
        $linhaDaFalta->quantity = $f['falta'];
        $linhaDaFalta->save();
        $resto = $f['falta'];
        foreach (PurchaseLine::where('transaction_id', $entrada->id)->where('variation_id', $l->variation_id)->orderByDesc('id')->get() as $e) {
            $parte = min($resto, (float) $e->quantity);
            if ($parte <= 0) {
                break;
            }
            $copia = $e->replicate();
            $copia->transaction_id = $novaEntrada->id;
            $copia->quantity = $parte;
            $copia->save();
            $sobra = round((float) $e->quantity - $parte, 4);
            $sobra > 0 ? $e->update(['quantity' => $sobra]) : $e->delete();
            $resto = round($resto - $parte, 4);
        }
        $f['recebida'] > 0 ? $l->update(['quantity' => $f['recebida']]) : $l->delete();
        foreach ([$saida, $entrada] as $t) {
            $t->total_before_tax = max(0, (float) $t->total_before_tax - $valor);
            $t->final_total = max(0, (float) $t->final_total - $valor);
            $t->save();
        }
        $this->transito->sair($novaSaida, $this->movimento->metodoContabil((int) $saida->business_id));

        DB::table('transferencia_faltas')->insert(['business_id' => $saida->business_id, 'transferencia_id' => $saida->id, 'transferencia_ref' => (string) $saida->ref_no,
            'falta_transferencia_id' => $novaSaida->id, 'origem_id' => $saida->location_id, 'destino_id' => $entrada->location_id, 'product_id' => $l->product_id,
            'variation_id' => $l->variation_id, 'enviada' => round($f['recebida'] + $f['falta'], 4), 'recebida' => $f['recebida'], 'falta' => $f['falta'],
            'conferida_por' => $userId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** O destino soma; a origem já baixou. */
    private function concluir(Transaction $saida, Transaction $entrada): void
    {
        $linhas = TransactionSellLine::where('transaction_id', $saida->id)->get();
        $this->produtos->travarSaldos($linhas->pluck('variation_id')->all(), [(int) $entrada->location_id]);
        foreach ($linhas as $l) {
            $this->produtos->updateProductQuantity($entrada->location_id, $l->product_id, $l->variation_id, (float) $l->quantity, 0, null, false);
        }
        $entrada->update(['status' => 'received']);
        $this->produtos->adjustStockOverSelling($entrada->unsetRelation('purchase_lines')); // @phpstan-ignore argument.type
        $antes = $saida->replicate();
        $saida->update(['status' => 'final']);
        $this->transacoes->activityLog($saida, 'edited', $antes);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, list<array<string, mixed>>>
     */
    private function linhas(array $ids): array
    {
        $saida = [];
        foreach (DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->join('variations as v', 'v.id', '=', 'l.variation_id')
            ->whereIn('l.transaction_id', $ids)->orderBy('p.name')->orderBy('l.id')->get(['l.id', 'l.transaction_id', 'l.quantity', 'p.name', 'p.type', 'v.name as grade', 'v.sub_sku']) as $l) {
            $saida[(int) $l->transaction_id][] = ['linha' => (int) $l->id, 'produto' => (string) $l->name, 'grade' => $l->type === 'variable' ? (string) $l->grade : '',
                'sku' => (string) $l->sub_sku, 'enviada' => (float) $l->quantity];
        }

        return $saida;
    }
}
