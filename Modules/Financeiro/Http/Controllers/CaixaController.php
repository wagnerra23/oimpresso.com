<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Controllers;

use App\CashRegister;
use App\Http\Controllers\Controller;
use App\Util\OtelHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Financeiro\Services\TituloAutoService;

/**
 * Tela /financeiro/caixa — wrapper Inertia sobre cash_registers core UltimatePOS.
 *
 * Wagner 2026-05-21 Fase 6 deprecação legacy (Soft wrapper). NÃO migra dados —
 * reusa tabela `cash_registers` + `cash_register_transactions` do core.
 * Apenas adiciona view Inertia bonita + entrada no sidebar Financeiro pra Larissa
 * descobrir histórico de fechamentos sem precisar voltar à tela POS.
 *
 * Lifecycle real (abrir/fechar caixa) CONTINUA na header POS (`/sells/pos/create`)
 * via `CashRegisterController` core. Esta tela é READ-ONLY (histórico + atual).
 *
 * Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL): `business_id` lido de
 * `session('user.business_id')`, filtra SQL explícito.
 *
 * Permission gate: `view_cash_register` (mesmo do CashRegisterController core).
 *
 * Endpoints:
 *  - GET /financeiro/caixa → Inertia render
 *
 * Reversibilidade: deletar este Controller + Page Inertia + rota + entrada
 * sidebar não afeta NADA do POS/core. Nenhuma migration, nenhuma mudança em
 * cash_registers table.
 */
class CaixaController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:view_cash_register');
    }

    public function index(Request $request): Response
    {
        $businessId = (int) session('user.business_id');

        return OtelHelper::spanBiz('financeiro.caixa.index', function () use ($businessId, $request) {
            $statusFilter = $request->query('status'); // null|'open'|'close'
            $limit = (int) ($request->query('limit') ?? 50);
            $limit = max(10, min(200, $limit)); // clamp [10, 200]

            // UC-VLOJ-733: a loja do turno. A coluna `cash_registers.location_id` existe desde a migration
            // 2019_09_04_163141; onde ela falta (banco antigo, 2026-05-21) a tela segue com o traço.
            $temLoja = Schema::hasColumn('cash_registers', 'location_id');
            $query = DB::table('cash_registers as cr')
                ->where('cr.business_id', $businessId)
                ->leftJoin('users as u', 'u.id', '=', 'cr.user_id')
                ->select(
                    'cr.id',
                    'cr.status',
                    'cr.created_at as open_time',
                    'cr.closed_at as close_time',
                    'cr.closing_amount',
                    'cr.total_card_slips',
                    'cr.total_cheques',
                    'cr.closing_note',
                    'cr.user_id',
                    DB::raw("TRIM(CONCAT(COALESCE(u.first_name,''),' ',COALESCE(u.last_name,''))) as user_name")
                )
                ->when($temLoja, fn ($q) => $q->leftJoin('business_locations as bl', fn ($j) => $j->on('bl.id', '=', 'cr.location_id')->on('bl.business_id', '=', 'cr.business_id'))
                    ->addSelect(['cr.location_id', 'bl.name as location_name']));

            // Quem é de uma loja vê os turnos dela, na lista e no total do topo.
            $lojas = $temLoja ? $this->lojasDaPessoa($businessId, $request->user()) : null;
            $soDelas = fn ($q, string $coluna) => $lojas === null ? $q : $q->where(fn ($q) => $q->whereIn($coluna, $lojas)->orWhereNull($coluna));
            $soDelas($query, 'cr.location_id');

            if ($statusFilter === 'open' || $statusFilter === 'close') {
                $query->where('cr.status', $statusFilter);
            }

            // ADR 0183 PR C — pre-fetch fin_titulos gerados (origem='caixa') pra
            // mostrar status integração ✅/⚠️ por caixa sem N+1. Single query
            // agregada por business + IDs de caixas listados.
            $caixaIds = $query->pluck('cr.id');
            $titulosByCaixa = DB::table('fin_titulos')
                ->where('business_id', $businessId)
                ->where('origem', 'caixa')
                ->whereIn('origem_id', $caixaIds)
                ->whereNull('deleted_at')
                ->select('id', 'origem_id', 'status', 'valor_total')
                ->get()
                ->keyBy('origem_id');

            // US-FIN-099: sobra e falta gravadas no fechamento, na empresa que ligou a função.
            $conferencia = app(\Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::class)->ligado($businessId, 'caixa_conferencia');
            $conferidos = $conferencia ? app(\Modules\Financeiro\Services\Recursos\MovimentoDoCaixa::class)->conferencias($businessId, $caixaIds->all(), $request->user()) : [];

            $caixas = $query
                ->orderByDesc('cr.created_at')
                ->limit($limit)
                ->get()
                ->map(function ($row) use ($titulosByCaixa, $conferidos) {
                    // Soma transações por método (consulta agregada — N+1 OK pra ≤200 rows).
                    //
                    // Fix Wagner 2026-05-21 (PR após #1373): `cash_register_transactions`
                    // (migration 2018_01_31_125836) NÃO tem coluna `parent_id` — só id,
                    // cash_register_id, amount, pay_method, type, transaction_type,
                    // transaction_id, timestamps. `->whereNull('parent_id')` causava
                    // SQLSTATE[42S22] Unknown column → 500 server error.
                    //
                    // Lógica anterior tentava ignorar estornos via parent_id (pattern
                    // de `transactions` core que tem `return_parent_id`/`transfer_parent_id`).
                    // Pra cash_register_transactions não há campo equivalente — estornos
                    // viram registros novos com `type=debit`/`type=credit` invertidos.
                    // Overcount minimal (estornos raros nesta tabela). US-FIN-CAIXA-ESTORNOS
                    // (futuro) pode refinar via heurística de `transaction_id` cruzado.
                    $totals = DB::table('cash_register_transactions')
                        ->where('cash_register_id', $row->id)
                        ->selectRaw('
                            SUM(CASE WHEN type="credit" THEN amount ELSE 0 END) as total_credit,
                            SUM(CASE WHEN type="debit" THEN amount ELSE 0 END) as total_debit
                        ')
                        ->first();

                    return [
                        'id' => (int) $row->id,
                        'status' => (string) $row->status,
                        'open_time' => $row->open_time,
                        'close_time' => $row->close_time,
                        'closing_amount' => (float) $row->closing_amount,
                        'total_credit' => (float) ($totals->total_credit ?? 0.0),
                        'total_debit' => (float) ($totals->total_debit ?? 0.0),
                        'total_card_slips' => (int) ($row->total_card_slips ?? 0),
                        'total_cheques' => (int) ($row->total_cheques ?? 0),
                        'closing_note' => $row->closing_note,
                        'user_id' => (int) ($row->user_id ?? 0),
                        'user_name' => trim((string) ($row->user_name ?? '')) ?: '—',
                        'conferencia' => $conferidos[(int) $row->id] ?? null,
                        'location_id' => (int) ($row->location_id ?? 0),
                        'location_name' => (string) (($row->location_name ?? '') ?: '—'), // turno aberto sem loja
                        // ADR 0183 PR C — status integração com fin_titulos
                        'fin_titulo_id'      => isset($titulosByCaixa[$row->id]) ? (int) $titulosByCaixa[$row->id]->id : null,
                        'fin_titulo_status'  => isset($titulosByCaixa[$row->id]) ? (string) $titulosByCaixa[$row->id]->status : null,
                        'fin_titulo_valor'   => isset($titulosByCaixa[$row->id]) ? (float) $titulosByCaixa[$row->id]->valor_total : null,
                        // 'lancado' = ✅ ja gerou fin_titulo
                        // 'pendente' = ⚠️ caixa fechado mas sem fin_titulo (pre-Observer ou skip silencioso)
                        // 'nao_aplicavel' = caixa aberto (lifecycle ainda não fechou)
                        'integracao_status'  => isset($titulosByCaixa[$row->id])
                            ? 'lancado'
                            : ((string) $row->status === 'close' ? 'pendente' : 'nao_aplicavel'),
                    ];
                });

            // Total agregado pra cards do topo
            // closure D-14: por business, não muda com filtro — pula no partial reload
            $stats = function () use ($businessId, $soDelas) {
                $row = $soDelas(DB::table('cash_registers'), 'location_id')
                    ->where('business_id', $businessId)
                    ->selectRaw('
                        COUNT(*) as total_caixas,
                        SUM(CASE WHEN status="open" THEN 1 ELSE 0 END) as caixas_abertos,
                        SUM(CASE WHEN status="close" THEN closing_amount ELSE 0 END) as soma_fechamentos
                    ')
                    ->first();

                return [
                    'total_caixas' => (int) ($row->total_caixas ?? 0),
                    'caixas_abertos' => (int) ($row->caixas_abertos ?? 0),
                    'soma_fechamentos' => (float) ($row->soma_fechamentos ?? 0.0),
                ];
            };

            return Inertia::render('Financeiro/Caixa/Index', [
                'caixas' => $caixas->values(),
                'stats' => $stats,
                'conferencia' => $conferencia,
                'filters' => [
                    'status' => $statusFilter,
                    'limit' => $limit,
                ],
                'links' => [
                    // Atalho pro POS legacy onde de fato abre/fecha caixa.
                    'pos_create' => '/pos/create',
                    'cash_register_legacy' => '/cash-register',
                ],
            ]);
        }, ['op' => 'index']);
    }

    /** @return list<int>|null null = todas; a regra é a da empresa (`conferir_loja`) ou a do Financeiro (`por_loja`) */
    private function lojasDaPessoa(int $businessId, ?\App\User $quem): ?array
    {
        $doFinanceiro = $quem !== null && app(\Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::class)->ligado($businessId, 'por_loja')
            ? $quem->permitted_locations($businessId) : 'all';

        return $doFinanceiro === 'all' ? \App\Services\Acesso\LojasPermitidas::de($quem) : array_map(intval(...), (array) $doFinanceiro);
    }

    /**
     * ADR 0183 PR C — Backfill manual de caixas antigos pré-Observer.
     *
     * POST /financeiro/caixa/{id}/lancar
     *
     * Lança 1 fin_titulo retroativo pra um caixa específico que está fechado
     * mas não foi processado pelo Observer (P5 — caixa pré-deploy do ADR 0183).
     *
     * Idempotente — re-clicar não duplica (TituloAutoService skip se já existe).
     *
     * Permission: financeiro.lancamentos.create (R7 do ADR).
     */
    public function lancar(Request $request, int $id, TituloAutoService $service): RedirectResponse
    {
        abort_unless(
            auth()->user()->can('financeiro.lancamentos.create')
            || auth()->user()->can('superadmin'),
            403,
            'Sem permissão pra lançar título manualmente'
        );

        $businessId = (int) session('user.business_id');

        $cr = CashRegister::where('business_id', $businessId)
            ->where('id', $id)
            ->where('status', 'close')
            ->first();

        abort_unless($cr, 404, 'Caixa não encontrado ou não está fechado');

        $titulo = $service->sincronizarDeCashRegister($cr);

        return back()->with(
            'success',
            $titulo
                ? "fin_titulo #{$titulo->id} criado/encontrado pra caixa #{$cr->id}"
                : 'Caixa vazio ou sem movimentação — nenhum título gerado'
        );
    }
}
