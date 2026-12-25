<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Automacao;

use Illuminate\Support\Facades\DB;

/**
 * Por quanto a gráfica já vendeu trabalho parecido (US-COMVIS-059): mesmo material, área por peça entre metade e o dobro,
 * orçamento aprovado nos últimos 12 meses. Mostra o preço do meio e a faixa por m²; com menos de MINIMO trabalhos não diz
 * nada. Só informa: não muda o preço. Sem IA. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class PrecoParecido
{
    public const MINIMO = 3;

    /** @return array{trabalhos: int, meio: float, menor: float, maior: float}|null */
    public function buscar(int $businessId, int $materialId, float $areaDaPeca): ?array
    {
        $precos = DB::table('comvis_orcamento_itens as i')->join('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'i.orcamento_id')->on('q.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->where('i.material_id', $materialId)->where('q.status', 'aprovado')->where('q.data_emissao', '>=', now()->subYear()->toDateString())
            ->whereRaw('i.largura_m * i.altura_m BETWEEN ? AND ?', [$areaDaPeca / 2, $areaDaPeca * 2])->where('i.area_m2', '>', 0)
            ->orderByDesc('q.id')->limit(100)->pluck('i.preco_unitario_m2')->map(fn ($p) => (int) round((float) $p * 100))->sort()->values()->all();
        $n = count($precos);
        if ($n < self::MINIMO) {
            return null;
        }
        $meio = $n % 2 === 1 ? $precos[intdiv($n, 2)] : (int) round(($precos[$n / 2 - 1] + $precos[$n / 2]) / 2);

        return ['trabalhos' => $n, 'meio' => $meio / 100, 'menor' => $precos[0] / 100, 'maior' => $precos[$n - 1] / 100];
    }
}
