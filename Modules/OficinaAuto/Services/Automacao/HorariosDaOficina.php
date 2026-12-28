<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Automacao;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\Agendamento;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\AgendaDaOficina;
use Modules\OficinaAuto\Services\Recursos\EquipeDaOficina;
use Modules\OficinaAuto\Services\Recursos\FichaDaOs;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;

/**
 * Função `automacao`: acha horário livre (turno do mecânico, box e o que já está marcado) e recebe o pedido de
 * horário que o cliente manda pelo link. O pedido não ocupa a agenda: alguém da oficina aceita ou recusa.
 */
final class HorariosDaOficina
{
    private const PASSO_MIN = 30;

    private const PEDIDOS_ABERTOS_MAX = 50;

    public function __construct(private readonly RecursosDaOficina $recursos, private readonly FichaDaOs $ficha) {}

    /** @return list<array{inicio:string,box:?string,mecanico_id:?int,mecanico:?string}> os primeiros livres, no máximo um por mecânico em cada dia */
    public function livres(int $businessId, int $minutos, ?string $de = null, int $dias = 14, int $quantos = 5): array
    {
        $inicio = Carbon::parse($de ?? now()->toDateString())->max(now()->startOfDay())->startOfDay();
        $ocupado = DB::table('oficina_agendamentos')->where('business_id', $businessId)->whereIn('status', [Agendamento::AGENDADO, Agendamento::ATENDIDO])
            ->whereBetween('inicio', [$inicio, $inicio->copy()->addDays($dias + 1)])->get(['inicio', 'duracao_min', 'box_label', 'mecanico_id'])
            ->map(fn (object $a) => (object) ['de' => Carbon::parse($a->inicio), 'ate' => Carbon::parse($a->inicio)->addMinutes((int) ($a->duracao_min ?? 60)), 'box' => $a->box_label, 'mecanico' => $a->mecanico_id]);
        $turnos = DB::table('oficina_escalas as e')->join('users as u', 'u.id', '=', 'e.user_id')->where('e.business_id', $businessId)->orderBy('u.first_name')->orderBy('u.id')
            ->get(['e.*', 'u.first_name', 'u.last_name'])->groupBy('dia_semana');
        $boxes = array_values((array) $this->recursos->ajuste($businessId, 'boxes'));
        $semEscala = $turnos->isEmpty();

        $achados = [];
        for ($d = 0; $d < $dias && count($achados) < $quantos; $d++) {
            $dia = $inicio->copy()->addDays($d);
            $doDia = $semEscala ? ($dia->isSunday() ? [] : [(object) ['user_id' => null, 'inicio' => '08:00:00', 'fim' => '18:00:00', 'first_name' => '', 'last_name' => '']]) : ($turnos[$dia->dayOfWeek] ?? []);
            foreach ($doDia as $t) {
                $livre = $this->primeiroDoTurno($dia, $t, $minutos, $ocupado->all(), $boxes, $achados);
                if ($livre !== null && count($achados) < $quantos) {
                    $achados[] = $livre;
                }
            }
        }

        return array_map(fn (array $a) => ['inicio' => $a['de']->format('Y-m-d\TH:i'), 'box' => $a['box'], 'mecanico_id' => $a['mecanico'], 'mecanico' => $a['nome'] ?: null], $achados);
    }

    /** @param list<object> $ocupado @param list<string> $boxes @param list<array<string,mixed>> $achados @return ?array<string,mixed> */
    private function primeiroDoTurno(Carbon $dia, object $t, int $minutos, array $ocupado, array $boxes, array $achados): ?array
    {
        $fim = $dia->copy()->setTimeFromTimeString($t->fim);
        for ($de = $dia->copy()->setTimeFromTimeString($t->inicio); $de->copy()->addMinutes($minutos)->lte($fim); $de->addMinutes(self::PASSO_MIN)) {
            if ($de->lte(now())) {
                continue;
            }
            $ate = $de->copy()->addMinutes($minutos);
            $juntos = array_filter([...$ocupado, ...array_map(fn (array $a) => (object) $a, $achados)], fn (object $o) => $o->de->lt($ate) && $o->ate->gt($de));
            if ($t->user_id !== null && in_array((int) $t->user_id, array_map(fn (object $o) => (int) $o->mecanico, $juntos), true)) {
                continue;
            }
            $boxesLivres = array_values(array_diff($boxes, array_map(fn (object $o) => (string) $o->box, $juntos)));
            if (($boxes !== [] && $boxesLivres === []) || ($boxes === [] && $t->user_id === null && $juntos !== [])) {
                continue;
            }

            return ['de' => $de->copy(), 'ate' => $ate, 'box' => $boxesLivres[0] ?? null, 'mecanico' => $t->user_id === null ? null : (int) $t->user_id, 'nome' => trim($t->first_name.' '.$t->last_name)];
        }

        return null;
    }

    /** @param array{nome:string,celular:string,placa:string,dia:string,periodo:string,motivo:string} $dados */
    public function pedir(int $businessId, array $dados): void
    {
        $dados['placa'] = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $dados['placa']));
        $abertos = $this->pedidos($businessId);
        foreach ($abertos as $p) {
            if ($p['placa'] === $dados['placa'] && $p['dia'] === $dados['dia']) {
                return; // o cliente tocou duas vezes
            }
        }
        if (count($abertos) >= self::PEDIDOS_ABERTOS_MAX) {
            throw new RegraDaOficina('A oficina está com muitos pedidos agora. Ligue para marcar.');
        }
        $this->ficha->evento($businessId, 'pedido_horario', $dados);
    }

    /** @return list<array<string,mixed>> sem resposta, na ordem de chegada; `vehicle_id` quando a placa já é da casa */
    public function pedidos(int $businessId): array
    {
        $resolvidos = $this->ficha->eventos($businessId, ['tipo' => 'pedido_resolvido'])->pluck('dados.pedido')->flip();
        $abertos = $this->ficha->eventos($businessId, ['tipo' => 'pedido_horario'])->reject(fn (object $e) => isset($resolvidos[(int) $e->id]));
        $carros = DB::table('vehicles')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn(DB::raw("REPLACE(UPPER(plate), '-', '')"), $abertos->pluck('dados.placa')->unique()->all())
            ->get(['id', 'plate'])->mapWithKeys(fn (object $v) => [str_replace('-', '', strtoupper((string) $v->plate)) => (int) $v->id]);

        return $abertos->map(fn (object $e) => ['id' => (int) $e->id, 'vehicle_id' => $carros[$e->dados['placa']] ?? null, 'chegou' => (string) $e->created_at] + $e->dados)->values()->all();
    }

    /** @param array{box_label?:?string,mecanico_id?:?int} $reserva o box e o mecânico do horário sugerido; só com a função de equipe ligada */
    public function aceitar(int $businessId, int $pedido, string $inicio, int $userId, array $reserva = []): int
    {
        return DB::transaction(function () use ($businessId, $pedido, $inicio, $userId, $reserva): int {
            $p = $this->aberto($businessId, $pedido);
            if ($p['vehicle_id'] === null) {
                throw new RegraDaOficina("Cadastre o veículo {$p['placa']} antes de marcar.");
            }
            $a = app(AgendaDaOficina::class)->marcar($businessId, $userId, $p['vehicle_id'], Carbon::createFromFormat('Y-m-d\TH:i', $inicio)->startOfMinute(), $p['motivo']);
            if (array_filter($reserva) !== [] && $this->recursos->ligado($businessId, 'equipe')) {
                app(EquipeDaOficina::class)->reservar($a, $reserva + ['duracao_min' => 60]);
            }
            $this->ficha->evento($businessId, 'pedido_resolvido', ['pedido' => $pedido, 'agendamento' => (int) $a->id], null, $p['vehicle_id']);

            return (int) $a->id;
        });
    }

    public function recusar(int $businessId, int $pedido): void
    {
        DB::transaction(function () use ($businessId, $pedido): void {
            $this->aberto($businessId, $pedido);
            $this->ficha->evento($businessId, 'pedido_resolvido', ['pedido' => $pedido, 'agendamento' => null]);
        });
    }

    /** @return array<string,mixed> */
    private function aberto(int $businessId, int $pedido): array
    {
        DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id'); // duas pessoas no mesmo pedido: só uma resolve

        return collect($this->pedidos($businessId))->firstWhere('id', $pedido) ?? throw new RegraDaOficina('Este pedido já foi respondido.');
    }
}
