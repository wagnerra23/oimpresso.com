<?php

declare(strict_types=1);

namespace App\Contracts\Motor;

/**
 * Contrato do núcleo para a memória ÚNICA do dono: regras, pessoas, pendências e preferências que ele
 * disse, mais os palpites que esperam o "sim" dele. A Jana lê daqui em toda conversa do dono e guarda
 * aqui o que deduzir dela.
 *
 * O que este contrato garante:
 *  - O QUE O DONO DISSE VALE. O que a IA deduziu entra como PALPITE: não muda o que o motor faz até
 *    ele confirmar, e descartado não volta.
 *  - SÓ O DONO: quem não é o dono da empresa recebe texto vazio, `false` e `null`.
 *  - SÓ A PRÓPRIA EMPRESA: `businessId` vem da conversa autenticada e entra em toda consulta (ADR 0093).
 *
 * Sem implementação registrada vale {@see Nulo\SemMemoriaDoDono}: a Jana segue só com a memória dela.
 */
interface MemoriaDoDono
{
    /** O que a Jana precisa saber do dono, pronto para as instruções da conversa ('' = nada). */
    public function paraConversa(int $businessId, int $userId): string;

    /**
     * Guarda como palpite um fato que a IA tirou da conversa do dono. `true` = a memória do dono
     * cuida dele (guardado, já sabido ou já descartado); `false` = guarde onde guardava antes.
     *
     * @param  string  $categoria  meta | preferencia | restricao | contexto | acao_pendente
     */
    public function guardarPalpite(int $businessId, int $userId, string $texto, string $categoria, int $conversaId): bool;

    /**
     * Quanto há na memória do dono e onde ele cuida dela.
     *
     * @return array{total: int, palpites: int, url: string}|null
     */
    public function resumo(int $businessId, int $userId): ?array;
}
