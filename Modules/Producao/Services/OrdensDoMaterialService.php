<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use App\Contracts\Fabricacao\InsumosDaReceita;
use App\Contracts\Producao\OrdensDoMaterial;
use Illuminate\Support\Facades\DB;

/**
 * Implementação de `App\Contracts\Producao\OrdensDoMaterial`: da compra à OS que usa o material.
 *
 * "Usa" é a receita do produto (`InsumosDaReceita`, a mesma conta da falta de material e da reserva);
 * "ainda não baixou" é não haver linha de `pcp_consumos` da OS para o material. Só lê: não reserva,
 * não baixa e não muda a situação da OS. Quem tira a OS da espera segue sendo o PCP ("Conferir material").
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta e em todo join.
 */
final class OrdensDoMaterialService implements OrdensDoMaterial
{
    /** Situações em que a OS ainda vai usar o material. */
    private const ABERTAS = ['aguardando_material', 'na_fila', 'em_execucao'];

    /** Quantas OS abertas são conferidas contra a receita, e quantas a gaveta mostra. */
    private const CONFERE = 100;

    private const MOSTRA = 8;

    public function abertas(int $businessId, int $locationId, array $variationIds): array
    {
        if ($businessId <= 0 || $locationId <= 0 || $variationIds === [] || ! app()->bound(InsumosDaReceita::class)) {
            return [];
        }

        $ordens = DB::table('pcp_ordens as o')
            ->join('sale_process_stages as s', 's.id', '=', 'o.current_stage_id')
            ->join('transactions as t', fn ($j) => $j->on('t.id', '=', 'o.transaction_id')->on('t.business_id', '=', 'o.business_id'))
            ->leftJoin('products as p', fn ($j) => $j->on('p.id', '=', 'o.product_id')->on('p.business_id', '=', 'o.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 't.contact_id')->on('c.business_id', '=', 'o.business_id'))
            ->where('o.business_id', $businessId)->where('t.location_id', $locationId)
            ->whereNotNull('o.variation_id')->whereIn('s.key', self::ABERTAS)
            ->orderByRaw("s.`key` = 'aguardando_material' DESC")->orderByRaw('o.prazo_prometido IS NULL')
            ->orderBy('o.prazo_prometido')->orderBy('o.id')
            ->limit(self::CONFERE)
            ->get(['o.id', 'o.variation_id', 'p.name as produto', 'c.name as cliente', 's.key', 's.name']);
        if ($ordens->isEmpty()) {
            return [];
        }

        $baixados = DB::table('pcp_consumos')->where('business_id', $businessId)
            ->whereIn('ordem_id', $ordens->pluck('id')->all())->whereIn('variation_id', $variationIds)
            ->get(['ordem_id', 'variation_id'])->groupBy('ordem_id');

        $daReceita = []; // variação do produto => materiais da compra que a receita dele pede
        $saida = [];
        foreach ($ordens as $o) {
            $produto = (int) $o->variation_id;
            $daReceita[$produto] ??= array_values(array_intersect($variationIds, array_map(
                static fn (array $i): int => (int) $i['variation_id'],
                app(InsumosDaReceita::class)->paraQuantidade($businessId, $produto, '1'),
            )));
            $jaBaixou = $baixados->get($o->id, collect())->map(static fn ($c): int => (int) $c->variation_id)->all();
            if (array_diff($daReceita[$produto], $jaBaixou) === []) {
                continue;
            }
            $saida[] = ['id' => (int) $o->id, 'numero' => 'OP '.$o->id, 'produto' => $o->produto, 'cliente' => $o->cliente,
                'situacao' => (string) $o->key, 'situacao_nome' => (string) $o->name];
            if (count($saida) === self::MOSTRA) {
                break;
            }
        }

        return $saida;
    }
}
