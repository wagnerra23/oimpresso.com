<?php

declare(strict_types=1);

namespace App\Contracts\Jana;

use InvalidArgumentException;

/**
 * Uma configuração que um módulo entrega à Jana. O tipo decide o controle na tela e a conferência do
 * valor, que é a mesma para todos os módulos.
 *
 * `pedeConfirmacao`: ligar ou mudar isto altera preço, valor, estoque ou algo que sai da empresa. A Jana
 * mostra o `ajuda` e só salva depois do sim.
 */
final class Ajuste
{
    public const LIGA = 'liga';
    public const NUMERO = 'numero';
    public const TEXTO = 'texto';
    public const ESCOLHA = 'escolha';

    /** @param array<string, string> $opcoes valor => rótulo, só para ESCOLHA */
    private function __construct(
        public readonly string $chave,
        public readonly string $tipo,
        public readonly string $rotulo,
        public readonly bool|int|string $valor,
        public readonly string $ajuda,
        public readonly bool $pedeConfirmacao,
        public readonly int $min = 0,
        public readonly int $max = 0,
        public readonly array $opcoes = [],
    ) {}

    public static function liga(string $chave, string $rotulo, bool $valor, string $ajuda = '', bool $pedeConfirmacao = false): self
    {
        return new self($chave, self::LIGA, $rotulo, $valor, $ajuda, $pedeConfirmacao);
    }

    public static function numero(string $chave, string $rotulo, int $valor, int $min, int $max, string $ajuda = '', bool $pedeConfirmacao = false): self
    {
        return new self($chave, self::NUMERO, $rotulo, $valor, $ajuda, $pedeConfirmacao, $min, $max);
    }

    /** `$max` em caracteres. */
    public static function texto(string $chave, string $rotulo, string $valor, int $max, string $ajuda = '', bool $pedeConfirmacao = false): self
    {
        return new self($chave, self::TEXTO, $rotulo, $valor, $ajuda, $pedeConfirmacao, 0, $max);
    }

    /** @param array<string, string> $opcoes valor => rótulo */
    public static function escolha(string $chave, string $rotulo, string $valor, array $opcoes, string $ajuda = '', bool $pedeConfirmacao = false): self
    {
        return new self($chave, self::ESCOLHA, $rotulo, $valor, $ajuda, $pedeConfirmacao, 0, 0, $opcoes);
    }

    /**
     * Devolve o valor no tipo certo ou recusa com a frase que a pessoa lê.
     *
     * @throws InvalidArgumentException
     */
    public function conferir(mixed $valor): bool|int|string
    {
        if ($this->tipo === self::LIGA) {
            return filter_var($valor, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                ?? throw new InvalidArgumentException("{$this->rotulo}: escolha ligado ou desligado.");
        }
        if ($this->tipo === self::NUMERO) {
            $n = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => $this->min, 'max_range' => $this->max]]);

            return $n !== false ? $n : throw new InvalidArgumentException("{$this->rotulo}: use um número inteiro de {$this->min} a {$this->max}.");
        }
        // Campo vazio chega como null (ConvertEmptyStringsToNull).
        if ($valor !== null && ! is_scalar($valor)) {
            throw new InvalidArgumentException("{$this->rotulo}: valor inválido.");
        }
        $texto = trim((string) $valor);
        if ($this->tipo === self::ESCOLHA) {
            return array_key_exists($texto, $this->opcoes) ? $texto : throw new InvalidArgumentException("{$this->rotulo}: escolha uma das opções.");
        }

        return mb_strlen($texto) <= $this->max ? $texto : throw new InvalidArgumentException("{$this->rotulo}: use até {$this->max} letras.");
    }

    /** @return array<string, mixed> */
    public function paraTela(): array
    {
        return get_object_vars($this);
    }
}
