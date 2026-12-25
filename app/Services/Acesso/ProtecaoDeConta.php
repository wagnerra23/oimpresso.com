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

    public function exigirAdministrador(?User $pessoa, int $businessId): void
    {
        abort_unless($pessoa !== null && $this->administra($pessoa, $businessId), 403, 'Só o administrador da empresa abre a segurança.');
    }

    /**
     * Senha, e-mail, usuário, login, situação, função e exclusão da conta de um administrador. Com
     * a regra `conferir_funcao_de_terceiros` ligada, também de quem tem função mais ampla que a sua.
     */
    public function mexerNoAcesso(User $autor, User $alvo, int $businessId): ?string
    {
        if ((int) $autor->id === (int) $alvo->id || $this->administra($autor, $businessId)) {
            return null;
        }
        if ($alvo->hasRole('Admin#'.$businessId)) {
            return 'Só um administrador da empresa altera o acesso de outro administrador.';
        }
        if (app(RegrasDaEmpresa::class)->vale('conferir_funcao_de_terceiros', $businessId)
            && $this->alemDe($autor, $alvo->getPermissionsViaRoles()->pluck('name')->all()) !== []) {
            return 'A função desta pessoa permite mais do que a sua. Peça a um administrador da empresa.';
        }

        return null;
    }

    /**
     * Dar uma função: para si mesma, a pessoa só fica com o que já pode. Para outra pessoa a mesma
     * conta vale com a regra `conferir_funcao_de_terceiros` ligada.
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
        if (! $propria && ! app(RegrasDaEmpresa::class)->vale('conferir_funcao_de_terceiros', $businessId)) {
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
        if (! $propria && ! app(RegrasDaEmpresa::class)->vale('conferir_funcao_de_terceiros', $businessId)) {
            return null;
        }

        $novas = array_diff($permissoes, $role ? $role->permissions->pluck('name')->all() : []);

        return $this->alemDe($autor, $novas) === []
            ? null
            : 'Você só pode acrescentar permissões que também tem. Peça a um administrador da empresa.';
    }

    /**
     * Lojas liberadas: ninguém amplia as próprias. Com `conferir_loja` ou `conferir_funcao_de_terceiros`,
     * ninguém libera a outra pessoa uma loja que não tem; o que ela já tinha pode voltar igual no formulário.
     *
     * @param  array<int, string>  $permissoes  'access_all_locations' e 'location.<id>'
     */
    public function ampliarLojas(User $autor, ?User $alvo, array $permissoes, int $businessId): ?string
    {
        if ($this->administra($autor, $businessId) || $autor->can('access_all_locations')) {
            return null;
        }
        if ($alvo !== null && (int) $autor->id === (int) $alvo->id) {
            return $this->alemDe($autor, $permissoes) === [] ? null : 'Peça a um administrador da empresa para liberar outra loja para você.';
        }
        $regras = app(RegrasDaEmpresa::class);
        if (! $regras->vale('conferir_loja', $businessId) && ! $regras->vale('conferir_funcao_de_terceiros', $businessId)) {
            return null;
        }
        $jaTinha = $alvo === null ? [] : $alvo->permissions->pluck('name')->all();

        return $this->alemDe($autor, array_diff($permissoes, $jaTinha)) === [] ? null
            : 'Você só pode liberar lojas que também acessa. Peça a um administrador da empresa.';
    }

    /**
     * As lojas que o pedido de cadastro quer liberar, no formato das permissões.
     *
     * @return array<int, string>
     */
    public static function lojasDoPedido(\Illuminate\Http\Request $request): array
    {
        return in_array($request->input('access_all_locations'), ['access_all_locations', 1, '1', true], true)
            ? ['access_all_locations']
            : array_map(fn ($l) => is_numeric($l) ? 'location.'.(int) $l : (string) $l, array_filter((array) $request->input('location_permissions', []), is_scalar(...)));
    }

    /**
     * A conta é o último administrador que consegue entrar? Chame dentro da transação da mudança:
     * a linha da empresa fica travada, e a contagem relê o que o pedido anterior gravou, para dois
     * pedidos simultâneos não tirarem os dois últimos.
     */
    public function ultimoAdministrador(User $alvo, int $businessId): ?string
    {
        DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id');

        // Quem tem data para sair não garante a empresa; só conta quando não há outro.
        $ativos = $this->administradoresAtivos($businessId, semPrazo: true, travando: true)
            ?: $this->administradoresAtivos($businessId, travando: true);
        if ($ativos !== [(int) $alvo->id]) {
            return null;
        }

        return 'Esta é a única conta de administrador que entra no sistema. Defina outro administrador antes.';
    }

    /** Pôr data para sair num administrador exige outro sem data. Chame dentro da transação da mudança. */
    public function unicoSemPrazo(User $alvo, int $businessId): ?string
    {
        if (! $alvo->hasRole('Admin#'.$businessId)) {
            return null;
        }
        DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id');

        return array_diff($this->administradoresAtivos($businessId, semPrazo: true, travando: true), [(int) $alvo->id]) !== [] ? null
            : 'Antes, deixe outro administrador sem data para acabar: a empresa não pode ficar sem nenhum.';
    }

    /**
     * Administradores que conseguem entrar hoje. `$semPrazo` deixa de fora também quem tem data para
     * sair; `$travando` lê o gravado agora, não a foto do começo da transação.
     *
     * @return array<int, int>
     */
    public function administradoresAtivos(int $businessId, bool $semPrazo = false, bool $travando = false): array
    {
        $ids = DB::table('users')
            ->join('model_has_roles as m', function ($j) {
                $j->on('m.model_id', '=', 'users.id')->where('m.model_type', User::class);
            })
            ->join('roles', 'roles.id', '=', 'm.role_id')
            ->where('users.business_id', $businessId)
            ->where('roles.name', 'Admin#'.$businessId)
            ->where('users.status', 'active')
            ->where('users.allow_login', 1)
            ->whereNull('users.deleted_at')
            ->when($travando, fn ($q) => $q->lockForUpdate())
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->unique()->sort()->values()->all();

        try {
            $fora = DB::table('acesso_contas')->whereIn('user_id', $ids)->whereNotNull('valido_ate')
                ->when(! $semPrazo, fn ($q) => $q->where('valido_ate', '<', now()->toDateString()))
                ->when($travando, fn ($q) => $q->lockForUpdate())
                ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        } catch (\Illuminate\Database\QueryException) {
            $fora = []; // tabela ainda não migrada: ninguém tem prazo
        }

        return array_values(array_diff($ids, $fora));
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
