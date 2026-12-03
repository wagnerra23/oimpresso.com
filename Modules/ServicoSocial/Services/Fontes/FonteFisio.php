<?php

namespace Modules\ServicoSocial\Services\Fontes;

use Modules\Fisio\Entities\LaudoBiopsicossocial;
use Modules\ServicoSocial\Contracts\FonteDaSecao;

/**
 * Seção do fisioterapeuta lida do Modules/Fisio pelo Model dele (ADR 0461 D5 · US-SS-003). Referencia o
 * laudo SES-SC finalizado mais recente do paciente — o laudo antigo continua valendo e legível no Fisio.
 */
class FonteFisio implements FonteDaSecao
{
    public function disponivel(): bool
    {
        return class_exists(LaudoBiopsicossocial::class);
    }

    public function resumo(int $businessId, int $pacienteId): ?array
    {
        if (! $this->disponivel()) {
            return null;
        }
        $laudo = LaudoBiopsicossocial::query()
            ->where('business_id', $businessId)
            ->where('patient_id', $pacienteId)
            ->whereNotNull('finalizado_em')
            ->latest('finalizado_em')->latest('id')
            ->first();
        if ($laudo === null) {
            return null;
        }

        return [
            'titulo' => 'Laudo SES-SC do Fisio',
            'referencia' => 'fisio_laudos_bps#'.$laudo->id,
            'itens' => [
                ['rotulo' => 'Modelo', 'valor' => (string) $laudo->modelo],
                ['rotulo' => 'Finalizado em', 'valor' => $laudo->finalizado_em?->format('d/m/Y') ?? ''],
            ],
        ];
    }
}
