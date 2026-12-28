<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Automacao;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\LembreteDeRevisao;

/**
 * Função `automacao`: quando cada plano de manutenção deve vencer. Por data é conta certa; por km usa a média
 * de uso entre as duas últimas visitas (a mesma do lembrete de revisão) e diz que é estimativa.
 */
final class PrevisaoDeManutencao
{
    public function __construct(private readonly LembreteDeRevisao $uso) {}

    /** @return list<array{plano:int,vehicle_id:int,contact_id:?int,placa:?string,descricao:string,data:string,km:?int,estimada:bool,vencido:bool}> da mais próxima para a mais distante */
    public function proximas(int $businessId, int $dias, ?int $vehicleId = null): array
    {
        $hoje = now()->startOfDay();
        $porDia = [];
        $lista = [];
        foreach (DB::table('oficina_planos_manutencao as p')->join('vehicles as v', 'v.id', '=', 'p.vehicle_id')->where('p.business_id', $businessId)->where('p.ativo', true)->whereNull('v.deleted_at')
            ->when($vehicleId !== null, fn ($q) => $q->where('p.vehicle_id', $vehicleId))->orderBy('p.id')->get(['p.*', 'v.plate', 'v.contact_id']) as $p) {
            $datas = [];
            if ($p->a_cada_dias) {
                $datas[] = ['data' => Carbon::parse($p->ultima_data ?? $p->created_at)->startOfDay()->addDays((int) $p->a_cada_dias), 'km' => null, 'estimada' => false];
            }
            $ritmo = $p->a_cada_km ? $porDia[$p->vehicle_id] ??= $this->ritmo($businessId, (int) $p->vehicle_id) : null;
            if ($p->a_cada_km && $ritmo !== null) {
                $alvo = (int) $p->ultimo_km + (int) $p->a_cada_km;
                $datas[] = ['data' => $hoje->copy()->addDays((int) ceil(max(0, $alvo - $ritmo['km']) / $ritmo['por_dia'])), 'km' => $alvo, 'estimada' => true];
            }
            if ($datas === []) {
                continue; // sem data e sem duas visitas com km não há o que prever
            }
            usort($datas, fn (array $a, array $b) => $a['data'] <=> $b['data']);
            if ($datas[0]['data']->gt($hoje->copy()->addDays($dias))) {
                continue;
            }
            $lista[] = ['plano' => (int) $p->id, 'vehicle_id' => (int) $p->vehicle_id, 'contact_id' => $p->contact_id === null ? null : (int) $p->contact_id, 'placa' => $p->plate, 'descricao' => (string) $p->descricao,
                'data' => $datas[0]['data']->toDateString(), 'km' => $datas[0]['km'], 'estimada' => $datas[0]['estimada'], 'vencido' => $datas[0]['data']->lte($hoje)];
        }
        usort($lista, fn (array $a, array $b) => [$a['data'], $a['plano']] <=> [$b['data'], $b['plano']]);

        return $lista;
    }

    /**
     * Plano de 12 meses do carro: o que foi recusado (segurança já, o resto no mês seguinte) e a manutenção que vence.
     *
     * @return list<array{mes:string,itens:list<array{descricao:string,motivo:string,valor:?float}>}>
     */
    public function doAno(int $businessId, int $vehicleId): array
    {
        if (DB::table('vehicles')->where('business_id', $businessId)->where('id', $vehicleId)->whereNull('deleted_at')->doesntExist()) {
            throw new RegraDaOficina('Veículo não encontrado.');
        }
        $meses = [];
        foreach (DB::table('oficina_servicos_recusados')->where('business_id', $businessId)->where('vehicle_id', $vehicleId)->whereNull('relancado_na_os')->orderByDesc('seguranca')->orderBy('id')->get() as $r) {
            $meses[now()->startOfMonth()->addMonths($r->seguranca ? 0 : 1)->format('Y-m')][] = ['descricao' => (string) $r->descricao, 'motivo' => $r->seguranca ? 'Item de segurança recusado' : 'Recusado em visita anterior', 'valor' => (float) $r->valor_total];
        }
        foreach ($this->proximas($businessId, 365, $vehicleId) as $p) {
            $meses[max(substr($p['data'], 0, 7), now()->format('Y-m'))][] = ['descricao' => $p['descricao'], 'motivo' => $p['vencido'] ? 'Manutenção vencida' : 'Manutenção prevista', 'valor' => null];
        }
        ksort($meses);

        return array_map(fn (string $mes, array $itens): array => ['mes' => $mes, 'itens' => $itens], array_keys($meses), array_values($meses));
    }

    /** @return ?array{km:int,por_dia:float} */
    private function ritmo(int $businessId, int $vehicleId): ?array
    {
        $agora = $this->uso->kmEstimado($businessId, $vehicleId, now());
        $daquiUmAno = $agora === null ? null : $this->uso->kmEstimado($businessId, $vehicleId, now()->addDays(365));

        return $daquiUmAno === null || $daquiUmAno <= $agora ? null : ['km' => $agora, 'por_dia' => ($daquiUmAno - $agora) / 365];
    }
}
