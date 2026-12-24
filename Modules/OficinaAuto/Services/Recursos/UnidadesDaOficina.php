<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use App\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;

/** Função `unidades`: cada OS tem a sua unidade e quem só trabalha numa delas só vê as OS dela. */
final class UnidadesDaOficina
{
    public function __construct(private readonly RecursosDaOficina $recursos, private readonly FichaDaOs $ficha) {}

    /** Filtro da OS para quem não tem acesso a todas as unidades. OS sem unidade aparece para todos. */
    public function filtrar(Builder $q): void
    {
        $permitidas = $this->permitidas(auth()->user());
        if ($permitidas !== null) {
            $q->whereNotExists(fn ($f) => $f->from('oficina_os_fichas as fu')->whereColumn('fu.service_order_id', 'service_orders.id')
                ->whereNotNull('fu.location_id')->whereNotIn('fu.location_id', $permitidas ?: [0]));
        }
    }

    /** @return ?list<int> null = todas */
    public function permitidas(mixed $usuario): ?array
    {
        if (! $usuario instanceof User || ! $this->recursos->ligado((int) $usuario->business_id, 'unidades') || $usuario->can('superadmin')) {
            return null;
        }
        /** @var string|array<int,int> $locais o docblock legado declara só string */
        $locais = $usuario->permitted_locations((int) $usuario->business_id);

        return is_array($locais) ? array_values(array_map(static fn ($id): int => (int) $id, $locais)) : null;
    }

    /** Unidade da OS nova: a do usuário; com mais de uma, a primeira permitida. */
    public function marcar(ServiceOrder $os): void
    {
        $permitidas = $this->permitidas(auth()->user());
        if ($permitidas === []) {
            return; // usuário sem unidade: a OS fica sem unidade, à vista de todos, até alguém marcar
        }
        $local = $permitidas === null ? DB::table('users')->where('id', auth()->id())->value('location_id') : $permitidas[0];
        $local ??= DB::table('business_locations')->where('business_id', $os->business_id)->whereNull('deleted_at')->orderByDesc('is_active')->orderBy('id')->value('id');
        $this->ficha->salvarOs($os, ['location_id' => $local]);
    }

    public function mudar(ServiceOrder $os, int $locationId): void
    {
        $permitidas = $this->permitidas(auth()->user());
        if (DB::table('business_locations')->where('business_id', $os->business_id)->where('id', $locationId)->whereNull('deleted_at')->doesntExist()
            || ($permitidas !== null && ! in_array($locationId, $permitidas, true))) {
            throw new RegraDaOficina('Unidade não encontrada para você.');
        }
        if ($os->itensFechados()) {
            throw new RegraDaOficina('Esta OS já foi concluída ou cancelada.');
        }
        $this->ficha->salvarOs($os, ['location_id' => $locationId]);
    }

    /** Histórico do carro em todas as unidades, só para leitura: quem recebe o carro precisa saber o que já foi feito. */
    public function historico(int $businessId, int $vehicleId): Collection
    {
        return DB::table('service_orders as o')->leftJoin('oficina_os_fichas as f', 'f.service_order_id', '=', 'o.id')
            ->leftJoin('business_locations as l', 'l.id', '=', 'f.location_id')
            ->where('o.business_id', $businessId)->where('o.vehicle_id', $vehicleId)->whereNull('o.deleted_at')->orderByDesc('o.entered_at')->orderByDesc('o.id')->limit(200)
            ->get(['o.id as os', 'o.status', 'o.entered_at', 'o.completed_at', 'o.mileage_at_service as km', 'o.notes as queixa', 'l.name as unidade'])
            ->map(function (object $o) use ($businessId) {
                $o->itens = DB::table('oficina_service_order_items')->where('business_id', $businessId)->where('service_order_id', $o->os)->whereNull('deleted_at')->orderBy('id')->pluck('descricao')->all();

                return $o;
            });
    }

    /** @return list<array{unidade:string,os:int,faturado:float,valor_medio:?float,dias_medio:?float}> */
    public function comparar(int $businessId, string $de, string $ate): array
    {
        return DB::table('business_locations as l')->where('l.business_id', $businessId)->whereNull('l.deleted_at')
            ->leftJoin('oficina_os_fichas as f', 'f.location_id', '=', 'l.id')
            ->leftJoin('service_orders as o', fn ($j) => $j->on('o.id', '=', 'f.service_order_id')->whereNull('o.deleted_at')
                ->whereIn('o.status', ['concluida', 'entregue'])->whereBetween('o.completed_at', [$de.' 00:00:00', $ate.' 23:59:59']))
            ->leftJoin('transactions as t', fn ($j) => $j->on('t.id', '=', 'o.transaction_id')->where('t.status', 'final'))
            ->groupBy('l.id', 'l.name')->orderByRaw('SUM(t.final_total) DESC')
            ->selectRaw('l.name, COUNT(o.id) AS n, COALESCE(SUM(t.final_total), 0) AS v, AVG(CASE WHEN o.completed_at >= o.entered_at THEN TIMESTAMPDIFF(HOUR, o.entered_at, o.completed_at) END) / 24 AS d')->get()
            ->map(fn ($l) => ['unidade' => $l->name, 'os' => (int) $l->n, 'faturado' => round((float) $l->v, 2),
                'valor_medio' => $l->n > 0 ? round((float) $l->v / (int) $l->n, 2) : null, 'dias_medio' => $l->d === null ? null : round((float) $l->d, 1)])->all();
    }
}
