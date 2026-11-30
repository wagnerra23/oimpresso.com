<?php

declare(strict_types=1);

namespace App\Contracts\Prontuario;

/**
 * Prontuário que recebe a avaliação de fibromialgia ASSINADA pelo médico (US-DFIB-012 · ADR 0458 D2).
 *
 * Quem chama é só o `Modules\DiagnosticoFibro` (DfibAssinatura), e só depois da assinatura. Quem
 * implementa é o módulo de prontuário que quiser receber (nenhum hoje: o Fisio é prontuário de
 * fisioterapia, e ligar o documento médico lá é decisão [W]). Sem ninguém ligado, a assinatura vale e
 * nada é entregue (`app()->bound()` falso). O contrato fica no núcleo para o regulado não importar
 * outro módulo e outro módulo não importar o regulado.
 *
 * Quem implementa NÃO mostra o documento ao paciente (portal, mensagem, PDF): mostrar o resultado ao
 * paciente reabre a avaliação regulatória (ADR 0458 D6). Se quem implementa gerar algo que chegue ao
 * paciente sobre esta avaliação, usa SÓ `aviso_paciente` (US-DFIB-015 · D12): o aviso de que houve apoio
 * de software, sem escore, limiar nem conclusão. Decisão, motivo e anexo ficam no prontuário.
 * Multi-tenant Tier 0 (ADR 0093):
 * `business_id` é argumento explícito; o contato tem de ser da mesma empresa (quem implementa confere).
 */
interface RecebeAvaliacaoAssinada
{
    /**
     * @param  array{
     *   avaliacao_id: int,
     *   decisao: string,
     *   motivo: ?string,
     *   medico: array{nome: string, crm_numero: string, crm_uf: string},
     *   assinado_em: string,
     *   frase_apoio: string,
     *   aviso_paciente: string,
     *   anexo: array<string, mixed>
     * }  $documento  decisão do médico + o cálculo como anexo (versão, entrada confirmada, saída, diferenciais)
     * @return array{entregue: bool, referencia: ?string, motivo: ?string}
     */
    public function receber(int $businessId, int $contactId, array $documento): array;
}
