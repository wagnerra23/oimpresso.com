<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas;

use App\User;
use Carbon\CarbonInterface;

/**
 * Contrato do núcleo para a Equipe saber de quem é o pedido por trás de uma tarefa.
 *
 * O Voz do Cliente é o dono de `voz_sinais` e implementa; a Forja lê por aqui e nunca toca a tabela.
 * O texto do relato e o nome de quem pediu não passam por este contrato (LGPD).
 */
interface PedidosDoCliente
{
    /**
     * Quem espera por cada tarefa: os chamados aceitos com ela e os iguais juntados neles.
     *
     * @param  list<string>  $tarefas
     * @return array<string, array{empresas: list<int>, pedidos: int, gravidade: int, desde: string}>
     */
    public function porTarefa(array $tarefas): array;

    /** O prazo prometido mudou: aparece em "Meus chamados". Devolve quantas pessoas viram o aviso acender. */
    public function avisarPrazo(string $tarefa): int;

    /** A pessoa é uma das que pediram esta tarefa? */
    public function pediu(string $tarefa, User $pessoa): bool;

    /**
     * Os chamados que a empresa abriu no período, com o que mede o atendimento.
     *
     * @return list<array{id: int, tarefa: ?string, gravidade: int, aberto_em: string, respondido_em: ?string, fechado_em: ?string}>
     */
    public function daEmpresa(int $businessId, CarbonInterface $de, CarbonInterface $ate): array;
}
