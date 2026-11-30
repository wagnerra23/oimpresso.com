<?php

namespace Modules\NucleoPaciente\Contracts;

use DateTimeInterface;

/**
 * Contrato que o módulo DONO do dado implementa para entregar registros ao núcleo como recurso
 * HL7 FHIR R4 (ADR 0459 D1/D4). O núcleo nunca lê tabela de outro módulo: chama o adaptador.
 * Os adaptadores reais (Fisio: Patient, Encounter, Observation…) nascem no PR 2 (US-NP-002).
 *
 * Regras do contrato (conferidas por ConferenciaRecurso):
 * - um adaptador produz um único `resourceType`, um dos de TIPOS;
 * - `registros()` só devolve dado da empresa e do paciente pedidos, no período pedido;
 * - `paraFhir()` é transformação pura: não lê banco, sessão nem requisição, e não interpreta
 *   dado (sem escore, alerta ou sugestão — ADR 0450/0458, D8).
 */
interface AdaptadorFhir
{
    /** Recursos da D4. `Consent` e `Provenance` são gerados pelo próprio núcleo. */
    public const TIPOS = [
        'Patient', 'Encounter', 'Observation', 'QuestionnaireResponse',
        'Condition', 'DocumentReference', 'Consent', 'Provenance',
    ];

    public function tipoRecurso(): string;

    /** @return iterable<mixed> registros do módulo-fonte, da empresa e do paciente, no período */
    public function registros(int $businessId, int $pacienteId, ?DateTimeInterface $de, ?DateTimeInterface $ate): iterable;

    /** @return array<string, mixed> recurso FHIR (JSON decodificado) com `resourceType` e `id` */
    public function paraFhir(mixed $registro): array;
}
