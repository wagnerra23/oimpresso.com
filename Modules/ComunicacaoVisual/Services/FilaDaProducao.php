<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Contracts\Rh\CalendarioDaEmpresa;
use App\Scopes\NotasDaLoja;
use App\Support\FeriadosNacionais;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * A fila do que falta imprimir (US-COMVIS-039), peça por peça, com previsão pelo ritmo da gráfica.
 *
 *  falta        m² da peça − m² já apontado nela (apontamento cancelado não conta)
 *  ordem        urgente primeiro, depois o prazo mais próximo (o da peça ganha do da OS), depois a mais antiga
 *  previsão     dias em que a gráfica trabalha (sem folga, feriado nacional nem feriado do RH) = soma da falta até ela ÷ m² por dia, arredondado para cima, e mais a secagem do material.
 *               Depois do fim do expediente (o do RH; sem ele, 18h) a conta começa no dia seguinte
 *  atrasa       a previsão passa do prazo
 *
 * Com `$unidade` (US-COMVIS-054) entra só o que é produzido nela.
 *
 * O ritmo (`m2_por_dia`) quem cuida da gráfica informa no painel; sem ele a fila sai sem previsão.
 * `seForUrgente` compara a fila de hoje com a fila com aquela OS na frente e diz quem passa a atrasar.
 * Só lê, menos `urgente`. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class FilaDaProducao
{
    /** @return list<array<string, mixed>> */
    public function montar(int $businessId, ?float $m2PorDia, ?int $urgenteId = null, ?int $unidade = null): array
    {
        $feito = DB::table('comvis_apontamentos')->where('business_id', $businessId)->whereNotNull('finalizado_em')
            ->where(fn ($q) => $q->whereNull('observacoes')->orWhere('observacoes', 'not like', '[CANCELADO]%'))
            ->groupBy('os_id', 'orcamento_item_id')->get(['os_id', 'orcamento_item_id', DB::raw('SUM(m2_produzido) as m2')])
            ->mapWithKeys(fn ($a) => [$a->os_id.'-'.($a->orcamento_item_id ?? 0) => (float) $a->m2])->all();

        $pecas = DB::table('comvis_os_itens as i')
            ->join('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'i.os_id')->on('o.business_id', '=', 'i.business_id'))
            ->leftJoin('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'i.material_id')->on('m.business_id', '=', 'i.business_id'))
            ->leftJoin('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))
            ->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os', 'o'))
            ->where('i.business_id', $businessId)->whereNull('o.deleted_at')->whereIn('o.status_etapa', ['arte', 'producao'])
            ->when($unidade !== null, fn ($q) => $q->where('o.producao_location_id', $unidade))
            ->orderBy('i.ordem')->orderBy('i.id')
            ->get(['i.id', 'i.os_id', 'i.orcamento_item_id', 'i.descricao', 'i.area_m2', 'i.data_prazo as prazo_peca', 'i.material_id',
                'o.numero', 'o.data_prazo', 'o.urgente', 'o.parada_desde', 'm.nome as material', 'm.secagem_horas', 'c.name as cliente'])
            ->map(function ($i) use (&$feito, $urgenteId) {
                $falta = (float) $i->area_m2;
                foreach ([$i->os_id.'-'.($i->orcamento_item_id ?? 0), $i->os_id.'-0'] as $k) { // o da peça, e o que não disse a peça
                    $usa = min($falta, $feito[$k] ?? 0.0);
                    $feito[$k] = ($feito[$k] ?? 0.0) - $usa;
                    $falta = round($falta - $usa, 3);
                }

                return ['item_id' => (int) $i->id, 'os_id' => (int) $i->os_id, 'numero' => (string) $i->numero, 'cliente' => $i->cliente, 'descricao' => (string) $i->descricao,
                    'material' => $i->material, 'falta_m2' => $falta, 'prazo' => ($p = $i->prazo_peca ?? $i->data_prazo) === null ? null : Carbon::parse($p)->toDateString(),
                    'prazo_da_peca' => $i->prazo_peca !== null, 'urgente' => (bool) $i->urgente || (int) $i->os_id === $urgenteId, 'parada' => $i->parada_desde !== null,
                    'secagem_horas' => $i->secagem_horas === null ? null : (int) $i->secagem_horas];
            })->filter(fn (array $p) => $p['falta_m2'] > 0)
            ->sortBy([fn ($a, $b) => $b['urgente'] <=> $a['urgente'], fn ($a, $b) => ($a['prazo'] ?? '9999') <=> ($b['prazo'] ?? '9999'), fn ($a, $b) => $a['os_id'] <=> $b['os_id']]);

        return $this->prever($this->marcarQuemEspera($businessId, $pecas->values()->all()), $m2PorDia, $businessId, $unidade);
    }

    /** @return list<array{os_id: int, numero: string, cliente: string|null, prazo: string, previsao: string}> OS que passam a atrasar */
    public function seForUrgente(int $businessId, int $osId, ?float $m2PorDia): array
    {
        $this->existe($businessId, $osId);
        $jaAtrasa = collect($this->montar($businessId, $m2PorDia))->where('atrasa', true)->pluck('item_id')->all();

        return collect($this->montar($businessId, $m2PorDia, $osId))->where('atrasa', true)->where('os_id', '!=', $osId)->whereNotIn('item_id', $jaAtrasa)
            ->unique('os_id')->map(fn (array $p) => ['os_id' => $p['os_id'], 'numero' => $p['numero'], 'cliente' => $p['cliente'], 'prazo' => $p['prazo'], 'previsao' => $p['previsao']])->values()->all();
    }

    public function urgente(int $businessId, int $osId, bool $urgente): void
    {
        $this->existe($businessId, $osId);
        DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->update(['urgente' => $urgente, 'updated_at' => now()]);
    }

    public function prazoDaPeca(int $businessId, int $itemId, ?string $prazo): void
    {
        $item = DB::table('comvis_os_itens as i')->join('comvis_os as o', 'o.id', '=', 'i.os_id')->where('i.business_id', $businessId)->where('o.business_id', $businessId)->where('i.id', $itemId)->first(['i.id', 'o.status_etapa'])
            ?? throw (new ModelNotFoundException)->setModel(Os::class, [$itemId]);
        if (in_array($item->status_etapa, ['concluida', 'cancelada'], true)) {
            throw new \DomainException('A OS está encerrada.');
        }
        DB::table('comvis_os_itens')->where('business_id', $businessId)->where('id', $itemId)->update(['data_prazo' => $prazo, 'updated_at' => now()]);
    }

    /**
     * A OS que nasceu antes de ligar "Só produzir com arte e sinal" não ficou parada, mas também não pode começar: espera o
     * cliente como as outras, sem data prometida na fila.
     *
     * @param  list<array<string, mixed>>  $pecas
     * @return list<array<string, mixed>>
     */
    private function marcarQuemEspera(int $businessId, array $pecas): array
    {
        if (! app(RecursosDaGrafica::class)->ligado($businessId, LiberacaoDaOs::RECURSO)) {
            return $pecas;
        }
        $emArte = Os::query()->where('comvis_os.business_id', $businessId)->whereKey(array_unique(array_column(array_filter($pecas, fn (array $p) => ! $p['parada']), 'os_id')))->where('status_etapa', 'arte')->get();
        $espera = $emArte->filter(fn (Os $os) => app(LiberacaoDaOs::class)->falta($businessId, $os) !== [])->modelKeys();

        return array_map(fn (array $p) => ['parada' => $p['parada'] || in_array($p['os_id'], $espera, true)] + $p, $pecas);
    }

    /** @param list<array<string, mixed>> $pecas @return list<array<string, mixed>> */
    private function prever(array $pecas, ?float $m2PorDia, int $businessId, ?int $unidade): array
    {
        $soma = 0.0;
        // Folga e feriado da cidade são os do RH; sem ele, sábado e domingo. O feriado nacional vale para todas.
        $calendario = app()->bound(CalendarioDaEmpresa::class) ? app(CalendarioDaEmpresa::class) : null;
        $feriados = $calendario === null || $m2PorDia === null ? [] : array_flip($calendario->diasNaoUteis($businessId, $unidade, Carbon::today(), Carbon::today()->addYear()));
        $expediente = $calendario?->expediente($businessId);
        $folgas = $expediente['folgas'] ?? [0, 6];
        $folgas = count($folgas) >= 7 ? [0, 6] : $folgas;
        // O resto de hoje não imprime nada depois que o expediente acabou. Turno que vira a noite (fim antes do início) não acaba no dia.
        $fecha = substr((string) ($expediente['fim'] ?? JornadaDeRua::FECHA), 0, 5);
        $acabou = $fecha > substr((string) ($expediente['inicio'] ?? JornadaDeRua::ABRE), 0, 5) && Carbon::now()->format('H:i') >= $fecha;
        $comeca = Carbon::today()->addDays($acabou ? 1 : 0);
        $para = fn (Carbon $d): bool => in_array($d->dayOfWeek, $folgas, true) || isset($feriados[$d->toDateString()]) || FeriadosNacionais::cai($d);

        return array_map(function (array $p) use (&$soma, $m2PorDia, $para, $comeca) {
            $previsao = null;
            if ($m2PorDia !== null && $m2PorDia > 0 && ! $p['parada']) {
                $soma += $p['falta_m2'];
                $dia = $comeca->copy();
                $faltam = max(1, (int) ceil(round($soma / $m2PorDia, 6)));
                for ($k = 0; $k < 3650; $k++) { // dez anos: ritmo digitado errado não trava a tela
                    if (! $para($dia) && --$faltam === 0) {
                        break;
                    }
                    $dia->addDay();
                }
                $previsao = $dia->addDays((int) ceil(($p['secagem_horas'] ?? 0) / 24))->toDateString();
            }

            return $p + ['previsao' => $previsao, 'atrasa' => $previsao !== null && $p['prazo'] !== null && $previsao > $p['prazo']];
        }, $pecas);
    }

    /** A empresa não cadastrou nenhum feriado do próximo ano no RH: a previsão pula só os nacionais, e o da cidade conta como dia de trabalho. */
    public function semFeriado(int $businessId, ?int $unidade = null): bool
    {
        return app()->bound(CalendarioDaEmpresa::class) && app(CalendarioDaEmpresa::class)->diasNaoUteis($businessId, $unidade, Carbon::today(), Carbon::today()->addYear()) === [];
    }

    private function existe(int $businessId, int $osId): void
    {
        Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId)->exists() || throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
    }
}
