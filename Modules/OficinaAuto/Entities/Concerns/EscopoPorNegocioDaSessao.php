<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Entities\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Escopo multi-tenant dos Models da Oficina (Tier 0, ADR 0093).
 *
 * É o mesmo filtro que os Models do módulo já aplicavam numa closure dentro de `booted()`,
 * movido para trait para o MultiTenantScopeArchitectureTest reconhecê-lo (mesma solução da
 * Comunicação Visual). O comportamento não muda, e por isso NÃO usa o App\Scopes\ScopeByBusiness,
 * que difere em três pontos: não filtra sem `auth()`, deixa o superadmin ver linhas sem empresa e ignora o
 * fallback `business.id`.
 *
 * - Filtra `<tabela>.business_id` pela empresa da sessão (`user.business_id`, senão `business.id`).
 * - Sessão ainda sem empresa mas com usuário autenticado: usa a empresa do usuário. O Laravel resolve
 *   o `{order}` da rota ANTES do SetSessionData, então na 1ª requisição depois do login (ou do "lembrar
 *   de mim") a consulta saía sem filtro e abria a OS de outra empresa pela URL (UC-OSH-29).
 * - Sem empresa nem usuário (CLI, fila, link público com token), não filtra: quem chama passa o
 *   business_id explícito.
 * - O escopo continua com o nome `business_id`, então `withoutGlobalScope('business_id')` segue
 *   funcionando onde já era usado.
 */
trait EscopoPorNegocioDaSessao
{
    protected static function bootEscopoPorNegocioDaSessao(): void
    {
        static::addGlobalScope('business_id', function (Builder $query) {
            $businessId = session('user.business_id') ?? session('business.id') ?? auth()->user()?->business_id;
            if ($businessId !== null) {
                $query->where($query->getModel()->getTable().'.business_id', $businessId);
            }
        });
    }
}
