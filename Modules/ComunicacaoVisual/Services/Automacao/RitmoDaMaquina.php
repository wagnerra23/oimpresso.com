<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Automacao;

use Illuminate\Support\Facades\DB;

/**
 * O que os últimos 30 dias de impressão ensinam (US-COMVIS-056): m² por dia trabalhado e m² gastos de cada material.
 * Dia trabalhado = dia com impressão encerrada; menos de DIAS_MINIMOS e não há ritmo para dizer.
 * Só lê, sem IA. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class RitmoDaMaquina
{
    public const JANELA = 30;

    public const DIAS_MINIMOS = 5;

    /** @return array{m2_por_dia: float|null, dias: int} */
    public function aprender(int $businessId): array
    {
        $r = self::apontamentos($businessId, self::JANELA)->selectRaw('SUM(a.m2_produzido) as m2, COUNT(DISTINCT DATE(a.finalizado_em)) as dias')->first();
        $dias = (int) $r->dias;

        return ['m2_por_dia' => $dias >= self::DIAS_MINIMOS && (float) $r->m2 > 0 ? round((float) $r->m2 / $dias, 1) : null, 'dias' => $dias];
    }

    /** m² gastos por material na janela, com a perda anotada. @return array<int, float> */
    public function gastoPorMaterial(int $businessId): array
    {
        return self::apontamentos($businessId, self::JANELA)
            ->join('comvis_orcamento_itens as i', fn ($j) => $j->on('i.id', '=', 'a.orcamento_item_id')->on('i.business_id', '=', 'a.business_id'))->whereNotNull('i.material_id')
            ->groupBy('i.material_id')->selectRaw('i.material_id, SUM(a.m2_produzido + COALESCE(a.m2_refugo, 0)) as m2')->pluck('m2', 'material_id')->map(fn ($v) => (float) $v)->all();
    }

    /** Impressões encerradas e não canceladas dos últimos `$dias` dias. */
    public static function apontamentos(int $businessId, int $dias): \Illuminate\Database\Query\Builder
    {
        return DB::table('comvis_apontamentos as a')->where('a.business_id', $businessId)->where('a.finalizado_em', '>=', now()->startOfDay()->subDays($dias))
            ->where(fn ($q) => $q->whereNull('a.observacoes')->orWhere('a.observacoes', 'not like', '[CANCELADO]%'));
    }
}
