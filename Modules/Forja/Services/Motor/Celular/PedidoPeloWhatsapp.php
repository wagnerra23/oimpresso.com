<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Celular;

/**
 * Marca o turno da Jana que veio do WhatsApp do dono (RUNBOOK-tela-unica, etapa 7 · UC-JUNICA-64).
 *
 * No celular não há tela ao lado: o orçamento pedido por lá vira o cartão do motor (que se aprova pelo
 * código), não a calculadora preenchida. Quem monta o cartão no turno o registra aqui, e a resposta ao
 * dono leva o texto exato do cartão e o código ({@see RespostaDoDonoNoWhatsapp}).
 *
 * Vale só dentro de {@see durante}, no mesmo processo (o turno da Jana é síncrono); fora dele, nada muda.
 */
final class PedidoPeloWhatsapp
{
    private static bool $ativo = false;

    /** @var list<int> */
    private static array $cartoes = [];

    /**
     * Roda o turno marcado como vindo do WhatsApp e devolve o resultado e os cartões montados nele.
     *
     * @template T
     *
     * @param  callable(): T  $turno
     * @return array{valor: T, cartoes: list<int>}
     */
    public static function durante(callable $turno): array
    {
        [$antes, $cartoesAntes] = [self::$ativo, self::$cartoes];
        self::$ativo = true;
        self::$cartoes = [];
        try {
            $valor = $turno();

            return ['valor' => $valor, 'cartoes' => self::$cartoes];
        } finally {
            [self::$ativo, self::$cartoes] = [$antes, $cartoesAntes];
        }
    }

    public static function ativo(): bool
    {
        return self::$ativo;
    }

    public static function registrar(int $tarefaId): void
    {
        if (self::$ativo && $tarefaId > 0 && ! in_array($tarefaId, self::$cartoes, true)) {
            self::$cartoes[] = $tarefaId;
        }
    }
}
