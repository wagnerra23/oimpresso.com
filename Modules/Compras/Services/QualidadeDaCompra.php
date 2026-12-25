<?php

declare(strict_types=1);

namespace Modules\Compras\Services;

use App\Services\Loja\ConsignadoDoFornecedor;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Conferência de qualidade por amostra (chave `qualidade_no_recebimento`, que guarda o tamanho da amostra em %). Traduz o que
 * a pessoa viu (olhei 2, 1 com defeito, reprovo o lote) para o InspecaoDoRecebimento, que tira o reprovado do estoque e faz a
 * devolução ao fornecedor.
 *
 *   só os defeitos → reprovada = defeitos achados;   lote reprovado → reprovada = tudo o que ainda está na loja.
 * Peça que já foi vendida não volta: conta como aprovada.
 */
final class QualidadeDaCompra
{
    public const REGRA = 'qualidade_no_recebimento';

    public function __construct(private readonly InspecaoDoRecebimento $inspecao) {}

    /** Ao menos 1 peça por linha, e nunca mais que a linha. */
    public static function amostra(float $entrou, float $percentual): int
    {
        return (int) min(ceil($entrou), max(1, ceil(round($entrou * $percentual / 100, 6))));
    }

    /**
     * @param  list<int>  $lojas
     * @return list<array<string, mixed>>
     */
    public function compras(int $businessId, array $lojas): array
    {
        return DB::table('transactions as t')->join('purchase_lines as l', 'l.transaction_id', '=', 't.id')->leftJoin('compras_inspecoes as i', 'i.purchase_line_id', '=', 'l.id')
            ->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->leftJoin('business_locations as b', 'b.id', '=', 't.location_id')
            ->where('t.business_id', $businessId)->where('t.type', 'purchase')->where('t.status', 'received')->whereIn('t.location_id', $lojas)->where('t.transaction_date', '>=', now()->subDays(120))
            ->where(fn ($q) => $q->whereNull('t.sub_type')->orWhere('t.sub_type', '<>', ConsignadoDoFornecedor::ENTRADA))
            ->groupBy('t.id', 't.ref_no', 't.transaction_date', 'c.name', 'c.supplier_business_name', 'b.name')->orderByRaw('SUM(i.id IS NULL) = 0')->orderByDesc('t.transaction_date')->orderByDesc('t.id')->limit(100)
            ->get(['t.id', 't.ref_no', 't.transaction_date', 'c.name', 'c.supplier_business_name', 'b.name as loja', DB::raw('SUM(l.quantity) as pecas'), DB::raw('SUM(i.id IS NULL) as faltam'), DB::raw('COALESCE(SUM(i.quantidade_reprovada), 0) as reprovadas')])
            ->map(fn (object $t) => ['id' => (int) $t->id, 'ref' => (string) $t->ref_no, 'fornecedor' => (string) ($t->supplier_business_name ?: $t->name), 'loja' => (string) $t->loja, 'data' => substr((string) $t->transaction_date, 0, 10),
                'pecas' => (float) $t->pecas, 'faltam' => (int) $t->faltam, 'reprovadas' => (float) $t->reprovadas])->all();
    }

    /** @return list<array<string, mixed>> */
    public function linhas(int $businessId, int $compraId, float $percentual): array
    {
        return DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('products as p', 'p.id', '=', 'l.product_id')->join('variations as v', 'v.id', '=', 'l.variation_id')
            ->leftJoin('compras_inspecoes as i', 'i.purchase_line_id', '=', 'l.id')->where('t.business_id', $businessId)->where('t.id', $compraId)->orderBy('l.id')
            ->get(['l.*', 'p.name as produto', 'v.name as grade', 'i.resultado', 'i.quantidade_reprovada', 'i.amostra', 'i.motivo'])
            ->map(function (object $l) use ($percentual) {
                $entrou = round((float) $l->quantity - (float) $l->quantity_returned + (float) $l->quantidade_reprovada, 4);

                return ['id' => (int) $l->id, 'nome' => $l->grade === 'DUMMY' ? (string) $l->produto : "{$l->produto} {$l->grade}", 'entrou' => $entrou,
                    'na_loja' => max(0.0, round((float) $l->quantity - (float) $l->quantity_sold - (float) $l->quantity_adjusted - (float) $l->quantity_returned, 4)), 'olhar' => self::amostra($entrou, $percentual),
                    'feita' => $l->resultado === null ? null : ['resultado' => (string) $l->resultado, 'reprovadas' => (float) $l->quantidade_reprovada, 'amostra' => $l->amostra === null ? null : (float) $l->amostra, 'motivo' => $l->motivo]];
            })->filter(fn (array $l) => $l['entrou'] > 0)->values()->all();
    }

    /**
     * @param  array<int, array{amostra: float, defeitos: float, lote: bool, motivo: string|null}>  $resultados  purchase_line_id => o que a pessoa viu
     * @return array{inspecoes: list<int>, devolucao_id: int|null}
     */
    public function registrar(int $businessId, int $compraId, int $userId, array $resultados): array
    {
        return DB::transaction(function () use ($businessId, $compraId, $userId, $resultados) {
            // Trava a compra e as linhas antes de ler o que ainda está na loja.
            DB::table('transactions')->where('business_id', $businessId)->where('id', $compraId)->lockForUpdate()->first(['id']);
            DB::table('purchase_lines')->where('transaction_id', $compraId)->lockForUpdate()->get(['id']);
            $linhas = collect($this->linhas($businessId, $compraId, 100))->keyBy('id');
            $traduzidas = [];
            foreach ($resultados as $id => $r) {
                $l = $linhas->get($id) ?? throw new InvalidArgumentException('Linha que não é desta compra.');
                if ($r['amostra'] <= 0 || $r['amostra'] > $l['entrou'] || $r['defeitos'] < 0 || $r['defeitos'] > $r['amostra']) {
                    throw new InvalidArgumentException("{$l['nome']}: confira quantas peças você olhou e quantas tinham defeito.");
                }
                if ($r['lote'] && $r['defeitos'] <= 0) {
                    throw new InvalidArgumentException("{$l['nome']}: para reprovar o lote, diga quantas peças com defeito você achou.");
                }
                if ($r['defeitos'] > $l['na_loja']) {
                    throw new InvalidArgumentException("{$l['nome']}: só há {$l['na_loja']} na loja; o resto já saiu e não dá para devolver.");
                }
                $reprovada = $r['lote'] ? $l['na_loja'] : $r['defeitos'];
                $traduzidas[$id] = ['aprovada' => $this->texto($l['entrou'] - $reprovada), 'reprovada' => $this->texto($reprovada), 'motivo' => $r['motivo']];
            }
            $feito = $this->inspecao->registrar($businessId, $compraId, $userId, $traduzidas);
            foreach ($resultados as $id => $r) {
                DB::table('compras_inspecoes')->where('business_id', $businessId)->where('purchase_line_id', $id)->update(['amostra' => $r['amostra'], 'defeitos_na_amostra' => $r['defeitos']]);
            }

            return $feito;
        });
    }

    private function texto(float $n): string
    {
        return number_format($n, 4, '.', '');
    }
}
