<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Coletores;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\TituloBaixa;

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
     * Quanto entrou destes títulos desde o dia da proposta, pelas baixas: sem estorno e sem perda, e
     * no máximo o que cada um tinha em aberto. Título cancelado sai do aberto sem ninguém pagar, por
     * isso "saiu do aberto" não serve de recebimento. Null = instalação sem a tabela de baixas.
     *
     * @param  array<int|string, float|int|string>  $titulos  id => valor em aberto na proposta
     */
    public function recebidoDesde(int $businessId, array $titulos, CarbonImmutable $desde): ?float
    {
        $baixas = $this->baixasDesde($businessId, $titulos, $desde);

        return $baixas === null ? null : round(array_sum($baixas), 2);
    }

    /**
     * A mesma conta, por baixa: id da baixa => quanto dela conta. Guardada com o resultado para o relatório não somar o
     * mesmo pagamento em duas ações ({@see \Modules\Forja\Services\Motor\CasosComparaveis::semBaixaRepetida()}).
     *
     * @param  array<int|string, float|int|string>  $titulos  id => valor em aberto na proposta
     * @return array<int, float>|null
     */
    public function baixasDesde(int $businessId, array $titulos, CarbonImmutable $desde): ?array
    {
        if ($businessId <= 0 || ! Schema::hasTable('fin_titulo_baixas')) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo
        $q = DB::table('fin_titulo_baixas as b')
            ->where('b.business_id', $businessId)
            ->whereIn('b.titulo_id', array_map('intval', array_keys($titulos)))
            ->whereDate('b.data_baixa', '>=', $desde->toDateString());
        if (Schema::hasColumn('fin_titulo_baixas', 'estorno_de_id')) {
            $q->leftJoin('fin_titulo_baixas as e', static function (JoinClause $j): void {
                $j->on('e.estorno_de_id', '=', 'b.id')->on('e.business_id', '=', 'b.business_id');
            })->whereNull('b.estorno_de_id')->whereNull('e.id');
        }
        if (Schema::hasColumn('fin_titulo_baixas', 'meio_pagamento')) {
            TituloBaixa::semPerda($q, 'b.meio_pagamento');
        }

        return self::ateOAberto($q->orderBy('b.id')->get(['b.id', 'b.titulo_id', 'b.valor_baixa']), $titulos);
    }

    /**
     * Cada baixa vale até completar o que o título tinha em aberto na proposta.
     *
     * @param  iterable<object>  $baixas  com id, titulo_id e valor_baixa
     * @param  array<int|string, float|int|string>  $titulos
     * @return array<int, float>
     */
    public static function ateOAberto(iterable $baixas, array $titulos): array
    {
        $falta = array_map('floatval', $titulos);
        $conta = [];
        foreach ($baixas as $b) {
            $t = (int) $b->titulo_id;
            $vale = round(min($falta[$t] ?? 0.0, (float) $b->valor_baixa), 2);
            if ($vale > 0) {
                $falta[$t] -= $vale;
                $conta[(int) $b->id] = $vale;
            }
        }

        return $conta;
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
