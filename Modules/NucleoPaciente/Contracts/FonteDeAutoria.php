<?php

namespace Modules\NucleoPaciente\Contracts;

/**
 * Quem escreveu e assinou cada registro do prontuário, entregue pelo módulo DONO do dado
 * (E1-09 · ADR 0478 · ADR 0459 D4). O núcleo transforma em `Provenance` ao exportar — o recurso
 * clínico continua sem nome de profissional (o paciente baixa o mesmo Bundle), e a autoria vai à
 * parte, só quando quem exporta é o profissional.
 *
 * Regras: só dado da empresa e do paciente pedidos; `alvo` é a referência FHIR do recurso que o
 * adaptador do mesmo módulo gerou (`Encounter/atendimento-…`); `sha256` é do conteúdo assinado.
 */
interface FonteDeAutoria
{
    /**
     * @return list<array{alvo: string, autor: string, registro: ?string, assinado_em: string, sha256: string, assinatura: ?string}>
     *   `assinatura` = CMS/PKCS#7 em base64 quando houver assinatura ICP-Brasil (PR C3); null = assinatura no sistema.
     */
    public function autoria(int $businessId, int $pacienteId): array;
}
