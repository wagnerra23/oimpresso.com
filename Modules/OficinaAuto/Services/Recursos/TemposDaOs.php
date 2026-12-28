<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;

/** Função `equipe`: relógio do serviço. Um mecânico tem um serviço por vez; um serviço pode ter vários mecânicos. */
final class TemposDaOs
{
    public function __construct(private readonly RecursosDaOficina $recursos, private readonly FichaDaOs $ficha) {}

    public function iniciar(ServiceOrderItem $item, int $userId): void
    {
        DB::transaction(function () use ($item, $userId): void {
            $usuario = DB::table('users')->where('business_id', $item->business_id)->where('id', $userId)->lockForUpdate()->first();
            if ($usuario === null) {
                throw new RegraDaOficina('Usuário não encontrado.');
            }
            $aberto = $this->aberto((int) $item->business_id, $userId);
            if ($aberto !== null) {
                throw new RegraDaOficina((int) $aberto->item_id === (int) $item->id ? 'Este serviço já está em andamento.'
                    : "Pause o serviço da OS {$aberto->service_order_id} antes de começar outro.");
            }
            DB::table('oficina_os_tempos')->insert(['business_id' => $item->business_id, 'service_order_id' => $item->service_order_id, 'item_id' => $item->id,
                'user_id' => $userId, 'inicio' => now(), 'created_at' => now(), 'updated_at' => now()]);
            if ($this->ficha->item($item)->mecanico_id === null) {
                $this->ficha->salvarItem($item, ['mecanico_id' => $userId]);
            }
        });
    }

    /** @param ?string $motivo motivo da pausa; null = terminou */
    public function parar(ServiceOrderItem $item, int $userId, ?string $motivo): void
    {
        $feitos = DB::table('oficina_os_tempos')->where('business_id', $item->business_id)->where('item_id', $item->id)->where('user_id', $userId)->whereNull('fim')
            ->update(['fim' => now(), 'motivo_pausa' => $motivo, 'concluido' => $motivo === null, 'updated_at' => now()]);
        if ($feitos === 0) {
            throw new RegraDaOficina('Este serviço não está em andamento para você.');
        }
    }

    /** OS concluída ou cancelada, ou item retirado: o relógio esquecido para junto e libera o mecânico. Motivo nulo = terminou. */
    public function fechar(int $businessId, int $osId, ?string $motivo, ?int $itemId = null): void
    {
        DB::table('oficina_os_tempos')->where('business_id', $businessId)->where('service_order_id', $osId)->when($itemId !== null, fn ($q) => $q->where('item_id', $itemId))
            ->whereNull('fim')->update(['fim' => now(), 'motivo_pausa' => $motivo, 'concluido' => $motivo === null, 'updated_at' => now()]);
    }

    public function aberto(int $businessId, int $userId): ?object
    {
        return DB::table('oficina_os_tempos')->where('business_id', $businessId)->where('user_id', $userId)->whereNull('fim')->first();
    }

    /** @return list<array{item:int,user_id:int,inicio:string}> relógios rodando agora nesta OS */
    public function emAndamento(int $businessId, int $osId): array
    {
        return DB::table('oficina_os_tempos')->where('business_id', $businessId)->where('service_order_id', $osId)->whereNull('fim')->orderBy('inicio')->get()
            ->map(fn (object $t) => ['item' => (int) $t->item_id, 'user_id' => (int) $t->user_id, 'inicio' => Carbon::parse($t->inicio)->toIso8601String()])->values()->all();
    }

    /** Minutos trabalhados na OS (ou no item), contando o que está rodando agora. */
    public function minutos(int $businessId, int $osId, ?int $itemId = null): int
    {
        return (int) round(DB::table('oficina_os_tempos')->where('business_id', $businessId)->where('service_order_id', $osId)
            ->when($itemId !== null, fn ($q) => $q->where('item_id', $itemId))->get(['inicio', 'fim'])->sum(fn ($t) => self::segundos($t)) / 60);
    }

    /**
     * Previsto contra feito por serviço; `estourou` conta a tolerância da empresa.
     *
     * @return list<array{item:int,os:int,placa:?string,descricao:string,previsto:int,feito:int,estourou:bool,rodando:bool}>
     */
    public function previstoContraFeito(int $businessId, ?int $osId = null, bool $soAbertas = false): array
    {
        $tolerancia = 1 + (float) $this->recursos->ajuste($businessId, 'tolerancia_tempo_pct') / 100;
        $itens = DB::table('oficina_os_item_fichas as f')->join('oficina_service_order_items as i', 'i.id', '=', 'f.item_id')
            ->join('service_orders as o', 'o.id', '=', 'f.service_order_id')->leftJoin('vehicles as v', 'v.id', '=', 'o.vehicle_id')
            ->where('f.business_id', $businessId)->whereNull('i.deleted_at')->whereNull('o.deleted_at')->whereNotNull('f.minutos_previstos')
            ->when($osId !== null, fn ($q) => $q->where('o.id', $osId))
            ->when($soAbertas, fn ($q) => $q->whereNotIn('o.status', ['concluida', 'entregue', 'cancelada']))
            ->get(['f.item_id', 'o.id as os', 'v.plate', 'i.descricao', 'f.minutos_previstos']);
        $tempos = DB::table('oficina_os_tempos')->where('business_id', $businessId)->whereIn('item_id', $itens->pluck('item_id')->all())->get()->groupBy('item_id');

        return $itens->map(function (object $i) use ($tempos, $tolerancia): array {
            $do = $tempos[$i->item_id] ?? collect();
            $feito = (int) round($do->sum(fn ($t) => self::segundos($t)) / 60);

            return ['item' => (int) $i->item_id, 'os' => (int) $i->os, 'placa' => $i->plate, 'descricao' => $i->descricao, 'previsto' => (int) $i->minutos_previstos,
                'feito' => $feito, 'estourou' => $feito > $i->minutos_previstos * $tolerancia, 'rodando' => $do->contains(fn ($t) => $t->fim === null)];
        })->all();
    }

    /**
     * Horas trabalhadas, horas da escala e eficiência (previsto ÷ feito) de cada mecânico no período.
     *
     * @return list<array{user_id:int,nome:string,horas:float,horas_escala:float,ocupacao:?float,eficiencia:?float}>
     */
    public function produtividade(int $businessId, string $de, string $ate): array
    {
        $tempos = DB::table('oficina_os_tempos as t')->join('users as u', 'u.id', '=', 't.user_id')
            ->leftJoin('oficina_os_item_fichas as f', 'f.item_id', '=', 't.item_id')
            ->where('t.business_id', $businessId)->whereBetween('t.inicio', [$de.' 00:00:00', $ate.' 23:59:59'])
            ->get(['t.*', 'u.first_name', 'u.last_name', 'f.minutos_previstos']);
        $escala = app(EquipeDaOficina::class)->minutosDeEscala($businessId, $de, $ate);

        return $tempos->groupBy('user_id')->map(function ($linhas, $id) use ($escala): array {
            $minutos = $linhas->sum(fn ($t) => self::segundos($t)) / 60;
            // Eficiência só com serviço que tem tempo padrão e terminou.
            $medidos = $linhas->groupBy('item_id')->filter(fn ($g) => $g[0]->minutos_previstos !== null && $g->contains(fn ($t) => (bool) $t->concluido));
            $feito = $medidos->sum(fn ($g) => $g->sum(fn ($t) => self::segundos($t)) / 60);

            return ['user_id' => (int) $id, 'nome' => trim($linhas[0]->first_name.' '.$linhas[0]->last_name), 'horas' => round($minutos / 60, 2),
                'horas_escala' => round(($escala[$id] ?? 0) / 60, 2), 'ocupacao' => ($escala[$id] ?? 0) > 0 ? round($minutos * 100 / $escala[$id], 1) : null,
                'eficiencia' => $feito > 0 ? round($medidos->sum(fn ($g) => $g[0]->minutos_previstos) * 100 / $feito, 1) : null];
        })->sortByDesc('horas')->values()->all();
    }

    private static function segundos(object $t): int
    {
        return (int) abs(Carbon::parse($t->inicio)->diffInSeconds($t->fim === null ? now() : Carbon::parse($t->fim)));
    }
}
