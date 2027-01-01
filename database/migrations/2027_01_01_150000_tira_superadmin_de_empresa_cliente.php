<?php

declare(strict_types=1);

use App\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Tira `superadmin` de papel e de pessoa de empresa cliente (ADR 0093 e 0415).
 *
 * Com ela, a pessoa entra como usuário de outra empresa (`ManageUserController::signInAsUser`), muda as
 * regras do sistema inteiro e passa por cima do pacote contratado. Nenhuma tela oferece essa permissão:
 * o que existe é concessão antiga. São dois caminhos, o papel e a permissão dada direto à pessoa.
 * A empresa operadora não muda, e quem está em `administrator_usernames` não depende desta linha.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['permissions', 'roles', 'role_has_permissions', 'model_has_permissions', 'users'] as $tabela) {
            if (! Schema::hasTable($tabela)) {
                return;
            }
        }

        $permissoes = DB::table('permissions')->where('name', 'superadmin')->pluck('id');
        if ($permissoes->isEmpty()) {
            return;
        }
        $operadora = (int) config('constants.operator_business_id');

        DB::transaction(function () use ($permissoes, $operadora): void {
            DB::table('role_has_permissions')->whereIn('permission_id', $permissoes)
                ->whereIn('role_id', DB::table('roles')->where('business_id', '!=', $operadora)->pluck('id'))
                ->delete();

            // Parte das pessoas que têm a permissão, e não da tabela inteira de usuários.
            $diretas = DB::table('model_has_permissions')->whereIn('permission_id', $permissoes)
                ->where('model_type', (new User())->getMorphClass());
            $deCliente = DB::table('users')->whereIn('id', (clone $diretas)->pluck('model_id'))
                ->where('business_id', '!=', $operadora)->pluck('id');
            $diretas->whereIn('model_id', $deCliente)->delete();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Não devolve o acesso: voltar atrás é decisão do dono, pessoa a pessoa. */
    public function down(): void
    {
    }
};
