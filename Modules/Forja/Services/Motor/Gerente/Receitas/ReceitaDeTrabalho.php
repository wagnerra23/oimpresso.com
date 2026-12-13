<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\Receitas;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Trabalho;

/**
 * Uma receita = um tipo de tarefa do gerente: os passos e como o gerente toca os passos dele.
 *
 * Contrato de casa:
 * - `business_id` vem do trabalho e entra em TODA consulta (CLI não tem sessão; ADR 0093).
 * - Nenhuma receita envia nada. O que sai da empresa vira cartão ({@see \Modules\Forja\Entities\Motor\Tarefa})
 *   que o dono aprova do jeito de sempre; passo do dono só anda pela mão do dono.
 * - Determinística: o mesmo banco dá os mesmos passos.
 */
interface ReceitaDeTrabalho
{
    /** Único por receita; vira `forja_motor_trabalhos.tipo`. */
    public function tipo(): string;

    /**
     * Toca o passo atual, se for do gerente, e devolve os passos (iguais, se nada mudou). Passo do
     * dono só muda aqui quando depende de cartão (aprovar nos cartões).
     *
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    public function avancar(Trabalho $trabalho, array $passos, CarbonImmutable $hoje): array;
}
