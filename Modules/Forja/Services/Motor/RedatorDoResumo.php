<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

/**
 * Ponto de troca da IA que reescreve o resumo da manhã (ADR 0496 item 3: a IA só escreve).
 *
 * Padrão: não reescreve (devolve null) e o resumo fica com o texto da regra.
 * Por que não usa um serviço da Jana já pronto: nenhum recebe `business_id` explícito,
 * e o resumidor da Jana guarda cache nas tabelas do time, onde dado de cliente não entra
 * (ADR 0496 item 1). Quem ligar a IA aqui troca esta classe no container
 * (`app()->instance(RedatorDoResumo::class, ...)`) por uma que:
 * - recebe só o texto já montado por regra, sem ferramentas e sem acesso ao banco;
 * - registra uso e custo por `business_id`;
 * - devolve texto ou null (falhou, sem orçamento, desligada).
 * Mesmo assim, o ResumoDaManha confere cada número do texto da IA contra o da regra.
 */
class RedatorDoResumo
{
    public function reescrever(int $businessId, string $textoDaRegra): ?string
    {
        return null;
    }
}
