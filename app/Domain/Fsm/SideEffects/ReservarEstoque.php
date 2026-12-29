<?php

declare(strict_types=1);

namespace App\Domain\Fsm\SideEffects;

use App\Contracts\Assistencia\OrdemDeAssistencia;
use App\Domain\Fsm\Contracts\SideEffectInterface;
use App\Domain\Fsm\Models\StockReservation;
use App\Domain\Inventory\Services\BomResolver;
use App\Transaction;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Scopes\ScopeByBusiness;

/**
 * Cria stock_reservations active SEM mexer em variation_location_details.qty_available.
 *
 * Payload esperado:
 *   [
 *     'items' => [
 *        ['product_id' => N, 'variation_id' => N, 'location_id' => N, 'qty' => float],
 *        ...
 *     ],
 *     'expires_in_days' => 30  // opcional, default 30
 *   ]
 *
 * Multi-tenant Tier 0 (ADR 0093) — usa $subject->business_id (NUNCA session).
 *
 * V2 (US-INV-003): pra cada item do payload, chama BomResolver. Se o produto
 * é kit (product_bom) OU combo legacy, cria 1 stock_reservation POR COMPONENTE-FOLHA
 * em vez de 1 reserva pro produto pai. Comportamento legacy preservado pra
 * produtos simples (1 row resolvida → 1 reserva).
 *
 * Idempotente: skip linha se já existe reserva active da mesma transaction
 * com mesmo (product_id, variation_id, location_id) — evita duplicação em
 * re-execução de FSM action.
 *
 * Sem `payload.items`, os itens vêm do próprio sujeito: as linhas da venda ({@see itensDaVenda}) ou
 * as peças da OS de assistência ({@see itensDaOs}, UC-JSP-11).
 */
class ReservarEstoque implements SideEffectInterface
{
    public function __construct(private ?BomResolver $bomResolver = null)
    {
        // Permite injeção (Container) E uso direto (new ReservarEstoque)
        // pra compat com chamadas existentes em FSM ExecuteStageActionService.
        $this->bomResolver ??= app(BomResolver::class);
    }

    public function execute(Model $subject, array $payload = []): void
    {
        $items = $payload['items'] ?? [];
        $daOs = $items === [] && $subject instanceof OrdemDeAssistencia;
        if ($items === []) {
            $items = $subject instanceof OrdemDeAssistencia ? $this->itensDaOs($subject) : $this->itensDaVenda($subject);
        }
        $this->gravar($subject, $this->porComponente((int) $subject->business_id, $items, $daOs), (int) ($payload['expires_in_days'] ?? 30));
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  bool  $daOs  peças da OS: só entra o que tem saldo próprio
     * @return array<string, array{product_id:int, variation_id:int, location_id:int, qty:float}>
     */
    private function porComponente(int $businessId, array $items, bool $daOs): array
    {
        // Soma por (produto, variação, local) antes de reservar. Desde a decisão [W] 2026-12-15 (1A)
        // a venda pode ter o mesmo produto em mais de uma linha (a mesma lona em duas medidas), e
        // dois kits podem ter o mesmo componente. Sem somar, a checagem de idempotência abaixo
        // reservaria só a primeira linha.
        $porComponente = [];
        foreach ($items as $item) {
            $locationId = (int) $item['location_id'];

            // Resolve BOM — produto simples retorna 1 row (ele mesmo);
            // kit retorna N rows (componentes-folha).
            $resolved = $this->bomResolver->resolve(
                businessId: $businessId,
                productId: (int) $item['product_id'],
                variationId: (int) $item['variation_id'],
                qtyParent: (float) $item['qty']
            );

            foreach ($resolved as $componentRow) {
                $compProductId = (int) $componentRow['product_id'];
                $compVariationId = (int) ($componentRow['variation_id'] ?? 0);
                $chave = $compProductId.'|'.$compVariationId.'|'.$locationId;
                $porComponente[$chave] ??= [
                    'product_id' => $compProductId,
                    'variation_id' => $compVariationId,
                    'location_id' => $locationId,
                    'qty' => 0.0,
                ];
                $porComponente[$chave]['qty'] += (float) $componentRow['qty'];
            }
        }

        if ($daOs && $porComponente !== []) {
            // Só o que tem saldo próprio. O filtro vem depois do BomResolver: o kit não controla estoque,
            // os componentes dele sim.
            $comSaldo = DB::table('products')->where('business_id', $businessId)
                ->whereIn('id', array_column($porComponente, 'product_id'))
                ->where('enable_stock', 1)->where('type', '!=', 'combo')->pluck('id')->flip();
            $porComponente = array_filter($porComponente, fn (array $c): bool => $comSaldo->has($c['product_id']));
        }

        return $porComponente;
    }

    /** @param array<string, array{product_id:int, variation_id:int, location_id:int, qty:float}> $porComponente */
    private function gravar(Model $subject, array $porComponente, int $expiresInDays = 30): void
    {
        $businessId = (int) $subject->getAttribute('business_id');
        $transactionId = $subject->getKey();
        $expiresAt = Carbon::now()->addDays($expiresInDays);
        $temTipo = StockReservation::temTipoDoSujeito();
        foreach ($porComponente as $componente) {
            $compProductId = $componente['product_id'];
            $compVariationId = $componente['variation_id'];
            $locationId = $componente['location_id'];
            $compQty = $componente['qty'];

            // Idempotência: pula se já reservou esse componente nesta transaction.
            // Use withoutGlobalScope + business_id explícito porque side-effect
            // pode rodar em job/CLI sem session (ADR 0093 §Job assíncrono).
            $exists = StockReservation::filtrarPorSujeito(StockReservation::withoutGlobalScope(ScopeByBusiness::class), $subject)
                ->where('product_id', $compProductId)
                ->where('variation_id', $compVariationId)
                ->where('location_id', $locationId)
                ->where('status', StockReservation::STATUS_ACTIVE)
                ->exists();

            if ($exists) {
                continue;
            }

            StockReservation::create([
                'business_id' => $businessId,
                'transaction_id' => $transactionId,
                ...($temTipo ? ['subject_type' => StockReservation::tipoDoSujeito($subject)] : []),
                'product_id' => $compProductId,
                'variation_id' => $compVariationId,
                'location_id' => $locationId,
                'qty_reserved' => $compQty,
                'status' => StockReservation::STATUS_ACTIVE,
                'expires_at' => $expiresAt,
            ]);
        }
    }

    /**
     * Sem `payload.items`, a reserva usa as linhas da própria venda (decisão [W] 2026-11-26:
     * a reserva acontece sem mexer na tela de Venda, que não manda a lista).
     *
     * - Só venda (`type = sell`) ainda não finalizada. A venda finalizada já baixou o estoque
     *   pelo núcleo; reservar depois dela contaria a mesma quantidade duas vezes.
     * - Só linha raiz (`parent_sell_line_id` nulo): os componentes de kit/combo vêm do
     *   BomResolver, e modificador não é estoque. O insumo ligado ao modificador (UC-MODIF-08) não
     *   reserva: sai quando a venda finaliza.
     * - Só produto que controla estoque, e só o que ainda está vendido (quantidade − devolvida).
     * - O local é o da venda.
     *
     * O encerramento da reserva quando a saída é efetivada fica no ReservaDaVendaObserver.
     *
     * @return list<array{product_id:int, variation_id:int, location_id:int, qty:float}>
     */
    private function itensDaVenda(Model $subject): array
    {
        if (! $subject instanceof Transaction || $subject->type !== 'sell') {
            return [];
        }
        if ((string) $subject->getAttribute('status') === 'final' || empty($subject->location_id)) {
            return [];
        }

        $linhas = DB::table('transaction_sell_lines as l')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('l.transaction_id', $subject->getKey())
            ->where('p.business_id', $subject->business_id)
            ->whereNull('l.parent_sell_line_id')
            ->where('p.enable_stock', 1)
            ->get(['l.product_id', 'l.variation_id', 'l.quantity', 'l.quantity_returned']);

        $itens = [];
        foreach ($linhas as $l) {
            $qty = (float) $l->quantity - (float) ($l->quantity_returned ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $itens[] = [
                'product_id' => (int) $l->product_id,
                'variation_id' => (int) $l->variation_id,
                'location_id' => (int) $subject->location_id,
                'qty' => $qty,
            ];
        }

        return $itens;
    }

    /**
     * As peças da OS de assistência (`parts`), no local de onde a venda dela vai baixar. Quem lê as peças
     * é a própria OS ({@see OrdemDeAssistencia::contaDaVenda()}), para a reserva e a baixa saírem da mesma conta e do mesmo local.
     * OS com venda ativa já baixou o estoque: não reserva.
     *
     * @return list<array{product_id:int, variation_id:int, location_id:int, qty:float}>
     */
    private function itensDaOs(Model&OrdemDeAssistencia $os): array
    {
        return $this->vendasAtivas($os)->exists() ? [] : $this->pecasDaOs($os);
    }

    private function vendasAtivas(Model&OrdemDeAssistencia $os): Builder
    {
        return DB::table('transactions as t')->where('t.business_id', $os->getAttribute('business_id'))
            ->where('t.repair_job_sheet_id', $os->getKey())->where('t.type', 'sell')->where('t.status', 'final')
            ->whereNull('t.cancelled_at');
    }

    /** @return list<array{product_id:int, variation_id:int, location_id:int, qty:float}> */
    private function pecasDaOs(Model&OrdemDeAssistencia $os): array
    {
        $os = $os->fresh() ?? $os; // as peças podem ter mudado em outra tela
        $conta = $os->contaDaVenda();
        if ($conta['local_id'] === null) {
            return [];
        }

        return array_map(fn (array $p): array => [
            'product_id' => $p['product_id'], 'variation_id' => $p['variation_id'],
            'location_id' => $conta['local_id'], 'qty' => $p['quantidade'],
        ], $conta['pecas']);
    }

    /**
     * O que a OS usa e as vendas ativas dela não baixaram, por variação (UC-JSP-12). A conta é feita na peça
     * da OS, antes de abrir o kit, porque a linha da venda também é do kit. O local não entra: a venda pode
     * sair de outro local, e a peça é uma só.
     *
     * @return array<int, float>
     */
    public function foraDaVenda(Model&OrdemDeAssistencia $os): array
    {
        $vendido = $this->vendasAtivas($os)->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')
            ->whereNull('l.parent_sell_line_id')->groupBy('l.variation_id')
            ->selectRaw('l.variation_id, SUM(l.quantity) as qtd')->pluck('qtd', 'variation_id');

        $faltam = [];
        foreach ($this->pecasDaOs($os) as $peca) {
            $peca['qty'] = round($peca['qty'] - (float) ($vendido[$peca['variation_id']] ?? 0), 4);
            if ($peca['qty'] > 0) {
                $faltam[] = $peca;
            }
        }

        $porVariacao = [];
        foreach ($this->porComponente((int) $os->getAttribute('business_id'), $faltam, true) as $c) {
            $porVariacao[$c['variation_id']] = ($porVariacao[$c['variation_id']] ?? 0.0) + $c['qty'];
        }

        return $porVariacao;
    }

    /**
     * Refaz a reserva da OS quando as peças ou o local mudam depois da aprovação (UC-JSP-11).
     *
     * Quem decide é o fluxo configurado: só age se a última ação de estoque executada na OS foi a de
     * reservar. OS fora do fluxo, ainda não aprovada, concluída, cancelada ou com o efeito desligado
     * na ação fica como está. Exceção: a OS concluída no fluxo que é reaberta (`$reaberta`) baixa de novo a
     * peça que a venda cancelada devolveu, porque ela continua no aparelho (UC-JSP-12).
     */
    public function ajustarPelaOs(Model&OrdemDeAssistencia $os, bool $reaberta = false): void
    {
        if (empty($os->getAttribute('current_stage_id')) || ! Schema::hasTable('stock_reservations')) {
            return;
        }

        DB::transaction(function () use ($os, $reaberta): void {
            // Mesma trava do ExecuteStageActionService: não corre junto com concluir ou cancelar.
            DB::table('repair_job_sheets')->where('business_id', $os->getAttribute('business_id'))->where('id', $os->getKey())
                ->lockForUpdate()->value('id');

            // O histórico guarda só o id do sujeito; o processo da etapa atual separa a OS da venda de mesmo id.
            $ultima = DB::table('sale_stage_history as h')
                ->join('sale_stage_actions as a', 'a.id', '=', 'h.action_id')
                ->join('sale_process_stages as s', 's.id', '=', 'a.stage_id')
                ->where('h.business_id', $os->getAttribute('business_id'))->where('h.transaction_id', $os->getKey())
                ->where('s.process_id', fn ($q) => $q->select('process_id')->from('sale_process_stages')->where('id', $os->getAttribute('current_stage_id')))
                ->whereIn('a.side_effect_class', [self::class, ConsumirEstoque::class, LiberarReserva::class])
                ->orderByDesc('h.id')->first(['a.side_effect_class', 'a.side_effect_payload']);
            if ($reaberta && $ultima?->side_effect_class === ConsumirEstoque::class) {
                $this->baixarDeNovo($os);

                return;
            }
            if ($ultima === null || $ultima->side_effect_class !== self::class) {
                return;
            }

            app(LiberarReserva::class)->execute($os, ['refazendo' => true]); // a OS segue valendo: a peça com número fica nela
            $config = json_decode((string) $ultima->side_effect_payload, true);
            $this->execute($os, is_array($config) ? array_diff_key($config, ['items' => 1]) : []);
        });
    }

    /**
     * Só a diferença entre o que a OS usa e o que segue baixado pela execução: repetir não baixa de novo.
     * OS que nunca teve reserva (efeito desligado, ou concluída antes de a reserva existir) não é tocada.
     */
    private function baixarDeNovo(Model&OrdemDeAssistencia $os): void
    {
        $reservas = fn () => StockReservation::filtrarPorSujeito(DB::table('stock_reservations'), $os);
        if ($this->vendasAtivas($os)->exists() || ! $reservas()->exists()) {
            return;
        }
        $baixado = $reservas()->where('status', StockReservation::STATUS_CONSUMED)
            ->groupBy('variation_id')->selectRaw('variation_id, SUM(qty_reserved) as qtd')->pluck('qtd', 'variation_id')
            ->map(fn ($qtd): float => (float) $qtd)->all();

        $faltam = [];
        foreach ($this->porComponente((int) $os->getAttribute('business_id'), $this->pecasDaOs($os), true) as $chave => $c) {
            $coberto = min($c['qty'], $baixado[$c['variation_id']] ?? 0.0);
            $c['qty'] = round($c['qty'] - $coberto, 4);
            if ($c['qty'] > 0) {
                $faltam[$chave] = $c;
            }
        }
        if ($faltam !== []) {
            $this->gravar($os, $faltam);
            app(ConsumirEstoque::class)->execute($os);
        }
    }
}
