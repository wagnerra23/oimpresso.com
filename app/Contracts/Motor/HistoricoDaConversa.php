<?php

declare(strict_types=1);

namespace App\Contracts\Motor;

/**
 * Um histórico só para a conversa da pessoa (UC-MOTOR-417): o que o dono pergunta na tela do motor
 * fica na mesma conversa que ele tem com a Jana, e as duas telas mostram a mesma coisa.
 *
 * A Jana registra a implementação real; sem ela, o motor responde e não guarda.
 *
 * Tier 0 (ADR 0093): empresa e pessoa vêm do chamador, conferidas lá. A conversa é da pessoa:
 * nunca devolve a de outro usuário, nem da mesma empresa.
 *
 * @phpstan-type Troca array{id: int, pergunta: string, resposta: string, fontes: list<array{tipo: string, id: int|string}>, redigido_por: string, criada_em: string|null}
 */
interface HistoricoDaConversa
{
    /**
     * Guarda uma pergunta e a resposta na conversa aberta da pessoa; sem nenhuma, abre uma.
     *
     * @param  list<array{tipo: string, id: int|string}>  $fontes
     * @param  string  $paraIa  a resposta como um modelo pode ler: texto que veio de fora da empresa vai marcado como dado
     * @return array{id: int, criada_em: string|null}
     */
    public function guardar(int $businessId, int $userId, string $pergunta, string $resposta, array $fontes, string $redigidoPor, string $paraIa): array;

    /**
     * As últimas trocas da conversa aberta da pessoa, da mais antiga para a mais nova.
     *
     * @return list<Troca>
     */
    public function ultimas(int $businessId, int $userId, int $limite): array;
}
