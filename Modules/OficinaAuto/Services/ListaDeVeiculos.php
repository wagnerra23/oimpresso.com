<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services;

use App\Domain\Oficina\TiposVeiculo;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\Vehicle;

/**
 * A aba Veículos e a ficha do veículo. Só leitura.
 *
 * "Na oficina agora" é ter OS aberta, a mesma regra da aba Ordens. O campo `current_status` do
 * cadastro (herança da locação, ADR 0265) não decide nada aqui.
 *
 * Km conhecido = o da última OS com km anotado; sem ela, o do cadastro. Revisão vencida = passou do
 * km ou da data marcada no cadastro.
 *
 * Tier 0 (ADR 0093): veículo e OS passam pelo escopo da empresa da sessão; as etapas recebem o
 * business_id explícito.
 */
final class ListaDeVeiculos
{
    public const FILTROS = ['todos', 'oficina', 'vencida', 'sem'];

    private const POR_PAGINA = 25;

    private const PERTO_KM = 3000;

    private const PERTO_DIAS = 30;

    public function __construct(private ListaDeOrdens $ordens)
    {
    }

    public function listar(int $businessId, string $mostrar, string $q): LengthAwarePaginator
    {
        $consulta = $this->doFiltro($businessId, $mostrar);
        self::buscar($consulta, $q);

        $pagina = $consulta
            ->select('vehicles.*')
            ->selectSub(self::kmDaUltimaOs()->toBase(), 'km_da_os')
            ->selectSub(self::daOs()->selectRaw('max(entered_at)')->toBase(), 'ultima_visita')
            ->with('contact:id,name')
            ->orderByDesc('ultima_visita')
            ->orderByDesc('id')
            ->paginate(self::POR_PAGINA)
            ->withQueryString();

        $veiculos = collect($pagina->items());
        $abertas = $this->ordens->abertasDaEmpresa($businessId)
            ->whereIn('vehicle_id', $veiculos->pluck('id'))
            ->orderBy('id')
            ->get()
            ->keyBy('vehicle_id'); // a mais nova fica
        $clientes = ServiceOrder::query()
            ->whereIn('vehicle_id', $veiculos->whereNull('contact_id')->pluck('id'))
            ->whereNotNull('contact_id')
            ->with('contact:id,name')
            ->orderBy('id')
            ->get(['id', 'vehicle_id', 'contact_id'])
            ->keyBy('vehicle_id');

        return $pagina->through(function (Vehicle $v) use ($abertas, $clientes, $businessId): array {
            $aberta = $abertas->get($v->id);
            $visita = $v->getAttribute('ultima_visita');

            return [
                'id'            => (int) $v->id,
                'placa'         => $v->plate,
                'placa2'        => $v->secondary_plate,
                'veiculo'       => self::nome($v),
                'cliente'       => ($v->contact ?? $clientes->get($v->id)?->contact)?->getAttribute('name'),
                'km'            => self::km($v),
                'ultima_visita' => $visita ? Carbon::parse($visita)->toIso8601String() : null,
                'revisao'       => self::revisao($v),
                'agora'         => $aberta ? $this->ordens->etapaDaOs($aberta, $businessId) : null,
            ];
        });
    }

    /** @return array<string, int> quantos veículos em cada opção, sem busca */
    public function contagens(int $businessId): array
    {
        $n = [];
        foreach (self::FILTROS as $mostrar) {
            $n[$mostrar] = $this->doFiltro($businessId, $mostrar)->count();
        }

        return $n;
    }

    /**
     * Tudo o que a ficha mostra. O valor de cada OS só vai para quem pode ver OS.
     *
     * @return array<string, mixed>
     */
    public function ficha(Vehicle $veiculo, int $businessId, bool $veOrdens): array
    {
        $historico = $this->ordens->doVeiculo($veiculo, $businessId, $veOrdens);
        $veiculo->loadMissing('contact:id,name,mobile');
        $veiculo->setAttribute('km_da_os', self::kmDaUltimaOs($veiculo->id)->value('mileage_at_service'));
        $dono = $veiculo->contact ?? ServiceOrder::query()
            ->where('vehicle_id', $veiculo->id)->whereNotNull('contact_id')
            ->with('contact:id,name,mobile')->orderByDesc('id')->first()?->contact;
        $anos = array_unique(array_filter([$veiculo->manufacture_year, $veiculo->model_year]));

        return [
            'id'            => (int) $veiculo->id,
            'placa'         => $veiculo->plate,
            'placa2'        => $veiculo->secondary_plate,
            'nome'          => self::nome($veiculo),
            'tipo'          => TiposVeiculo::ROTULOS[$veiculo->vehicle_type] ?? null,
            'ano'           => $anos === [] ? null : implode('/', $anos),
            'km'            => self::km($veiculo),
            'motor'         => $veiculo->engine,
            'combustivel'   => $veiculo->fuel_type,
            'cor'           => $veiculo->color,
            'chassi'        => $veiculo->chassis,
            'chassi2'       => $veiculo->secondary_chassis,
            'renavam'       => $veiculo->renavam,
            'observacoes'   => $veiculo->notes,
            'codigo_antigo' => $veiculo->legacy_id,
            'revisao'       => self::revisao($veiculo),
            'dono'          => $dono ? ['nome' => $dono->getAttribute('name'), 'fone' => $dono->getAttribute('mobile')] : null,
            'historico'     => $historico,
        ];
    }

    /** @return Builder<Vehicle> */
    private function doFiltro(int $businessId, string $mostrar): Builder
    {
        $consulta = Vehicle::query();

        return match ($mostrar) {
            'oficina' => $consulta->whereIn('vehicles.id', $this->ordens->abertasDaEmpresa($businessId)
                ->whereNotNull('vehicle_id')->select('vehicle_id')->toBase()),
            'vencida' => $consulta->where(function (Builder $w) {
                $km = self::kmDaUltimaOs()->toBase();
                $w->whereDate('next_service_date', '<', now()->toDateString())
                    ->orWhereRaw('next_service_km < coalesce((' . $km->toSql() . '), vehicles.mileage_at_entry)', $km->getBindings());
            }),
            'sem'     => $consulta->whereNull('next_service_km')->whereNull('next_service_date'),
            default   => $consulta,
        };
    }

    /**
     * Placa (com ou sem hífen), marca e modelo ou cliente.
     *
     * @param Builder<Vehicle> $consulta
     */
    private static function buscar(Builder $consulta, string $q): void
    {
        $q = trim($q);
        if ($q === '') {
            return;
        }
        $like = '%' . $q . '%';
        $placa = '%' . str_replace(['-', ' '], '', $q) . '%';

        $consulta->where(fn (Builder $w) => $w
            ->whereRaw("replace(plate, '-', '') like ?", [$placa])
            ->orWhereRaw("replace(secondary_plate, '-', '') like ?", [$placa])
            ->orWhereRaw("concat_ws(' ', brand, model) like ?", [$like])
            ->orWhereHas('contact', fn (Builder $c) => $c->where('name', 'like', $like))
            // Veículo sem dono no cadastro aparece com o cliente da OS, então a busca também acha por ele.
            ->orWhere(fn (Builder $s) => $s->whereNull('contact_id')
                ->whereHas('serviceOrders.contact', fn (Builder $c) => $c->where('name', 'like', $like))));
    }

    /**
     * OS do veículo da linha, para usar como subconsulta.
     *
     * @return Builder<ServiceOrder>
     */
    private static function daOs(): Builder
    {
        return ServiceOrder::query()->whereColumn('service_orders.vehicle_id', 'vehicles.id');
    }

    /** @return Builder<ServiceOrder> */
    private static function kmDaUltimaOs(?int $vehicleId = null): Builder
    {
        return ($vehicleId === null ? self::daOs() : ServiceOrder::query()->where('vehicle_id', $vehicleId))
            ->select('mileage_at_service')
            ->whereNotNull('mileage_at_service')
            ->orderByDesc('entered_at')
            ->orderByDesc('id')
            ->limit(1);
    }

    private static function km(Vehicle $v): ?int
    {
        $km = $v->getAttribute('km_da_os') ?? $v->mileage_at_entry;

        return $km === null ? null : (int) $km;
    }

    private static function nome(Vehicle $v): ?string
    {
        $nome = SituacaoNoPatio::nomeDoVeiculo($v);
        $ano = $v->model_year ?: $v->manufacture_year;

        return $nome === null || ! $ano ? $nome : "{$nome} {$ano}";
    }

    /** @return array{km:int|null, data:string|null, falta:int|null, situacao:'vencida'|'perto'|'ok'}|null */
    private static function revisao(Vehicle $v): ?array
    {
        $alvo = $v->getAttribute('next_service_km');
        $data = $v->getAttribute('next_service_date');
        if ($alvo === null && $data === null) {
            return null;
        }
        $km = self::km($v);
        $falta = $alvo !== null && $km !== null ? (int) $alvo - $km : null;
        $dia = $data !== null ? Carbon::parse($data)->toDateString() : null;

        return [
            'km'       => $alvo === null ? null : (int) $alvo,
            'data'     => $dia,
            'falta'    => $falta,
            'situacao' => match (true) {
                ($falta !== null && $falta < 0) || ($dia !== null && $dia < now()->toDateString()) => 'vencida',
                ($falta !== null && $falta <= self::PERTO_KM)
                    || ($dia !== null && $dia <= now()->addDays(self::PERTO_DIAS)->toDateString()) => 'perto',
                default => 'ok',
            },
        ];
    }
}
