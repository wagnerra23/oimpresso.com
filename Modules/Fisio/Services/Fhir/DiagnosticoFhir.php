<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Fhir;

use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\NucleoPaciente\Contracts\AdaptadorFhir;

/**
 * `Condition` do Fisio (ADR 0459 D4 · US-NP-010): só o diagnóstico que um PROFISSIONAL registrou, e a única
 * fonte assim hoje é o campo CID da identificação do laudo biopsicossocial FINALIZADO (US-FISIO-060). Numa cadeia
 * de correções vale só o laudo mais recente — o corrigido sai, como no portal (UC-FBP-16). Rascunho não entra.
 *
 * Nada é inferido: sem CID escrito no laudo, não há `Condition` (nem de questionário, escore, dor ou CID de
 * atendimento). O CID vai como foi escrito; o código CID-10 só entra em `coding` quando o texto já tem o formato
 * de um código, sem tentar consertar. Sem quem assinou e sem id interno: o id é a data da finalização.
 *
 * Fora, de propósito: o "diagnóstico informado" dos dados sociais (`fisio_patient_social.diagnostico_cid`) é dado
 * que a US-FISIO-061 diz que não vai ao portal — entra só se [W] decidir (anotado na SPEC do NucleoPaciente).
 */
final class DiagnosticoFhir implements AdaptadorFhir
{
    /** CID-10 no formato da OMS; perfil BRCID10 da RNDS fica para a onda 5 (ADR 0457) [a conferir]. */
    public const SISTEMA_CID10 = 'http://hl7.org/fhir/sid/icd-10';

    public function tipoRecurso(): string
    {
        return 'Condition';
    }

    public function registros(int $businessId, int $pacienteId, ?DateTimeInterface $de, ?DateTimeInterface $ate): iterable
    {
        $vistos = [];

        return self::laudosVigentes($businessId, $pacienteId, $de, $ate)
            ->map(function ($l) use (&$vistos) {
                $dados = json_decode((string) $l->dados, true);
                $identificacao = is_array($dados) && is_array($dados['identificacao'] ?? null) ? $dados['identificacao'] : [];
                $cid = is_string($identificacao['cid'] ?? null) ? trim($identificacao['cid']) : '';
                if ($cid === '') {
                    return null;
                }
                $data = substr((string) $l->finalizado_em, 0, 10);
                $base = 'diagnostico-laudo-'.str_replace('-', '', $data);
                $vistos[$base] = ($vistos[$base] ?? 0) + 1;

                return ['id' => $vistos[$base] === 1 ? $base : $base.'-'.$vistos[$base], 'cid' => $cid, 'data' => $data];
            })->filter()->values()->all();
    }

    public function paraFhir(mixed $registro): array
    {
        $cid = (string) $registro['cid'];
        $codigo = ['text' => $cid];
        if (preg_match('/^[A-Z][0-9]{2}(\.[0-9A-Z]{1,2})?$/', $cid) === 1) {
            $codigo = ['coding' => [['system' => self::SISTEMA_CID10, 'code' => $cid]], 'text' => $cid];
        }

        return [
            'resourceType' => 'Condition',
            'id' => $registro['id'],
            'category' => [['text' => 'Registrado por profissional no laudo biopsicossocial']],
            'code' => $codigo,
            'subject' => ['reference' => 'Patient/'.PacienteFhir::ID],
            'recordedDate' => $registro['data'],
        ];
    }

    /**
     * Laudos biopsicossociais finalizados do paciente, sem os que outro finalizado corrige (a mesma regra de
     * `LaudoBiopsicossocialDocumento::finalizadosDoPortal`). Usado também pelo `DocumentoFhir`.
     *
     * @return Collection<int, \stdClass>
     */
    public static function laudosVigentes(int $businessId, int $pacienteId, ?DateTimeInterface $de, ?DateTimeInterface $ate): Collection
    {
        $finalizados = DB::table('fisio_laudos_bps')
            ->where('business_id', $businessId)->where('patient_id', $pacienteId)->whereNotNull('finalizado_em')
            ->orderBy('finalizado_em')->orderBy('id')->get(['id', 'amends_id', 'dados', 'finalizado_em'])
            ->each(fn ($l) => $l->dados = \Modules\Fisio\Casts\CorpoClinico::abrir($l->dados));
        $corrigidos = $finalizados->pluck('amends_id')->filter()->map(fn ($v) => (int) $v)->all();

        return $finalizados
            ->reject(fn ($l) => in_array((int) $l->id, $corrigidos, true))
            ->filter(fn ($l) => ($de === null || (string) $l->finalizado_em >= $de->format('Y-m-d 00:00:00'))
                && ($ate === null || (string) $l->finalizado_em <= $ate->format('Y-m-d 23:59:59')))
            ->values();
    }
}
