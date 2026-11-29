<?php

namespace Modules\DiagnosticoFibro\Services\Crm;

/**
 * Quem pode usar o módulo é o médico com CRM ativo na empresa da sessão (ADR 0458 D2 · US-DFIB-005).
 * Driver hoje: `CrmDeclaradoManual` (declaração da clínica com data e responsável). A consulta
 * automática ao CFM está PENDENTE: nenhum driver chama serviço externo.
 */
interface VerificaCrm
{
    public function ativo(int $businessId, int $userId): bool;
}
