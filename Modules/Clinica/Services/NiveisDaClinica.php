<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\User;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Níveis de acesso da clínica (ADR 0474 D6 · C4-09). Sem sistema novo: são papéis do Spatie, um por
 * nível e por clínica (`clinica.<nivel>#<empresa>`, a convenção `Nome#business_id` do core), com as
 * permissões de `clinica.niveis`. Cada pessoa tem UM nível na clínica; trocar tira o anterior.
 * Recepção nunca recebe permissão clínica — o servidor barra também por URL.
 */
final class NiveisDaClinica
{
    /** @return array<string, array{rotulo: string, permissoes: list<string>}> */
    public static function niveis(): array
    {
        return (array) config('clinica.niveis', []);
    }

    /** @return list<string> todas as permissões do módulo */
    public static function permissoes(): array
    {
        $todas = [];
        foreach (self::niveis() as $n) {
            $todas = array_merge($todas, $n['permissoes']);
        }

        return array_values(array_unique($todas));
    }

    public static function papel(string $nivel, int $businessId): string
    {
        if (! array_key_exists($nivel, self::niveis())) {
            throw new InvalidArgumentException("Nível desconhecido: {$nivel}");
        }

        return 'clinica.'.$nivel.'#'.$businessId;
    }

    /** Cria (ou acerta) os 5 papéis da clínica com as permissões da configuração. Idempotente. */
    public function garantirPapeis(int $businessId): void
    {
        foreach (self::permissoes() as $p) {
            Permission::findOrCreate($p, 'web');
        }
        foreach (self::niveis() as $nivel => $def) {
            $role = Role::query()->firstOrCreate(
                ['name' => self::papel($nivel, $businessId), 'guard_name' => 'web'],
                ['business_id' => $businessId, 'is_default' => 0],
            );
            $role->syncPermissions($def['permissoes']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function definir(User $user, string $nivel, int $businessId): void
    {
        $alvo = self::papel($nivel, $businessId);
        // A clínica que recebeu o módulo pelo pacote, e não pelo cadastro do site, ainda não tem os papéis.
        if (! Role::query()->where('name', $alvo)->where('guard_name', 'web')->exists()) {
            $this->garantirPapeis($businessId);
        }
        foreach (array_keys(self::niveis()) as $n) {
            $papel = self::papel($n, $businessId);
            if ($papel !== $alvo && $user->hasRole($papel)) {
                $user->removeRole($papel);
            }
        }
        if (! $user->hasRole($alvo)) {
            $user->assignRole($alvo);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function nivelDe(User $user, int $businessId): ?string
    {
        foreach (array_keys(self::niveis()) as $n) {
            if ($user->hasRole(self::papel($n, $businessId))) {
                return $n;
            }
        }

        return null;
    }
}