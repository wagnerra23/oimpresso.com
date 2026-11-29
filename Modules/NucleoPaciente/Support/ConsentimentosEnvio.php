<?php

namespace Modules\NucleoPaciente\Support;

use Illuminate\Support\Str;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Consentimento;

/**
 * Grava a ordem do paciente (np_consentimentos) e a exporta como `Consent` FHIR R4 (ADR 0459 D2/D4/D5
 * · US-NP-005). O destino é sempre o `business_id` do convite — conferido com `resolver()`, que não
 * gasta o código (o uso único é do job, US-NP-007). Código inválido, vencido, usado, revogado ou da
 * própria empresa devolvem o mesmo `null`. Nada é enviado aqui.
 */
class ConsentimentosEnvio
{
    public function __construct(private readonly Convites $convites) {}

    /**
     * @param  array<string, mixed>  $escolha  finalidade, tipos, periodo_inicio?, periodo_fim?, validade, valido_ate? (já validados)
     */
    public function registrar(int $businessId, int $pacienteId, string $codigo, array $escolha): ?Consentimento
    {
        $convite = $this->convites->resolver($codigo);
        if ($convite === null || (int) $convite->business_id === $businessId) {
            return null;
        }
        $texto = (string) config('nucleopaciente.consentimento_texto');
        $c = Consentimento::query()->create([
            'business_id' => $businessId, 'fhir_id' => (string) Str::uuid(), 'paciente_id' => $pacienteId,
            'convite_id' => $convite->id, 'business_destino_id' => $convite->business_id,
            'finalidade' => (string) $escolha['finalidade'], 'tipos' => array_values((array) $escolha['tipos']),
            'periodo_inicio' => $escolha['periodo_inicio'] ?? null, 'periodo_fim' => $escolha['periodo_fim'] ?? null,
            'validade' => (string) $escolha['validade'], 'valido_ate' => $escolha['validade'] === 'continuo' ? ($escolha['valido_ate'] ?? null) : null,
            'texto_versao' => (string) config('nucleopaciente.consentimento_texto_versao'), 'texto_sha256' => hash('sha256', $texto),
        ]);
        Auditoria::query()->create([
            'business_id' => $businessId, 'evento' => 'consentimento_dado', 'ator' => 'paciente', 'paciente_id' => $pacienteId,
            'referencia_tipo' => 'np_consentimentos', 'referencia_id' => $c->id,
            'detalhes' => ['finalidade' => $c->finalidade, 'tipos' => $c->tipos, 'texto_versao' => $c->texto_versao],
        ]);

        return $c;
    }

    /** `Consent` R4 (Trial Use): quem aplica a regra é o código (D3/D4), não o recurso. Sem id interno. */
    public static function paraFhir(Consentimento $c, string $pacienteRef = 'Patient/paciente'): array
    {
        $data = static fn ($d) => $d?->format('Y-m-d');
        $periodo = array_filter(['start' => $data($c->periodo_inicio), 'end' => $data($c->periodo_fim)]);

        return [
            'resourceType' => 'Consent',
            'id' => $c->fhir_id,
            'status' => $c->revoked_at === null ? 'active' : 'inactive',
            'scope' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/consentscope', 'code' => 'patient-privacy']]],
            'category' => [['coding' => [['system' => 'http://loinc.org', 'code' => '59284-0', 'display' => 'Patient Consent']]]],
            'patient' => ['reference' => $pacienteRef],
            'dateTime' => $c->created_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            'policy' => [['uri' => 'https://oimpresso.com/fhir/consent-text/'.$c->texto_versao]],
            'provision' => array_filter([
                'type' => 'permit',
                'period' => array_filter(['start' => $c->created_at->format('Y-m-d'), 'end' => $data($c->valido_ate) ?? $c->created_at->format('Y-m-d')]),
                'actor' => [['role' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType', 'code' => 'IRCP']]],
                    'reference' => ['display' => 'Destino do convite']]],
                'purpose' => [['system' => 'https://oimpresso.com/fhir/CodeSystem/finalidade-envio', 'code' => $c->finalidade]],
                'class' => array_map(static fn (string $t) => ['system' => 'http://hl7.org/fhir/resource-types', 'code' => $t], ['Patient', ...$c->tipos]),
                'dataPeriod' => $periodo ?: null,
            ]),
        ];
    }
}
