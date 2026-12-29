<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Scopes\NotasDaLoja;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Os números do mês da gráfica (US-COMVIS-040). Só lê, do que já foi apontado e entregue:
 *
 *  pontualidade   OS entregues no mês até o dia prometido ÷ OS entregues com prazo. Adiada pelo cliente não conta
 *                 (instalação remarcada ou visita perdida por causa dele); a espera do cliente já empurrou o prazo.
 *  refugo         m² perdido por motivo e por máquina, e o percentual sobre o impresso. O metro de bobina perdido
 *                 (US-COMVIS-086) entra no motivo, menos na OS que já anotou perda no apontamento: seria a mesma lona
 *  produtividade  m² impresso por hora apontada, por máquina. Apontamento de menos de um minuto (começou e terminou no
 *                 mesmo clique) fica fora só desta conta, e `curtos` diz quantos foram
 *  lotes          peças impressas com mais de um lote de bobina, que podem sair com cor diferente
 *
 * Por pessoa só com `$porPessoa` (permissão `producao.desempenho.ver`, decisão D-PERM de 2026-10-15): sem ela, nada de
 * operador chega à tela. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class NumerosDaProducao
{
    /** Por que se perde material; a mesma lista na ficha da OS. */
    public const MOTIVOS = ['Cor errada', 'Medida errada', 'Arte errada', 'Defeito do material', 'Problema da máquina', 'Acabamento', 'Outro'];

    /** Em segundos: abaixo disso o apontamento não mede o tempo da impressão. */
    private const CURTO = 60;

    /** @return array<string, mixed> */
    public function doMes(int $businessId, Carbon $mes, bool $porPessoa): array
    {
        [$de, $ate] = [$mes->copy()->startOfMonth(), $mes->copy()->endOfMonth()];
        $ap = fn () => DB::table('comvis_apontamentos as a')->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'a.os_id', $businessId))->where('a.business_id', $businessId)->whereBetween('a.finalizado_em', [$de, $ate])
            ->where(fn ($q) => $q->whereNull('a.observacoes')->orWhere('a.observacoes', 'not like', '[CANCELADO]%'));
        $agrupar = fn ($q, string $campo) => $q->groupBy('nome')->orderByDesc('m2')->get([DB::raw("{$campo} as nome"), DB::raw('SUM(a.m2_produzido) as m2'), DB::raw('SUM(a.m2_refugo) as refugo'), DB::raw('SUM(CASE WHEN a.duracao_segundos >= '.self::CURTO.' THEN a.duracao_segundos ELSE 0 END) as seg'),
                DB::raw('SUM(CASE WHEN a.duracao_segundos >= '.self::CURTO.' THEN a.m2_produzido ELSE 0 END) as m2_medido'), DB::raw('SUM(COALESCE(a.duracao_segundos, 0) < '.self::CURTO.') as curtos')])
            ->map(fn ($l) => ['nome' => (string) $l->nome, 'm2' => round((float) $l->m2, 3), 'refugo_m2' => round((float) $l->refugo, 3),
                'm2_por_hora' => (int) $l->seg >= 300 ? // menos de cinco minutos não mede ritmo: daria milhares de m² por hora
                    round((float) $l->m2_medido / ((int) $l->seg / 3600), 2) : null,
                'curtos' => (int) $l->curtos,
                'refugo_pct' => self::pct((float) $l->refugo, (float) $l->m2 + (float) $l->refugo)])->all();

        return [
            'mes' => $de->format('Y-m'),
            'pontualidade' => $this->pontualidade($businessId, $de, $ate),
            'maquinas' => $agrupar($ap(), "COALESCE(NULLIF(a.maquina, ''), 'Sem máquina')"),
            'motivos' => $ap()->where('a.m2_refugo', '>', 0)->groupBy('nome')->orderByDesc('refugo')->get([DB::raw("COALESCE(a.refugo_motivo, 'Sem motivo') as nome"), DB::raw('SUM(a.m2_refugo) as refugo')])
                ->concat($this->perdidoNaBobina($businessId, $de, $ate))->groupBy('nome')
                ->map(fn ($g, $nome) => ['nome' => (string) $nome, 'refugo_m2' => round((float) $g->sum(fn ($l) => (float) $l->refugo), 3)])->sortByDesc('refugo_m2')->values()->all(),
            'pessoas' => ! $porPessoa ? null : $agrupar($ap()->join('users as u', fn ($j) => $j->on('u.id', '=', 'a.operador_id')->where('u.business_id', $businessId)), "TRIM(CONCAT(u.first_name, ' ', COALESCE(u.last_name, '')))"),
            'lotes_misturados' => $ap()->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'a.os_id')->on('o.business_id', '=', 'a.business_id'))->whereNotNull('a.lote')
                ->groupBy('o.id', 'o.numero', 'a.orcamento_item_id')->havingRaw('COUNT(DISTINCT a.lote) > 1')->orderBy('o.id')
                ->get(['o.id', 'o.numero', DB::raw("GROUP_CONCAT(DISTINCT a.lote ORDER BY a.lote SEPARATOR ', ') as lotes")])
                ->map(fn ($l) => ['os_id' => (int) $l->id, 'numero' => (string) $l->numero, 'lotes' => (string) $l->lotes])->all(),
        ];
    }

    /** @return \Illuminate\Support\Collection<int, \stdClass> nome do motivo e m² perdido */
    private function perdidoNaBobina(int $businessId, Carbon $de, Carbon $ate): \Illuminate\Support\Collection
    {
        return MetroDaBobina::valendo($businessId)->tap(fn ($q) => NotasDaLoja::limitarPelaOs($q, 'x.os_id', $businessId))->whereBetween('u.created_at', [$de, $ate])->where('x.m2_perdido', '>', 0)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('comvis_apontamentos as a')->whereColumn('a.os_id', 'x.os_id')->where('a.business_id', $businessId)->where('a.m2_refugo', '>', 0))
            ->groupBy('u.refugo_motivo')->get([DB::raw("COALESCE(u.refugo_motivo, 'Sem motivo') as nome"), DB::raw('SUM(x.m2_perdido) as refugo')]);
    }

    /** @return array{no_prazo: int, atrasadas: int, fora_da_conta: int, pct: float|null} */
    private function pontualidade(int $businessId, Carbon $de, Carbon $ate): array
    {
        $os = DB::table('comvis_os as o')->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os', 'o'))->where('o.business_id', $businessId)->whereNull('o.deleted_at')->where('o.status_etapa', 'concluida')->whereNotNull('o.data_prazo')
            ->whereBetween('o.data_conclusao', [$de->toDateString(), $ate->toDateString()])
            ->get(['o.id', DB::raw('(o.data_conclusao <= o.data_prazo) as ok'), DB::raw("EXISTS(SELECT 1 FROM comvis_os_mudancas m WHERE m.os_id = o.id AND m.business_id = o.business_id
                AND m.responsavel = 'cliente' AND m.tipo IN ('instalacao_remarcada', 'instalacao_cancelada', 'visita_improdutiva', 'instalacao_incompleta')) as do_cliente")]);
        $fora = $os->filter(fn ($o) => ! $o->ok && $o->do_cliente)->count();
        $ok = $os->filter(fn ($o) => (bool) $o->ok)->count();
        $conta = $os->count() - $fora;

        return ['no_prazo' => $ok, 'atrasadas' => $conta - $ok, 'fora_da_conta' => $fora, 'pct' => self::pct($ok, $conta)];
    }

    private static function pct(float $parte, float $todo): ?float
    {
        return $todo > 0 ? round($parte / $todo * 100, 1) : null;
    }
}
