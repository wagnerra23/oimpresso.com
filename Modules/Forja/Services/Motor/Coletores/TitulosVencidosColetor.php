<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Coletores;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sinal do objetivo Caixa: títulos a receber vencidos, agrupados por cliente.
 *
 * Tier 0 (ADR 0093/0141): `business_id` vem do ciclo, nunca de fora, e entra em
 * TODA consulta — inclusive a de nomes em `contacts`. Lê `fin_titulos` direto
 * (query builder) porque roda em CLI, onde o escopo global não filtra.
 */
final class TitulosVencidosColetor
{
    /**
     * `atrasos` = dias de atraso de cada título (mesmas chaves de `titulos`), para quem precisa
     * tirar títulos do grupo e refazer a conta (ex.: a conferência das cobranças).
     *
     * @return list<array{chave: string, cliente_id: ?int, cliente: string, total: float, quantidade: int, maior_atraso_dias: int, titulos: array<int, float>, atrasos: array<int, int>}>
     */
    public function coletar(int $businessId, CarbonImmutable $hoje): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('fin_titulos')) {
            return [];
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $linhas = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial'])
            ->whereNull('deleted_at')
            ->where('valor_aberto', '>', 0)
            ->whereDate('vencimento', '<', $hoje->toDateString())
            ->orderBy('id')
            ->get(['id', 'cliente_id', 'cliente_descricao', 'valor_aberto', 'vencimento']);

        $nomes = [];
        $ids = $linhas->pluck('cliente_id')->filter()->unique()->values()->all();
        if ($ids !== [] && Schema::hasTable('contacts')) {
            $nomes = DB::table('contacts')
                ->where('business_id', $businessId)
                ->whereIn('id', $ids)
                ->pluck('name', 'id')
                ->all();
        }

        $grupos = [];
        foreach ($linhas as $l) {
            $clienteId = $l->cliente_id !== null ? (int) $l->cliente_id : null;
            $descricao = trim((string) ($l->cliente_descricao ?? ''));
            $chave = $clienteId !== null ? 'cliente:'.$clienteId : 'avulso:'.mb_strtolower($descricao !== '' ? $descricao : 'sem-nome');
            $nome = $clienteId !== null && isset($nomes[$clienteId]) ? (string) $nomes[$clienteId] : ($descricao !== '' ? $descricao : 'Cliente sem nome');
            $atraso = (int) CarbonImmutable::parse((string) $l->vencimento)->startOfDay()->diffInDays($hoje->startOfDay());

            $g = $grupos[$chave] ?? ['chave' => $chave, 'cliente_id' => $clienteId, 'cliente' => $nome, 'total' => 0.0, 'quantidade' => 0, 'maior_atraso_dias' => 0, 'titulos' => [], 'atrasos' => []];
            $g['total'] = round($g['total'] + (float) $l->valor_aberto, 2);
            $g['quantidade']++;
            $g['maior_atraso_dias'] = max($g['maior_atraso_dias'], $atraso);
            $g['titulos'][(int) $l->id] = round((float) $l->valor_aberto, 2);
            $g['atrasos'][(int) $l->id] = $atraso;
            $grupos[$chave] = $g;
        }

        ksort($grupos);

        return array_values($grupos);
    }

    /**
     * Quanto ainda está em aberto destes títulos hoje — base do resultado.
     *
     * @param  list<int>  $tituloIds
     */
    public function abertoHoje(int $businessId, array $tituloIds): float
    {
        if ($businessId <= 0 || $tituloIds === [] || ! Schema::hasTable('fin_titulos')) {
            return 0.0;
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $soma = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->whereIn('id', $tituloIds)
            ->whereIn('status', ['aberto', 'parcial'])
            ->whereNull('deleted_at')
            ->sum('valor_aberto');

        return round((float) $soma, 2);
    }
}
