<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use App\Contracts\Producao\OrdemDaTarefa;
use App\User;
use App\Utils\ModuleUtil;
use Modules\Producao\Http\Controllers\OrdensController;

/**
 * OS que uma tarefa pode apontar (US-ESS-024). Reusa a lista geral de Ordens de Serviço: as mesmas quatro fontes e o
 * mesmo cálculo de quem vê cada uma (`OrdensController::fontes`). O valor da OS nunca sai por aqui.
 */
final class OrdemDaTarefaService implements OrdemDaTarefa
{
    public function __construct(private readonly OrdensDeServico $ordens, private readonly ModuleUtil $moduleUtil) {}

    public function achar(User $user, int $businessId, string $tipo, int $id): ?array
    {
        $os = $this->ordens->uma($businessId, $this->pode($user, $businessId), (int) $user->id, $tipo, $id);

        return $os === null ? null : $this->resumo($os);
    }

    public function abertas(User $user, int $businessId): array
    {
        $lista = $this->ordens->lista($businessId, $this->pode($user, $businessId), (int) $user->id, now());

        return array_map(fn (array $os) => $this->resumo($os), array_values(array_filter($lista, fn (array $os) => $os['aberta'])));
    }

    /** @return array{oficina: bool, assistencia: bool, assistencia_so_minhas: bool, cv: bool, producao: bool, valor: bool} */
    private function pode(User $user, int $businessId): array
    {
        return ['valor' => false] + OrdensController::fontes($user, $businessId, $this->moduleUtil);
    }

    /**
     * @param  array<string, mixed>  $os
     * @return array{tipo: string, id: int, numero: string, cliente: ?string, href: string}
     */
    private function resumo(array $os): array
    {
        return ['tipo' => (string) $os['tipo'], 'id' => (int) $os['id'], 'numero' => (string) $os['numero'],
            'cliente' => $os['cliente'] !== null ? (string) $os['cliente'] : null, 'href' => (string) $os['href']];
    }
}
