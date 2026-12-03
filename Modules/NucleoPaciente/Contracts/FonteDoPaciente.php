<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Contracts;

/**
 * O módulo dono do paciente na empresa de ORIGEM entrega, em FHIR R4, o que o paciente pode liberar
 * ao profissional dele (ADR 0474 D3/D4). O núcleo não lê tabela de outro módulo (ADR 0459 D1): pede
 * aqui. Hoje quem implementa é o Associacoes (`FonteDoAssociado`); sem a ligação, as seções voltam
 * vazias.
 *
 * Regra dura: só o que a seção diz. Nenhuma nota privada de profissão, nenhum texto de evolução.
 */
interface FonteDoPaciente
{
    /**
     * Etapas do laudo/carteirinha do paciente, como `Task` FHIR (status + data de cada etapa).
     *
     * @return list<array<string, mixed>>
     */
    public function etapas(int $businessId, int $contactId): array;

    /**
     * Documentos do paciente, como `DocumentReference` FHIR SEM o binário (título, situação, data).
     *
     * @return list<array<string, mixed>>
     */
    public function documentos(int $businessId, int $contactId): array;
}