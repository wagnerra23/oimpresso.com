<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Controllers\Api;

use App\Http\Controllers\Api\App\FinanceiroController;
use App\Http\Controllers\Controller;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * GET /api/app/financeiro/hoje — o que pede ação agora no Financeiro do app: pagar (hoje e em atraso), receber
 * hoje, clientes em atraso e os próximos 7 dias. Só leitura.
 * Contrato: memory/requisitos/AppMobile/api/tela-06-financeiro.md §Hoje (`PainelDia` do app).
 *
 * Todo total soma `valor_aberto` de título aberto/parcial, a regra do total_receber/total_pagar de
 * UnificadoService::kpis. A lista de itens sai da mesma consulta da tela de Lançamentos.
 * Tier 0 (ADR 0093): business do token explícito em toda consulta (a API não tem sessão).
 */
class FinanceiroHojeController extends Controller
{
    private const MAX_ITENS = 10;

    private const MAX_CLIENTES = 8;

    private const TITULOS_POR_CLIENTE = 5;

    private const DIAS = 7;

    /** Quem deve: o cadastro quando há; senão, o nome digitado no título. */
    private const DEVEDOR = "(CASE WHEN t.cliente_id IS NOT NULL THEN CONCAT('c', t.cliente_id) ELSE CONCAT('n', COALESCE(t.cliente_descricao, '')) END)";

    public function __construct(private FinanceiroController $financeiro)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $this->financeiro->podeVerFinanceiro($user)) {
            return response()->json(['erro' => 'sem_permissao', 'mensagem' => 'Seu usuário não tem acesso ao financeiro.'], 403);
        }
        $bizId = (int) $user->business_id;
        $hoje = CarbonImmutable::today();
        $lados = $this->financeiro->lados($user);
        $recebe = in_array('receber', $lados, true);
        $paga = in_array('pagar', $lados, true);

        return response()->json([
            'hoje' => $hoje->toDateString(),
            'pagar' => $paga ? $this->lado($bizId, 'pagar', $hoje, true, $user->can('superadmin') || $user->can('financeiro.contas_pagar.pagar')) : null,
            'receber' => $recebe ? $this->lado($bizId, 'receber', $hoje, false, $user->can('superadmin') || $user->can('financeiro.contas_receber.baixar')) : null,
            'clientes_em_atraso' => $recebe ? $this->clientes($bizId, $hoje) : [],
            'clientes_total' => $recebe ? (int) $this->atrasados($bizId, $hoje)->selectRaw('COUNT(DISTINCT ' . self::DEVEDOR . ') as n')->value('n') : 0,
            'proximos' => $this->proximos($bizId, $lados, $hoje),
        ]);
    }

    /**
     * @return array{hoje: array{qtd: int, total: float}, atrasado: array{qtd: int, total: float}, itens: list<array<string, mixed>>, pode_baixar: bool}
     */
    private function lado(int $bizId, string $tipo, CarbonImmutable $hoje, bool $comAtraso, bool $podeBaixar): array
    {
        $iso = $hoje->toDateString();
        $total = fn (string $op) => $this->total($this->abertos($bizId)->where('t.tipo', $tipo)->where('t.vencimento', $op, $iso));

        // Os de hoje primeiro; depois os atrasados, do mais recente para o mais antigo (o que ainda dá para resolver).
        $itens = $this->financeiro->emAberto($bizId, $tipo)
            ->where('t.vencimento', $comAtraso ? '<=' : '=', $iso)
            ->orderByDesc('t.vencimento')->orderBy('t.id')
            ->limit(self::MAX_ITENS)->get()
            ->map(fn ($t) => $this->financeiro->linha($t, $iso))->values()->all();

        return ['hoje' => $total('='), 'atrasado' => $total('<'), 'itens' => $itens, 'pode_baixar' => $podeBaixar];
    }

    /** @return list<array<string, mixed>> */
    private function clientes(int $bizId, CarbonImmutable $hoje): array
    {
        return $this->atrasados($bizId, $hoje)
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 't.cliente_id')->where('c.business_id', '=', $bizId))
            ->groupByRaw(self::DEVEDOR)
            ->selectRaw(self::DEVEDOR . ' as devedor, MAX(t.cliente_id) as cliente_id,'
                . " MAX(COALESCE(NULLIF(t.cliente_descricao, ''), c.name)) as parte,"
                . ' COUNT(*) as qtd, SUM(t.valor_aberto) as total, MIN(t.vencimento) as desde')
            ->orderByDesc('total')->orderBy('devedor')
            ->limit(self::MAX_CLIENTES)->get()
            ->map(fn ($c) => [
                'parte_id' => $c->cliente_id !== null ? (int) $c->cliente_id : null,
                'parte' => $c->parte !== null && $c->parte !== '' ? (string) $c->parte : null,
                'qtd' => (int) $c->qtd,
                'total' => round((float) $c->total, 2),
                'desde' => substr((string) $c->desde, 0, 10),
                'itens' => $this->titulosDo($bizId, (string) $c->devedor, $hoje),
            ])->values()->all();
    }

    /** @return list<array{id: int, descricao: string, vencimento: string, valor: float}> */
    private function titulosDo(int $bizId, string $devedor, CarbonImmutable $hoje): array
    {
        $iso = $hoje->toDateString();

        return $this->financeiro->emAberto($bizId, 'receber')
            ->where('t.vencimento', '<', $iso)
            ->whereRaw(self::DEVEDOR . ' = ?', [$devedor])
            ->orderBy('t.vencimento')->orderBy('t.id')
            ->limit(self::TITULOS_POR_CLIENTE)->get()
            ->map(function ($t) use ($iso) {
                $l = $this->financeiro->linha($t, $iso);

                return ['id' => $l['id'], 'descricao' => $l['descricao'], 'vencimento' => (string) $l['vencimento'], 'valor' => $l['valor']];
            })->values()->all();
    }

    /**
     * @param  list<string>  $lados
     * @return list<array{data: string, entra: float, sai: float}>
     */
    private function proximos(int $bizId, array $lados, CarbonImmutable $hoje): array
    {
        $dias = [];
        $linhas = $this->abertos($bizId)->whereIn('t.tipo', $lados)
            ->whereBetween('t.vencimento', [$hoje->addDay()->toDateString(), $hoje->addDays(self::DIAS)->toDateString()])
            ->groupBy('t.vencimento', 't.tipo')->orderBy('t.vencimento')
            ->selectRaw('t.vencimento as dia, t.tipo as tipo, SUM(t.valor_aberto) as total')->get();
        foreach ($linhas as $l) {
            $dia = substr((string) $l->dia, 0, 10);
            $dias[$dia] ??= ['data' => $dia, 'entra' => 0.0, 'sai' => 0.0];
            $dias[$dia][$l->tipo === 'receber' ? 'entra' : 'sai'] = round((float) $l->total, 2);
        }

        return array_values($dias);
    }

    private function atrasados(int $bizId, CarbonImmutable $hoje): Builder
    {
        return $this->abertos($bizId)->where('t.tipo', 'receber')->where('t.vencimento', '<', $hoje->toDateString());
    }

    private function abertos(int $bizId): Builder
    {
        return DB::table('fin_titulos as t')->where('t.business_id', $bizId)
            ->whereIn('t.status', ['aberto', 'parcial'])->whereNull('t.deleted_at')
            ->when($this->financeiro->soDaLoja($bizId), fn (Builder $q, string $so) => $q->whereRaw("({$so})"));
    }

    /** @return array{qtd: int, total: float} */
    private function total(Builder $q): array
    {
        $r = $q->selectRaw('COUNT(*) as qtd, COALESCE(SUM(t.valor_aberto), 0) as total')->first();

        return ['qtd' => (int) $r->qtd, 'total' => round((float) $r->total, 2)];
    }
}
