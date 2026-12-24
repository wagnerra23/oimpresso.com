<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;

/** Vários planos por carro, por km, por tempo ou por horas de uso. Vence o que chegar primeiro. */
final class PlanosDeManutencao
{
    /** @param array<string,mixed> $dados */
    public function salvar(int $businessId, int $vehicleId, array $dados): int
    {
        if (DB::table('vehicles')->where('business_id', $businessId)->where('id', $vehicleId)->doesntExist()) {
            throw new RegraDaOficina('Veículo não encontrado.');
        }
        if (empty($dados['a_cada_km']) && empty($dados['a_cada_dias']) && empty($dados['a_cada_horas'])) {
            throw new RegraDaOficina('Informe o intervalo em km, dias ou horas.');
        }

        return (int) DB::table('oficina_planos_manutencao')->insertGetId(array_intersect_key($dados, array_flip(['descricao', 'a_cada_km', 'a_cada_dias', 'a_cada_horas', 'ultimo_km', 'ultima_data', 'ultimas_horas']))
            + ['business_id' => $businessId, 'vehicle_id' => $vehicleId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return list<object> planos ativos do veículo */
    public function doVeiculo(int $businessId, int $vehicleId): array
    {
        return DB::table('oficina_planos_manutencao')->where('business_id', $businessId)->where('vehicle_id', $vehicleId)->where('ativo', true)->orderBy('descricao')
            ->get(['id', 'descricao', 'a_cada_km', 'a_cada_dias', 'a_cada_horas', 'ultimo_km', 'ultima_data', 'ultimas_horas'])->all();
    }

    /** Feito nesta OS: a contagem recomeça dela. */
    public function feito(ServiceOrder $os, int $planoId): void
    {
        $horas = app(FichaDaOs::class)->os($os)->horimetro;
        if (DB::table('oficina_planos_manutencao')->where('business_id', $os->business_id)->where('vehicle_id', $os->vehicle_id)->where('id', $planoId)->update([
            'ultimo_km' => DB::raw('COALESCE('.($os->mileage_at_service === null ? 'NULL' : (int) $os->mileage_at_service).', ultimo_km)'),
            'ultimas_horas' => DB::raw('COALESCE('.($horas === null ? 'NULL' : (float) $horas).', ultimas_horas)'),
            'ultima_data' => now()->toDateString(), 'updated_at' => now()]) === 0) {
            throw new RegraDaOficina('Plano não encontrado para este veículo.');
        }
    }

    /** @return list<array{plano:int,vehicle_id:int,placa:?string,descricao:string,motivo:string}> */
    public function vencidos(int $businessId, ?int $vehicleId = null, ?int $kmAgora = null): array
    {
        $planos = DB::table('oficina_planos_manutencao as p')->join('vehicles as v', 'v.id', '=', 'p.vehicle_id')
            ->where('p.business_id', $businessId)->where('p.ativo', true)->whereNull('v.deleted_at')
            ->when($vehicleId !== null, fn ($q) => $q->where('p.vehicle_id', $vehicleId))->orderBy('v.plate')->get(['p.*', 'v.plate']);
        $km = DB::table('service_orders')->where('business_id', $businessId)->whereNull('deleted_at')->where('status', '!=', 'cancelada')
            ->whereIn('vehicle_id', $planos->pluck('vehicle_id')->unique()->all())->groupBy('vehicle_id')->selectRaw('vehicle_id, MAX(mileage_at_service) AS km')->pluck('km', 'vehicle_id');
        $horas = DB::table('oficina_os_fichas as f')->join('service_orders as o', 'o.id', '=', 'f.service_order_id')->where('f.business_id', $businessId)
            ->whereNull('o.deleted_at')->whereIn('o.vehicle_id', $planos->pluck('vehicle_id')->unique()->all())->groupBy('o.vehicle_id')->selectRaw('o.vehicle_id, MAX(f.horimetro) AS h')->pluck('h', 'vehicle_id');

<<<<<<< HEAD
=======
        foreach (app(LeiturasDaFrota::class)->porCarro($businessId, $planos->pluck('vehicle_id')->unique()->map(fn ($id) => (int) $id)->values()->all()) as $carro => $leituras) {
            $km[$carro] = max((int) ($km[$carro] ?? 0), ...array_map(fn (array $l) => (int) $l['km'], $leituras));
            $horas[$carro] = max((float) ($horas[$carro] ?? 0), ...array_map(fn (array $l) => (float) $l['horas'], $leituras));
        }

>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
        $lista = [];
        foreach ($planos as $p) {
            $atual = $vehicleId !== null && $kmAgora !== null ? $kmAgora : (int) ($km[$p->vehicle_id] ?? 0);
            $motivos = [];
            if ($p->a_cada_km && $atual >= (int) $p->ultimo_km + (int) $p->a_cada_km) {
                $motivos[] = 'passou de '.number_format((int) $p->ultimo_km + (int) $p->a_cada_km, 0, ',', '.').' km';
            }
            $desde = Carbon::parse($p->ultima_data ?? $p->created_at);
            if ($p->a_cada_dias && $desde->copy()->addDays((int) $p->a_cada_dias)->startOfDay()->lte(now())) {
                $motivos[] = 'venceu em '.$desde->copy()->addDays((int) $p->a_cada_dias)->format('d/m/Y');
            }
            if ($p->a_cada_horas && (float) ($horas[$p->vehicle_id] ?? 0) >= (float) $p->ultimas_horas + (int) $p->a_cada_horas) {
                $motivos[] = 'passou de '.number_format((float) $p->ultimas_horas + (int) $p->a_cada_horas, 0, ',', '.').' horas';
            }
            if ($motivos !== []) {
                $lista[] = ['plano' => (int) $p->id, 'vehicle_id' => (int) $p->vehicle_id, 'placa' => $p->plate, 'descricao' => $p->descricao, 'motivo' => implode(' e ', $motivos)];
            }
        }

        return $lista;
    }
}
