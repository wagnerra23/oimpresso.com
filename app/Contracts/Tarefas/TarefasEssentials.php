<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas;

use App\User;

/**
 * Contrato do núcleo para as ToDos do Essentials na aba Tarefas do app das lojas.
 *
 * O núcleo (app/) depende deste contrato; o módulo Essentials o implementa e registra no
 * próprio ServiceProvider. Sem o módulo, vale App\Contracts\Tarefas\Nulo\SemTarefasEssentials
 * (lista vazia). A seta de dependência fica módulo → núcleo (DependencyDirectionTest).
 *
 * Tier 0 (ADR 0093): toda consulta recebe o business_id explícito.
 *
 * @phpstan-type ItemTarefa array{id: int|string, titulo: string, subtitulo: string, prazo: ?string}
 */
interface TarefasEssentials
{
    /**
     * ToDos não concluídas visíveis ao usuário, pelo mesmo escopo da tela web
     * (admin vê as da empresa; os demais, as criadas por eles ou atribuídas a eles).
     * Até 100, pela data.
     *
     * @return list<ItemTarefa>
     */
    public function pendentes(User $user, int $businessId): array;

    /**
     * Conclui a ToDo se ela for visível ao usuário. Devolve false se não achou.
     */
    public function concluir(User $user, int $businessId, int $id): bool;

    /**
     * Detalhe de uma ToDo visível ao usuário (mesmo escopo de pendentes/concluir), concluída ou
     * não. null se não achou. Comentários do mais antigo para o mais novo.
     *
     * @return array{id: int, titulo: string, descricao: ?string, rotulo: string, responsavel: ?string,
     *     prazo: ?string, concluida: bool,
     *     comentarios: list<array{quando: ?string, autor: ?string, texto: string}>}|null
     */
    public function detalhe(User $user, int $businessId, int $id): ?array;

    /**
     * Quem o usuário pode pôr como responsável de uma tarefa nova: as pessoas da própria empresa,
     * se ele pode atribuir tarefas (`essentials.assign_todos`); senão, só ele mesmo.
     *
     * @return list<array{id: int, nome: string}>
     */
    public function responsaveis(User $user, int $businessId): array;

    /**
     * Cria a tarefa pela mesma gravação da tela web (ADR 0440): número de referência, atribuído,
     * activity log e aviso ao atribuído. Responsável de outra empresa → InvalidArgumentException.
     * Sem permissão de atribuir, a tarefa fica com quem criou (a regra da tela).
     *
     * @return array{id: int, titulo: string, responsavel: ?string, prazo: ?string}
     */
    public function criar(User $user, int $businessId, string $titulo, ?int $responsavelId, ?string $prazo): array;
}
