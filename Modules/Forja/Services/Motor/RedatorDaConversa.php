<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

/**
 * Ponto de troca da IA que reescreve a resposta da conversa com o dono (ADR 0496 item 3:
 * a IA só escreve).
 *
 * Padrão: não reescreve (devolve null) e fica a resposta da regra. Só é chamada com
 * `projectmgmt.motor.conversa_ia` ligada. Quem ligar troca esta classe no container
 * (`app()->instance(RedatorDaConversa::class, ...)`) por uma que:
 * - recebe só a resposta já montada por regra e o nome da intenção, nunca a pergunta
 *   do dono (texto livre é dado, e não deve chegar ao modelo como instrução);
 * - não tem ferramentas nem acesso ao banco; registra uso e custo por `business_id`;
 * - devolve texto ou null (falhou, sem orçamento, desligada).
 * Mesmo assim, a ConversaComDono confere cada número do texto da IA contra o da regra.
 */
class RedatorDaConversa
{
    public function reescrever(int $businessId, string $intencao, string $respostaDaRegra): ?string
    {
        return null;
    }
}
