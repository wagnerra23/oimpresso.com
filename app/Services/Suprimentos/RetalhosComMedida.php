<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Services\Suprimentos\Painel\Listas;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * O retalho guardado com medida e corrida do aço (US-ESTOQUE-031), por cima de `sobra_da_fabricacao`. A corrida é o lote
 * (`purchase_lines.lot_number`) do material que a ordem usou, copiado para o lote do retalho: o rastreio segue valendo.
 * Só na empresa que ligou `medida_da_sobra`. Tier 0 (ADR 0093): empresa explícita.
 */
final class RetalhosComMedida
{
    public const REGRA = 'medida_da_sobra';

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    public function ligada(int $empresa): bool
    {
        return $this->regras->ligada($empresa, self::REGRA) && $this->regras->ligada($empresa, 'sobra_da_fabricacao');
    }

    /**
     * De que material o retalho saiu e qual a corrida. Só vale corrida que a ordem usou de verdade: corrida trocada faz a
     * peça sair com o certificado de outro aço.
     *
     * @return array{material: int|null, corrida: string|null}
     */
    public function origem(int $empresa, int $ordemId, int $retalho, ?int $material, ?string $informada): array
    {
        $usados = DB::table('transactions as c')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 'c.id')->leftJoin('transaction_sell_lines_purchase_lines as m', 'm.sell_line_id', '=', 'l.id')
            ->leftJoin('purchase_lines as e', 'e.id', '=', 'm.purchase_line_id')->where('c.business_id', $empresa)->where('c.type', 'production_sell')->where('c.mfg_parent_production_purchase_id', $ordemId)
            ->distinct()->selectRaw("l.variation_id, TRIM(COALESCE(e.lot_number, '')) as corrida")->get()->map(fn ($x) => ['material' => (int) $x->variation_id, 'corrida' => (string) $x->corrida]);
        if ($material !== null) {
            $usados = $usados->where('material', $material);
            if ($usados->isEmpty()) {
                throw new DomainException('Esta ordem não usou esse material.');
            }
        }
        $informada = trim((string) $informada);
        if ($informada !== '') {
            $achado = $usados->first(fn ($x) => mb_strtolower($x['corrida']) === mb_strtolower($informada))
                ?? throw new DomainException("Esta ordem não usou material da corrida {$informada}.");

            return $achado;
        }
        // Sem nada digitado, o material é o próprio produto do retalho ou o único que a ordem usou. O lote da tinta não é corrida de aço.
        $candidatos = $usados->contains('material', $retalho) ? $usados->where('material', $retalho) : $usados;
        if ($candidatos->pluck('material')->unique()->count() > 1) {
            throw new DomainException('A ordem usou mais de um material. Diga de qual deles é o retalho.');
        }
        if ($candidatos->pluck('corrida')->unique()->count() > 1) {
            throw new DomainException('A ordem usou mais de uma corrida ('.$candidatos->pluck('corrida')->map(fn ($c) => $c === '' ? 'uma sem número' : $c)->unique()->implode(', ').'). Diga de qual delas é o retalho.');
        }
        $unico = $candidatos->first();

        return ['material' => $unico['material'] ?? null, 'corrida' => ($unico['corrida'] ?? '') === '' ? null : $unico['corrida']];
    }

    /** "1 × 1 m, 3 mm"; vazio sem medida. */
    public function medida(\stdClass $retalho): string
    {
        return implode(', ', array_filter([
            $retalho->comprimento_m === null || $retalho->largura_m === null ? '' : Listas::br($retalho->comprimento_m).' × '.Listas::br($retalho->largura_m).' m',
            $retalho->espessura_mm === null ? '' : Listas::br($retalho->espessura_mm).' mm',
        ]));
    }

    /** Quanto resta de cada retalho no lote dele. @param list<int> $sobras @return array<int, float> */
    public function restam(int $empresa, array $sobras): array
    {
        return DB::table('mfg_sobras as x')->join('purchase_lines as l', fn ($j) => $j->on('l.transaction_id', '=', 'x.entrada_id')->on('l.variation_id', '=', 'x.variation_id'))->where('x.business_id', $empresa)->whereIn('x.id', $sobras)
            ->groupBy('x.id')->selectRaw('x.id, SUM(l.quantity - l.quantity_sold - l.quantity_adjusted - l.quantity_returned - l.mfg_quantity_used) as resta')->pluck('resta', 'id')->map(fn ($q) => max(0.0, round((float) $q, 4)))->all();
    }

    /**
     * Ordens em rascunho que usam cada material, por filial.
     *
     * @param  list<int>  $materiais
     * @return array<string, list<string>> "filial:variação" => números das ordens
     */
    public function ordensQueUsam(int $empresa, array $materiais): array
    {
        return DB::table('transactions as t')->join('transactions as c', 'c.mfg_parent_production_purchase_id', '=', 't.id')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 'c.id')
            ->where('t.business_id', $empresa)->where('c.business_id', $empresa)->where('t.type', 'production_purchase')->where('t.status', 'pending')->where('c.type', 'production_sell')->whereIn('l.variation_id', $materiais)
            ->orderBy('t.id')->limit(2000)->get(['t.ref_no', 't.location_id', 'l.variation_id'])->groupBy(fn ($x) => $x->location_id.':'.$x->variation_id)->map(fn ($g) => array_values($g->pluck('ref_no')->map(fn ($r) => (string) $r)->unique()->all()))->all();
    }

    /** O que sugerir a quem abriu a ordem: retalho com saldo, da mesma filial e do mesmo material. */
    public function aviso(int $empresa, int $ordemId): string
    {
        if (! $this->ligada($empresa)) {
            return '';
        }
        $ordem = DB::table('transactions')->where('business_id', $empresa)->where('type', 'production_purchase')->where('status', 'pending')->where('id', $ordemId)->first(['id', 'location_id']);
        if ($ordem === null) {
            return '';
        }
        $materiais = DB::table('transactions as c')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 'c.id')->where('c.business_id', $empresa)->where('c.type', 'production_sell')->where('c.mfg_parent_production_purchase_id', $ordem->id)->pluck('l.variation_id');
        $retalhos = Listas::comProduto(DB::table('mfg_sobras as x'), $empresa, 'x.variation_id')->join('transactions as e', 'e.id', '=', 'x.entrada_id')->where('x.business_id', $empresa)->where('e.location_id', $ordem->location_id)
            ->whereIn('x.origem_variation_id', $materiais)->orderBy('x.id')->selectRaw('x.*, '.Listas::produto().' as produto')->limit(200)->get();
        $restam = $this->restam($empresa, $retalhos->pluck('id')->map(fn ($i) => (int) $i)->all());
        $servem = $retalhos->filter(fn ($x) => ($restam[$x->id] ?? 0) > 0)->take(3)->map(fn ($x) => implode(', ', array_filter([$x->produto, $this->medida($x), $x->corrida === null ? 'sem corrida' : 'corrida '.$x->corrida, 'restam '.Listas::br($restam[$x->id])])));

        return $servem->isEmpty() ? '' : ' Há retalho que pode servir: '.$servem->implode('; ').'.';
    }
}
