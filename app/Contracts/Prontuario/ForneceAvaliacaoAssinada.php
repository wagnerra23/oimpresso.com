<?php

declare(strict_types=1);

namespace App\Contracts\Prontuario;

/**
 * Avaliação de fibromialgia já ASSINADA pelo médico, oferecida ao laudo biopsicossocial
 * (US-DFIB-017 · ADR 0458 D13 · Lei 15.176/2025).
 *
 * Quem implementa é o módulo de apoio ao diagnóstico; quem consome é o laudo do Fisio, ao abrir um
 * rascunho. O contrato fica no núcleo para nenhum dos dois importar o outro. Sem implementação ligada
 * (`app()->bound()` falso), o laudo segue sem sugestão.
 *
 * Só sai avaliação assinada, da empresa e do contato pedidos. O que sai é SUGESTÃO para a equipe
 * confirmar: quem consome não pontua a matriz IFBr-M nem marca a conclusão com isto, e não leva os
 * escores ao paciente (portal, mensagem, PDF) — ADR 0458 D6. Multi-tenant Tier 0 (ADR 0093):
 * `business_id` é argumento explícito.
 */
interface ForneceAvaliacaoAssinada
{
    /**
     * A avaliação assinada mais recente do contato na empresa, ou null.
     *
     * @return array{
     *   criterio: string,
     *   criterio_atendido: bool,
     *   decisao_medico: string,
     *   escores: array{wpi: int, sss: int},
     *   versao_nucleo: string,
     *   assinado_em: string,
     *   medico: array{nome: string, crm_numero: string, crm_uf: string}
     * }|null
     */
    public function assinadaMaisRecente(int $businessId, int $contactId): ?array;
}
