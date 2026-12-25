<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Quem administra usuários age até onde vai a própria função. Só o administrador da empresa mexe no
 * acesso de outro administrador, e a empresa nunca fica sem um administrador que consiga entrar.
 *
 * Cada método devolve a mensagem para a pessoa, ou null quando pode seguir.
 */
final class ProtecaoDeConta
{
    public function administra(User $pessoa, int $businessId): bool
    {
        return $pessoa->hasRole('Admin#'.$businessId) || $pessoa->can('superadmin');
    }

    /**
     * Senha, e-mail, usuário, login, situação, função e exclusão da conta de um administrador. Com
     * `acesso.conferir_funcao_de_terceiros` ligado, também de quem tem função mais ampla que a sua.
     */
    public function mexerNoAcesso(User $autor, User $alvo, int $businessId): ?string
    {
        if ((int) $autor->id === (int) $alvo->id || $this->administra($autor, $businessId)) {
            return null;
        }
        if ($alvo->hasRole('Admin#'.$businessId)) {
            return 'Só um administrador da empresa altera o acesso de outro administrador.';
        }
        if (config('acesso.conferir_funcao_de_terceiros')
            && $this->alemDe($autor, $alvo->getPermissionsViaRoles()->pluck('name')->all()) !== []) {
            return 'A função desta pessoa permite mais do que a sua. Peça a um administrador da empresa.';
        }

        return null;
    }

    /**
     * Dar uma função: para si mesma, a pessoa só fica com o que já pode. Para outra pessoa a mesma
     * conta vale com `acesso.conferir_funcao_de_terceiros` ligado.
     */
    public function darFuncao(User $autor, ?User $alvo, int $roleId, int $businessId): ?string
    {
        if ($this->administra($autor, $businessId)) {
            return null;
        }
        if ($alvo && (int) optional($alvo->roles->first())->id === $roleId) {
            return null;
        }
        $propria = $alvo && (int) $alvo->id === (int) $autor->id;
        if (! $propria && ! config('acesso.conferir_funcao_de_terceiros')) {
            return null;
        }

        $role = Role::query()->where('business_id', $businessId)->find($roleId);
        $aMais = $role ? $this->alemDe($autor, $role->permissions->pluck('name')->all()) : [];

        return $aMais === [] ? null : 'Esta função permite mais do que a sua. Peça a um administrador da empresa.';
    }

    /**
     * Permissões novas numa função. `$role` null é função nova: ninguém a usa ainda.
     *
     * @param  array<int, string>  $permissoes
     */
    public function mudarPermissoes(User $autor, ?Role $role, array $permissoes, int $businessId): ?string
    {
        if ($this->administra($autor, $businessId)) {
            return null;
        }
        $propria = $role !== null && $autor->hasRole($role->name);
        if (! $propria && ! config('acesso.conferir_funcao_de_terceiros')) {
            return null;
        }

        $novas = array_diff($permissoes, $role ? $role->permissions->pluck('name')->all() : []);

        return $this->alemDe($autor, $novas) === []
            ? null
            : 'Você só pode acrescentar permissões que também tem. Peça a um administrador da empresa.';
    }

    /**
     * Lojas liberadas: ninguém amplia as próprias.
     *
     * @param  array<int, string>  $permissoes  'access_all_locations' e 'location.<id>'
     */
    public function ampliarLojas(User $autor, User $alvo, array $permissoes, int $businessId): ?string
    {
        if ((int) $autor->id !== (int) $alvo->id || $this->administra($autor, $businessId)
            || $autor->can('access_all_locations') || $this->alemDe($autor, $permissoes) === []) {
            return null;
        }

        return 'Peça a um administrador da empresa para liberar outra loja para você.';
    }

    /**
     * A conta é o último administrador que consegue entrar? Chame dentro da transação da mudança:
     * a linha da empresa fica travada para dois pedidos simultâneos não tirarem os dois últimos.
     */
    public function ultimoAdministrador(User $alvo, int $businessId): ?string
    {
        DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id');

        $ativos = $this->administradoresAtivos($businessId);
        if ($ativos !== [(int) $alvo->id]) {
            return null;
        }

        return 'Esta é a única conta de administrador que entra no sistema. Defina outro administrador antes.';
    }

    /** @return array<int, int> */
    public function administradoresAtivos(int $businessId): array
    {
        return DB::table('users')
            ->join('model_has_roles as m', function ($j) {
                $j->on('m.model_id', '=', 'users.id')->where('m.model_type', User::class);
            })
            ->join('roles', 'roles.id', '=', 'm.role_id')
            ->where('users.business_id', $businessId)
            ->where('roles.name', 'Admin#'.$businessId)
            ->where('users.status', 'active')
            ->where('users.allow_login', 1)
            ->whereNull('users.deleted_at')
            ->distinct()
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  array<int, string>  $permissoes
     * @return array<int, string>
     */
    private function alemDe(User $autor, array $permissoes): array
    {
        return array_values(array_filter($permissoes, fn (string $p) => ! $autor->can($p)));
    }
}
