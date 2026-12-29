<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use App\Contracts\Producao\ArranjosDaBobina;
use Illuminate\Support\Facades\DB;

/**
 * Implementação de `App\Contracts\Producao\ArranjosDaBobina`: lê o arranjo gravado por `AproveitamentoDeMidia::aceitar`.
 * Só lê. Tier 0 (ADR 0093): `business_id` explícito em toda consulta e no join.
 */
final class ArranjosDaBobinaService implements ArranjosDaBobina
{
    public function daOs(int $businessId, int $osId, int $materialId): ?array
    {
        $id = DB::table('pcp_arranjos as a')->join('pcp_arranjo_os as x', fn ($j) => $j->on('x.arranjo_id', '=', 'a.id')->on('x.business_id', '=', 'a.business_id'))
            ->where('a.business_id', $businessId)->where('a.material_id', $materialId)->where('x.os_tipo', RomaneioDeImpressao::OS_TIPO)->where('x.os_id', $osId)
            ->orderByDesc('a.id')->value('a.id');

        return $id === null ? null : ['id' => (int) $id, 'os' => DB::table('pcp_arranjo_os')->where('business_id', $businessId)->where('arranjo_id', $id)->where('os_tipo', RomaneioDeImpressao::OS_TIPO)
            ->orderBy('os_id')->pluck('metros_previstos', 'os_id')->map(fn ($m) => (float) $m)->all()];
    }
}
