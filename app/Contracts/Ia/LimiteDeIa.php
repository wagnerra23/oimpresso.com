<?php

declare(strict_types=1);

namespace App\Contracts\Ia;

/**
 * O limite de IA da empresa: fonte única de quanto ela usou no mês e de quanto pode usar (US-COPI-071/072).
 *
 * Toda função nova que chama uma IA paga passa por `usar()`:
 *
 *     $resposta = app(LimiteDeIa::class)->usar($businessId, 'oficina.laudo', fn () => $agente->prompt($pedido), $userId);
 *
 * No limite, `usar()` não chama a IA e lança `App\Exceptions\LimiteDeIaAtingido`, que já vira a mensagem na tela.
 * O valor vem do plano (`copiloto.pro_franquia.respostas`), o mesmo que o anel do rodapé mostra.
 */
interface LimiteDeIa
{
    /**
     * Lido na hora, sem cache: é por aqui que se decide chamar a IA.
     *
     * `franquia` nula = a empresa não tem limite definido, então função nova de IA paga não roda.
     * `parada` = acabou: função nova não roda até `volta_em`. `conversa_parada` = a conversa da Jana também parou.
     *
     * @return array{respostas: int, franquia: int|null, parada: bool, conversa_parada: bool, volta_em: string}
     */
    public function estado(int $businessId): array;

    /**
     * Confere o limite, chama a IA e conta um uso. Se a chamada falhar, não conta.
     *
     * @template T
     *
     * @param  string  $funcao  nome estável, `modulo.funcao` (até 64 letras)
     * @param  callable(): T  $chamada
     * @return T
     *
     * @throws \App\Exceptions\LimiteDeIaAtingido
     */
    public function usar(int $businessId, string $funcao, callable $chamada, ?int $userId = null): mixed;
}
