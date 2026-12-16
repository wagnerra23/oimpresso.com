<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo;

use App\Contracts\Motor\TrabalhosLongosDoMes;
use Carbon\CarbonInterface;
use Modules\Forja\Entities\Motor\Trabalho;

/**
 * Quantos trabalhos longos a empresa pediu desde a data (UC-JUNICA-49, Ajustes › Plano da Jana).
 * Só leitura; `business_id` explícito na consulta, além do escopo do model (roda também sem sessão).
 */
final class TrabalhosLongosDoMesDoMotor implements TrabalhosLongosDoMes
{
    public function quantos(int $businessId, CarbonInterface $desde): int
    {
        if ($businessId <= 0) {
            return 0;
        }

        return Trabalho::query()
            ->where('business_id', $businessId)
            ->where('tipo', TrabalhoLongoReceita::TIPO)
            ->where('created_at', '>=', $desde)
            ->count();
    }
}
