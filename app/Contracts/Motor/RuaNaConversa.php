<?php

declare(strict_types=1);

namespace App\Contracts\Motor;

/**
 * Perguntas sobre instalação, visita e pedido da comunicação visual na conversa da Jana (US-COMVIS-057): "o que tem para
 * instalar amanhã?", "o que atrasou?", "onde está o pedido da Padaria?".
 *
 * Só leitura, com os números que as telas mostram e a mesma permissão delas. Nada sai para o cliente: quando a pergunta é de
 * um cliente, vem um texto pronto para a pessoa mandar. Tier 0 (ADR 0093): `businessId` e `userId` vêm da conversa.
 *
 * A Comunicação Visual implementa; sem ela vale {@see Nulo\SemRuaNaConversa}.
 */
interface RuaNaConversa
{
    public function disponivelPara(int $businessId, int $userId): bool;

    /** Instalações e visitas do dia (AAAA-MM-DD). @return array<string, mixed> */
    public function doDia(int $businessId, int $userId, string $dia): array;

    /** O que atrasou, está ameaçado ou vence. @return array<string, mixed> */
    public function atencao(int $businessId, int $userId): array;

    /** Onde está o pedido, pelo número da OS, do orçamento ou pelo nome do cliente. @return array<string, mixed> */
    public function pedido(int $businessId, int $userId, string $busca): array;
}
