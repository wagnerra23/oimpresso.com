<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\GarantiaDaOs;

/**
 * Garantia separada de cada parte: LED, fonte, adesivo, estrutura e mão de obra (US-COMVIS-069).
 *
 * O prazo vem das regras "garantia_parte" e é fixado no dia da entrega: mudar a regra depois não muda o que já foi
 * prometido. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class GarantiaPorParte
{
    public function __construct(private readonly RecursosDaGrafica $recursos) {}

    /** Grava o prazo de cada parte; não mexe no que a OS já tem. */
    public function fixar(int $businessId, int $osId): void
    {
        if (! $this->recursos->ligado($businessId, 'manutencao') || GarantiaDaOs::query()->where('comvis_garantias.business_id', $businessId)->where('os_id', $osId)->exists()) {
            return;
        }
        $entrega = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->value('data_conclusao');
        if ($entrega === null) {
            return;
        }
        foreach (DB::table('comvis_regras_preco')->where('business_id', $businessId)->where('tipo', 'garantia_parte')->where('ativo', true)->orderBy('id')->get(['nome', 'valor']) as $r) {
            GarantiaDaOs::create(['business_id' => $businessId, 'os_id' => $osId, 'parte' => mb_substr((string) $r->nome, 0, 30), 'vale_ate' => Carbon::parse($entrega)->addMonthsNoOverflow((int) $r->valor)->toDateString()]);
        }
    }

    /** @return list<array{parte: string, vale_ate: string, vencida: bool}> */
    public function daOs(int $businessId, int $osId): array
    {
        $this->fixar($businessId, $osId);

        return GarantiaDaOs::query()->where('comvis_garantias.business_id', $businessId)->where('os_id', $osId)->orderBy('id')->get()
            ->map(fn (GarantiaDaOs $g) => ['parte' => $g->parte, 'vale_ate' => $g->vale_ate->toDateString(), 'vencida' => $g->vale_ate->lt(Carbon::today())])->all();
    }

    public function vale(int $businessId, int $osId, string $parte): bool
    {
        return collect($this->daOs($businessId, $osId))->contains(fn ($g) => $g['parte'] === $parte && ! $g['vencida']);
    }
}
