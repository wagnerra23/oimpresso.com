<?php

declare(strict_types=1);

namespace App\Contracts\Jana;

/**
 * O resumo de um registro (título, cliente, OS...) para abrir ao lado da conversa da Jana.
 *
 * Só leitura: mudar é na tela do módulo, pelo `href`. Os valores já vêm escritos para a pessoa ler.
 */
final class Ficha
{
    /**
     * @param  string  $caminho  onde fica no menu. Ex.: `Finanças › Contas a receber`
     * @param  list<array{chave: string, rotulo: string, valor: string}>  $campos  na ordem de leitura
     * @param  string  $href  endereço interno da tela completa
     * @param  list<array{rotulo: string, valor: float}>  $serie  valores em reais, dia a dia, para um gráfico; vazio = sem gráfico
     */
    public function __construct(
        public readonly string $caminho,
        public readonly string $titulo,
        public readonly array $campos,
        public readonly string $href,
        public readonly string $rotuloDoLink,
        public readonly array $serie = [],
    ) {}

    /**
     * Monta `$campos` a partir de linhas `[chave, rótulo, valor]`, sem as de valor vazio.
     *
     * @param  list<array{string, string, string}>  $linhas
     * @return list<array{chave: string, rotulo: string, valor: string}>
     */
    public static function campos(array $linhas): array
    {
        return array_values(array_map(
            fn (array $l) => ['chave' => $l[0], 'rotulo' => $l[1], 'valor' => $l[2]],
            array_filter($linhas, fn (array $l) => trim($l[2]) !== ''),
        ));
    }

    public static function reais(mixed $valor): string
    {
        $valor = round((float) $valor, 2);

        return ($valor < 0 ? '-' : '').'R$ '.number_format(abs($valor), 2, ',', '.');
    }

    /** @return array<string, mixed> */
    public function paraTela(): array
    {
        return get_object_vars($this);
    }
}
