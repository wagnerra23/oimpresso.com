<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas;

use App\User;
use Carbon\CarbonInterface;

/**
 * Contrato do núcleo para a Equipe saber de quem é o pedido por trás de uma tarefa.
 *
 * O Voz do Cliente é o dono de `voz_sinais` e implementa; a Forja lê por aqui e nunca toca a tabela.
 * O nome de quem pediu não passa por este contrato, e o texto do relato só sai para quem já pode lê-lo (LGPD).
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

    /**
     * O prazo prometido mudou: aparece em "Meus chamados", também para quem relatou igual.
     *
     * @param  list<int>|null  $empresas  só estas veem o prazo; nulo = todas
     * @return int  quantas pessoas viram o aviso acender
     */
    public function avisarPrazo(string $tarefa, ?array $empresas = null): int;

    /**
     * Os chamados que ainda não viraram tarefa, para achar pedido parecido. Só para quem tria, e sem
     * telefone, e-mail nem documento.
     *
     * @return list<array{id: int, texto: string}>
     */
    public function naEntrada(User $quem, int $quantos = 200): array;

    /** A pessoa é uma das que pediram esta tarefa? */
    public function pediu(string $tarefa, User $pessoa): bool;

    /**
     * As tarefas dos chamados desta pessoa, também quando o dela foi juntado a outro igual.
     *
     * @return list<string>
     */
    public function tarefasDe(User $pessoa): array;

    /**
     * Destas tarefas, as que ainda têm chamado sem resposta final (também o que voltou).
     *
     * @param  list<string>  $tarefas
     * @return list<string>
     */
    public function abertas(array $tarefas): array;

    /**
     * Os chamados que a empresa abriu no período, com o que mede o atendimento.
     *
     * @return list<array{id: int, tarefa: ?string, gravidade: int, aberto_em: string, respondido_em: ?string, fechado_em: ?string}>
     */
    public function daEmpresa(int $businessId, CarbonInterface $de, CarbonInterface $ate): array;
}
