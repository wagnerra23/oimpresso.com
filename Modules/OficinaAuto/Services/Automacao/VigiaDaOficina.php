<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Automacao;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\OficinaAuto\Entities\Agendamento;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Services\AprovacoesDaOficina;
use Modules\OficinaAuto\Services\Recursos\PecasDaOs;
use Modules\OficinaAuto\Services\Recursos\TemposDaOs;

/** Função `automacao`: o que precisa de alguém hoje, o que fugiu do normal e o defeito que volta. Só leitura. */
final class VigiaDaOficina
{
    private const MARGEM_MINIMA_PCT = 10.0;

    public function __construct(private readonly PecasDaOs $pecas, private readonly TemposDaOs $tempos, private readonly AprovacoesDaOficina $aprovacoes) {}

    /** @return list<array{tipo:string,titulo:string,n:int,ordens:list<int>}> só o que tem alguém esperando */
    public function dia(int $businessId): array
    {
        $abertas = fn () => DB::table('service_orders')->where('business_id', $businessId)->whereNull('deleted_at')->whereNotIn('status', ['concluida', 'entregue', 'cancelada']);
        $prontas = DB::table('service_orders')->where('business_id', $businessId)->whereNull('deleted_at')->where('status', 'concluida')->whereNull('delivered_at')->orderBy('completed_at')->pluck('id');
        $partes = [
            ['promessa', 'Passaram da promessa de entrega', $abertas()->where('expected_completion', '<', now())->orderBy('expected_completion')->pluck('id')],
            ['orcamento', 'Orçamentos esperando o cliente', collect($this->aprovacoes->listar($businessId)['esperando'])->pluck('id')],
            ['peca', 'Esperando peça atrasada', $this->pecas->encomendas($businessId, true)->pluck('os')->unique()],
            ['pronto', 'Prontos para retirar', $prontas],
            ['agenda', 'Chegam hoje', DB::table('oficina_agendamentos')->where('business_id', $businessId)->where('status', Agendamento::AGENDADO)->whereDate('inicio', now()->toDateString())->orderBy('inicio')->pluck('id')],
        ];

        return array_values(array_filter(array_map(fn (array $p): array => ['tipo' => $p[0], 'titulo' => $p[1], 'n' => $p[2]->count(),
            'ordens' => $p[0] === 'agenda' ? [] : $p[2]->take(20)->map(fn ($id): int => (int) $id)->values()->all()], $partes), fn (array $p) => $p['n'] > 0));
    }

    /** @return list<array{os:int,placa:?string,tipo:string,motivo:string}> OS abertas com número estranho; valores só para quem pode ver */
    public function foraDoNormal(int $businessId, bool $comValores): array
    {
        $lista = [];
        $ordens = ServiceOrder::query()->with('vehicle:id,plate')->where('business_id', $businessId)->whereNotIn('status', ['concluida', 'entregue', 'cancelada'])
            ->whereHas('items')->orderBy('id')->limit(300)->get();
        $diz = function (ServiceOrder $os, string $tipo, string $motivo) use (&$lista): void {
            $lista[] = ['os' => (int) $os->id, 'placa' => $os->vehicle?->getAttribute('plate'), 'tipo' => $tipo, 'motivo' => $motivo];
        };
        $estouros = collect($this->tempos->previstoContraFeito($businessId, null, true))->where('estourou', true)->groupBy('os');
        foreach ($ordens as $os) {
            foreach ($estouros[$os->id] ?? [] as $t) {
                $diz($os, 'tempo', "Passou do tempo: {$t['descricao']}");
            }
            if (! $comValores) {
                continue;
            }
            $l = $this->pecas->lucro($os);
            if ($l['sem_custo'] !== []) {
                $diz($os, 'custo', 'Sem custo informado: '.implode(', ', array_slice($l['sem_custo'], 0, 3)));
            } elseif ($l['margem_pct'] !== null && $l['margem_pct'] < self::MARGEM_MINIMA_PCT) {
                $diz($os, 'margem', 'Margem de '.number_format($l['margem_pct'], 1, ',', '.').'%');
            }
        }

        return $lista;
    }

    /**
     * Mesmo serviço ou peça repetido no mesmo carro (2 vezes) ou no mesmo modelo (3 carros) em 12 meses.
     *
     * @return array{carros:list<array{vehicle_id:int,placa:?string,descricao:string,vezes:int,ordens:list<int>}>,modelos:list<array{modelo:string,descricao:string,carros:int}>}
     */
    public function defeitosQueVoltam(int $businessId): array
    {
        $linhas = DB::table('oficina_service_order_items as i')->join('service_orders as o', 'o.id', '=', 'i.service_order_id')->join('vehicles as v', 'v.id', '=', 'o.vehicle_id')
            ->where('i.business_id', $businessId)->whereNull('i.deleted_at')->whereNull('o.deleted_at')->whereIn('o.status', ['concluida', 'entregue'])->where('o.completed_at', '>=', now()->subYear())
            ->whereNotExists(fn ($q) => $q->from('oficina_planos_manutencao as p')->whereColumn('p.vehicle_id', 'v.id')->whereColumn('p.descricao', 'i.descricao')) // manutenção de rotina repete mesmo
            ->orderBy('o.id')->get(['i.descricao', 'i.service_order_id', 'o.vehicle_id', 'v.plate', 'v.brand', 'v.model'])
            ->each(fn (object $l) => $l->chave = Str::of((string) $l->descricao)->ascii()->lower()->squish()->value());

        $carros = $linhas->groupBy(fn (object $l) => $l->vehicle_id.'|'.$l->chave)->map(fn (Collection $g): array => ['vehicle_id' => (int) $g[0]->vehicle_id, 'placa' => $g[0]->plate, 'descricao' => (string) $g[0]->descricao,
            'vezes' => $g->unique('service_order_id')->count(), 'ordens' => $g->pluck('service_order_id')->unique()->map(fn ($id): int => (int) $id)->values()->all()])
            ->filter(fn (array $c) => $c['vezes'] >= 2)->sortByDesc('vezes')->take(50)->values()->all();
        $modelos = $linhas->filter(fn (object $l) => trim((string) $l->model) !== '')->groupBy(fn (object $l) => mb_strtolower(trim($l->brand.' '.$l->model)).'|'.$l->chave)
            ->map(fn (Collection $g): array => ['modelo' => trim($g[0]->brand.' '.$g[0]->model), 'descricao' => (string) $g[0]->descricao, 'carros' => $g->unique('vehicle_id')->count()])
            ->filter(fn (array $m) => $m['carros'] >= 3)->sortByDesc('carros')->take(50)->values()->all();

        return ['carros' => $carros, 'modelos' => $modelos];
    }
}
