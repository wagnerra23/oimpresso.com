<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Business;
use App\Services\Acesso\LiberacaoDoSuporte;
use App\SupportAgent;
use App\User;
use Illuminate\Support\Collection;

/**
 * Modo Suporte (ADR 0305) — resolução de tenants acessíveis ao agente de suporte.
 *
 * É O ÚNICO lugar onde a empresa operadora (biz do config `OPERATOR_BUSINESS_ID`, default 1)
 * é excluída. Regra: `suporte ⊂ (todas as empresas \ operador)`. NUNCA espalhar
 * `if ($business_id == 1)` pelo código — toda decisão de alcance passa por aqui.
 *
 * Distinto de superadmin: o agente de suporte NÃO entra em ADMINISTRATOR_USERNAMES, logo
 * não passa o Gate::before do superadmin — sem escalonamento (App\Providers\AuthServiceProvider).
 *
 * @see memory/decisions/0305-modo-suporte-cross-tenant-exceto-operador.md
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 */
class SupportAccessService
{
    /** Business da empresa operadora — fonte única (config), nunca chumbado. */
    public function operatorBusinessId(): int
    {
        return (int) config('constants.operator_business_id', 1);
    }

    /**
     * Empresas que o suporte nunca alcança: a operadora + `support_excluded_business_ids`
     * (pedido [W] 2026-12-21). Fonte única — a lista e o canAccessBusiness leem daqui.
     *
     * @return list<int>
     */
    public function excludedBusinessIds(): array
    {
        $extra = array_filter(array_map('intval', explode(',', (string) config('constants.support_excluded_business_ids', ''))));

        return array_values(array_unique([$this->operatorBusinessId(), ...$extra]));
    }

    /**
     * O usuário é agente de suporte? (ADR 0309 — emenda à 0305 RF4)
     *
     * Verdadeiro se (a) ele pertence à empresa OPERADORA (biz=1) — o time da operadora É o
     * suporte, decisão Wagner 2026-06-24 — OU (b) tem concessão explícita ativa em
     * support_agents (caminho RF4, para agentes FORA da operadora, ex. contratado externo).
     * Usuários-cliente NUNCA são agentes por aqui.
     */
    public function isSupportAgent(User|int $user): bool
    {
        $model = $user instanceof User ? $user : User::find($user);

        if ($model === null) {
            return false;
        }

        // (a) operadora (biz=1) = time de suporte — todo usuário dela é agente (ADR 0309).
        if ((int) $model->business_id === $this->operatorBusinessId()) {
            return true;
        }

        // (b) concessão explícita (RF4) — agentes fora da operadora.
        return SupportAgent::query()->active()->where('user_id', (int) $model->id)->exists();
    }

    /**
     * Empresas que um agente de suporte PODE acessar: todas, EXCETO a operadora e as excluídas.
     *
     * CROSS-TENANT intencional (ADR 0305): opera sobre todos os business — a empresa é o
     * próprio tenant raiz (sem global scope de business). A exclusão vive só em excludedBusinessIds().
     *
     * @return Collection<int, int>
     */
    public function accessibleBusinessIds(): Collection
    {
        return Business::query()
            ->whereNotIn('id', $this->excludedBusinessIds())
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values();
    }

    /**
     * O agente PODE acessar este business?
     * Verdadeiro só se: é agente de suporte ativo · não é a operadora · a empresa existe.
     */
    public function canAccessBusiness(User|int $user, int $businessId): bool
    {
        if (in_array($businessId, $this->excludedBusinessIds(), true)) {
            return false; // operadora e empresas excluídas nunca são alcançáveis pelo suporte
        }

        if (! $this->isSupportAgent($user)) {
            return false;
        }

        if (app(LiberacaoDoSuporte::class)->fechada($businessId)) {
            return false; // o cliente pediu para autorizar cada entrada e não há autorização valendo
        }

        // CROSS-TENANT intencional (ADR 0305): existência da empresa-cliente alvo.
        return Business::query()->whereKey($businessId)->exists();
    }

    /**
     * Fase A (ADR 0308) — o agente PODE "Acessar como" (login-as) este usuário-alvo?
     *
     * Trava Tier 0 (ponto único, antes do loginUsingId):
     *   a) a empresa do alvo é acessível ao agente — reusa canAccessBusiness, que já exige
     *      agente-de-suporte ativo E exclui a operadora (biz=1);
     *   b) o alvo NÃO é superadmin/admin-username — sem escalonamento pra god;
     *   c) o alvo está apto a logar (status active + allow_login).
     */
    public function canImpersonate(User|int $agent, User $target): bool
    {
        if (! $this->canAccessBusiness($agent, (int) $target->business_id)) {
            return false;
        }

        if ($this->isSuperadmin($target)) {
            return false; // nunca virar um operador/superadmin (escalonamento)
        }

        return $target->status === 'active' && (bool) $target->allow_login;
    }

    /**
     * Espelha o Gate::before (App\Providers\AuthServiceProvider): é superadmin quem tem o
     * username em `administrator_usernames`. Fonte única — não reimplementar a regra fora daqui.
     */
    public function isSuperadmin(User $user): bool
    {
        $list = (string) config('constants.administrator_usernames');

        return in_array(strtolower((string) $user->username), explode(',', strtolower($list)), true);
    }

    /**
     * Equipe da plataforma: usuários ativos da empresa operadora que são superadmin. É quem recebe o
     * aviso das conferências diárias (dinheiro e estoque). Mora aqui para o núcleo não depender de módulo.
     *
     * @return Collection<int, User>
     */
    public function equipeDaPlataforma(): Collection
    {
        // SUPERADMIN: rotina de plataforma sem sessão; a empresa operadora vem do config, nunca do chamador.
        return User::query()->where('business_id', $this->operatorBusinessId())->where('status', 'active')->get()
            ->filter(fn (User $u) => trim((string) $u->username) !== '' && $this->isSuperadmin($u))->values()->toBase();
    }
}
