<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\Contas\ContasDoNucleo;
use App\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Models\ExtratoLancamento;

/**
 * Tela /financeiro/extrato/{contaBancariaId}.
 *
 * Lista lançamentos de extrato bancário sincronizados via Banking API
 * (hoje só Inter; futuro Sicoob/BTG/Cora). Filtro período padrão últimos
 * 30 dias. Job `SyncBankStatementsJob` roda diário 07:00 BRT.
 *
 * Pattern: ADR 0029 (Inertia + React + UPos).
 *
 * @see US-RB-046
 */
class ExtratoController extends Controller
{
    /**
     * Gate de permissão (Camada 3 Spatie). Até 2026-09-23 este controller não
     * verificava permissão nenhuma — rota e FormRequest só exigiam login.
     * O escopo por business_id segue no corpo dos métodos; isto fecha o acesso
     * DENTRO da empresa. Admin#{biz} passa pelo Gate::before (AuthServiceProvider).
     */
    public function __construct()
    {
        $this->middleware('can:financeiro.extrato.view');
    }

    /**
     * Contas que esta pessoa pode ver: a mesma regra por local da lista em Contas bancárias.
     *
     * @return Builder<ContaBancaria>
     */
    private function contasVisiveis(int $businessId, User $user): Builder
    {
        return ContaBancaria::where('business_id', $businessId)
            ->whereIn('account_id', app(ContasDoNucleo::class)->consulta($businessId, $user)->groupBy('accounts.id')->pluck('id'));
    }

    /**
     * Ponto de entrada SEM id: /financeiro/extrato.
     * O sidebar/topnav apontam pra /financeiro/extrato (sem contaBancariaId), mas a
     * tela de detalhe exige id numérico (extrato.index com whereNumber) → 404 (bug B4).
     * Resolve pra primeira conta do business e redireciona; se não há conta, manda
     * cadastrar (com flash) — sem fallback silencioso (Log::warning antes do redirect).
     */
    public function selecionar(Request $request): RedirectResponse
    {
        $businessId = (int) $request->session()->get('user.business_id');

        $conta = $this->contasVisiveis($businessId, $request->user())
            ->orderBy('id')
            ->first();

        if ($conta === null) {
            Log::warning('Financeiro/Extrato: business sem conta bancária ao abrir /financeiro/extrato', [
                'business_id' => $businessId,
            ]);

            return redirect('/financeiro/contas-bancarias')
                ->with('warning', 'Cadastre uma conta bancária para visualizar o extrato.');
        }

        return redirect('/financeiro/extrato/' . $conta->id);
    }

    public function index(Request $request, int $contaBancariaId): Response|\Illuminate\Http\Response
    {

        // Session key canônica UPOS `user.business_id` (B5 — padroniza com o resto do módulo).
        $businessId = (int) $request->session()->get('user.business_id');

        // Antes de tudo, inclusive no partial reload: os lançamentos vêm em pedido separado, sem passar pela conta.
        abort_unless($this->contasVisiveis($businessId, $request->user())->whereKey($contaBancariaId)->exists(), 404);

        // closure D-14: conta é por business (header), não muda com filtro de
        // período — pula no partial reload. Load cheio avalia normal (404 guard
        // do firstOrFail preservado; no partial, lancamentos seguem scoped por
        // business_id + conta_bancaria_id — sem vazamento cross-tenant).
        $loadConta = fn () => ContaBancaria::where('business_id', $businessId)
            ->where('id', $contaBancariaId)
            ->with('account:id,name,account_number')
            ->firstOrFail();

        $from = $request->date('from') ?? Carbon::now()->subDays(30)->startOfDay();
        $to   = $request->date('to')   ?? Carbon::now()->endOfDay();

        // Wave 17 D6+D9 — lancamentos LIMIT 500 + totais agregados são pesados (range scan).
        // Inertia::defer + OtelHelper::spanBiz pra observabilidade per-business.
        $doPeriodo = fn () => ExtratoLancamento::where('business_id', $businessId)
            ->where('conta_bancaria_id', $contaBancariaId)
            ->whereBetween('data', [$from->toDateString(), $to->toDateString()]);

        $loadLancamentos = function () use ($contaBancariaId, $doPeriodo) {
            return \App\Util\OtelHelper::spanBiz('financeiro.extrato.lancamentos', function () use ($doPeriodo) {
                return $doPeriodo()
                    ->orderByDesc('data')
                    ->orderByDesc('id')
                    ->limit(500)
                    ->get()
                    ->map(fn (ExtratoLancamento $e) => [
                        'id'                    => $e->id,
                        'data'                  => $e->data->toDateString(),
                        'valor'                 => (float) $e->valor,
                        'tipo'                  => $e->tipo,
                        'descricao'             => $e->descricao,
                        'contraparte_documento' => $e->contraparte_documento,
                        'contraparte_nome'      => $e->contraparte_nome,
                    ]);
            }, ['op' => 'lancamentos_range', 'conta_id' => $contaBancariaId]);
        };

        return Inertia::render('Financeiro/Extrato/Index', [
            'conta' => function () use ($loadConta) {
                $conta = $loadConta();

                return [
                    'id'                  => $conta->id,
                    'nome'                => $conta->nome,
                    'banco_nome'          => $conta->banco_nome,
                    'numero_conta'        => $conta->numero_conta,
                    'saldo_cached'        => $conta->saldo_cached,
                    'saldo_atualizado_em' => $conta->saldo_atualizado_em?->toIso8601String(),
                ];
            },
            'filtros' => [
                'from' => $from->toDateString(),
                'to'   => $to->toDateString(),
            ],

            // Lazy: deferred — frontend wrap em <Deferred data="lancamentos" fallback={skeleton}>.
            'lancamentos' => Inertia::defer($loadLancamentos),

            // Totais somados no banco, do período inteiro: a lista para em 500 linhas, o total não.
            'totais' => Inertia::defer(function () use ($doPeriodo) {
                $t = $doPeriodo()->toBase()
                    ->selectRaw("COALESCE(SUM(CASE WHEN tipo = 'C' THEN valor ELSE 0 END), 0) AS creditos")
                    ->selectRaw("COALESCE(SUM(CASE WHEN tipo = 'D' THEN valor ELSE 0 END), 0) AS debitos")
                    ->selectRaw('COUNT(*) AS n')
                    ->first();

                return [
                    'creditos' => round((float) $t->creditos, 2),
                    'debitos'  => round((float) $t->debitos, 2),
                    'count'    => (int) $t->n,
                ];
            }),
        ]);
    }
}
