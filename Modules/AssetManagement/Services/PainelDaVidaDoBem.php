<?php

declare(strict_types=1);

namespace Modules\AssetManagement\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** O que a tela Vida do bem mostra (US-ASSET-010 e 012). Só lê; Tier 0 pela empresa e pelas filiais recebidas. */
final class PainelDaVidaDoBem
{
    /**
     * @param  list<int>|null  $filiais  nulo = todas
     * @return list<array<string, mixed>>
     */
    public function lista(int $businessId, ?array $filiais, string $desde, bool $verValor): array
    {
        $bens = DB::table('assets as a')->leftJoin('business_locations as l', 'l.id', '=', 'a.location_id')->where('a.business_id', $businessId)
            ->when($filiais !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('a.location_id', $filiais)->orWhereNull('a.location_id')))
            ->orderBy('a.name')->get(['a.id', 'a.name', 'a.asset_code', 'a.serial_no', 'a.quantity', 'a.location_id', 'l.name as local']);
        $eventos = DB::table('asset_events')->where('business_id', $businessId)->whereNull('desfeito_em');
        $custo = (clone $eventos)->where('tipo', 'manutencao')->groupBy('asset_id')->selectRaw('asset_id, SUM(valor) as v')->pluck('v', 'asset_id');
        $vistos = (clone $eventos)->where('tipo', 'conferencia')->where('data', '>=', $desde)->orderBy('id')->get(['asset_id', 'data', 'para_local'])->keyBy('asset_id');
        $com = DB::table('asset_transactions as t')->join('users as u', 'u.id', '=', 't.receiver')->where('t.business_id', $businessId)->where('t.transaction_type', 'allocate')
            ->whereRaw("t.quantity > (SELECT COALESCE(SUM(r.quantity), 0) FROM asset_transactions r WHERE r.parent_id = t.id AND r.transaction_type = 'revoke')")
            ->get(['t.asset_id', 'u.first_name'])->groupBy('asset_id');
        $planos = $this->planos($businessId)->groupBy('asset_id');
        $locais = DB::table('business_locations')->where('business_id', $businessId)->pluck('name', 'id');

        return $bens->map(function (\stdClass $b) use ($custo, $vistos, $com, $planos, $locais, $verValor): array {
            $visto = $vistos[$b->id] ?? null;
            $doBem = $planos->get($b->id, collect());

            return [
                'id' => (int) $b->id, 'nome' => (string) $b->name, 'codigo' => (string) $b->asset_code, 'serie' => $b->serial_no, 'quantidade' => (float) $b->quantity,
                'local_id' => $b->location_id === null ? null : (int) $b->location_id, 'local' => $b->local, 'com' => $com->get($b->id, collect())->pluck('first_name')->unique()->implode(', '),
                'custo_manutencao' => $verValor ? (float) ($custo[$b->id] ?? 0) : null,
                'manutencao' => $doBem->contains('vencida', true) ? 'vencida' : ($doBem->contains('perto', true) ? 'perto' : null),
                'conferido_em' => $visto?->data, 'achado_em' => $visto !== null && (int) $visto->para_local !== (int) $b->location_id ? ($locais[$visto->para_local] ?? null) : null,
            ];
        })->values()->all();
    }

    /** @return array<string, mixed>|null */
    public function detalhe(int $businessId, int $assetId, bool $verValor): ?array
    {
        $b = DB::table('assets')->where('business_id', $businessId)->where('id', $assetId)->first();
        if ($b === null) {
            return null;
        }
        $residual = DepreciacaoGerencial::residualCentavos((string) $b->unit_price, (string) $b->quantity, $b->depreciation === null ? null : (string) $b->depreciation, $b->purchase_date, Carbon::today());
        $eventos = DB::table('asset_events as e')->leftJoin('users as u', 'u.id', '=', 'e.created_by')->leftJoin('business_locations as d', 'd.id', '=', 'e.de_local')
            ->leftJoin('business_locations as p', 'p.id', '=', 'e.para_local')->where('e.business_id', $businessId)->where('e.asset_id', $assetId)->orderByDesc('e.id')
            ->get(['e.*', 'u.first_name as por', 'd.name as de', 'p.name as para']);

        return [
            'id' => (int) $b->id, 'nome' => (string) $b->name, 'codigo' => (string) $b->asset_code, 'quantidade' => (float) $b->quantity, 'local_id' => $b->location_id === null ? null : (int) $b->location_id,
            'livre' => round((float) $b->quantity - app(VidaDoBem::class)->alocado($businessId, $assetId), 4),
            'residual' => $verValor && $residual !== null ? $residual / 100 : null,
            'custo_manutencao' => $verValor ? round((float) $eventos->where('tipo', 'manutencao')->sum('valor'), 2) : null,
            'planos' => $this->planos($businessId, $assetId)->values()->all(),
            'eventos' => $eventos->map(fn ($e) => [
                'id' => (int) $e->id, 'tipo' => (string) $e->tipo, 'data' => (string) $e->data, 'por' => (string) $e->por, 'quantidade' => $e->quantidade === null ? null : (float) $e->quantidade,
                'valor' => $verValor && $e->valor !== null ? (float) $e->valor : null,
                'resultado' => $verValor && $e->tipo === 'baixa' && $e->residual !== null ? round((float) $e->valor - (float) $e->residual, 2) : null,
                'motivo' => VidaDoBem::MOTIVOS[$e->motivo] ?? null, 'de' => $e->de, 'para' => $e->para, 'detalhe' => $e->detalhe, 'desfeito' => $e->desfeito_em !== null,
            ])->all(),
        ];
    }

    /** Planos em vigor; vencido hoje ou antes, e perto quando falta até um décimo do intervalo. @return Collection<int, array<string, mixed>> */
    private function planos(int $businessId, ?int $assetId = null): Collection
    {
        return DB::table('asset_maintenance_plans')->where('business_id', $businessId)->whereNull('encerrado_em')->when($assetId !== null, fn ($q) => $q->where('asset_id', $assetId))->orderBy('id')->get()
            ->map(function ($p): array {
                $falta = $p->medida === 'dias' ? (float) Carbon::today()->diffInDays(Carbon::parse($p->proxima_em), false) : (float) $p->proximo_uso - (float) $p->uso_atual;

                return ['id' => (int) $p->id, 'asset_id' => (int) $p->asset_id, 'nome' => (string) $p->nome, 'cada' => (int) $p->cada, 'medida' => (string) $p->medida, 'proxima_em' => $p->proxima_em,
                    'proximo_uso' => $p->proximo_uso === null ? null : (float) $p->proximo_uso, 'uso_atual' => $p->uso_atual === null ? null : (float) $p->uso_atual,
                    'vencida' => $falta <= 0, 'perto' => $falta > 0 && $falta <= $p->cada / 10];
            });
    }
}
