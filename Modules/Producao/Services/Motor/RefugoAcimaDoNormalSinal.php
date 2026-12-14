<?php

declare(strict_types=1);

namespace Modules\Producao\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sinal `refugo_acima_do_normal`: OS por item (`pcp_ordens`) que refugou bem mais que o normal
 * da empresa.
 *
 * Fonte: `pcp_refugos` (UC-FLX-16, RefugoService), uma linha por apontamento de refugo, com a
 * quantidade de peças e o motivo copiado do cadastro do posto.
 *  - Entra a OS com refugo apontado nos últimos `dias` (padrão 7).
 *  - Taxa da OS = todo o refugo da OS ÷ quantidade da OS.
 *  - Normal da empresa = refugo dos últimos `base_dias` (padrão 90) ÷ quantidade das OS criadas
 *    nesse período. Sem OS no período, o normal é zero.
 *  - "Acima do normal" = taxa ≥ o maior entre `limite_percent` (padrão 10%) e `fator` (padrão 2)
 *    × o normal: o piso evita avisar refugo pequeno numa empresa que quase não refuga.
 *
 * Custo = o material reposto para as peças refugadas: as baixas de `pcp_consumos` que o
 * RefugoService grava com chave `refugo:` na mesma OS (já entram no custo real da OS).
 * Só leitura, `business_id` em toda consulta.
 */
final class RefugoAcimaDoNormalSinal implements SinaisDoModulo
{
    public const SINAL = 'refugo_acima_do_normal';

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('pcp_refugos') || ! Schema::hasTable('pcp_ordens')) {
            return [];
        }
        $dias = max(1, (int) ($parametros['dias'] ?? 7));
        $baseDias = max($dias, (int) ($parametros['base_dias'] ?? 90));
        $limite = max(0.0, (float) ($parametros['limite_percent'] ?? 10)) / 100;
        $fator = max(1.0, (float) ($parametros['fator'] ?? 2));
        $amanha = $hoje->startOfDay()->addDay()->toDateTimeString();

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (CLI, sem sessão)
        $recentes = DB::table('pcp_refugos')
            ->where('business_id', $businessId)
            ->where('momento', '>=', $hoje->startOfDay()->subDays($dias)->toDateTimeString())
            ->where('momento', '<', $amanha)
            ->distinct()
            ->pluck('ordem_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        if ($recentes === []) {
            return [];
        }

        $normal = $this->normal($businessId, $hoje->startOfDay()->subDays($baseDias)->toDateTimeString(), $amanha);
        $corte = max($limite, $fator * $normal);

        $ordens = DB::table('pcp_ordens as o')
            ->leftJoin('products as p', fn ($j) => $j->on('p.id', '=', 'o.product_id')->where('p.business_id', '=', $businessId))
            ->where('o.business_id', $businessId)
            ->whereIn('o.id', $recentes)
            ->where('o.quantidade', '>', 0)
            ->get(['o.id', 'o.quantidade', 'p.name as produto'])
            ->keyBy('id');
        $refugos = DB::table('pcp_refugos')
            ->where('business_id', $businessId)
            ->whereIn('ordem_id', $ordens->keys()->all())
            ->orderBy('id')
            ->get(['ordem_id', 'motivo', 'quantidade', 'momento'])
            ->groupBy('ordem_id');
        $custos = $this->custosDoRefugo($businessId, $ordens->keys()->map(static fn ($id): int => (int) $id)->all());

        $saida = [];
        foreach ($ordens as $id => $o) {
            $linhas = $refugos->get($id, collect());
            $refugado = round((float) $linhas->sum(static fn ($l): float => (float) $l->quantidade), 4);
            $taxa = $refugado / (float) $o->quantidade;
            if ($taxa < $corte || $refugado <= 0) {
                continue;
            }
            $porMotivo = [];
            foreach ($linhas as $l) {
                $porMotivo[(string) $l->motivo] = ($porMotivo[(string) $l->motivo] ?? 0.0) + (float) $l->quantidade;
            }
            uksort($porMotivo, static fn (string $a, string $b): int => [$porMotivo[$b], $a] <=> [$porMotivo[$a], $b]);

            $saida['ordem:'.(int) $id] = [
                'referencia' => 'ordem:'.(int) $id,
                'dados'      => [
                    'ordem_id'          => (int) $id,
                    'numero'            => 'OP '.(int) $id,
                    'produto'           => $o->produto !== null ? (string) $o->produto : null,
                    'quantidade'        => round((float) $o->quantidade, 4),
                    'refugado'          => $refugado,
                    'taxa_percent'      => round(100 * $taxa, 1),
                    'normal_percent'    => round(100 * $normal, 1),
                    'corte_percent'     => round(100 * $corte, 1),
                    'motivo_principal'  => array_key_first($porMotivo),
                    'custo_refugo'      => $custos[(int) $id] ?? 0.0,
                    'ultimo_refugo_em'  => substr((string) $linhas->max('momento'), 0, 10),
                ],
            ];
        }
        ksort($saida, SORT_STRING);

        return array_values($saida);
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        $ordemId = str_starts_with($referencia, 'ordem:') ? (int) substr($referencia, 6) : 0;
        if ($businessId <= 0 || $ordemId <= 0 || ! Schema::hasTable('pcp_refugos') || ! Schema::hasTable('pcp_ordens')) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $ordem = DB::table('pcp_ordens')->where('business_id', $businessId)->where('id', $ordemId)->first(['id', 'quantidade', 'pronta_em']);
        if ($ordem === null) {
            return null;
        }
        $r = DB::table('pcp_refugos')
            ->where('business_id', $businessId)
            ->where('ordem_id', $ordemId)
            ->selectRaw('COALESCE(SUM(quantidade), 0) as total, MAX(momento) as ultimo')
            ->first();

        return [
            'refugado'         => round((float) ($r->total ?? 0), 4),
            'quantidade'       => round((float) $ordem->quantidade, 4),
            'ultimo_refugo_em' => isset($r->ultimo) ? substr((string) $r->ultimo, 0, 10) : null,
            'pronta'           => $ordem->pronta_em !== null,
        ];
    }

    /** Refugo do período ÷ quantidade das OS criadas no período (0 sem OS). */
    private function normal(int $businessId, string $desde, string $ate): float
    {
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $quantidade = (float) DB::table('pcp_ordens')
            ->where('business_id', $businessId)
            ->where('created_at', '>=', $desde)
            ->where('created_at', '<', $ate)
            ->sum('quantidade');
        if ($quantidade <= 0) {
            return 0.0;
        }
        $refugo = (float) DB::table('pcp_refugos')
            ->where('business_id', $businessId)
            ->where('momento', '>=', $desde)
            ->where('momento', '<', $ate)
            ->sum('quantidade');

        return $refugo / $quantidade;
    }

    /**
     * Material reposto pelo refugo, por OS: `pcp_consumos` com chave `refugo:` (RefugoService).
     *
     * @param  list<int>  $ordens
     * @return array<int, float>
     */
    private function custosDoRefugo(int $businessId, array $ordens): array
    {
        if ($ordens === [] || ! Schema::hasTable('pcp_consumos')) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito

        return DB::table('pcp_consumos')
            ->where('business_id', $businessId)
            ->whereIn('ordem_id', $ordens)
            ->where('chave', 'like', 'refugo:%')
            ->groupBy('ordem_id')
            ->selectRaw('ordem_id, SUM(custo) as custo')
            ->pluck('custo', 'ordem_id')
            ->mapWithKeys(static fn ($custo, $id): array => [(int) $id => round((float) $custo, 2)])
            ->all();
    }
}
