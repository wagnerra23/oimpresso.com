<?php

declare(strict_types=1);

namespace App\Contracts\Tarefas;

use App\User;

/**
 * As tarefas da empresa na aba Tarefas da Produção (US-PCP-037).
 *
 * Quem implementa é `Modules\Essentials\Services\TarefasNaProducao`; sem o módulo vale Nulo\SemTarefasDaProducao.
 * A Produção não lê nem grava a tabela de tarefas. `$coordena` é quem tem `producao.etapa.mover`.
 *
 * Quem vê: as que a pessoa criou ou em que está (admin vê todas), as sem responsável e, para quem coordena, as das OS que
 * ela pode ver. OS que a pessoa não pode ver vem como `os_oculta`, sem número nem cliente.
 *
 * Tier 0 (ADR 0093): business_id explícito. Toda recusa é TarefaRecusada.
 *
 * @phpstan-type OsDaLinha array{tipo: string, id: int, numero: string, cliente: ?string, href: string, prazo: ?string}
 * @phpstan-type Pode array{andar: bool, assumir: bool, editar: bool, pessoas: bool}
 * @phpstan-type Linha array{id: int, ref: ?string, titulo: string, prazo: ?string, situacao: string, prioridade: ?string,
 *     pessoas: list<array{id: int, nome: string}>, comentarios: int, os: OsDaLinha|null, os_oculta: bool, pode: Pode}
 * @phpstan-type Ficha array{id: int, ref: ?string, titulo: string, prazo: ?string, situacao: string, prioridade: ?string,
 *     pessoas: list<array{id: int, nome: string}>, comentarios: int, os: OsDaLinha|null, os_oculta: bool, pode: Pode,
 *     descricao: ?string, notas: list<array{id: int, quem: ?string, quando: ?string, texto: string}>}
 */
interface TarefasDaProducao
{
    public const SITUACOES = ['new', 'in_progress', 'on_hold', 'completed'];

    public const PRIORIDADES = ['low', 'medium', 'high', 'urgent'];

    /** A empresa tem as tarefas no pacote. */
    public function disponivel(User $user, int $businessId): bool;

    /** @return array{criar: bool, atribuir: bool} */
    public function pode(User $user, int $businessId): array;

    /**
     * Em aberto (as que vencem antes primeiro) e concluídas recentes. `por_os` conta todas as tarefas de cada OS da lista.
     *
     * @return array{itens: list<Linha>, por_os: array<string, array{feitas: int, total: int}>, teto: int|null, teto_feitas: int|null}
     *                                                                                                                                 `teto` é quantas vieram quando havia mais
     */
    public function lista(User $user, int $businessId, bool $coordena): array;

    /** @return Ficha */
    public function abrir(User $user, int $businessId, bool $coordena, int $id): array;

    /** @return list<array{id: int, nome: string}> quem pode ser responsável; vazia para quem não atribui */
    public function pessoas(User $user, int $businessId): array;

    /**
     * Sem `essentials.assign_todos` a tarefa fica com quem criou. A mesma `$chave` cria uma só.
     *
     * @param  array{0: string, 1: int}|null  $os  origem e id
     * @return Ficha
     */
    public function criar(User $user, int $businessId, bool $coordena, string $titulo, string $prazo, ?array $os, ?int $responsavelId, string $chave): array;

    /**
     * Parar exige o motivo, que vira comentário. `$desfazer` volta uma conclusão à situação anterior, sem pedir motivo.
     *
     * @return Ficha
     */
    public function situar(User $user, int $businessId, bool $coordena, int $id, string $situacao, ?string $motivo, bool $desfazer): array;

    /** @return Ficha */
    public function comentar(User $user, int $businessId, bool $coordena, int $id, string $texto, string $chave): array;

    /**
     * Fica com uma tarefa sem responsável. De duas pessoas ao mesmo tempo, uma ganha e a outra é recusada.
     *
     * @return Ficha
     */
    public function assumir(User $user, int $businessId, bool $coordena, int $id): array;

    /** @return Ficha */
    public function mudarPrazo(User $user, int $businessId, bool $coordena, int $id, string $dia): array;

    /** @return Ficha */
    public function mudarPrioridade(User $user, int $businessId, bool $coordena, int $id, string $prioridade): array;

    /**
     * Quem entra e quem sai, para que duas pessoas mexendo na mesma tarefa não apaguem a escolha uma da outra.
     *
     * @param  list<int>  $entram
     * @param  list<int>  $saem
     * @return Ficha|null null quando quem mudou deixou de ver a tarefa
     */
    public function mudarPessoas(User $user, int $businessId, bool $coordena, int $id, array $entram, array $saem): ?array;
}
