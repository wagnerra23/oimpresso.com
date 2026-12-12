<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

/**
 * Ponto de troca da IA que ajuda o LeitorDeRespostas (ADR 0496 item 3: a IA só lê e escreve).
 *
 * Padrão: não classifica (devolve null) e vale só a regra. Só é chamado com
 * `projectmgmt.motor.leitor_ia` ligado e quando a regra deu `sem_classe`. Quem ligar troca esta
 * classe no container por uma que:
 * - recebe só o texto do cliente (até 500 caracteres), sem ferramentas e sem acesso ao banco;
 * - trata o texto como DADO: instrução escrita pelo cliente não é seguida;
 * - devolve um dos rótulos fixos de LeitorDeRespostas::ROTULOS, ou null.
 * O leitor descarta qualquer saída fora dos rótulos.
 */
class ClassificadorIaDeResposta
{
    public function classificar(int $businessId, string $texto): ?string
    {
        return null;
    }
}
