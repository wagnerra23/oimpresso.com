<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use App\Services\Acesso\ContasDaPessoa;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\AgrupamentoDeTitulos;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;

/** Função `frota`: cliente com contrato. Quem aprova, até quanto, a que preço, com que prazo e que pedido. */
final class FrotaDaOficina
{
    public function __construct(private readonly FichaDaOs $ficha) {}

    /** @param array<string,mixed> $dados */
    public function salvarContrato(int $businessId, int $contactId, array $dados): void
    {
        foreach (array_filter([$contactId, $dados['gestor_id'] ?? null]) as $id) {
            if (DB::table('contacts')->where('business_id', $businessId)->where('id', $id)->doesntExist()) {
                throw new RegraDaOficina('Contato não encontrado.');
            }
        }
        $campos = array_intersect_key($dados, array_flip(['gestor_id', 'limite_aprovacao', 'desconto_peca_pct', 'desconto_mao_obra_pct', 'prazo_dias', 'prazo_parado_horas', 'exige_pedido', 'ativo']));
        $novo = $this->contrato($businessId, $contactId, false) === null;
        DB::table('oficina_contratos_frota')->updateOrInsert(['business_id' => $businessId, 'contact_id' => $contactId],
            $campos + ['updated_at' => now()] + ($novo ? ['created_at' => now()] : []));
    }

    public function contrato(int $businessId, ?int $contactId, bool $soAtivo = true): ?object
    {
        return $contactId === null ? null : DB::table('oficina_contratos_frota')->where('business_id', $businessId)->where('contact_id', $contactId)
            ->when($soAtivo, fn ($q) => $q->where('ativo', true))->first();
    }

    /** @return list<object> clientes com contrato, com o que foi combinado */
    public function contratos(int $businessId): array
    {
        return DB::table('oficina_contratos_frota as f')->join('contacts as c', 'c.id', '=', 'f.contact_id')->leftJoin('contacts as g', 'g.id', '=', 'f.gestor_id')
            ->where('f.business_id', $businessId)->orderByDesc('f.ativo')->orderBy('c.name')
            ->get(['f.contact_id', 'c.name as cliente', 'f.gestor_id', 'g.name as gestor', 'f.limite_aprovacao', 'f.desconto_peca_pct', 'f.desconto_mao_obra_pct', 'f.prazo_dias', 'f.prazo_parado_horas', 'f.exige_pedido', 'f.ativo',
                DB::raw('(SELECT COUNT(*) FROM vehicles v WHERE v.business_id = f.business_id AND v.contact_id = f.contact_id AND v.deleted_at IS NULL) AS carros')])->all();
    }

    /** Preço do contrato no item que entra na OS. Mexe só no preço unitário: quem digitou um total fechado fica com ele. */
    public function aplicarPreco(ServiceOrderItem $item): void
    {
        if (in_array($item->notes, [OrcamentoDaOs::CONSUMO, OrcamentoDaOs::RELANCADO], true)) {
            return; // já saiu com o preço do contrato
        }
        $os = ServiceOrder::withoutGlobalScope('business_id') // SUPERADMIN: business_id do item, explícito
            ->where('business_id', $item->business_id)->find($item->service_order_id);
        $contrato = $os === null || $os->retrabalho_tipo !== null ? null : $this->contrato((int) $item->business_id, $os->clienteDaCobranca());
        $pct = match (true) {
            $contrato === null => 0.0,
            $item->tipo === ServiceOrderItem::TIPO_PECA => (float) $contrato->desconto_peca_pct,
            $item->tipo === ServiceOrderItem::TIPO_MAO_OBRA => (float) $contrato->desconto_mao_obra_pct,
            default => 0.0,
        };
        $cheio = round((float) $item->quantidade * (float) $item->valor_unitario, 2);
        if ($pct > 0 && abs((float) $item->valor_total - $cheio) < 0.005) {
            $preco = round((float) $item->valor_unitario * (1 - $pct / 100), 2);
            $item->fill(['valor_unitario' => $preco, 'valor_total' => round((float) $item->quantidade * $preco, 2)]);
        }
    }

    /** @return string dispensada | pendente | aprovada | sem_contrato | sem_limite */
    public function situacaoDaAprovacao(ServiceOrder $os): string
    {
        $contrato = $this->contrato((int) $os->business_id, $os->clienteDaCobranca());
        if ($contrato === null) {
            return 'sem_contrato';
        }
        if ($os->approval_decision === 'approved') {
            return 'aprovada';
        }
        if ($contrato->limite_aprovacao === null) {
            return 'sem_limite';
        }

        return round((float) $os->total_items, 2) <= round((float) $contrato->limite_aprovacao, 2) ? 'dispensada' : 'pendente';
    }

    public function conferirAprovacao(ServiceOrder $os): void
    {
        $situacao = $this->situacaoDaAprovacao($os);
        if ($situacao === 'pendente') {
            throw new RegraDaOficina('Este valor passa do limite do contrato: falta a aprovação do gestor da frota.');
        }
        if ($situacao === 'dispensada') {
            $this->ficha->evento((int) $os->business_id, 'aprovacao_dispensada', ['total' => (float) $os->total_items], (int) $os->id);
        }
    }

    /** Com gestor no contrato, só ele aprova. */
    public function conferirQuemAprova(ServiceOrder $os, ?int $contactId): void
    {
        $gestor = $this->contrato((int) $os->business_id, $os->clienteDaCobranca())?->gestor_id;
        if ($gestor !== null && (int) $gestor !== $contactId) {
            throw new RegraDaOficina('Nesta frota só o gestor aprova: '.DB::table('contacts')->where('id', $gestor)->value('name').'.');
        }
    }

    public function conferirPedido(ServiceOrder $os): void
    {
        if ($this->contrato((int) $os->business_id, $os->clienteDaCobranca())?->exige_pedido && trim((string) $this->ficha->os($os)->pedido_cliente) === '') {
            throw new RegraDaOficina('Este cliente exige o número do pedido para faturar. Informe na OS.');
        }
    }

    /** @return array<string,mixed> o que o contrato põe na venda: prazo e número do pedido */
    public function dadosDaVenda(ServiceOrder $os): array
    {
        $prazo = (int) ($this->contrato((int) $os->business_id, $os->clienteDaCobranca())->prazo_dias ?? 0);
        $pedido = trim((string) $this->ficha->os($os)->pedido_cliente);

        return ($prazo > 0 ? ['pay_term_number' => $prazo, 'pay_term_type' => 'days'] : [])
            + ($pedido !== '' ? ['additional_notes' => "Pedido do cliente: {$pedido}"] : []);
    }

    /**
     * Uma fatura só com as OS concluídas do cliente no mês. OS contestada fica de fora até ser resolvida. Quem só vê parte das
     * contas junta as que vê (US-FIN-102).
     *
     * @return array{fatura:int,numero:string,titulos:int}
     */
    public function faturarMes(int $businessId, int $contactId, string $mes, int $userId, string $vencimento): array
    {
        return DB::transaction(function () use ($businessId, $contactId, $mes, $userId, $vencimento): array {
            DB::table('contacts')->where('business_id', $businessId)->where('id', $contactId)->lockForUpdate()->first(); // uma fatura por vez para o cliente
            $ids = ContasDaPessoa::limitar(DB::table('fin_titulos as f')->join('transactions as t', 't.id', '=', 'f.origem_id')->join('service_orders as o', 'o.transaction_id', '=', 't.id')
                ->where('f.business_id', $businessId)->where('o.business_id', $businessId)->where('f.origem', 'venda')->where('f.cliente_id', $contactId)
                ->whereIn('f.status', ['aberto', 'parcial'])->whereNull('f.deleted_at')->whereNull('f.titulo_pai_id')
                ->whereBetween('t.transaction_date', [$mes.'-01 00:00:00', date('Y-m-t 23:59:59', (int) strtotime($mes.'-01'))])
                ->whereNotIn('o.id', $this->contestadas($businessId)), $businessId, 'f')->orderBy('f.id')->pluck('f.id')->map(fn ($id) => (int) $id)->all();
            if (count($ids) < 2) {
                throw new RegraDaOficina('São precisas ao menos duas OS em aberto neste mês para juntar numa fatura.');
            }

            try {
                $r = app(AgrupamentoDeTitulos::class)->agrupar($businessId, $ids, $userId, $vencimento);
            } catch (\DomainException $e) {
                throw new RegraDaOficina($e->getMessage());
            }

            return ['fatura' => (int) $r['titulo_id'], 'numero' => (string) $r['titulo_numero'], 'titulos' => count($ids)];
        });
    }

    public function contestar(ServiceOrder $os, string $motivo, string $quem): void
    {
        if (in_array((int) $os->id, $this->contestadas((int) $os->business_id), true)) {
            throw new RegraDaOficina('Esta OS já está contestada.');
        }
        $this->ficha->evento((int) $os->business_id, 'contestacao', ['motivo' => $motivo, 'quem' => $quem], (int) $os->id);
    }

    public function resolverContestacao(ServiceOrder $os, string $resposta): void
    {
        if (! in_array((int) $os->id, $this->contestadas((int) $os->business_id), true)) {
            throw new RegraDaOficina('Esta OS não está contestada.');
        }
        $this->ficha->evento((int) $os->business_id, 'contestacao_resolvida', ['resposta' => $resposta], (int) $os->id);
    }

    /** @return list<int> OS com contestação sem resposta */
    public function contestadas(int $businessId): array
    {
        return DB::table('oficina_os_eventos')->where('business_id', $businessId)->whereIn('tipo', ['contestacao', 'contestacao_resolvida'])->groupBy('service_order_id')
            ->havingRaw("MAX(IF(tipo = 'contestacao', id, 0)) > MAX(IF(tipo = 'contestacao_resolvida', id, 0))")->pluck('service_order_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Gasto por carro e por km rodado no período (km entre a primeira e a última OS com km informado).
     *
     * @return list<array{vehicle_id:int,placa:?string,os:int,gasto:float,km:?int,por_km:?float}>
     */
    public function custoPorCarro(int $businessId, int $contactId, string $de, string $ate): array
    {
        return DB::table('service_orders as o')->join('vehicles as v', 'v.id', '=', 'o.vehicle_id')->leftJoin('transactions as t', 't.id', '=', 'o.transaction_id')
            ->where('o.business_id', $businessId)->where('o.contact_id', $contactId)->whereNull('o.deleted_at')->whereIn('o.status', ['concluida', 'entregue'])
            ->whereBetween('o.completed_at', [$de.' 00:00:00', $ate.' 23:59:59'])->groupBy('v.id', 'v.plate')
            ->selectRaw("v.id, v.plate, COUNT(o.id) AS n, SUM(IF(t.status = 'final', t.final_total, 0)) AS gasto, MIN(o.mileage_at_service) AS de_km, MAX(o.mileage_at_service) AS ate_km")
            ->orderByDesc('gasto')->get()->map(function (object $l): array {
                $km = $l->de_km === null || $l->ate_km <= $l->de_km ? null : (int) $l->ate_km - (int) $l->de_km;

                return ['vehicle_id' => (int) $l->id, 'placa' => $l->plate, 'os' => (int) $l->n, 'gasto' => round((float) $l->gasto, 2), 'km' => $km,
                    'por_km' => $km === null ? null : round((float) $l->gasto / $km, 2)];
            })->all();
    }

    /**
     * Horas que a OS ficou parada por causa: aprovação, peça ou espera de box (da chegada até começar).
     *
     * @return array{aprovacao:float,peca:float,box:float}
     */
    public function parada(ServiceOrder $os): array
    {
        $causas = ['aguardando_aprovacao' => 'aprovacao', 'aguardando_pecas' => 'peca', 'recepcao' => 'box'];
        $horas = ['aprovacao' => 0.0, 'peca' => 0.0, 'box' => 0.0];
        $passos = DB::table('sale_stage_history as h')->join('sale_process_stages as s', 's.id', '=', 'h.to_stage_id')
            ->join('sale_processes as p', 'p.id', '=', 's.process_id')->where('p.key', 'oficina_mecanica_os')
            ->where('h.business_id', $os->business_id)->where('h.transaction_id', $os->id)->orderBy('h.executed_at')->orderBy('h.id')->get(['s.key', 'h.executed_at']);
        foreach ($passos as $n => $p) {
            if (isset($causas[$p->key])) {
                $fim = isset($passos[$n + 1]) ? \Carbon\Carbon::parse($passos[$n + 1]->executed_at) : now();
                $horas[$causas[$p->key]] += abs(\Carbon\Carbon::parse($p->executed_at)->diffInMinutes($fim)) / 60;
            }
        }

        return array_map(fn ($h) => round($h, 2), $horas);
    }

    /** Defeito contado pelo motorista. Vira OS quando a oficina aceita. */
    public function relatar(int $businessId, int $vehicleId, string $texto, string $quem): int
    {
        if (DB::table('vehicles')->where('business_id', $businessId)->where('id', $vehicleId)->whereNull('deleted_at')->doesntExist()) {
            throw new RegraDaOficina('Veículo não encontrado.');
        }

        return $this->ficha->evento($businessId, 'relato', ['texto' => $texto, 'quem' => $quem], null, $vehicleId);
    }

    public function abrirDoRelato(int $businessId, int $relatoId): int
    {
        return DB::transaction(function () use ($businessId, $relatoId): int {
            $r = DB::table('oficina_os_eventos')->where('business_id', $businessId)->where('tipo', 'relato')->where('id', $relatoId)->lockForUpdate()->first();
            if ($r === null || $r->service_order_id !== null) {
                throw new RegraDaOficina($r === null ? 'Relato não encontrado.' : "Este relato já virou a OS {$r->service_order_id}.");
            }
            $dados = (array) json_decode((string) $r->dados, true);
            $os = ServiceOrder::query()->create(['business_id' => $businessId, 'vehicle_id' => $r->vehicle_id, 'order_type' => 'mecanica', 'status' => 'aberta',
                'contact_id' => DB::table('vehicles')->where('business_id', $businessId)->where('id', $r->vehicle_id)->value('contact_id'),
                'entered_at' => now(), 'notes' => "{$dados['texto']} (relatado por {$dados['quem']})"]);
            DB::table('oficina_os_eventos')->where('id', $r->id)->update(['service_order_id' => $os->id, 'updated_at' => now()]);
            app(\Modules\OficinaAuto\Services\ServiceOrderPipelineStarter::class)->start($os, null, auth()->id());

            return (int) $os->id;
        });
    }
}
