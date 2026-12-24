<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services;

use App\Contact;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\Vehicle;
use Modules\OficinaAuto\Services\Recursos\OpcoesDaOficina;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;

/**
 * O que o formulário de Nova OS e Editar OS oferece para escolher. Só leitura, sempre da empresa pedida.
 */
final class FormularioDaOs
{
    private const LIMITE = 500;

    private const MAX_PESSOAS = 200;

    private const STATUS_FINAIS = ['concluida', 'cancelada', 'entregue'];

    public function __construct(private readonly OpcoesDaOficina $opcoes, private readonly RecursosDaOficina $recursos)
    {
    }

    /**
     * Veículos por placa. A lista para no limite: `$incluir` entra mesmo fora dela. Na edição, o veículo da OS
     * aparece ainda que tenha saído do cadastro (`$mesmoExcluido`).
     *
     * @return list<array{id:int, plate:string, secondary_plate:?string, vehicle_type:string, nome:?string, contact_id:?int, cliente:?string}>
     */
    public function veiculos(int $businessId, ?int $incluir = null, bool $mesmoExcluido = false): array
    {
        $dono = ['contact' => fn ($c) => $c->select(['contacts.id', 'contacts.name'])->where('contacts.business_id', $businessId)];
        $lista = Vehicle::query()->where('business_id', $businessId)->with($dono)
            ->orderBy('plate')->limit(self::LIMITE)->get();
        if ($incluir !== null && ! $lista->contains('id', $incluir)) {
            $fora = Vehicle::query()->when($mesmoExcluido, fn ($q) => $q->withTrashed())
                ->where('business_id', $businessId)->with($dono)->find($incluir);
            $fora === null ?: $lista->push($fora);
        }

        return array_values($lista->map(fn (Vehicle $v) => [
            'id'              => (int) $v->id,
            'plate'           => (string) $v->plate,
            'secondary_plate' => $v->secondary_plate,
            'vehicle_type'    => (string) $v->vehicle_type,
            'nome'            => SituacaoNoPatio::nomeDoVeiculo($v),
            'contact_id'      => $v->contact === null ? null : (int) $v->contact->getKey(),
            'cliente'         => $v->contact?->getAttribute('name'),
        ])->all());
    }

    /** @return Collection<int, Contact> clientes ativos da empresa, mais o já escolhido se estiver fora da lista */
    public function clientes(int $businessId, ?int $incluir = null): Collection
    {
        $lista = Contact::where('contacts.business_id', $businessId)->onlyCustomers()->active()
            ->orderBy('contacts.name')->limit(self::LIMITE)->get(['contacts.id', 'contacts.name']);
        if ($incluir !== null && ! $lista->contains('id', $incluir)) {
            $fora = Contact::where('contacts.business_id', $businessId)->find($incluir, ['contacts.id', 'contacts.name']);
            $fora === null ?: $lista->push($fora);
        }

        return $lista;
    }

    /**
     * Por veículo: o maior km já anotado e a OS que está aberta. `$exceto` tira a OS que está sendo editada.
     *
     * @return array{km:array<int,int>, aberta:array<int,int>}
     */
    public function historico(int $businessId, ?int $exceto = null): array
    {
        $ordens = fn () => ServiceOrder::query()->where('business_id', $businessId)
            ->when($exceto !== null, fn ($q) => $q->where('id', '!=', $exceto))->groupBy('vehicle_id')->toBase();

        return [
            'km' => $ordens()->where('status', '!=', 'cancelada')->whereNotNull('mileage_at_service')
                ->selectRaw('vehicle_id, MAX(mileage_at_service) AS km')->pluck('km', 'vehicle_id')->map(fn ($km) => (int) $km)->all(),
            // Quem manda é a etapa; a OS fora do fluxo vale pelo status (mesma regra da aba Ordens de serviço).
            'aberta' => $ordens()
                ->where(fn ($w) => $w->whereIn('current_stage_id', DB::table('sale_process_stages')->where('is_terminal', false)->select('id'))
                    ->orWhere(fn ($s) => $s->whereNull('current_stage_id')->whereNotIn('status', self::STATUS_FINAIS)))
                ->selectRaw('vehicle_id, MAX(id) AS os')->pluck('os', 'vehicle_id')->map(fn ($os) => (int) $os)->all(),
        ];
    }

    /**
     * `boxes`: os cadastrados na Gestão (função `equipe`). Sem cadastro, a tela aceita texto e sugere os já usados.
     *
     * @return array{mecanicos:list<array{id:int,nome:string}>, boxes:list<string>, boxes_usados:list<string>}
     */
    public function quemEOnde(int $businessId, ?int $mecanicoAtual = null): array
    {
        $pessoas = $this->opcoes->buscar($businessId, 'usuario', '', self::MAX_PESSOAS);
        if ($mecanicoAtual !== null && ! in_array($mecanicoAtual, array_column($pessoas, 'id'), true)) {
            foreach ($this->opcoes->nomes($businessId, 'users', [$mecanicoAtual]) as $id => $nome) {
                $pessoas[] = ['id' => (int) $id, 'nome' => trim((string) $nome)];
            }
        }

        return [
            'mecanicos'    => array_map(fn (array $p) => ['id' => $p['id'], 'nome' => $p['nome'] !== '' ? $p['nome'] : "Usuário {$p['id']}"], $pessoas),
            'boxes'        => $this->recursos->ligado($businessId, 'equipe')
                ? array_values(array_map('strval', (array) $this->recursos->ajuste($businessId, 'boxes'))) : [],
            'boxes_usados' => array_values(ServiceOrder::query()->where('business_id', $businessId)
                ->whereNotNull('box_label')->where('box_label', '!=', '')->distinct()->orderBy('box_label')
                ->limit(self::MAX_PESSOAS)->pluck('box_label')->map(fn ($b) => (string) $b)->all()),
        ];
    }
}
