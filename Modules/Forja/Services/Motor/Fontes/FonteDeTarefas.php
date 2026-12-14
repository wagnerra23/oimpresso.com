<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Uma fonte = um tipo de ação do motor (ADR 0496): lê sinais da empresa,
 * propõe candidatas e, no fim da janela, mede no banco o que aconteceu.
 *
 * Contrato de casa:
 * - `business_id` vem do ciclo e entra em TODA consulta (CLI não tem sessão; ADR 0093/0141).
 * - Nenhuma fonte envia nada. Só propõe; o dono decide; a execução é de outra camada (ADR 0497).
 * - Determinística: a mesma entrada dá as mesmas candidatas, na mesma ordem.
 * - A fonte devolve a candidata SEM chance/nota: o ciclo aplica peso, nota, controle e aviso.
 * - Tabela ou módulo ausente = lista vazia, nunca exceção (empresa sem o módulo).
 */
interface FonteDeTarefas
{
    /** caixa | vendas | entrega | margem | fiscal */
    public function objetivo(): string;

    /** Único por fonte; vira `acao_tipo` da tarefa. Ex.: cobrar_cliente. */
    public function acaoTipo(): string;

    /** Dias até medir o resultado de uma tarefa aprovada (ou do controle). */
    public function janelaDias(): int;

    /** @return list<Candidata> */
    public function candidatas(ContextoDoCiclo $ctx): array;

    /**
     * Mede no banco, nunca pela palavra de alguém. `null` = não dá para medir (fica sem resultado).
     *
     * @return array{sucesso: bool, rs_recuperado: float, dados: array<string, mixed>}|null
     */
    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array;
}
