<?php

declare(strict_types=1);

namespace Modules\Essentials\Services;

use App\Contracts\Rh\LicencasDaEquipe;
use Modules\Essentials\Entities\EssentialsLeave;
use Modules\Essentials\Entities\EssentialsLeaveType;

/** Férias e licenças vistas pela Gestão (contrato do núcleo). Tier 0 (ADR 0093): business_id explícito. */
final class LicencasDaEquipeService implements LicencasDaEquipe
{
    public function __construct(private readonly RegrasDaLicenca $regras)
    {
    }

    public function tipoDeFerias(int $businessId): ?int
    {
        $id = EssentialsLeaveType::where('business_id', $businessId)->where('ferias_clt', true)->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    public function conflita(int $businessId, int $userId, string $inicio, string $fim): bool
    {
        return $this->regras->conflito($businessId, $userId, $inicio, $fim) !== null;
    }

    public function lancarAprovada(int $businessId, int $userId, int $tipoId, string $inicio, string $fim, string $motivo, string $referencia): void
    {
        // Pelo Model: o ponto refaz os dias quando a licença é gravada.
        EssentialsLeave::create(['business_id' => $businessId, 'user_id' => $userId, 'essentials_leave_type_id' => $tipoId,
            'start_date' => $inicio, 'end_date' => $fim, 'status' => 'approved', 'reason' => $motivo, 'ref_no' => $referencia]);
    }
}
