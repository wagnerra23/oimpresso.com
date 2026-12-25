<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Agenda;

use App\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Services\ResponsavelPaciente;

/**
 * Alguém da equipe falta: passa para outra pessoa as consultas do período. Só entra o que cabe na
 * agenda de quem recebe; o que não cabe volta numa lista para a recepção remarcar. O atendimento é o
 * mesmo registro, então o histórico continua, e a troca fica registrada.
 */
final class TrocaDeProfissional
{
    public function __construct(private readonly AgendaService $agenda, private readonly ResponsavelPaciente $profissionais) {}

    /** @return array{passadas: int, ficaram: list<array{id: int, quando: string, paciente: string}>} */
    public function passar(int $businessId, User $quem, int $de, int $para, Carbon $inicio, Carbon $fim, string $motivo): array
    {
        if ($de === $para || ! $this->profissionais->podeReceber($para, $businessId)) {
            throw new DomainException('Escolha outra pessoa que atenda nesta clínica.');
        }
        if ($fim->lt($inicio)) {
            throw new DomainException('O fim vem depois do começo.');
        }

        return DB::transaction(function () use ($businessId, $quem, $de, $para, $inicio, $fim, $motivo) {
            DB::table('users')->whereIn('id', [min($de, $para), max($de, $para)])->orderBy('id')->lockForUpdate()->pluck('id');
            $lista = Appointment::query()->where('business_id', $businessId)->where('professional_id', $de)->whereIn('status', ['agendado', 'confirmado'])
                ->whereBetween('starts_at', [max($inicio->copy(), now()), $fim->copy()->endOfDay()])->orderBy('starts_at')->lockForUpdate()->get();
            $passadas = 0;
            $ficaram = [];
            foreach ($lista as $a) {
                if ($this->agenda->conflitos($businessId, $para, $a->starts_at, $a->ends_at, (int) $a->id, true)->isNotEmpty()) {
                    $ficaram[] = ['id' => (int) $a->id, 'quando' => $a->starts_at->format('Y-m-d H:i'), 'paciente' => (string) DB::table('fisio_patients as p')->join('contacts as c', 'c.id', '=', 'p.contact_id')->where('p.id', $a->patient_id)->value('c.name')];

                    continue;
                }
                $a->forceFill(['professional_id' => $para])->save();
                activity('fisio.agenda')->performedOn($a)->causedBy($quem)->event('trocou_profissional')->withProperties(['de' => $de, 'para' => $para, 'motivo' => $motivo])->log('Consulta passada para outra pessoa da equipe');
                $passadas++;
            }

            return compact('passadas', 'ficaram');
        });
    }
}
