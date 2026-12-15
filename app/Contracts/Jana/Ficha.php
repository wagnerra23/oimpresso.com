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
     */
    public function __construct(
        public readonly string $caminho,
        public readonly string $titulo,
        public readonly array $campos,
        public readonly string $href,
        public readonly string $rotuloDoLink,
    ) {}

    /** @return array<string, mixed> */
    public function paraTela(): array
    {
        return get_object_vars($this);
    }
}
