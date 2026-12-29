<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Exceptions\PurchaseSellMismatch;
use App\PurchaseLine;
use App\Transaction;
use App\TransactionSellLine;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Ocorrencia;

/**
 * Material gasto no local (parafuso, silicone, fita) sai do estoque (US-COMVIS-064), pelo mesmo caminho do núcleo que a
 * produção usa: uma saída `production_sell` por baixa, ligada aos lotes da compra pelo método da empresa, e o custo é o
 * do lote que saiu. Não há conta própria de estoque aqui. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class MaterialDeCampo
{
    public function __construct(private readonly ProductUtil $produtos, private readonly TransactionUtil $transacoes) {}

    /**
     * Produtos com estoque e quanto há em cada unidade. A escolhida de saída é a unidade em que a OS é feita, quando tem o
     * material; senão a que tem mais.
     *
     * @return list<array{id: int, nome: string, unidade: string|null, local: int|null, locais: list<array{id: int, nome: string, saldo: float}>}>
     */
    public function procurar(int $businessId, string $busca, ?int $instalacaoId = null): array
    {
        $achados = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('units as u', fn ($j) => $j->on('u.id', '=', 'p.unit_id')->on('u.business_id', '=', 'p.business_id'))
            ->where('p.business_id', $businessId)->where('p.enable_stock', 1)->where('p.is_inactive', 0)->whereNull('v.deleted_at')
            ->when($busca !== '', fn ($q) => $q->where('p.name', 'like', '%'.addcslashes($busca, '%_\\').'%'))->orderBy('p.name')->limit(30)->get(['v.id', 'p.name', 'v.name as variacao', 'u.short_name']);
        $locais = DB::table('business_locations')->where('business_id', $businessId)->where('is_active', 1)->whereNull('deleted_at')
            ->whereNotIn('id', app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($businessId))->orderBy('id')->get(['id', 'name']); // US-ESTOQUE-020
        $saldos = DB::table('variation_location_details')->whereIn('variation_id', $achados->pluck('id'))->whereIn('location_id', $locais->pluck('id'))->groupBy('variation_id', 'location_id')
            ->get(['variation_id', 'location_id', DB::raw('SUM(qty_available) as saldo')])->groupBy('variation_id');
        $daOs = $instalacaoId === null ? null : DB::table('cv_instalacoes as i')->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'i.os_id')->on('o.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->where('i.id', $instalacaoId)->value('o.producao_location_id');

        return $achados->map(function ($v) use ($locais, $saldos, $daOs) {
            $tem = $saldos->get($v->id, collect())->pluck('saldo', 'location_id');
            $lista = $locais->map(fn ($l) => ['id' => (int) $l->id, 'nome' => (string) $l->name, 'saldo' => round((float) ($tem[$l->id] ?? 0), 4)])->sortByDesc('saldo')->values();
            $escolhido = $lista->first(fn (array $l) => $l['id'] === (int) $daOs && $l['saldo'] > 0) ?? $lista->first();

            return ['id' => (int) $v->id, 'nome' => $v->name.($v->variacao && $v->variacao !== 'DUMMY' ? " · {$v->variacao}" : ''), 'unidade' => $v->short_name, 'local' => $escolhido['id'] ?? null, 'locais' => $lista->all()];
        })->all();
    }

    /** @throws \DomainException|ModelNotFoundException */
    public function gastar(int $businessId, int $instalacaoId, int $variationId, string|int|float $quantidade, ?int $localId, int $userId): Ocorrencia
    {
        $q = round((float) $quantidade, 4);
        if ($q <= 0 || $q > 999999) {
            throw new \DomainException('Informe quanto foi gasto.');
        }
        $i = DB::table('cv_instalacoes as i')->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'i.os_id')->on('o.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->where('i.id', $instalacaoId)->whereNull('i.deleted_at')->first(['i.id', 'i.status', 'o.id as os_id', 'o.numero', 'o.status_etapa'])
            ?? throw (new ModelNotFoundException)->setModel(Ocorrencia::class, [$instalacaoId]);
        if (in_array($i->status_etapa, ['concluida', 'cancelada'], true)) {
            throw new \DomainException("A ".NumeroDaOs::com($i->numero)." já foi encerrada.");
        }
        $m = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('units as u', fn ($j) => $j->on('u.id', '=', 'p.unit_id')->on('u.business_id', '=', 'p.business_id'))
            ->where('p.business_id', $businessId)->where('v.id', $variationId)->whereNull('v.deleted_at')->first(['v.id', 'v.product_id', 'p.name', 'p.enable_stock', 'u.short_name']) ?? throw (new ModelNotFoundException)->setModel(Ocorrencia::class, [$variationId]);
        if ((int) $m->enable_stock !== 1) {
            throw new \DomainException('Este produto não controla estoque.');
        }
        $locais = DB::table('business_locations')->where('business_id', $businessId)->where('is_active', 1)->whereNull('deleted_at')
            ->whereNotIn('id', app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($businessId))->pluck('name', 'id')->all(); // US-ESTOQUE-020
        $local = $localId ?? (count($locais) === 1 ? (int) array_key_first($locais) : null);
        if ($local === null || ! isset($locais[$local])) {
            throw new \DomainException('Escolha de qual local o material saiu.');
        }

        try {
            return DB::transaction(function () use ($businessId, $i, $m, $q, $local, $locais, $userId) {
                $saida = Transaction::create(['business_id' => $businessId, 'location_id' => $local, 'type' => 'production_sell', 'status' => 'final', 'payment_status' => 'due',
                    'transaction_date' => now(), 'ref_no' => 'CV-'.$i->numero, 'created_by' => $userId, 'final_total' => 0, 'total_before_tax' => 0, 'essentials_duration' => 0]);
                $linha = TransactionSellLine::create(['transaction_id' => $saida->id, 'product_id' => (int) $m->product_id, 'variation_id' => (int) $m->id, 'quantity' => $q,
                    'unit_price_before_discount' => 0, 'unit_price' => 0, 'unit_price_inc_tax' => 0, 'item_tax' => 0, 'line_discount_amount' => 0]);
                $empresa = DB::table('business')->where('id', $businessId)->first(['accounting_method', 'pos_settings']);
                $this->transacoes->mapPurchaseSell(['id' => $businessId, 'location_id' => $local, 'accounting_method' => $empresa?->accounting_method ?? 'fifo', 'pos_settings' => $empresa?->pos_settings],
                    [$linha], 'production_purchase', false);
                $this->produtos->decreaseProductQuantity((int) $m->product_id, (int) $m->id, $local, $q);
                $custo = (string) DB::table('transaction_sell_lines_purchase_lines as x')->join('purchase_lines as c', 'c.id', '=', 'x.purchase_line_id')->where('x.sell_line_id', $linha->id)
                    ->selectRaw('ROUND(COALESCE(SUM(x.quantity * c.purchase_price_inc_tax), 0), 2) as c')->value('c');
                DB::table('transactions')->where('business_id', $businessId)->where('id', $saida->id)->update(['final_total' => $custo, 'total_before_tax' => $custo]);

                return Ocorrencia::create(['business_id' => $businessId, 'os_id' => (int) $i->os_id, 'instalacao_id' => (int) $i->id, 'tipo' => 'material', 'descricao' => mb_substr((string) $m->name, 0, 500),
                    'custo' => $custo, 'dados_json' => ['variation_id' => (int) $m->id, 'quantidade' => $q, 'transaction_id' => (int) $saida->id, 'unidade' => $m->short_name, 'local' => count($locais) > 1 ? (string) $locais[$local] : null], 'user_id' => $userId]);
            });
        } catch (PurchaseSellMismatch) {
            throw new \DomainException('Não há estoque deste material neste local.');
        }
    }

    /**
     * Desfaz a baixa: a quantidade volta ao lote de onde saiu (a mesma coluna que a produção consumiu) e ao saldo do local, a
     * saída vira rascunho e o custo sai da OS. O registro fica, com quem desfez e quando.
     */
    public function desfazer(int $businessId, int $instalacaoId, int $ocorrenciaId, int $userId): Ocorrencia
    {
        return DB::transaction(function () use ($businessId, $instalacaoId, $ocorrenciaId, $userId) {
            $o = Ocorrencia::query()->where('comvis_ocorrencias.business_id', $businessId)->where('instalacao_id', $instalacaoId)->where('tipo', 'material')->whereKey($ocorrenciaId)->lockForUpdate()->first()
                ?? throw (new ModelNotFoundException)->setModel(Ocorrencia::class, [$ocorrenciaId]);
            $dados = $o->dados_json ?? [];
            if (isset($dados['desfeito_em'])) {
                throw new \DomainException('Esta baixa já foi desfeita.');
            }
            $os = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $o->os_id)->first(['numero', 'status_etapa']);
            if ($os !== null && in_array($os->status_etapa, ['concluida', 'cancelada'], true)) {
                throw new \DomainException("A ".NumeroDaOs::com($os->numero)." já foi encerrada.");
            }
            $saida = Transaction::query()->where('business_id', $businessId)->where('type', 'production_sell')->where('status', 'final')->whereKey((int) ($dados['transaction_id'] ?? 0))->lockForUpdate()->first()
                ?? throw new \DomainException('A saída de estoque desta baixa não foi encontrada.');
            foreach (DB::table('transaction_sell_lines')->where('transaction_id', $saida->id)->get(['product_id', 'variation_id', 'quantity']) as $l) {
                $this->produtos->updateProductQuantity((int) $saida->location_id, (int) $l->product_id, (int) $l->variation_id, (float) $l->quantity, 0, null, false);
            }
            $lotes = DB::table('transaction_sell_lines_purchase_lines as x')->join('transaction_sell_lines as l', 'l.id', '=', 'x.sell_line_id')->where('l.transaction_id', $saida->id)->lockForUpdate()->get(['x.id', 'x.purchase_line_id', 'x.quantity']);
            foreach ($lotes as $x) {
                PurchaseLine::query()->whereKey($x->purchase_line_id)->decrement('mfg_quantity_used', (float) $x->quantity);
            }
            DB::table('transaction_sell_lines_purchase_lines')->whereIn('id', $lotes->pluck('id'))->delete();
            $saida->forceFill(['status' => 'draft'])->save();
            $o->forceFill(['custo' => 0, 'dados_json' => $dados + ['desfeito_em' => now()->toIso8601String(), 'desfeito_por' => $userId, 'custo_devolvido' => (string) $o->custo]])->save();

            return $o;
        });
    }
}
