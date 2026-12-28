<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services;

use App\Contracts\Financeiro\CobrancaDasVendas;
use App\Domain\Fsm\Models\SaleProcessStage;
use App\Scopes\ScopeByBusiness;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Entities\Vehicle;

/**
 * A aba Ordens de serviço: todas as OS da empresa, inclusive as entregues. Só leitura.
 *
 * O Pátio mostra o que está na oficina agora; aqui a pessoa acha qualquer OS. "Atrasada" e
 * "a receber" seguem a mesma regra do cartão do Pátio, para os dois números não brigarem.
 *
 * Tier 0 (ADR 0093): OS e itens passam pelo escopo da empresa da sessão; etapas e cobrança recebem
 * o business_id explícito.
 */
final class ListaDeOrdens
{
    public const SITUACOES = ['abertas', 'atrasadas', 'receber', 'entregues', 'todas'];

    private const STATUS_FINAIS = ['concluida', 'cancelada', 'entregue'];

    private const POR_PAGINA = 25;

    /** @var Collection<int, SaleProcessStage>|null */
    private ?Collection $etapas = null;

    /** @var array{ids: list<int>|null}|null */
    private ?array $aReceber = null;

    public function __construct(private CobrancaDasVendas $cobranca)
    {
    }

    /**
     * A página pedida e o total do filtro inteiro (não só da página).
     *
     * @return array{pagina: LengthAwarePaginator, total: float}
     */
    public function listar(int $businessId, ?Authorizable $usuario, string $situacao, string $q, ?int $mecanico): array
    {
        $consulta = $this->daSituacao($businessId, $usuario, $situacao)
            ->when($mecanico !== null, fn (Builder $qb) => $qb->where('assigned_user_id', $mecanico));
        self::buscar($consulta, $q);

        // Mesma soma do accessor total_items (itens não excluídos), feita uma vez no banco.
        $total = round((float) ServiceOrderItem::query()
            ->whereIn('service_order_id', (clone $consulta)->select('service_orders.id'))
            ->sum('valor_total'), 2);

        $pagina = $consulta
            ->with(['vehicle', 'contact:id,name', 'assignedUser:id,first_name,last_name,surname'])
            ->withSum('items as itens_total', 'valor_total')
            ->when($situacao === 'atrasadas', fn (Builder $qb) => $qb->orderBy('expected_completion'))
            ->orderByDesc('id')
            ->paginate(self::POR_PAGINA)
            ->withQueryString()
            ->through(fn (ServiceOrder $os) => $this->linha($os, $businessId));

        return ['pagina' => $pagina, 'total' => $total];
    }

    /**
     * Quantas OS há em cada situação, sem busca nem filtro. "receber" é null para quem não vê contas
     * a receber: a tela esconde a opção em vez de mostrar zero.
     *
     * @return array<string, int|null>
     */
    public function contagens(int $businessId, ?Authorizable $usuario): array
    {
        $n = [];
        foreach (self::SITUACOES as $situacao) {
            $n[$situacao] = $situacao === 'receber' && $this->idsAReceber($businessId, $usuario) === null
                ? null
                : $this->daSituacao($businessId, $usuario, $situacao)->count();
        }

        return $n;
    }

    /**
     * OS em aberto da empresa, para a aba Veículos dizer quem está na oficina.
     *
     * @return Builder<ServiceOrder>
     */
    public function abertasDaEmpresa(int $businessId): Builder
    {
        return $this->abertas(ServiceOrder::query(), $businessId);
    }

    /** @return array{id:int, etapa:string|null, cor:string|null} */
    public function etapaDaOs(ServiceOrder $os, int $businessId): array
    {
        $etapa = $this->etapas($businessId)->firstWhere('id', $os->getAttribute('current_stage_id'));

        return [
            'id'    => (int) $os->id,
            'etapa' => $etapa?->name ?? (ServiceOrder::ROTULOS_DE_STATUS[$os->status] ?? null),
            'cor'   => $etapa?->color,
        ];
    }

    /**
     * Todas as OS de um veículo, da entrada mais recente para a mais antiga.
     *
     * @return list<array<string, mixed>>
     */
    public function doVeiculo(Vehicle $veiculo, int $businessId, bool $comValor): array
    {
        return array_values(ServiceOrder::query()
            ->where('vehicle_id', $veiculo->id)
            ->with(['contact:id,name', 'assignedUser:id,first_name,last_name,surname'])
            ->withSum('items as itens_total', 'valor_total')
            ->orderByDesc('entered_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (ServiceOrder $os) use ($veiculo, $businessId, $comValor): array {
                $linha = $this->linha($os->setRelation('vehicle', $veiculo), $businessId);

                return [
                    'id'      => $linha['id'],
                    'servico' => $linha['servico'],
                    'etapa'   => $linha['etapa'],
                    'cor'     => $linha['cor'],
                    'aberta'  => $linha['aberta'],
                    'entrada' => $os->entered_at?->toIso8601String(),
                    'km'      => $os->mileage_at_service,
                    'total'   => $comValor ? $linha['total'] : null,
                    'tem_itens' => $linha['tem_itens'],
                ];
            })
            ->all());
    }

    /** Placa, veículo, cliente, serviço ou número (com ou sem #). Usada também pelo Pátio. */
    public static function buscar(Builder $consulta, string $q): void
    {
        $q = trim($q);
        if ($q === '') {
            return;
        }
        $like = '%' . $q . '%';
        $numero = ltrim($q, '#');
        // Marca e modelo chegaram depois do veículo; sem a migration, a busca segue pela placa.
        $temModelo = Schema::hasColumn('vehicles', 'brand') && Schema::hasColumn('vehicles', 'model');

        $consulta->where(function (Builder $w) use ($like, $numero, $temModelo) {
            if (ctype_digit($numero)) {
                $w->orWhere('id', (int) $numero);
            }
            $w->orWhereHas('vehicle', fn (Builder $v) => $v->where(fn (Builder $v2) => $v2
                ->where('plate', 'like', $like)
                ->when($temModelo, fn (Builder $v3) => $v3->orWhereRaw("concat_ws(' ', brand, model) like ?", [$like]))))
                ->orWhereHas('contact', fn (Builder $c) => $c->where('name', 'like', $like))
                ->orWhere('notes', 'like', $like);
        });
    }

    /** @return Builder<ServiceOrder> */
    private function daSituacao(int $businessId, ?Authorizable $usuario, string $situacao): Builder
    {
        $consulta = ServiceOrder::query();

        return match ($situacao) {
            'abertas'   => $this->abertas($consulta, $businessId),
            'atrasadas' => $this->abertas($consulta, $businessId)
                ->whereNotIn('status', self::STATUS_FINAIS)
                ->where('expected_completion', '<', now()),
            'receber'   => $consulta->whereIn('id', $this->idsAReceber($businessId, $usuario) ?? []),
            'entregues' => $consulta->where(fn (Builder $w) => $w
                ->whereIn('current_stage_id', $this->etapas($businessId)->where('key', 'entregue')->pluck('id'))
                ->orWhere(fn (Builder $s) => $s->whereNull('current_stage_id')->where('status', 'entregue'))),
            default     => $consulta,
        };
    }

    /**
     * Quem manda é a etapa; OS fora do fluxo vale pelo status.
     *
     * @param  Builder<ServiceOrder>  $consulta
     * @return Builder<ServiceOrder>
     */
    private function abertas(Builder $consulta, int $businessId): Builder
    {
        return $consulta->where(fn (Builder $w) => $w
            ->whereIn('current_stage_id', $this->etapas($businessId)->where('is_terminal', false)->pluck('id'))
            ->orWhere(fn (Builder $s) => $s->whereNull('current_stage_id')->whereNotIn('status', self::STATUS_FINAIS)));
    }

    /**
     * OS prontas para retirar cuja venda tem valor em aberto no Financeiro.
     *
     * @return list<int>|null null = a pessoa não vê contas a receber
     */
    private function idsAReceber(int $businessId, ?Authorizable $usuario): ?array
    {
        if ($this->aReceber !== null) {
            return $this->aReceber['ids'];
        }

        $ids = [];
        $prontas = ServiceOrder::query()
            ->whereIn('current_stage_id', $this->etapas($businessId)->where('key', 'pronto_retirada')->pluck('id'))
            ->whereNotNull('transaction_id')
            ->get(['id', 'transaction_id']);
        foreach ($prontas as $os) {
            $situacao = $this->cobranca->das($usuario, $businessId, [$os->transaction_id])['situacao'];
            if ($situacao === 'restrita') {
                $ids = null;
                break;
            }
            if ($situacao === 'aberta') {
                $ids[] = (int) $os->id;
            }
        }
        $this->aReceber = ['ids' => $ids];

        return $ids;
    }

    /** @return Collection<int, SaleProcessStage> etapas de todos os processos da empresa */
    private function etapas(int $businessId): Collection
    {
        return $this->etapas ??= SaleProcessStage::query()
            ->whereHas('process', fn ($p) => $p->withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)) // SUPERADMIN: troca o escopo pelo business_id explícito
            ->get(['id', 'key', 'name', 'color', 'is_terminal'])
            ->toBase();
    }

    /** @return array<string, mixed> */
    private function linha(ServiceOrder $os, int $businessId): array
    {
        $etapa = $this->etapas($businessId)->firstWhere('id', $os->getAttribute('current_stage_id'));
        $daOs = $this->etapaDaOs($os, $businessId);
        $final = in_array($os->status, self::STATUS_FINAIS, true);
        $aberta = $etapa !== null ? ! $etapa->is_terminal : ! $final;
        $prazo = $os->expected_completion;
        $mecanico = $os->assignedUser;
        $saida = $os->delivered_at ?? $os->completed_at;

        return [
            'id'                  => (int) $os->id,
            'placa'               => $os->vehicle?->getAttribute('plate'),
            'veiculo'             => SituacaoNoPatio::nomeDoVeiculo($os->vehicle),
            'servico'             => $os->notes,
            'cliente'             => $os->contact?->getAttribute('name'),
            'etapa'               => $daOs['etapa'],
            'cor'                 => $daOs['cor'],
            'aberta'              => $aberta,
            'expected_completion' => $prazo?->toIso8601String(),
            'is_overdue'          => $aberta && ! $final && $prazo !== null && $prazo->isPast(),
            'saida'               => $aberta ? null : $saida?->toIso8601String(),
            'mecanico'            => $mecanico === null ? null
                : (trim($mecanico->getAttribute('first_name') . ' ' . ($mecanico->getAttribute('last_name') ?? $mecanico->getAttribute('surname'))) ?: null),
            'total'               => round((float) $os->getAttribute('itens_total'), 2),
            // A soma vem nula só quando a OS não tem item: retorno em garantia soma zero e já está orçado.
            'tem_itens'           => $os->getAttribute('itens_total') !== null,
        ];
    }
}
