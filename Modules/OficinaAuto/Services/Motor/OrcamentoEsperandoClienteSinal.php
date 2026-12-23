<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\OficinaAuto\Services\AprovacaoOsService;
use Modules\OficinaAuto\Services\AprovacoesDaOficina;

/**
 * Sinal `orcamento_oficina_esperando_cliente`: orçamento de OS enviado ao cliente e sem resposta.
 *
 * Entra a OS em `orcamento` com o link pedido há `dias` ou mais (padrão 3) e sem decisão, nas mesmas
 * etapas da aba Aprovações ({@see AprovacoesDaOficina}). A espera conta do último envio. O link
 * vencido continua contando: o cliente segue sem responder, e o fato avisa que precisa de link novo.
 *
 * Valor = soma dos itens não excluídos, a mesma de ServiceOrder::total_items. Só leitura, com
 * `business_id` em toda consulta: o motor roda sem sessão.
 */
final class OrcamentoEsperandoClienteSinal implements SinaisDoModulo
{
    public const SINAL = 'orcamento_oficina_esperando_cliente';

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! self::temTabelas()) {
            return [];
        }
        $dias = max(0, (int) ($parametros['dias'] ?? 3));
        $enviadoAntesDe = $hoje->startOfDay()->subDays($dias)->addDay(); // enviado no dia hoje − dias ou antes

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (CLI, sem sessão)
        $totais = DB::table('oficina_service_order_items')
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->groupBy('service_order_id')
            ->selectRaw('service_order_id, SUM(valor_total) as total');

        $linhas = DB::table('service_orders as o')
            ->leftJoinSub($totais, 'i', 'i.service_order_id', '=', 'o.id')
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'o.contact_id')->where('c.business_id', '=', $businessId))
            ->leftJoin('sale_process_stages as s', 's.id', '=', 'o.current_stage_id')
            ->where('o.business_id', $businessId)
            ->whereNull('o.deleted_at')
            ->where('o.status', 'orcamento')
            ->whereNull('o.approval_decision')
            ->where('o.approval_requested_at', '<', $enviadoAntesDe->toDateTimeString())
            ->where(fn ($w) => $w->whereNull('o.current_stage_id')->orWhereIn('s.key', AprovacoesDaOficina::ETAPAS))
            ->orderBy('o.id')
            ->get(['o.id', 'o.approval_requested_at', 'c.id as cliente_id', 'c.name as cliente', 'i.total']);

        $saida = [];
        foreach ($linhas as $l) {
            $enviado = CarbonImmutable::parse((string) $l->approval_requested_at);
            $saida[] = [
                'referencia' => 'os:'.(int) $l->id,
                'dados'      => [
                    'oficina_os_id'  => (int) $l->id,
                    'cliente_id'     => $l->cliente_id !== null ? (int) $l->cliente_id : null,
                    'cliente'        => $l->cliente !== null ? (string) $l->cliente : null,
                    'valor'          => round((float) ($l->total ?? 0), 2),
                    'enviado_em'     => $enviado->toDateString(),
                    'dias_esperando' => (int) $enviado->startOfDay()->diffInDays($hoje->startOfDay()),
                    'link_vencido'   => $enviado->addDays(AprovacaoOsService::TOKEN_TTL_DAYS)->lessThan($hoje),
                ],
            ];
        }

        return $saida;
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        $id = str_starts_with($referencia, 'os:') ? (int) substr($referencia, 3) : 0;
        if ($businessId <= 0 || $id <= 0 || ! self::temTabelas()) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $os = DB::table('service_orders')
            ->where('business_id', $businessId)->where('id', $id)->whereNull('deleted_at')
            ->first(['status', 'approval_decision', 'approval_decided_at']);
        if ($os === null) {
            return null;
        }

        return [
            // Mesma regra de ServiceOrder::approval_state: OS posta em `aprovada` à mão também conta.
            'decisao'     => $os->status === 'aprovada' ? 'approved' : $os->approval_decision,
            'decidido_em' => $os->approval_decided_at !== null ? substr((string) $os->approval_decided_at, 0, 10) : null,
        ];
    }

    private static function temTabelas(): bool
    {
        return Schema::hasTable('service_orders') && Schema::hasTable('oficina_service_order_items')
            && Schema::hasColumn('service_orders', 'approval_requested_at');
    }
}
