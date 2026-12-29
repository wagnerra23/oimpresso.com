<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services\Sped;

use App\Contracts\Fiscal\MesesEntregues;
use Modules\Fiscal\Models\SpedEntregue;

final class MesesGuardados implements MesesEntregues
{
    public function daEmpresa(int $empresa): array
    {
        return array_values(SpedEntregue::where('business_id', $empresa)->orderBy('competencia')->get(['competencia'])
            ->map(fn (SpedEntregue $s): string => $s->competencia->format('Y-m'))->all());
    }
}
