<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Jornada;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Entities\Checkin;
use Modules\Fisio\Entities\DocumentoPaciente;
use Modules\Fisio\Entities\EscalaPreConsulta;
use Modules\Fisio\Entities\MedicamentoPaciente;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Services\Consentimentos;

/**
 * Escalas antes da consulta e o resumo "o que mudou desde a última vez" (E1-03 · ADR 0478).
 *
 * O paciente responde dor, cansaço e o que conseguiu fazer (0 a 10) pelo link que vai junto da
 * confirmação da consulta — três toques, sem PIN, válido até o fim da consulta e só para ela. O
 * profissional abre o preparo da consulta e já vê os números e o que mudou.
 *
 * LGPD: as escalas são dado de saúde e seguem a autorização `teleatendimento` do paciente (a mesma
 * do portal). Sem ela, o link não aceita resposta e o resumo não mostra o que veio do app.
 *
 * RDC 657/2022: o software não interpreta. O resumo traz número, diferença e contagem — nunca
 * "melhorou", "piorou", faixa ou conduta. Quem lê e decide é o profissional.
 */
final class EscalasPreConsulta
{
    public function __construct(
        private readonly Consentimentos $consentimentos,
        private readonly JornadaDoPaciente $jornada,
    ) {}

    /** Link de três toques, assinado, válido até o fim da consulta. */
    public function link(Appointment $a): string
    {
        return URL::temporarySignedRoute('fisio.escalas.show', $a->ends_at, ['consulta' => (int) $a->id]);
    }

    public function linkDeEnvio(Appointment $a): string
    {
        return URL::temporarySignedRoute('fisio.escalas.store', $a->ends_at, ['consulta' => (int) $a->id]);
    }

    /** Ainda dá para responder? Consulta não começou a ser atendida e não acabou. */
    public function aberta(Appointment $a, ?CarbonInterface $agora = null): bool
    {
        return in_array($a->status, ['agendado', 'confirmado', 'chegou'], true) && $a->ends_at->gt($agora ?? now());
    }

    public function autorizado(Patient $p): bool
    {
        return $this->consentimentos->vigente($p, Consentimentos::TELEATENDIMENTO);
    }

    public function daConsulta(Appointment $a): ?EscalaPreConsulta
    {
        // SUPERADMIN: empresa e atendimento explícitos (rota pública).
        return EscalaPreConsulta::withoutGlobalScopes()->where('business_id', $a->business_id)->where('appointment_id', $a->id)->first();
    }

    /**
     * Grava as três respostas. Responder de novo não muda nada (devolve a primeira).
     *
     * @param  array<string, mixed>  $valores  dor, fadiga, funcao
     */
    public function registrar(Appointment $a, array $valores, string $canal = 'link'): EscalaPreConsulta
    {
        $p = $this->paciente($a);
        if (! $this->autorizado($p)) {
            throw ValidationException::withMessages(['escalas' => 'sem_autorizacao']);
        }
        if (! $this->aberta($a)) {
            throw ValidationException::withMessages(['escalas' => 'encerrada']);
        }
        $ja = $this->daConsulta($a);
        if ($ja !== null) {
            return $ja;
        }
        $limpo = [];
        foreach (array_keys(EscalaPreConsulta::ESCALAS) as $k) {
            $v = filter_var($valores[$k] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10]]);
            if ($v === false) {
                throw ValidationException::withMessages([$k => 'Escolha um número de 0 a 10.']);
            }
            $limpo[$k] = $v;
        }
        // SUPERADMIN: grava na empresa do próprio atendimento (rota pública).
        $e = EscalaPreConsulta::withoutGlobalScopes()->create($limpo + [
            'business_id' => (int) $a->business_id, 'patient_id' => (int) $a->patient_id, 'appointment_id' => (int) $a->id,
            'canal' => in_array($canal, ['link', 'portal'], true) ? $canal : 'link',
        ]);
        $this->jornada->registrar((int) $a->business_id, (int) $a->patient_id, 'escalas_respondidas', 'fisio_escalas_pre_consulta', (int) $e->id, now());

        return $e;
    }

    /**
     * "O que mudou desde a última vez" para o profissional, antes da consulta. Só fatos.
     *
     * @return array{autorizado: bool, atual: ?array<string, int|string>, anterior: ?array<string, int|string>,
     *   diferencas: array<string, int>, desde: ?string, checkins: array{quantos: int, dor_media: ?float, crises: int},
     *   documentos_novos: int, medicamentos_mudaram: int}
     */
    public function resumo(Patient $p, ?Appointment $consulta = null): array
    {
        $biz = (int) $p->business_id;
        $autorizado = $this->autorizado($p);
        // SUPERADMIN: empresa e paciente explícitos em toda leitura abaixo.
        $realizada = Appointment::withoutGlobalScopes()->where('business_id', $biz)->where('patient_id', $p->id)->where('status', 'realizado')
            ->when($consulta, fn ($q) => $q->where('starts_at', '<', $consulta->starts_at))->orderByDesc('starts_at')->first();
        $desde = $realizada?->starts_at;

        // SUPERADMIN: empresa e paciente explícitos no where.
        $escalas = $autorizado ? EscalaPreConsulta::withoutGlobalScopes()->where('business_id', $biz)->where('patient_id', $p->id)
            ->when($consulta, fn ($q) => $q->where(fn ($w) => $w->where('appointment_id', $consulta->id)->orWhere('created_at', '<', $consulta->starts_at)))
            ->orderByDesc('created_at')->orderByDesc('id')->limit(2)->get() : collect();
        $atual = $escalas->get(0);
        $anterior = $escalas->get(1);
        $diferencas = [];
        if ($atual !== null && $anterior !== null) {
            foreach (array_keys(EscalaPreConsulta::ESCALAS) as $k) {
                $diferencas[$k] = (int) $atual->{$k} - (int) $anterior->{$k};
            }
        }

        // SUPERADMIN: empresa e paciente explícitos no where.
        $checkins = $autorizado ? Checkin::withoutGlobalScopes()->where('business_id', $biz)->where('patient_id', $p->id)
            ->when($desde, fn ($q) => $q->where('date', '>', $desde->toDateString()))->get(['pain', 'crisis']) : collect();
        $dores = $checkins->pluck('pain')->filter(static fn ($v) => $v !== null);

        return [
            'autorizado' => $autorizado,
            'atual' => $atual ? self::linha($atual) : null,
            'anterior' => $anterior ? self::linha($anterior) : null,
            'diferencas' => $diferencas,
            'desde' => $desde?->toDateString(),
            'checkins' => [
                'quantos' => $checkins->count(),
                'dor_media' => $dores->isEmpty() ? null : round((float) $dores->avg(), 1),
                'crises' => $checkins->where('crisis', true)->count(),
            ],
            // SUPERADMIN: empresa e paciente explícitos no where.
            'documentos_novos' => DocumentoPaciente::withoutGlobalScopes()->where('business_id', $biz)->where('patient_id', $p->id)
                ->when($desde, fn ($q) => $q->where('created_at', '>', $desde))->count(),
            // SUPERADMIN: empresa e paciente explícitos no where.
            'medicamentos_mudaram' => MedicamentoPaciente::withoutGlobalScopes()->where('business_id', $biz)->where('patient_id', $p->id)
                ->when($desde, fn ($q) => $q->where(fn ($w) => $w->where('created_at', '>', $desde)->orWhere('updated_at', '>', $desde)))->count(),
        ];
    }

    /** @return array<string, int|string> */
    private static function linha(EscalaPreConsulta $e): array
    {
        return ['dor' => (int) $e->dor, 'fadiga' => (int) $e->fadiga, 'funcao' => (int) $e->funcao, 'em' => $e->created_at->toIso8601String()];
    }

    private function paciente(Appointment $a): Patient
    {
        // SUPERADMIN: o paciente do próprio atendimento, na mesma empresa.
        return Patient::withoutGlobalScopes()->where('business_id', $a->business_id)->whereKey($a->patient_id)->firstOrFail();
    }
}
