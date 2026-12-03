<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Agenda;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Entities\BookingSettings;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Services\ResponsavelPaciente;

/**
 * Agenda em 3 toques com qualquer profissional da equipe (E1-06 · ADR 0478).
 *
 * Reaproveita a agenda do Fisio (US-FISIO-016) sem duplicar regra: os horários livres são os de
 * {@see AgendaDoPaciente::horariosLivres()} — app ligado, antecedência mínima, dias à frente,
 * bloqueio por faltas e conflito de profissional — só que procurados em TODOS os profissionais que
 * podem atender, do mais cedo para o mais tarde. Quem acompanha o paciente aparece primeiro no
 * mesmo horário. Toque 1: abrir "Agendar"; toque 2: o horário; toque 3: "Agendar".
 *
 * Remarcar pela mensagem (um toque): a página da confirmação mostra os três próximos horários do
 * mesmo tipo, cada um num link assinado que só remarca aquele atendimento para aquele horário, e
 * só até o prazo da política da clínica (fora do prazo, nada muda — A8).
 */
final class AgendaEmTresToques
{
    /** Dias procurados à frente, limitados ao `max_days_ahead` da clínica. */
    public const DIAS = 21;

    public function __construct(
        private readonly AgendaDoPaciente $agenda,
        private readonly ResponsavelPaciente $profissionais,
    ) {}

    /**
     * Próximos horários livres do tipo, com qualquer profissional da equipe.
     *
     * @return list<array{inicio: string, dia: string, hora: string, profissional_id: int, profissional: string, acompanha: bool}>
     */
    public function proximos(Patient $p, int $tipoId, int $limite = 6, ?CarbonInterface $agora = null): array
    {
        if ($this->agenda->impedimento($p) !== null) {
            return [];
        }
        $agora ??= now();
        $biz = (int) $p->business_id;
        $dias = min(self::DIAS, (int) BookingSettings::daEmpresa($biz)->max_days_ahead);
        $equipe = $this->profissionais->profissionais($biz)
            ->sortByDesc(fn ($x) => (int) $x['id'] === (int) $p->responsible_user_id)->values();
        $saida = [];
        for ($d = 0; $d <= $dias && count($saida) < $limite; $d++) {
            $dia = $agora->copy()->startOfDay()->addDays($d)->toDateString();
            $doDia = [];
            foreach ($equipe as $prof) {
                foreach ($this->agenda->horariosLivres($p, $tipoId, (int) $prof['id'], $dia, $agora) as $hora) {
                    // Um profissional por horário: quem acompanha ganha o empate (vem primeiro na equipe).
                    $doDia[$hora] ??= ['inicio' => $dia.' '.$hora, 'dia' => $dia, 'hora' => $hora, 'profissional_id' => (int) $prof['id'],
                        'profissional' => (string) $prof['nome'], 'acompanha' => (int) $prof['id'] === (int) $p->responsible_user_id];
                }
            }
            ksort($doDia);
            foreach ($doDia as $h) {
                if (count($saida) >= $limite) {
                    break;
                }
                $saida[] = $h;
            }
        }

        return $saida;
    }

    /**
     * Até três opções de remarcar o atendimento, cada uma com o link assinado de um toque.
     *
     * @return list<array{inicio: string, profissional: string, link: string}>
     */
    public function opcoesDeRemarcar(Appointment $a, ?CarbonInterface $agora = null): array
    {
        if (! $this->agenda->dentroDoPrazo($a, $agora)) {
            return [];
        }
        $p = $this->paciente($a);

        return array_map(fn (array $h) => [
            'inicio' => $h['inicio'],
            'profissional' => $h['profissional'],
            'link' => URL::temporarySignedRoute('fisio.confirmacao.remarcar', $a->starts_at, [
                'consulta' => (int) $a->id, 'inicio' => $h['inicio'], 'profissional' => $h['profissional_id'],
            ]),
        ], $this->proximos($p, (int) $a->type_id, 3, $agora));
    }

    /** Remarca pelo link de um toque. Horário que deixou de estar livre: 422, nada muda. */
    public function remarcar(Appointment $a, string $inicio, int $profissionalId): Appointment
    {
        if (! $this->agenda->dentroDoPrazo($a)) {
            throw ValidationException::withMessages(['agenda' => 'fora_do_prazo']);
        }
        $p = $this->paciente($a);
        $quando = Carbon::createFromFormat('Y-m-d H:i', $inicio);
        if ($quando === null || ! in_array($quando->format('H:i'), $this->agenda->horariosLivres($p, (int) $a->type_id, $profissionalId, $quando->toDateString()), true)) {
            throw ValidationException::withMessages(['inicio' => 'Este horário não está mais livre. Escolha outro.']);
        }

        return DB::transaction(function () use ($a, $p, $quando, $profissionalId) {
            // Trava a sessão original: dois toques juntos (ou o link reenviado) não criam duas sessões.
            // SUPERADMIN: atendimento do próprio link (rota pública), mesma empresa.
            $atual = Appointment::withoutGlobalScopes()->where('business_id', $a->business_id)->whereKey($a->id)->lockForUpdate()->first();
            $jaRemarcada = Appointment::withoutGlobalScopes()->where('business_id', $a->business_id)->where('rescheduled_from_id', $a->id)->exists();
            if ($atual === null || $atual->status === 'cancelado' || $jaRemarcada) {
                throw ValidationException::withMessages(['inicio' => 'Esta sessão já foi remarcada.']);
            }
            $novo = $this->agenda->marcar($p, (int) $a->type_id, $profissionalId, $quando, $a->patient_note, false);
            app(AgendaService::class)->cancelar($a, 'paciente', 'remarcado pela mensagem');
            $novo->forceFill(['rescheduled_from_id' => $a->id])->save();

            return $novo;
        });
    }

    private function paciente(Appointment $a): Patient
    {
        // SUPERADMIN: paciente do próprio atendimento (rota pública), mesma empresa.
        return Patient::withoutGlobalScopes()->where('business_id', $a->business_id)->whereKey($a->patient_id)->firstOrFail();
    }
}
