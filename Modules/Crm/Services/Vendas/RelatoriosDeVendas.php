<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Números da venda (US-CRM-102 e US-CRM-113): metas, perdas, conversão, tempo por etapa, origem, previsão e
 * primeiro retorno. Tudo sai dos negócios gravados; `$donos` nulo = empresa inteira.
 */
final class RelatoriosDeVendas
{
    public function __construct(private readonly AjustesDeVendas $ajustes, private readonly FunilDaEmpresa $funil) {}

    /**
     * @param  list<int>|null  $donos
     * @return array<string, mixed>
     */
    public function periodo(int $businessId, Carbon $de, Carbon $ate, ?array $donos): array
    {
        $de = $de->copy()->startOfDay();
        $ate = $ate->copy()->endOfDay();
        $q = fn (): Builder => DB::table('crm_deals as d')->where('d.business_id', $businessId)->whereNull('d.deleted_at')->when($donos !== null, fn ($x) => $x->whereIn('d.owner_user_id', $donos ?: [0]));
        // Negócio fechado antes desta função não tem `fechado_em`: vale a última mudança dele.
        $fechado = fn (string $etapa) => $q()->where('d.stage', $etapa)->whereBetween(DB::raw('COALESCE(d.fechado_em, d.updated_at)'), [$de, $ate]);
        $quando = 'COALESCE(d.fechado_em, d.updated_at)';
        $noPeriodo = fn (Builder $x) => $x->whereBetween('d.created_at', [$de, $ate])->orWhere(fn (Builder $w) => $w->where('d.stage', 'ganho')->whereBetween(DB::raw($quando), [$de, $ate]));
        $contas = "SUM(d.created_at BETWEEN ? AND ?) as n, SUM(d.stage = 'ganho' AND {$quando} BETWEEN ? AND ?) as g, SUM(CASE WHEN d.stage = 'ganho' AND {$quando} BETWEEN ? AND ? THEN d.valor_estimado ELSE 0 END) as v";
        $datas = [$de, $ate, $de, $ate, $de, $ate];
        $dono = "TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')))";

        $ganhos = $fechado('ganho')->selectRaw('COUNT(*) as n, COALESCE(SUM(d.valor_estimado), 0) as v')->first();
        $perdidos = $fechado('perdido')->selectRaw('COUNT(*) as n, COALESCE(SUM(d.valor_estimado), 0) as v')->first();
        $fechados = (int) $ganhos->n + (int) $perdidos->n;

        return [
            'criados' => $q()->whereBetween('d.created_at', [$de, $ate])->count(),
            'ganhos' => ['quantos' => (int) $ganhos->n, 'valor' => round((float) $ganhos->v, 2)], 'perdidos' => ['quantos' => (int) $perdidos->n, 'valor' => round((float) $perdidos->v, 2)],
            'conversao_pct' => $fechados > 0 ? round((int) $ganhos->n * 100 / $fechados, 1) : null,
            'motivos' => $fechado('perdido')->groupBy('d.motivo_perda')->selectRaw('d.motivo_perda as m, COUNT(*) as n, SUM(d.valor_estimado) as v')->orderByDesc('n')->get()->map(fn ($l) => ['motivo' => NegocioService::MOTIVOS[$l->m] ?? 'Sem motivo gravado', 'quantos' => (int) $l->n, 'valor' => round((float) $l->v, 2)])->all(),
            'motivos_por_vendedor' => $fechado('perdido')->leftJoin('users as u', 'u.id', '=', 'd.owner_user_id')->groupBy('d.owner_user_id', 'u.first_name', 'u.last_name', 'd.motivo_perda')->selectRaw("{$dono} as quem, d.motivo_perda as m, COUNT(*) as n")->orderByDesc('n')->get()
                ->map(fn ($l) => ['quem' => $l->quem, 'motivo' => NegocioService::MOTIVOS[$l->m] ?? 'Sem motivo gravado', 'quantos' => (int) $l->n])->all(),
            'perdidos_por_etapa' => $this->perdidosPorEtapa($businessId, $fechado('perdido')->get(['d.funil_id', 'd.metadata'])->all()),
            // Entrou conta pelo dia em que chegou; ganho, pelo dia em que fechou, como no resumo de cima.
            'origens' => $q()->where($noPeriodo)->groupBy(DB::raw("COALESCE(NULLIF(d.utm_source, ''), d.origem)"), DB::raw("COALESCE(d.utm_campaign, '')"))
                ->selectRaw("COALESCE(NULLIF(d.utm_source, ''), d.origem) as o, COALESCE(d.utm_campaign, '') as c, {$contas}", $datas)->orderByDesc('v')->orderByDesc('n')->get()
                ->map(fn ($l) => ['origem' => ['manual' => 'Cadastro da equipe', 'formulario' => 'Site', 'whatsapp' => 'WhatsApp', 'planilha' => 'Planilha', 'indicacao' => 'Indicação'][$l->o] ?? $l->o, 'campanha' => $l->c, 'quantos' => (int) $l->n, 'ganhos' => (int) $l->g, 'valor' => round((float) $l->v, 2)])->all(),
            'indicacoes' => $q()->join('contacts as i', fn ($j) => $j->on('i.id', '=', 'd.indicado_por_id')->where('i.business_id', $businessId))->where($noPeriodo)->groupBy('i.id', 'i.name')
                ->selectRaw("i.name as quem, {$contas}", $datas)->orderByDesc('n')->get()->map(fn ($l) => ['quem' => $l->quem, 'quantos' => (int) $l->n, 'ganhos' => (int) $l->g, 'valor' => round((float) $l->v, 2)])->all(),
            'etapas' => $this->etapas($businessId, $q()->where(fn ($x) => $x->whereBetween('d.created_at', [$de, $ate])->orWhereBetween('d.fechado_em', [$de, $ate]))->get(['d.id', 'd.funil_id', 'd.stage', 'd.metadata', 'd.created_at', 'd.fechado_em'])->all()),
            'primeiro_retorno' => $q()->leftJoin('users as u', 'u.id', '=', 'd.owner_user_id')->whereBetween('d.created_at', [$de, $ate])->groupBy('d.owner_user_id', 'u.first_name', 'u.last_name')
                ->selectRaw("{$dono} as quem, AVG(TIMESTAMPDIFF(MINUTE, d.created_at, d.primeiro_retorno_em)) as media, SUM(d.primeiro_retorno_em IS NULL AND d.stage NOT IN ('ganho', 'perdido')) as esperando, COUNT(*) as n")->get()
                ->map(fn ($l) => ['quem' => $l->quem, 'media_minutos' => $l->media !== null ? (int) round((float) $l->media) : null, 'esperando' => (int) $l->esperando, 'quantos' => (int) $l->n])->all(),
        ];
    }

    /**
     * Meta, ganho e previsão de cada vendedor no mês, com a soma por equipe.
     *
     * @return array{mes: string, pessoas: list<array<string, mixed>>, equipes: list<array<string, mixed>>}
     */
    public function metas(int $businessId, Carbon $mes, ?array $donos): array
    {
        $de = $mes->copy()->startOfMonth();
        $ate = $mes->copy()->endOfMonth();
        $chave = $mes->format('Y-m');
        $metas = (array) ($this->ajustes->ler($businessId, 'metas')['meses'][$chave] ?? []);
        $comissao = (float) $this->ajustes->ler($businessId, 'comissao')['pct'];
        $chances = [];
        foreach ($this->funil->funis($businessId) as $f) {
            foreach ($f['etapas'] as $e) {
                $chances[($f['id'] ?? 0).':'.$e['id']] = $e['terminal'] ? 0.0 : $e['probabilidade'];
            }
        }
        $linhas = DB::table('crm_deals')->where('business_id', $businessId)->whereNull('deleted_at')->when($donos !== null, fn ($q) => $q->whereIn('owner_user_id', $donos ?: [0]))
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('stage', 'ganho')->whereBetween(DB::raw('COALESCE(fechado_em, updated_at)'), [$de, $ate]))->orWhere(fn ($w) => $w->whereNotIn('stage', ['ganho', 'perdido'])->whereNotNull('data_fechamento_prevista')->whereDate('data_fechamento_prevista', '<=', $ate)))
            ->groupBy('owner_user_id', 'funil_id', 'stage')->selectRaw('owner_user_id as u, COALESCE(funil_id, 0) as f, stage as s, SUM(valor_estimado) as v')->get();
        $por = [];
        foreach ($linhas as $l) {
            $por[(int) $l->u] ??= ['ganho' => 0.0, 'previsto' => 0.0];
            if ($l->s === 'ganho') {
                $por[(int) $l->u]['ganho'] += (float) $l->v;
            } else {
                $por[(int) $l->u]['previsto'] += (float) $l->v * ($chances[$l->f.':'.$l->s] ?? 0);
            }
        }
        $ids = array_unique([...array_keys($por), ...array_map('intval', array_keys($metas))]);
        $ids = $donos === null ? $ids : array_values(array_intersect($ids, $donos));
        $nomes = DB::table('users')->where('business_id', $businessId)->whereIn('id', $ids ?: [0])->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)]);
        $pessoas = [];
        foreach ($ids as $id) {
            $meta = round((float) ($metas[$id] ?? 0), 2);
            $g = round($por[$id]['ganho'] ?? 0, 2);
            $pessoas[] = ['user_id' => $id, 'nome' => $nomes[$id] ?? 'Sem nome', 'meta' => $meta, 'ganho' => $g, 'falta' => round(max(0, $meta - $g), 2), 'previsto' => round($g + ($por[$id]['previsto'] ?? 0), 2), 'pct' => $meta > 0 ? round($g * 100 / $meta, 1) : null, 'comissao' => round($g * $comissao / 100, 2)];
        }
        usort($pessoas, fn ($a, $b) => $b['ganho'] <=> $a['ganho']);
        $equipes = array_map(function ($e) use ($pessoas) {
            $m = array_filter($pessoas, fn ($p) => in_array($p['user_id'], [...$e['membros'], $e['gerente_id']], true));
            $soma = fn (string $c) => round(array_sum(array_column($m, $c)), 2);

            return ['nome' => $e['nome'], 'meta' => $soma('meta'), 'ganho' => $soma('ganho'), 'previsto' => $soma('previsto')];
        }, $donos === null ? $this->ajustes->ler($businessId, 'equipes')['equipes'] : []);

        return ['mes' => $chave, 'pessoas' => $pessoas, 'equipes' => array_values($equipes)];
    }

    /** Chance de fechar pelo que já aconteceu nesta empresa: dos que passaram pela etapa e fecharam, quantos ganhou. Menos de 20 casos não diz nada. */
    public function chancePeloHistorico(int $businessId, ?int $funilId, string $etapa): ?array
    {
        $n = $g = 0;
        foreach (DB::table('crm_deals')->where('business_id', $businessId)->whereNull('deleted_at')->when($funilId === null, fn ($q) => $q->whereNull('funil_id'), fn ($q) => $q->where('funil_id', $funilId))->whereIn('stage', ['ganho', 'perdido'])->orderByDesc('id')->limit(2000)->get(['stage', 'metadata']) as $d) {
            if (in_array($etapa, array_column((array) (json_decode((string) $d->metadata, true)['transitions'] ?? []), 'from'), true)) {
                $n++;
                $g += $d->stage === 'ganho' ? 1 : 0;
            }
        }

        return $n < 20 ? null : ['casos' => $n, 'chance_pct' => (int) round($g * 100 / $n)];
    }

    /** @return list<array{etapa: string, passaram: int, seguiram_pct: float|null, media_dias: float|null}> */
    private function etapas(int $businessId, array $deals): array
    {
        $ordem = $dias = $passou = $seguiu = $rotulo = [];
        foreach ($this->funil->funis($businessId) as $f) {
            foreach ($f['etapas'] as $n => $e) {
                if (! $e['terminal']) {
                    $k = ($f['id'] ?? 0).':'.$e['id'];
                    $rotulo[$k] = ($f['id'] === null ? '' : $f['nome'].': ').$e['rotulo'];
                    $ordem[$k] = $n;
                }
            }
        }
        foreach ($deals as $d) {
            $f = (int) ($d->funil_id ?? 0);
            $entrou = Carbon::parse($d->created_at);
            foreach ((array) (json_decode((string) $d->metadata, true)['transitions'] ?? []) as $t) {
                $k = $f.':'.($t['from'] ?? '');
                $sai = ! empty($t['at']) ? Carbon::parse($t['at']) : null;
                if (isset($ordem[$k]) && $sai !== null) {
                    $dias[$k][] = $entrou->diffInHours($sai, true) / 24;
                    $passou[$k][$d->id] = true;
                    $para = $f.':'.($t['to'] ?? '');
                    if (($t['to'] ?? '') === 'ganho' || ($ordem[$para] ?? -1) > $ordem[$k]) {
                        $seguiu[$k][$d->id] = true;
                    }
                }
                $entrou = $sai ?? $entrou;
            }
            if (isset($ordem[$f.':'.$d->stage])) {
                $passou[$f.':'.$d->stage][$d->id] = true;
            }
        }

        return array_values(array_map(fn ($k) => ['etapa' => $rotulo[$k], 'passaram' => count($passou[$k] ?? []), 'seguiram_pct' => ! empty($passou[$k]) ? round(count($seguiu[$k] ?? []) * 100 / count($passou[$k]), 1) : null,
            'media_dias' => ! empty($dias[$k]) ? round(array_sum($dias[$k]) / count($dias[$k]), 1) : null], array_filter(array_keys($rotulo), fn ($k) => ! empty($passou[$k]) || str_starts_with($k, '0:'))));
    }

    /** @return list<array{etapa: string, quantos: int}> em que etapa o negócio estava quando foi perdido */
    private function perdidosPorEtapa(int $businessId, array $deals): array
    {
        $n = [];
        foreach ($deals as $d) {
            $t = collect((array) (json_decode((string) $d->metadata, true)['transitions'] ?? []))->where('to', 'perdido')->last();
            $e = $this->funil->etapa($businessId, $d->funil_id !== null ? (int) $d->funil_id : null, (string) ($t['from'] ?? ''));
            $r = $e['rotulo'] ?? 'Sem registro';
            $n[$r] = ($n[$r] ?? 0) + 1;
        }
        arsort($n);

        return array_map(fn ($r, $q) => ['etapa' => (string) $r, 'quantos' => $q], array_keys($n), $n);
    }
}
