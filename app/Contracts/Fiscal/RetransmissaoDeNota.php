<?php

declare(strict_types=1);

namespace App\Contracts\Fiscal;

/**
 * Retransmitir uma NF-e/NFC-e que a SEFAZ recusou (ou que não chegou lá), pela regra do módulo fiscal.
 *
 * O que este contrato garante:
 *  - usa o caminho que o módulo fiscal já tem (no NfeBrasil, `NfeService::retransmitir`): a emissão
 *    antiga NUNCA é apagada (CONFAZ SINIEF 07/2005 Art. 14), fica `inutilizada` e a nota sai de novo
 *    com número novo; a emissão em `erro_envio` é conferida na SEFAZ antes, quando há o XML enviado;
 *  - só nota `rejeitada` ou `erro_envio` ligada a uma venda; autorizada, cancelada ou de outra
 *    empresa não se retransmite;
 *  - SÓ A PRÓPRIA EMPRESA: `businessId` vem do chamador e entra em toda consulta (Tier 0, ADR 0093);
 *  - não corrige cadastro nenhum: quem chama decide se a causa da recusa já foi resolvida.
 *  - nunca lança: falha vira `retransmitida` = false com o motivo.
 *
 * O núcleo depende deste contrato; o NfeBrasil implementa e registra no provider dele. Sem o
 * NfeBrasil, vale {@see Nulo\SemRetransmissaoDeNota}: nada se retransmite.
 */
interface RetransmissaoDeNota
{
    /**
     * status, numero e cstat são os da emissão nova (ou da antiga, se a SEFAZ já a tinha registrado).
     *
     * @return array{retransmitida: bool, status: string|null, numero: string|null, cstat: string|null, motivo: string|null}
     */
    public function retransmitir(int $businessId, int $emissaoId): array;
}
