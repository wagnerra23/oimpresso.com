<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\Recursos\ContasDaLoja;

/**
 * Lembretes da régua de cobrança (US-FIN-071 · UC-FLX-29), mais recentes primeiro, e o estado
 * da régua. Lido pela aba "A receber" da Visão unificada (e pela Contas a Receber até o redirect).
 * O título é lido no MESMO business (Tier 0): o join filtra os dois lados.
 */
class LembretesCobrancaService
{
    /**
     * @return array{regua: array{ativo: bool, dias: list<int>, dias_antes: list<int>}, itens: list<array<string, mixed>>}
     */
    public function doBusiness(int $businessId, ?\App\User $quem = null): array
    {
        $regua = app(ReguaCobrancaConfig::class)->de($businessId);
        if (! Schema::hasTable('fin_titulo_lembretes')) {
            return ['regua' => $regua, 'itens' => []];
        }

        $temFase = Schema::hasColumn('fin_titulo_lembretes', 'fase');
        $itens = DB::table('fin_titulo_lembretes as l')
            ->join('fin_titulos as t', function ($j) use ($businessId) {
                $j->on('t.id', '=', 'l.titulo_id')->where('t.business_id', '=', $businessId);
            })
            ->where('l.business_id', $businessId)
            ->when(app(ContasDaLoja::class)->restricao($businessId, $quem, 't'), fn ($q, string $so) => $q->whereRaw("({$so})")) // US-FIN-102
            ->orderByDesc('l.created_at')
            ->orderByDesc('l.id')
            ->limit(100)
            ->get(['l.id', 'l.titulo_id', 't.numero', 't.cliente_descricao', 't.vencimento', 'l.etapa_dias',
                'l.canal', 'l.status', 'l.motivo', 'l.tarefa_id', 'l.enviado_em', 'l.created_at',
                $temFase ? 'l.fase' : DB::raw("'apos' as fase")])
            ->map(fn ($l) => [
                'id' => (int) $l->id,
                'titulo_id' => (int) $l->titulo_id,
                'numero' => $l->numero,
                'cliente' => $l->cliente_descricao,
                'vencimento' => $l->vencimento ? substr((string) $l->vencimento, 0, 10) : null,
                'etapa_dias' => (int) $l->etapa_dias,
                'fase' => $l->fase, // 'antes' (aviso de vencimento, US-FIN-033) | 'apos'
                'canal' => $l->canal,
                'status' => $l->status,
                'motivo' => $l->motivo,
                'tarefa' => $l->tarefa_id !== null,
                'quando' => (string) ($l->enviado_em ?? $l->created_at),
            ])
            ->all();

        return ['regua' => $regua, 'itens' => $itens];
    }
}
