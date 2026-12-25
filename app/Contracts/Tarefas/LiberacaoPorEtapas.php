<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas;

/**
 * Contrato do núcleo para uma mudança esperar a versão dela: uma empresa primeiro, depois todas.
 *
 * Quem escreve a mudança pergunta pelo número da tarefa; quem publica escolhe as empresas em Equipe ›
 * Versões, sem mexer no código. Numa rota: `middleware('na_versao:DEV-12')`.
 */
interface LiberacaoPorEtapas
{
    /** A mudança desta tarefa já chegou a esta empresa? Falso enquanto não sai, e quando a versão é desfeita. */
    public function chegou(string $tarefa, int $empresa): bool;
}
