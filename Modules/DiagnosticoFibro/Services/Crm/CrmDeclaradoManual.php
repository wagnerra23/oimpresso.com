<?php

namespace Modules\DiagnosticoFibro\Services\Crm;

use Illuminate\Support\Facades\DB;

/** Vale a última declaração do médico NA empresa dada; CRM de outra empresa não conta. */
class CrmDeclaradoManual implements VerificaCrm
{
    public function ativo(int $businessId, int $userId): bool
    {
        if ($businessId <= 0 || $userId <= 0) {
            return false;
        }

        return DB::table('dfib_crm_declaracoes')
            ->where('business_id', $businessId)->where('user_id', $userId)
            ->orderByDesc('id')->value('situacao') === 'ativo';
    }
}
