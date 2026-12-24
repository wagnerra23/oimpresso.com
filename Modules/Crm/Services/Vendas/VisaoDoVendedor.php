<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use App\User;

/**
 * De quem são os negócios que a pessoa pode ver (US-CRM-102). Com `visao_por_vendedor` desligada, quem
 * abre o funil vê todos, como sempre foi. Ligada: gerente de vendas vê todos, gerente de equipe vê a
 * equipe e o vendedor vê os seus. Vale na lista, na página, na exportação, na mudança em massa e na API.
 */
final class VisaoDoVendedor
{
    public function __construct(private readonly RecursosDeVendas $recursos, private readonly AjustesDeVendas $ajustes) {}

    /** @return list<int>|null nulo = todos */
    public function donos(int $businessId, User $user): ?array
    {
        if (! $this->recursos->ligado($businessId, 'visao_por_vendedor') || $user->can('crm.vendas.gerir')) {
            return null;
        }
        $donos = [(int) $user->id];
        foreach ($this->ajustes->ler($businessId, 'equipes')['equipes'] as $e) {
            if ((int) $e['gerente_id'] === (int) $user->id) {
                $donos = [...$donos, ...array_map('intval', $e['membros'])];
            }
        }

        return array_values(array_unique($donos));
    }

    /** Negócio que a pessoa não pode ver responde como se não existisse. */
    public function exigir(int $businessId, User $user, int $donoId): void
    {
        $donos = $this->donos($businessId, $user);
        abort_unless($donos === null || in_array($donoId, $donos, true), 404);
    }
}
