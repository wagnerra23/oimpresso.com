<?php

declare(strict_types=1);

namespace App\Services\Envio;

use App\Services\Pessoa\CelularDoContato;
use Illuminate\Support\Facades\Log;

/**
 * Trava do envio automático a cliente (config/envio_cliente.php · [W] 2026-12-23).
 *
 * Todo ponto do sistema que manda aviso a cliente SEM uma pessoa apertar enviar pergunta aqui antes.
 * Desligada: deixa passar, nada muda. Ligada: só passa destino da lista; lista vazia, destino vazio ou
 * destino que não se reconhece ficam barrados. Nunca lança: aviso barrado não derruba a venda, a OS ou a
 * cobrança que o gerou.
 *
 * A lista de pontos que perguntam é fixada por tests/Unit/Envio/PontosDeEnvioTest.php.
 */
final class TravaDeEnvioAoCliente
{
    /** Motivo gravado por quem registra o desfecho do envio. */
    public const MOTIVO = 'trava_de_envio';

    /** Profundidade de {@see foraDaTrava()}; estático porque esta classe é resolvida a cada chamada. */
    private static int $fora = 0;

    public function ligada(): bool
    {
        return (bool) config('envio_cliente.trava_ligada', false);
    }

    /**
     * O aviso automático pode sair para este destino? Barrado fica no log, sem o número nem o e-mail.
     *
     * @param  string  $origem  quem pergunta, para achar no log (ex.: `financeiro.regua_cobranca`)
     */
    public function permite(?string $destino, string $origem, ?int $businessId = null): bool
    {
        if (! $this->ligada() || self::$fora > 0 || $this->naLista((string) $destino)) {
            return true;
        }
        Log::info('[envio.trava] aviso automático barrado', ['origem' => $origem, 'business_id' => $businessId]);

        return false;
    }

    /**
     * Envio em massa (campanha): sai inteiro ou não sai. Um destino fora da lista barra todos, porque a
     * campanha é marcada como enviada uma vez só e quem ficasse de fora não receberia depois.
     *
     * @param  iterable<string|null>  $destinos
     */
    public function permiteTodos(iterable $destinos, string $origem, ?int $businessId = null): bool
    {
        foreach ($destinos as $destino) {
            if (! $this->permite($destino, $origem, $businessId)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Envio que não passa pela trava, mas usa o mesmo caminho do que passa: o que uma pessoa pediu na
     * tela (2ª via da cobrança) e as exceções do [W] (lembretes de saúde, perícia e prazos).
     *
     * @template T
     *
     * @param  callable(): T  $envio
     * @return T
     */
    public function foraDaTrava(callable $envio): mixed
    {
        self::$fora++;
        try {
            return $envio();
        } finally {
            self::$fora--;
        }
    }

    /** Agora, dentro de {@see foraDaTrava()}? Quem enfileira guarda isto, porque na fila a exceção já fechou. */
    public function suspensa(): bool
    {
        return self::$fora > 0;
    }

    private function naLista(string $destino): bool
    {
        $destino = trim($destino);
        // Mais de um destino no mesmo campo ("a,b"): todos têm de estar na lista.
        $partes = array_filter(array_map('trim', preg_split('/[,;]/', $destino) ?: []), fn ($p) => $p !== '');
        if ($partes === []) {
            return false;
        }
        foreach ($partes as $parte) {
            if (! $this->umNaLista($parte)) {
                return false;
            }
        }

        return true;
    }

    private function umNaLista(string $destino): bool
    {
        foreach ((array) config('envio_cliente.destinos_permitidos', []) as $permitido) {
            $permitido = trim((string) $permitido);
            if (str_contains($destino, '@') || str_contains($permitido, '@')) {
                if ($permitido !== '' && mb_strtolower($destino) === mb_strtolower($permitido)) {
                    return true;
                }

                continue;
            }
            // Celular: compara o número nacional, com ou sem 55 e com ou sem o nono dígito.
            $a = CelularDoContato::canonico($destino);
            if ($a !== '' && $a === CelularDoContato::canonico($permitido)) {
                return true;
            }
        }

        return false;
    }
}
