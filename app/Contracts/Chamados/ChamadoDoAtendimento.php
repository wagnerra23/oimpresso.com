<?php

declare(strict_types=1);

namespace App\Contracts\Chamados;

/**
 * Chamado aberto por quem atende, no lugar do cliente. Quando ele termina, o módulo Chamados dispara
 * {@see \App\Events\ChamadoRespondido} e o atendimento decide se avisa (US-WA-335).
 */
interface ChamadoDoAtendimento
{
    /**
     * @param  array{autor_nome?: ?string, tipo?: string, severidade?: ?int, documento?: ?string}  $dados
     * @return array{id: int, numero: string}
     */
    public function abrir(int $businessId, string $texto, array $dados = []): array;

    /** @return array{id: int, numero: string, situacao: string, resposta: ?string, tarefa: ?string}|null */
    public function situacao(int $businessId, int $chamadoId): ?array;
}
