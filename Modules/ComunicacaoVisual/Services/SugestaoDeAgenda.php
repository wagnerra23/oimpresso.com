<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Até três sugestões de dia e equipe para a instalação de uma OS, cada uma com o porquê (US-COMVIS-077).
 *
 * As equipes são as que já trabalharam juntas nos últimos 90 dias; o tempo é o mediano das últimas instalações. Sem esse
 * histórico, a sugestão não é inventada. Só leitura: quem agenda é a pessoa. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class SugestaoDeAgenda
{
    private const DIAS = 10;

    private const ABRE = 8;

    private const FECHA = 18;

    public function __construct(private readonly PendenciasDaOs $pendencias, private readonly TreinamentosDaEquipe $treinamentos, private readonly RecursosDaGrafica $recursos) {}

    /**
     * @param  list<string>  $exige
     * @return list<array{inicio: string, fim: string, equipe: list<array{id: int, nome: string}>, motivos: list<string>}>
     *
     * @throws \DomainException sem equipe com histórico, ou com pendência que impede agendar em qualquer dia
     */
    public function sugerir(int $businessId, int $osId, array $exige = []): array
    {
        $os = DB::table('comvis_os as o')->leftJoin('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))->where('o.business_id', $businessId)->where('o.id', $osId)->whereNull('o.deleted_at')
            ->first(['o.id', 'o.numero', 'o.status_etapa', 'o.data_prazo', 'c.city']) ?? throw (new ModelNotFoundException)->setModel(\Modules\ComunicacaoVisual\Entities\Os::class, [$osId]);
        if (in_array($os->status_etapa, ['concluida', 'cancelada'], true)) {
            throw new \DomainException("A ".NumeroDaOs::com($os->numero)." está encerrada.");
        }
        $feitas = DB::table('cv_instalacoes')->where('business_id', $businessId)->whereNull('deleted_at')->whereNull('parceiro_id')->whereNotNull('data_fim')->where('status', '!=', 'cancelada')
            ->where('data_agendada', '>=', now()->subDays(90))->orderByDesc('data_agendada')->limit(200)->get(['equipe_user_ids_json', 'data_agendada', 'data_fim']);
        $equipes = $feitas->map(fn ($i) => array_map('intval', json_decode((string) $i->equipe_user_ids_json, true) ?: []))->filter()->map(function ($e) {
            sort($e);

            return implode(',', $e);
        })->countBy()->sortDesc()->keys()->take(8)->map(fn ($k) => array_map('intval', explode(',', (string) $k)));
        $nomes = DB::table('users')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('id', $equipes->flatten()->unique()->all())->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)]);
        $equipes = $equipes->filter(fn ($e) => count(array_intersect($e, $nomes->keys()->all())) === count($e))->values();
        if ($equipes->isEmpty()) {
            throw new \DomainException('Ainda não há instalação recente para aprender as equipes. Escolha as pessoas e o dia.');
        }
        $tempos = $feitas->take(20)->map(fn ($i) => (int) Carbon::parse($i->data_agendada)->diffInMinutes(Carbon::parse($i->data_fim)))->filter(fn ($m) => $m >= 15 && $m <= 600)->sort()->values();
        $minutos = (int) ($tempos[intdiv($tempos->count(), 2)] ?? 180);

        $de = Carbon::tomorrow();
        // Só espera o terceiro com a função dele ligada: desligada, não há rota para dar baixa nele.
        $volta = $this->recursos->ligado($businessId, 'terceiros')
            ? DB::table('comvis_terceiros')->where('business_id', $businessId)->where('os_id', $osId)->where('situacao', 'enviado')->max('prometido_para') : null;
        $espera = null;
        if ($volta !== null && Carbon::parse($volta)->gte($de)) {
            $de = Carbon::parse($volta)->addDay();
            $espera = 'Depois do dia em que o terceiro prometeu devolver, '.Carbon::parse($volta)->format('d/m');
        }
        $ocupado = $this->ocupado($businessId, $de, $de->copy()->addDays(self::DIAS * 2));
        $prazo = $os->data_prazo !== null ? Carbon::parse($os->data_prazo)->toDateString() : null;
        $opcoes = [];
        $motivoDaRecusa = null;
        for ($d = $de->copy(), $n = 0; $n < self::DIAS; $d->addDay()) {
            if ($d->isWeekend()) {
                continue;
            }
            $n++;
            try {
                $this->pendencias->exigirParaAgendar($businessId, $osId, $d);
            } catch (\DomainException $e) {
                $motivoDaRecusa ??= $e->getMessage();

                continue;
            }
            foreach ($equipes as $ordem => $equipe) {
                $inicio = $this->vaga($ocupado, $equipe, $d, $minutos);
                if ($inicio === null) {
                    continue;
                }
                $fim = $inicio->copy()->addMinutes($minutos);
                try {
                    $this->pendencias->exigirParaAgendar($businessId, $osId, $inicio, $fim);
                    $this->treinamentos->exigir($businessId, $equipe, $exige, $fim);
                } catch (\DomainException $e) {
                    $motivoDaRecusa ??= $e->getMessage();

                    continue;
                }
                $perto = $os->city && collect($ocupado)->contains(fn ($o) => array_intersect($o['equipe'], $equipe) !== [] && $o['inicio']->isSameDay($d) && $o['cidade'] !== null && mb_strtolower($o['cidade']) === mb_strtolower((string) $os->city));
                $noPrazo = $prazo === null || $d->toDateString() <= $prazo;
                $motivos = array_values(array_filter([$perto ? "A equipe já estará em {$os->city} neste dia" : null, $prazo === null ? null : ($noPrazo ? 'Dentro do prazo, '.Carbon::parse($prazo)->format('d/m') : 'Passa do prazo, '.Carbon::parse($prazo)->format('d/m')),
                    $espera, 'Equipe livre por '.($minutos % 60 === 0 ? ($minutos / 60).'h' : "{$minutos} minutos").', o tempo comum das últimas instalações', in_array($os->status_etapa, EquipeDeRua::ETAPAS_PRONTAS, true) ? 'A OS está pronta' : 'A OS ainda não está pronta: confirme com a produção']));
                $opcoes[] = ['nota' => ($perto ? 3 : 0) + ($noPrazo ? 2 : -4) - $n * 0.3 - $ordem * 0.1, 'inicio' => $inicio->toIso8601String(), 'fim' => $fim->toIso8601String(),
                    'equipe' => array_map(fn ($id) => ['id' => $id, 'nome' => (string) $nomes[$id]], $equipe), 'motivos' => $motivos];
            }
        }
        if ($opcoes === []) {
            throw new \DomainException($motivoDaRecusa ?? 'Nenhuma equipe tem horário livre nos próximos 10 dias úteis.');
        }
        usort($opcoes, fn ($a, $b) => $b['nota'] <=> $a['nota']);

        return array_map(fn ($o) => array_diff_key($o, ['nota' => 1]), array_slice($opcoes, 0, 3));
    }

    /**
     * Instalações e visitas já marcadas no período.
     *
     * @return list<array{inicio: Carbon, fim: Carbon, equipe: list<int>, cidade: ?string}>
     */
    private function ocupado(int $businessId, Carbon $de, Carbon $ate): array
    {
        $daEquipe = DB::table('cv_instalacoes as i')->leftJoin('comvis_os as o', fn ($j) => $j->on('o.id', '=', 'i.os_id')->on('o.business_id', '=', 'i.business_id'))->leftJoin('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))->where('i.business_id', $businessId)->whereNull('i.deleted_at')->whereIn('i.status', AgendaInstalacao::OCUPAM)
            ->where('i.data_agendada', '<', $ate)->where('i.data_fim', '>', $de)->get(['i.data_agendada', 'i.data_fim', 'i.equipe_user_ids_json', 'c.city'])
            ->map(fn ($i) => ['inicio' => Carbon::parse($i->data_agendada), 'fim' => Carbon::parse($i->data_fim), 'equipe' => array_map('intval', json_decode((string) $i->equipe_user_ids_json, true) ?: []), 'cidade' => $i->city]);
        $visitas = DB::table('comvis_visitas')->where('business_id', $businessId)->where('status', 'agendada')->where('inicio', '<', $ate)->where('fim', '>', $de)->get(['inicio', 'fim', 'tecnico_id'])
            ->map(fn ($v) => ['inicio' => Carbon::parse($v->inicio), 'fim' => Carbon::parse($v->fim), 'equipe' => [(int) $v->tecnico_id], 'cidade' => null]);

        return $daEquipe->concat($visitas)->sortBy('inicio')->values()->all();
    }

    /** Primeiro horário do dia em que a equipe toda está livre. @param list<array<string, mixed>> $ocupado @param list<int> $equipe */
    private function vaga(array $ocupado, array $equipe, Carbon $dia, int $minutos): ?Carbon
    {
        $inicio = $dia->copy()->setTime(self::ABRE, 0);
        $fecha = $dia->copy()->setTime(self::FECHA, 0);
        foreach ($ocupado as $o) {
            if (array_intersect($o['equipe'], $equipe) !== [] && $o['inicio']->lt($inicio->copy()->addMinutes($minutos)) && $o['fim']->gt($inicio)) {
                $inicio = $o['fim']->copy();
            }
        }

        return $inicio->copy()->addMinutes($minutos)->lte($fecha) ? $inicio : null;
    }
}
