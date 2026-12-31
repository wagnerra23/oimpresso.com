<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas;

/** A mudança pedida numa tarefa não foi feita (US-PCP-037). A mensagem é para a pessoa ler; `status` é o da resposta HTTP. */
final class TarefaRecusada extends \RuntimeException
{
    private function __construct(string $mensagem, public readonly int $status)
    {
        parent::__construct($mensagem);
    }

    /** Não existe, é de outra empresa ou a pessoa não pode vê-la: a resposta é a mesma nos três casos. */
    public static function naoEncontrada(): self
    {
        return new self('Tarefa não encontrada.', 404);
    }

    public static function semPermissao(string $mensagem = 'Você não tem permissão para isto.'): self
    {
        return new self($mensagem, 403);
    }

    public static function porque(string $mensagem): self
    {
        return new self($mensagem, 422);
    }
}
