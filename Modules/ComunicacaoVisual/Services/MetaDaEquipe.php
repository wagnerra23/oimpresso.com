<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Meta da equipe de venda e comissão do supervisor (US-COMVIS-051).
 *
 *  vendido    valor das OS entregues no mês pelos vendedores da equipe (o supervisor conta se estiver nela)
 *  comissão   vendido × percentual; bateu a meta, vale o percentual com meta no lugar do outro
 *
 * Só mostra a conta; pagar é com o financeiro, e a comissão do vendedor segue a de hoje.
 * Tier 0 (ADR 0093): equipe, supervisor e vendedores são do `$businessId`.
 */
final class MetaDaEquipe
{
    /** @param array<string, mixed> $d */
    public function guardar(int $businessId, ?int $id, array $d): int
    {
        $pessoas = array_values(array_unique(array_map('intval', $d['vendedores'])));
        $todas = array_unique([...$pessoas, (int) $d['supervisor_id']]);
        if (User::query()->where('business_id', $businessId)->whereIn('id', $todas)->count() !== count($todas)) {
            throw (new ModelNotFoundException)->setModel(User::class, array_values($todas));
        }
        $linha = ['nome' => $d['nome'], 'supervisor_id' => $d['supervisor_id'], 'vendedores_json' => json_encode($pessoas), 'meta_mes' => $d['meta_mes'], 'pct_supervisor' => $d['pct_supervisor'],
            'pct_com_meta' => $d['pct_com_meta'] ?? null, 'ativo' => $d['ativo'] ?? true, 'updated_at' => now()];
        if ($id === null) {
            return (int) DB::table('comvis_equipes_venda')->insertGetId($linha + ['business_id' => $businessId, 'created_at' => now()]);
        }
        DB::table('comvis_equipes_venda')->where('business_id', $businessId)->where('id', $id)->exists() || throw (new ModelNotFoundException)->setModel(User::class, [$id]);
        DB::table('comvis_equipes_venda')->where('business_id', $businessId)->where('id', $id)->update($linha);

        return $id;
    }

    /** @return list<array<string, mixed>> */
    public function doMes(int $businessId, Carbon $mes): array
    {
        $nomes = DB::table('users')->where('business_id', $businessId)->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)]);
        $vendido = DB::table('comvis_os')->where('business_id', $businessId)->whereNull('deleted_at')->where('status_etapa', 'concluida')->whereNotNull('vendedor_id')
            ->whereBetween('data_conclusao', [$mes->copy()->startOfMonth()->toDateString(), $mes->copy()->endOfMonth()->toDateString()])
            ->groupBy('vendedor_id')->selectRaw('vendedor_id, SUM(valor_total) as v')->pluck('v', 'vendedor_id')->map(fn ($v) => (int) round((float) $v * 100));

        return DB::table('comvis_equipes_venda')->where('business_id', $businessId)->where('ativo', true)->orderBy('nome')->get()->map(function ($e) use ($nomes, $vendido) {
            $ids = array_map('intval', json_decode((string) $e->vendedores_json, true) ?: []);
            $cent = (int) array_sum(array_map(fn (int $id) => $vendido[$id] ?? 0, $ids));
            $meta = (int) round((float) $e->meta_mes * 100);
            $bateu = $meta > 0 && $cent >= $meta;
            $pct = $bateu && $e->pct_com_meta !== null ? (float) $e->pct_com_meta : (float) $e->pct_supervisor;

            return ['id' => (int) $e->id, 'nome' => (string) $e->nome, 'supervisor_id' => (int) $e->supervisor_id, 'supervisor' => $nomes[(int) $e->supervisor_id] ?? null, 'vendedores' => $ids,
                'pessoas' => array_map(fn (int $id) => ['nome' => $nomes[$id] ?? 'Fora da empresa', 'vendido' => ($vendido[$id] ?? 0) / 100], $ids),
                'vendido' => $cent / 100, 'meta' => $meta / 100, 'atingido_pct' => $meta > 0 ? round($cent / $meta * 100, 1) : null, 'bateu' => $bateu, 'pct' => $pct,
                'pct_supervisor' => (float) $e->pct_supervisor, 'pct_com_meta' => $e->pct_com_meta === null ? null : (float) $e->pct_com_meta, 'comissao' => round($cent * $pct / 10000, 2, PHP_ROUND_HALF_UP)];
        })->values()->all();
    }
}
