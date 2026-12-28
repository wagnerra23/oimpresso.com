<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Illuminate\Support\Facades\DB;

/**
 * Tudo o que o cliente aceitou no negócio (US-CRM-107). Proposta aceita não muda: o que faltou vira outra, e
 * as duas valem. Contrato, valor do negócio e mensalidade somam todas, sempre pelo retrato do que ele viu.
 */
final class PropostasAceitas
{
    /**
     * @return array{mensal: float, unico: float, itens: list<array<string, mixed>>, por: string, em: string, ultima_id: int}|null
     */
    public static function do(int $businessId, int $dealId): ?array
    {
        $l = DB::table('crm_ofertas')->where('business_id', $businessId)->where('deal_id', $dealId)->where('situacao', 'aceita')->orderBy('id')->get(['id', 'numero', 'retrato', 'decidida_por', 'decidida_em']);
        if ($l->isEmpty()) {
            return null;
        }
        $mensal = $unico = 0;
        $itens = [];
        foreach ($l as $o) {
            $r = (array) json_decode((string) $o->retrato, true);
            $op = (array) collect($r['proposta']['opcoes'] ?? [])->firstWhere('opcao', $r['opcao'] ?? 1);
            $mensal += (int) round((float) ($op['mensal'] ?? 0) * 100);
            $unico += (int) round((float) ($op['unico'] ?? 0) * 100);
            foreach ((array) ($op['itens'] ?? []) as $i) {
                $itens[] = $i + ['proposta' => (int) $o->numero];
            }
        }

        return ['mensal' => $mensal / 100, 'unico' => $unico / 100, 'itens' => $itens, 'por' => mb_substr($l->pluck('decidida_por')->filter()->unique()->implode(', '), 0, 120), 'em' => (string) $l->last()->decidida_em, 'ultima_id' => (int) $l->last()->id];
    }
}
