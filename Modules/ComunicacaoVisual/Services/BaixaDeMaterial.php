<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Services\Estoque\SaidaParaProducao;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Apontamento;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * A OS da gráfica tira do estoque o material que usou (US-COMVIS-083), com a função "baixa_estoque" ligada.
 *
 *   ao terminar a impressão   sai o impresso + o perdido, do material da peça
 *   ao entregar a OS          sai o que ninguém apontou: m² das peças − o que já saiu, por material
 *
 * Só material ligado a um produto que controla estoque; peça com material do cliente não tira nada. O material já foi
 * gasto quando a baixa acontece, então ela não é barrada por falta de saldo: o que saiu sem compra registrada fica em
 * `quantidade_sem_lote`, sem custo, e a ficha avisa. Custo e lote são os do núcleo (`SaidaParaProducao`).
 *
 * A venda da OS usa produtos sem estoque (`ProdutosDoFaturamento`), então o material sai uma vez só.
 * Idempotente por `(os_id, material_id, origem)`. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class BaixaDeMaterial
{
    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly SaidaParaProducao $saida) {}

    public function doApontamento(Apontamento $a, ?int $userId): void
    {
        $biz = (int) $a->business_id;
        $m2 = self::mil($a->m2_produzido) + self::mil($a->m2_refugo);
        if ($m2 <= 0 || ! $this->recursos->ligado($biz, 'baixa_estoque')) {
            return;
        }
        $pecas = $this->pecas($biz, (int) $a->os_id);
        // Sem dizer a peça só dá para saber o material quando a OS inteira é de um só; senão fica para a entrega.
        $daPeca = $a->orcamento_item_id === null ? $pecas : $pecas->where('orcamento_item_id', (int) $a->orcamento_item_id);
        if ($daPeca->pluck('material_id')->unique()->count() !== 1 || $daPeca->contains(fn ($p) => $p->product_id === null)) {
            return;
        }
        $this->tirar($biz, (int) $a->os_id, $daPeca->first(), $m2, 'apontamento:'.$a->id, $userId);
    }

    public function daEntrega(Os $os, ?int $userId): void
    {
        $biz = (int) $os->business_id;
        if (! $this->recursos->ligado($biz, 'baixa_estoque')) {
            return;
        }
        $saiu = DB::table('comvis_consumos')->where('business_id', $biz)->where('os_id', $os->id)->groupBy('material_id')->selectRaw('material_id, SUM(quantidade) as q')->pluck('q', 'material_id');
        foreach ($this->pecas($biz, (int) $os->id)->whereNotNull('product_id')->groupBy('material_id') as $material => $pecas) {
            $falta = $pecas->sum(fn ($p) => self::mil($p->area_m2)) - self::mil($saiu[$material] ?? 0);
            if ($falta > 0) {
                $this->tirar($biz, (int) $os->id, $pecas->first(), $falta, 'entrega', $userId);
            }
        }
    }

    /**
     * O que já saiu do estoque para a OS, por material, e o que não tem como sair (material sem produto com estoque).
     *
     * @return array{saiu: list<array{material: string, m2: float, sem_compra: float, custo: float|null}>, sem_estoque: list<string>}
     */
    public function daOs(int $businessId, int $osId, bool $veCusto = true): array
    {
        return [
            'saiu' => DB::table('comvis_consumos as x')->join('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'x.material_id')->on('m.business_id', '=', 'x.business_id'))
                ->where('x.business_id', $businessId)->where('x.os_id', $osId)->groupBy('m.id', 'm.nome')->orderBy('m.nome')
                ->selectRaw('m.nome, SUM(x.quantidade) as q, SUM(x.quantidade_sem_lote) as s, SUM(x.custo) as c')->get()
                ->map(fn ($l) => ['material' => (string) $l->nome, 'm2' => (float) $l->q, 'sem_compra' => (float) $l->s, 'custo' => $veCusto ? round((float) $l->c, 2) : null])->all(),
            'sem_estoque' => $this->pecas($businessId, $osId)->whereNull('product_id')->pluck('nome')->unique()->sort()->values()->all(),
        ];
    }

    /**
     * Custo do que saiu, em centavos. Null quando a conta teria buraco: nada saiu, saiu sem compra registrada, há material
     * sem estoque na OS ou, na OS `$entregue`, saiu menos do que as peças somam.
     */
    public function custoEmCentavos(int $businessId, int $osId, bool $entregue): ?int
    {
        $saiu = DB::table('comvis_consumos')->where('business_id', $businessId)->where('os_id', $osId)->groupBy('material_id')
            ->selectRaw('material_id, SUM(quantidade) as q, SUM(quantidade_sem_lote) as s, SUM(custo) as c')->get()->keyBy('material_id');
        $pecas = $this->pecas($businessId, $osId);
        if ($saiu->isEmpty() || $saiu->contains(fn ($l) => (float) $l->s > 0) || $pecas->contains(fn ($p) => $p->product_id === null)) {
            return null;
        }
        foreach ($entregue ? $pecas->groupBy('material_id') : [] as $material => $doMaterial) {
            if (self::mil($saiu[$material]->q ?? 0) < $doMaterial->sum(fn ($p) => self::mil($p->area_m2))) {
                return null;
            }
        }

        return (int) round((float) $saiu->sum(fn ($l) => (float) $l->c) * 100);
    }

    /** Peças com material da gráfica; `product_id` nulo = o material não está ligado a produto que controla estoque. */
    private function pecas(int $businessId, int $osId): \Illuminate\Support\Collection
    {
        return DB::table('comvis_os_itens as i')->join('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'i.material_id')->on('m.business_id', '=', 'i.business_id'))
            ->leftJoin('comvis_orcamento_itens as q', fn ($j) => $j->on('q.id', '=', 'i.orcamento_item_id')->on('q.business_id', '=', 'i.business_id'))
            ->leftJoin('products as p', fn ($j) => $j->on('p.id', '=', 'm.product_id')->on('p.business_id', '=', 'm.business_id')->where('p.enable_stock', 1))
            ->where('i.business_id', $businessId)->where('i.os_id', $osId)->where(fn ($w) => $w->whereNull('q.material_do_cliente')->orWhere('q.material_do_cliente', false))
            ->orderBy('i.id')->get(['i.id', 'i.orcamento_item_id', 'i.area_m2', 'm.id as material_id', 'm.nome', 'p.id as product_id']);
    }

    private function tirar(int $businessId, int $osId, object $peca, int $m2, string $origem, ?int $userId): void
    {
        $variacao = (int) DB::table('variations')->where('product_id', $peca->product_id)->whereNull('deleted_at')->orderBy('id')->value('id');
        $local = $this->local($businessId, $osId, (int) $peca->product_id);
        if ($variacao === 0 || $local === null) {
            return;
        }
        $quantidade = sprintf('%d.%03d0', intdiv($m2, 1000), $m2 % 1000);
        $autor = $userId ?? (int) DB::table('business')->where('id', $businessId)->value('owner_id');
        DB::transaction(function () use ($businessId, $osId, $peca, $origem, $variacao, $local, $quantidade, $autor) {
            if (DB::table('comvis_consumos')->where('business_id', $businessId)->where('os_id', $osId)->where('material_id', $peca->material_id)->where('origem', $origem)->lockForUpdate()->exists()) {
                return;
            }
            $numero = (string) DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->value('numero');
            $s = $this->saida->tirar($businessId, $local, (int) $peca->product_id, $variacao, $quantidade, $numero, $autor, now(), null, true);
            DB::table('comvis_consumos')->insert(['business_id' => $businessId, 'os_id' => $osId, 'material_id' => $peca->material_id, 'origem' => $origem, 'product_id' => $peca->product_id, 'variation_id' => $variacao,
                'quantidade' => $quantidade, 'quantidade_sem_lote' => $s['sem_lote'], 'custo' => $s['custo'], 'transaction_id' => $s['transaction_id'], 'user_id' => $autor, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /** A unidade onde a OS é produzida; sem ela, a loja ativa com mais saldo do material (a primeira, no empate). */
    private function local(int $businessId, int $osId, int $productId): ?int
    {
        $daOs = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->value('producao_location_id');
        $id = $daOs ?? DB::table('business_locations as l')->leftJoin('variation_location_details as v', fn ($j) => $j->on('v.location_id', '=', 'l.id')->where('v.product_id', $productId))
            ->whereNotIn('l.id', app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($businessId)) // US-ESTOQUE-020
            ->where('l.business_id', $businessId)->where('l.is_active', 1)->whereNull('l.deleted_at')->groupBy('l.id')->orderByRaw('COALESCE(SUM(v.qty_available), 0) DESC')->orderBy('l.id')->value('l.id');

        return $id === null ? null : (int) $id;
    }

    private static function mil(mixed $v): int
    {
        return (int) round((float) $v * 1000);
    }
}
