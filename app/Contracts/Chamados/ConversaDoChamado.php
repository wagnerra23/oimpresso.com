<?php

declare(strict_types=1);

namespace App\Contracts\Chamados;

/** A conversa de WhatsApp em que o chamado foi aberto. A resposta do cliente volta por {@see ChamadoDoAtendimento::responder()}. */
interface ConversaDoChamado
{
    /**
     * Quais destes chamados podem receber pergunta pela conversa, nesta empresa.
     *
     * @param  list<int>  $chamados
     * @return list<int>
     */
    public function alcanca(int $businessId, array $chamados): array;

    /** Manda a pergunta ao cliente. Falso = não saiu. */
    public function perguntar(int $businessId, int $chamadoId, string $pergunta): bool;
}
