<?php

declare(strict_types=1);

namespace Modules\Fisio\Listeners;

use App\Contracts\Saude\EtapaDoLaudo;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Events\ConsultaRealizada;
use Modules\Fisio\Services\Jornada\JornadaDoPaciente;

/**
 * Consulta feita anda sozinha (E1-07 · ADR 0478): entra na linha do tempo da pessoa e avança a
 * etapa do laudo pelo contrato do núcleo (quem guarda a etapa é a associação). Sem a ligação do
 * contrato, só a linha do tempo anda. Rodar de novo não duplica nada.
 */
final class AvancarJornadaDaConsulta
{
    public function __construct(private readonly JornadaDoPaciente $jornada) {}

    public function handle(ConsultaRealizada $e): void
    {
        // SUPERADMIN: empresa do evento, explícita (listener sem sessão garantida).
        $a = Appointment::withoutGlobalScopes()->where('business_id', $e->businessId)->whereKey($e->appointmentId)->first();
        if ($a === null || $a->status !== 'realizado') {
            return;
        }
        $this->jornada->registrar($e->businessId, (int) $a->patient_id, 'consulta_realizada', 'fisio_appointments', (int) $a->id, $a->starts_at);

        // SUPERADMIN: idem.
        $contato = Patient::withoutGlobalScopes()->where('business_id', $e->businessId)->whereKey($a->patient_id)->value('contact_id');
        if ($contato !== null) {
            app(EtapaDoLaudo::class)->consultaRealizada($e->businessId, (int) $contato);
        }
    }
}
