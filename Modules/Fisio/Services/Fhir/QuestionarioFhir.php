<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Fhir;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NucleoPaciente\Contracts\AdaptadorFhir;

/**
 * `QuestionnaireResponse` dos questionários do Fisio (ADR 0459 D4/D8 · US-NP-003). Leva só as
 * respostas como foram dadas (`answers.respostas`), nunca o escore, a subescala nem o critério
 * calculado: o pacote transporta, não interpreta (ADR 0450, D8). O `Questionnaire` vai por URL
 * canônica nossa, com a versão do instrumento quando gravada. Sem quem registrou e sem id interno:
 * o id é instrumento + data e hora da resposta.
 */
final class QuestionarioFhir implements AdaptadorFhir
{
    public const URL = 'https://oimpresso.com/fhir/Questionnaire/';

    public function tipoRecurso(): string
    {
        return 'QuestionnaireResponse';
    }

    public function registros(int $businessId, int $pacienteId, ?DateTimeInterface $de, ?DateTimeInterface $ate): iterable
    {
        $colunas = ['instrument', 'answers', 'answered_at'];
        if (Schema::hasColumn('fisio_questionnaires', 'instrument_version')) {
            $colunas[] = 'instrument_version';
        }
        $vistos = [];

        return DB::table('fisio_questionnaires')
            ->where('business_id', $businessId)->where('patient_id', $pacienteId)
            ->when($de, fn ($q) => $q->where('answered_at', '>=', $de->format('Y-m-d 00:00:00')))
            ->when($ate, fn ($q) => $q->where('answered_at', '<=', $ate->format('Y-m-d 23:59:59')))
            ->orderBy('answered_at')->orderBy('id')->get($colunas)
            ->map(function ($l) use (&$vistos) {
                $quando = substr((string) $l->answered_at, 0, 19);
                $base = 'questionario-'.$l->instrument.'-'.str_replace(['-', ':', ' '], ['', '', 'T'], $quando);
                $vistos[$base] = ($vistos[$base] ?? 0) + 1;
                $respostas = json_decode((string) $l->answers, true)['respostas'] ?? [];

                return ['id' => $vistos[$base] === 1 ? $base : $base.'-'.$vistos[$base], 'instrumento' => (string) $l->instrument,
                    'versao' => $l->instrument_version ?? null, 'data' => substr($quando, 0, 10), 'respostas' => is_array($respostas) ? $respostas : []];
            })->all();
    }

    public function paraFhir(mixed $registro): array
    {
        $url = self::URL.$registro['instrumento'].(empty($registro['versao']) ? '' : '|'.$registro['versao']);
        $itens = [];
        foreach ($registro['respostas'] as $chave => $valor) {
            if ($chave === 'atividades' && is_array($valor)) {
                foreach (array_values($valor) as $i => $a) { // PSFS: a atividade nas palavras do paciente + a nota.
                    $itens[] = ['linkId' => 'atividade-'.($i + 1), 'text' => (string) ($a['descricao'] ?? ''), 'answer' => [self::valor($a['nota'] ?? null)]];
                }
            } elseif ($chave === 'itens' && is_array($valor)) {
                foreach ($valor as $n => $v) {
                    $itens[] = ['linkId' => 'item-'.$n, 'answer' => [self::valor($v)]];
                }
            } elseif (is_scalar($valor)) {
                $itens[] = ['linkId' => (string) $chave, 'answer' => [self::valor($valor)]];
            }
        }

        $recurso = [
            'resourceType' => 'QuestionnaireResponse',
            'id' => $registro['id'],
            'questionnaire' => $url,
            'status' => 'completed',
            'subject' => ['reference' => 'Patient/'.PacienteFhir::ID],
            // Só a data: dateTime com hora exige fuso no FHIR R4.
            'authored' => $registro['data'],
        ];

        // FHIR não aceita `item` vazio; resposta antiga sem `respostas` sai sem itens.
        return $itens === [] ? $recurso : $recurso + ['item' => $itens];
    }

    /** @return array<string, int|float|string> */
    private static function valor(mixed $v): array
    {
        return match (true) {
            is_int($v) => ['valueInteger' => $v],
            is_float($v) => ['valueDecimal' => $v],
            default => ['valueString' => (string) $v],
        };
    }
}
