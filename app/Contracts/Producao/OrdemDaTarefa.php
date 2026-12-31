<?php

declare(strict_types=1);

namespace App\Contracts\Producao;

use App\User;

/**
 * A Ordem de Serviço a que uma tarefa pode ser ligada (US-ESS-024), vista de fora do Modules/Producao.
 *
 * Quem implementa é `Modules\Producao\Services\OrdemDaTarefaService`; sem o módulo vale Nulo\SemOrdemDaTarefa.
 * Cada origem só responde para quem passa no gate dela (pacote + permissão do módulo dono da OS).
 *
 * Tier 0 (ADR 0093): business_id explícito; OS de outra empresa nunca volta.
 */
interface OrdemDaTarefa
{
    /** Origens de OS que a tarefa aceita em `os_tipo`. */
    public const TIPOS = ['oficina', 'assistencia', 'cv', 'producao'];

    /**
     * @return array{tipo: string, id: int, numero: string, cliente: ?string, href: string}|null null quando a OS não
     *                                                                                           existe na empresa ou a pessoa não pode vê-la
     */
    public function achar(User $user, int $businessId, string $tipo, int $id): ?array;

    /** @return list<array{tipo: string, id: int, numero: string, cliente: ?string, href: string}> OS em aberto que a pessoa vê */
    public function abertas(User $user, int $businessId): array;

    /**
     * Várias OS de uma vez, abertas ou não, com o prazo delas. A que não existe na empresa ou a pessoa não pode ver não volta.
     *
     * @param  list<array{0: string, 1: int}>  $pares  origem e id
     * @return array<string, array{tipo: string, id: int, numero: string, cliente: ?string, href: string, prazo: ?string}> por "origem:id"
     */
    public function varias(User $user, int $businessId, array $pares): array;
}
