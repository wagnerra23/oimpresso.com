<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\OsDeGarantiaDaDevolucao;
use Modules\OficinaAuto\Services\ServiceOrderItemService;
use Modules\OficinaAuto\Services\ServiceOrderPipelineStarter;

/** Função `garantia`: prazo por item (dias e km) contado da entrega, e o retorno ligado à OS original. */
final class GarantiaDaOs
{
    public function __construct(
        private readonly RecursosDaOficina $recursos,
        private readonly FichaDaOs $ficha,
        private readonly ServiceOrderItemService $itens,
        private readonly ServiceOrderPipelineStarter $starter,
    ) {}

    /** @return list<array{item:int,os:int,descricao:string,dias:int,ate:?string,ate_km:?int,vigente:bool}> */
    public function daOs(ServiceOrder $os, ?int $kmAgora = null): array
    {
        $padrao = (int) $this->recursos->ajuste((int) $os->business_id, 'garantia_dias');
        $desde = $os->delivered_at ?? $os->completed_at;
        $lista = [];
        foreach ($this->ficha->itens($os) as $p) {
            $dias = (int) ($p->ficha->garantia_dias ?? $padrao);
            if ($dias <= 0) {
                continue;
            }
            $ate = $desde === null ? null : Carbon::parse($desde)->addDays($dias)->endOfDay();
            $ateKm = $p->ficha->garantia_km !== null && $os->mileage_at_service !== null ? (int) $os->mileage_at_service + (int) $p->ficha->garantia_km : null;
            $lista[] = ['item' => (int) $p->item->id, 'os' => (int) $os->id, 'descricao' => (string) $p->item->descricao, 'dias' => $dias,
                'ate' => $ate?->format('d/m/Y'), 'ate_km' => $ateKm,
                'vigente' => $ate !== null && $ate->isFuture() && ($ateKm === null || $kmAgora === null || $kmAgora <= $ateKm)];
        }

        return $lista;
    }

    /** Garantias do veículo no último ano, com as vencidas marcadas. */
    public function doVeiculo(int $businessId, int $vehicleId, ?int $kmAgora = null): array
    {
        return ServiceOrder::withoutGlobalScope('business_id') // SUPERADMIN: business_id explícito
            ->where('business_id', $businessId)->where('vehicle_id', $vehicleId)->whereIn('status', ['concluida', 'entregue'])
            ->where('completed_at', '>=', now()->subYear())->orderByDesc('completed_at')->get()
            ->flatMap(fn (ServiceOrder $os) => $this->daOs($os, $kmAgora))->values()->all();
    }

    /**
     * Abre o retorno. Garantia: mesmo serviço, sem cobrar. Cobrável: mesmos valores da OS original.
     * Item vencido só entra como garantia com a confirmação de quem atende.
     *
     * @param list<int> $itens
     */
    public function abrirRetorno(ServiceOrder $origem, array $itens, string $tipo, string $motivo, bool $confirmaVencida): int
    {
        return DB::transaction(function () use ($origem, $itens, $tipo, $motivo, $confirmaVencida): int {
            if (! in_array($origem->status, ['concluida', 'entregue'], true)) {
                throw new RegraDaOficina('O retorno só abre de uma OS concluída.');
            }
            ServiceOrder::query()->where('business_id', $origem->business_id)->lockForUpdate()->findOrFail($origem->id); // dois cliques abrem um retorno só
            foreach ($this->ficha->eventos((int) $origem->business_id, ['service_order_id' => (int) $origem->id, 'tipo' => 'retorno']) as $e) {
                if (array_intersect($e->dados['itens'] ?? [], $itens) !== [] && ServiceOrder::query()->where('business_id', $origem->business_id)
                    ->whereNotIn('status', ['concluida', 'entregue', 'cancelada'])->whereKey($e->dados['os'] ?? 0)->exists()) {
                    throw new RegraDaOficina("O retorno deste item já está aberto na OS {$e->dados['os']}.");
                }
            }
            $gratis = $tipo === OsDeGarantiaDaDevolucao::RETRABALHO_GARANTIA;
            $escolhidos = $this->ficha->itens($origem)->filter(fn ($p) => in_array((int) $p->item->id, $itens, true));
            if ($escolhidos->count() !== count(array_unique($itens)) || $itens === []) {
                throw new RegraDaOficina('Escolha itens desta OS.');
            }
            $vigentes = array_column(array_filter($this->daOs($origem), fn ($g) => $g['vigente']), 'item');
            $vencidos = $escolhidos->reject(fn ($p) => in_array((int) $p->item->id, $vigentes, true));
            if ($gratis && $vencidos->isNotEmpty() && ! $confirmaVencida) {
                throw new RegraDaOficina('Garantia vencida: '.$vencidos->pluck('item.descricao')->implode(', ').'. Confirme para fazer sem cobrar, ou abra como serviço cobrado.');
            }
            $os = ServiceOrder::query()->create(['business_id' => (int) $origem->business_id, 'vehicle_id' => $origem->vehicle_id, 'contact_id' => $origem->contact_id,
                'order_type' => $origem->order_type ?? 'mecanica', 'status' => 'aberta', 'entered_at' => now(), 'garantia_de_id' => (int) $origem->id,
                'retrabalho_tipo' => $tipo, 'retrabalho_motivo' => mb_substr($motivo, 0, 255), 'notes' => $motivo]);
            foreach ($escolhidos as $p) {
                $novo = $this->itens->addItem((int) $origem->business_id, (int) $os->id, ['tipo' => $p->item->tipo, 'descricao' => $p->item->descricao,
                    'quantidade' => $p->item->quantidade, 'product_id' => $p->item->product_id,
                    'valor_unitario' => $gratis ? 0 : $p->item->valor_unitario, 'valor_total' => $gratis ? 0 : round((float) $p->item->quantidade * (float) $p->item->valor_unitario, 2)]);
                if ($p->ficha->mecanico_id !== null) {
                    $this->ficha->salvarItem($novo, ['mecanico_id' => $p->ficha->mecanico_id]);
                }
            }
            $this->ficha->evento((int) $origem->business_id, 'retorno', ['os' => (int) $os->id, 'tipo' => $tipo, 'motivo' => $motivo,
                'itens' => array_map(static fn ($id): int => (int) $id, $itens)], (int) $origem->id);
            $this->starter->start($os, null, auth()->id());

            return (int) $os->id;
        });
    }

    /**
     * Quantos serviços de cada mecânico voltaram em garantia, sobre os que ele concluiu no período.
     *
     * @return list<array{user_id:int,nome:string,concluidos:int,voltaram:int,indice:float}>
     */
    public function indiceDeRetorno(int $businessId, string $de, string $ate): array
    {
        $feitos = DB::table('oficina_os_item_fichas as f')->join('oficina_service_order_items as i', 'i.id', '=', 'f.item_id')
            ->join('service_orders as o', 'o.id', '=', 'f.service_order_id')->join('users as u', 'u.id', '=', 'f.mecanico_id')
            ->where('f.business_id', $businessId)->whereNull('i.deleted_at')->whereNull('o.deleted_at')->whereNull('o.garantia_de_id')
            ->whereIn('o.status', ['concluida', 'entregue'])->whereBetween('o.completed_at', [$de.' 00:00:00', $ate.' 23:59:59'])
            ->get(['f.item_id', 'f.service_order_id', 'f.mecanico_id', 'u.first_name', 'u.last_name']);
        $voltou = [];
        foreach (DB::table('oficina_os_eventos')->where('business_id', $businessId)->where('tipo', 'retorno')
            ->whereIn('service_order_id', $feitos->pluck('service_order_id')->unique()->all())->pluck('dados') as $dados) {
            $dados = (array) json_decode((string) $dados, true);
            if (($dados['tipo'] ?? null) === OsDeGarantiaDaDevolucao::RETRABALHO_GARANTIA) {
                $voltou += array_flip($dados['itens'] ?? []);
            }
        }

        return $feitos->groupBy('mecanico_id')->map(function ($linhas, $id) use ($voltou): array {
            $n = $linhas->filter(fn ($l) => isset($voltou[$l->item_id]))->count();

            return ['user_id' => (int) $id, 'nome' => trim($linhas[0]->first_name.' '.$linhas[0]->last_name), 'concluidos' => $linhas->count(),
                'voltaram' => $n, 'indice' => round($n * 100 / $linhas->count(), 1)];
        })->sortByDesc('indice')->values()->all();
    }
}
