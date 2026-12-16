<?php

declare(strict_types=1);

namespace Modules\Producao\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sinal `arte_esperando_cliente`: prova de arte enviada ao cliente que segue sem resposta.
 *
 * Fonte: `pcp_aprovacoes_arte` (UC-FLX-02, AprovacaoArteService). Vale só o pedido MAIS RECENTE de
 * cada OS por item (`pcp_ordens`): os anteriores vencem quando sai um link novo (UC-PCART-08).
 * Entra o pedido com `decisao` nula enviado há `dias` ou mais (padrão 2), de OS ainda não pronta e
 * fora de `concluida`/`cancelada`. O link vencido (7 dias) continua contando: o cliente segue sem
 * responder e a OS segue parada; o fato só avisa que vai precisar de link novo.
 *
 * Valor = a linha da venda da OS (quantidade × unitário com imposto), só quando a venda é da
 * mesma empresa; cliente = contato da venda. Só leitura, `business_id` em toda consulta.
 */
final class ArteEsperandoClienteSinal implements SinaisDoModulo
{
    public const SINAL = 'arte_esperando_cliente';

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('pcp_aprovacoes_arte') || ! Schema::hasTable('pcp_ordens')) {
            return [];
        }
        $dias = max(0, (int) ($parametros['dias'] ?? 2));
        $enviadoAte = $hoje->startOfDay()->subDays($dias)->addDay(); // enviado no dia hoje − dias ou antes

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (CLI, sem sessão)
        $ultimos = DB::table('pcp_aprovacoes_arte')
            ->where('business_id', $businessId)
            ->groupBy('ordem_id')
            ->selectRaw('MAX(id) as id');

        $q = DB::table('pcp_aprovacoes_arte as a')
            ->joinSub($ultimos, 'u', 'u.id', '=', 'a.id')
            ->join('pcp_ordens as o', fn ($j) => $j->on('o.id', '=', 'a.ordem_id')->where('o.business_id', '=', $businessId))
            ->leftJoin('transactions as t', fn ($j) => $j->on('t.id', '=', 'o.transaction_id')->where('t.business_id', '=', $businessId))
            // A linha da venda não tem business_id: vale só a linha da venda da própria empresa.
            ->leftJoin('transaction_sell_lines as l', fn ($j) => $j->on('l.id', '=', 'o.transaction_sell_line_id')->on('l.transaction_id', '=', 't.id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 't.contact_id')->where('c.business_id', '=', $businessId))
            ->leftJoin('products as p', fn ($j) => $j->on('p.id', '=', 'o.product_id')->where('p.business_id', '=', $businessId))
            ->where('a.business_id', $businessId)
            ->whereNull('a.decisao')
            ->whereNull('o.pronta_em')
            ->where('a.created_at', '<', $enviadoAte->toDateTimeString());
        if (Schema::hasTable('sale_process_stages')) {
            $q->leftJoin('sale_process_stages as s', 's.id', '=', 'o.current_stage_id')
                ->where(fn ($w) => $w->whereNull('s.key')->orWhereNotIn('s.key', ['concluida', 'cancelada']));
        }

        $saida = [];
        foreach ($q->orderBy('o.id')->get(['a.id as pedido_id', 'a.ordem_id', 'a.versao', 'a.created_at', 'a.expira_em', 't.id as venda_id', 't.contact_id', 'c.name as cliente', 'p.name as produto', 'l.quantity', 'l.unit_price_inc_tax']) as $r) {
            $enviada = CarbonImmutable::parse((string) $r->created_at)->startOfDay();
            $valor = $r->venda_id !== null && $r->quantity !== null ? round((float) $r->quantity * (float) $r->unit_price_inc_tax, 2) : 0.0;
            $saida['ordem:'.(int) $r->ordem_id] = [
                'referencia' => 'ordem:'.(int) $r->ordem_id,
                'dados'      => [
                    'ordem_id'       => (int) $r->ordem_id,
                    'pedido_id'      => (int) $r->pedido_id,
                    'numero'         => 'OP '.(int) $r->ordem_id,
                    'produto'        => $r->produto !== null ? (string) $r->produto : null,
                    'cliente_id'     => $r->contact_id !== null ? (int) $r->contact_id : null,
                    'cliente'        => $r->cliente !== null ? (string) $r->cliente : null,
                    'valor'          => $valor,
                    'versao'         => (int) ($r->versao ?? 1),
                    'enviada_em'     => $enviada->toDateString(),
                    'dias_esperando' => (int) $enviada->diffInDays($hoje->startOfDay()),
                    'link_vencido'   => CarbonImmutable::parse((string) $r->expira_em)->lessThan($hoje->startOfDay()),
                ],
            ];
        }
        ksort($saida, SORT_STRING);

        return array_values($saida);
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        $ordemId = self::idDaReferencia($referencia);
        if ($businessId <= 0 || $ordemId <= 0 || ! Schema::hasTable('pcp_aprovacoes_arte') || ! Schema::hasTable('pcp_ordens')) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $ordem = DB::table('pcp_ordens')->where('business_id', $businessId)->where('id', $ordemId)->first(['id', 'pronta_em']);
        $ultimo = $ordem === null ? null : DB::table('pcp_aprovacoes_arte')
            ->where('business_id', $businessId)
            ->where('ordem_id', $ordemId)
            ->orderByDesc('id')
            ->first(['id', 'decisao', 'decidido_em', 'versao']);
        if ($ultimo === null) {
            return null;
        }

        return [
            'pedido_id'   => (int) $ultimo->id,
            'decisao'     => $ultimo->decisao !== null ? (string) $ultimo->decisao : null,
            'decidido_em' => $ultimo->decidido_em !== null ? substr((string) $ultimo->decidido_em, 0, 10) : null,
            'versao'      => (int) ($ultimo->versao ?? 1),
            'pronta'      => $ordem->pronta_em !== null,
        ];
    }

    private static function idDaReferencia(string $referencia): int
    {
        return str_starts_with($referencia, 'ordem:') ? (int) substr($referencia, 6) : 0;
    }
}
