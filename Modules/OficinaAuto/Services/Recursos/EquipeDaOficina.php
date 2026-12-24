<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\Agendamento;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;

/** Função `equipe`: agenda por box e mecânico, lotação do dia, escala e fila por consultor. */
final class EquipeDaOficina
{
    private const DURACAO_PADRAO = 60;

    public function __construct(private readonly RecursosDaOficina $recursos) {}

    /** @param array{box_label?:?string,mecanico_id?:?int,duracao_min?:?int} $dados */
    public function reservar(Agendamento $a, array $dados): void
    {
        DB::transaction(function () use ($a, $dados): void {
            DB::table('business')->where('id', $a->business_id)->lockForUpdate()->value('id'); // uma reserva por vez na empresa
            $box = $dados['box_label'] ?? null;
            $mecanico = $dados['mecanico_id'] ?? null;
            $duracao = (int) ($dados['duracao_min'] ?? self::DURACAO_PADRAO);
            $boxes = (array) $this->recursos->ajuste((int) $a->business_id, 'boxes');
            if ($box !== null && $boxes !== [] && ! in_array($box, $boxes, true)) {
                throw new RegraDaOficina("O box \"{$box}\" não está cadastrado.");
            }
            if ($mecanico !== null && DB::table('users')->where('business_id', $a->business_id)->where('id', $mecanico)->doesntExist()) {
                throw new RegraDaOficina('Usuário não encontrado.');
            }
            $this->conferirChoque($a, $a->inicio, $duracao, $box, $mecanico);
            $a->forceFill(['box_label' => $box, 'mecanico_id' => $mecanico, 'duracao_min' => $duracao])->save();
        });
    }

    public function remarcar(Agendamento $a, CarbonInterface $inicio): void
    {
        DB::transaction(function () use ($a, $inicio): void {
            DB::table('business')->where('id', $a->business_id)->lockForUpdate()->value('id');
            if ($inicio->copy()->startOfDay()->lt(now()->startOfDay())) {
                throw new RegraDaOficina('O agendamento não pode ser num dia que já passou.');
            }
            $this->conferirChoque($a, $inicio, (int) ($a->getAttribute('duracao_min') ?? self::DURACAO_PADRAO), $a->getAttribute('box_label'), $a->getAttribute('mecanico_id'));
            app(FichaDaOs::class)->evento((int) $a->business_id, 'remarcado', ['agendamento' => (int) $a->id,
                'de' => $a->inicio->format('Y-m-d H:i'), 'para' => $inicio->format('Y-m-d H:i')], null, (int) $a->vehicle_id);
            $a->forceFill(['inicio' => $inicio, 'confirmado_em' => null])->save();
        });
    }

    /** Cliente não veio: sai da agenda e fica na conta do veículo. */
    public function falta(Agendamento $a): void
    {
        if ($a->inicio->isFuture()) {
            throw new RegraDaOficina('A hora marcada ainda não chegou.');
        }
        $a->forceFill(['status' => Agendamento::CANCELADO, 'motivo_cancelamento' => 'Cliente não compareceu'])->save();
        app(FichaDaOs::class)->evento((int) $a->business_id, 'falta', ['agendamento' => (int) $a->id, 'marcado' => $a->inicio->format('Y-m-d H:i')], null, (int) $a->vehicle_id);
    }

    private function conferirChoque(Agendamento $a, CarbonInterface $inicio, int $duracao, ?string $box, ?int $mecanico): void
    {
        $fim = $inicio->copy()->addMinutes($duracao);
        foreach (array_filter(['box_label' => $box, 'mecanico_id' => $mecanico]) as $coluna => $valor) {
            $outro = DB::table('oficina_agendamentos')->where('business_id', $a->business_id)->where('id', '!=', $a->id)
                ->whereIn('status', [Agendamento::AGENDADO, Agendamento::ATENDIDO])->where($coluna, $valor)->where('inicio', '<', $fim)
                ->whereRaw('DATE_ADD(inicio, INTERVAL COALESCE(duracao_min, ?) MINUTE) > ?', [self::DURACAO_PADRAO, $inicio])->first();
            if ($outro !== null) {
                throw new RegraDaOficina(($coluna === 'box_label' ? "O box \"{$valor}\"" : 'Este mecânico').' já está ocupado às '.Carbon::parse($outro->inicio)->format('H:i').'.');
            }
        }
        if ($mecanico !== null) {
            $escala = DB::table('oficina_escalas')->where('business_id', $a->business_id)->where('user_id', $mecanico)->get()->keyBy('dia_semana');
            $dia = $escala[$inicio->dayOfWeek] ?? null;
            if ($escala->isNotEmpty() && ($dia === null || $inicio->format('H:i:s') < $dia->inicio || $fim->format('H:i:s') > $dia->fim || ! $fim->isSameDay($inicio))) {
                throw new RegraDaOficina('Fora do turno deste mecânico.');
            }
        }
    }

    /** @param list<array{dia_semana:int,inicio:string,fim:string}> $dias */
    public function definirEscala(int $businessId, int $userId, array $dias): void
    {
        DB::transaction(function () use ($businessId, $userId, $dias): void {
            if (DB::table('users')->where('business_id', $businessId)->where('id', $userId)->doesntExist()) {
                throw new RegraDaOficina('Usuário não encontrado.');
            }
            DB::table('oficina_escalas')->where('business_id', $businessId)->where('user_id', $userId)->delete();
            foreach ($dias as $d) {
                if ($d['fim'] <= $d['inicio']) {
                    throw new RegraDaOficina('O fim do turno tem de ser depois do início.');
                }
                DB::table('oficina_escalas')->insert(['business_id' => $businessId, 'user_id' => $userId, 'dia_semana' => $d['dia_semana'],
                    'inicio' => $d['inicio'], 'fim' => $d['fim'], 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    /** @return list<array{user_id:int,nome:string,dias:list<array{dia_semana:int,inicio:string,fim:string}>}> todos os usuários da empresa, com o turno de quem tem */
    public function escalas(int $businessId): array
    {
        $dias = DB::table('oficina_escalas')->where('business_id', $businessId)->orderBy('dia_semana')->get()->groupBy('user_id');

        return array_map(fn (array $u) => ['user_id' => $u['id'], 'nome' => $u['nome'], 'dias' => ($dias[$u['id']] ?? collect())
            ->map(fn (object $d) => ['dia_semana' => (int) $d->dia_semana, 'inicio' => substr($d->inicio, 0, 5), 'fim' => substr($d->fim, 0, 5)])->values()->all()],
            app(OpcoesDaOficina::class)->buscar($businessId, 'usuario', '', 500));
    }

    /** @return array<int,int> usuário => minutos de turno no período */
    public function minutosDeEscala(int $businessId, string $de, string $ate): array
    {
        $escalas = DB::table('oficina_escalas')->where('business_id', $businessId)->get()->groupBy('dia_semana');
        $minutos = [];
        for ($dia = Carbon::parse($de); $dia->lte(Carbon::parse($ate)); $dia->addDay()) {
            foreach ($escalas[$dia->dayOfWeek] ?? [] as $e) {
                $minutos[(int) $e->user_id] = ($minutos[(int) $e->user_id] ?? 0) + (int) abs(Carbon::parse($e->inicio)->diffInMinutes(Carbon::parse($e->fim)));
            }
        }

        return $minutos;
    }

    /**
     * Quanto do dia já está tomado, por box e por mecânico. O dia do box vai do primeiro ao último turno.
     *
     * @return array{boxes:list<array{nome:string,ocupado:int,livre:int,pct:float}>,mecanicos:list<array{user_id:int,nome:string,ocupado:int,livre:int,pct:float}>}
     */
    public function lotacao(int $businessId, string $dia): array
    {
        $agenda = DB::table('oficina_agendamentos')->where('business_id', $businessId)->whereDate('inicio', $dia)
            ->whereIn('status', [Agendamento::AGENDADO, Agendamento::ATENDIDO])->get(['box_label', 'mecanico_id', 'duracao_min']);
        $semana = Carbon::parse($dia)->dayOfWeek;
        $turnos = DB::table('oficina_escalas as e')->join('users as u', 'u.id', '=', 'e.user_id')->where('e.business_id', $businessId)->where('e.dia_semana', $semana)
            ->orderBy('u.first_name')->get(['e.user_id', 'e.inicio', 'e.fim', 'u.first_name', 'u.last_name']);
        $aberto = $turnos->isEmpty() ? 480 : (int) abs(Carbon::parse($turnos->min('inicio'))->diffInMinutes(Carbon::parse($turnos->max('fim'))));
        $conta = fn (int $ocupado, int $total): array => ['ocupado' => $ocupado, 'livre' => max(0, $total - $ocupado), 'pct' => $total > 0 ? round($ocupado * 100 / $total, 1) : 0.0];
        $soma = fn (string $coluna, mixed $valor): int => (int) $agenda->where($coluna, $valor)->sum(fn ($a) => $a->duracao_min ?? self::DURACAO_PADRAO);

        return [
            'boxes' => array_map(fn (string $b) => ['nome' => $b] + $conta($soma('box_label', $b), $aberto), array_values((array) $this->recursos->ajuste($businessId, 'boxes'))),
            'mecanicos' => $turnos->map(fn ($t) => ['user_id' => (int) $t->user_id, 'nome' => trim($t->first_name.' '.$t->last_name)]
                + $conta($soma('mecanico_id', $t->user_id), (int) abs(Carbon::parse($t->inicio)->diffInMinutes(Carbon::parse($t->fim)))))->all(),
        ];
    }

    /**
     * Quem está na recepção, na ordem de chegada, por consultor (nulo = ninguém pegou ainda).
     *
     * @return array<string,list<array{os:int,placa:?string,cliente:?string,espera_min:int}>>
     */
    public function fila(int $businessId): array
    {
        return DB::table('service_orders as o')->join('sale_process_stages as s', 's.id', '=', 'o.current_stage_id')
            ->leftJoin('oficina_os_fichas as f', 'f.service_order_id', '=', 'o.id')->leftJoin('users as u', 'u.id', '=', 'f.consultor_id')
            ->leftJoin('vehicles as v', 'v.id', '=', 'o.vehicle_id')->leftJoin('contacts as c', 'c.id', '=', 'o.contact_id')
            ->where('o.business_id', $businessId)->whereNull('o.deleted_at')->where('s.key', 'recepcao')
            ->orderByRaw('COALESCE(o.entered_at, o.created_at)')->orderBy('o.id')
            ->get(['o.id', 'o.entered_at', 'o.created_at', 'v.plate', 'c.name', 'u.first_name', 'u.last_name'])
            ->groupBy(fn ($l) => trim($l->first_name.' '.$l->last_name) ?: 'Sem consultor')
            ->map(fn ($g) => $g->map(fn ($l) => ['os' => (int) $l->id, 'placa' => $l->plate, 'cliente' => $l->name,
                'espera_min' => (int) abs(Carbon::parse($l->entered_at ?? $l->created_at)->diffInMinutes(now()))])->values()->all())->all();
    }
}
