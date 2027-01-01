<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Tira `jana.cc.read.team` (tela Sessões do Claude) dos papéis de empresa cliente (US-FORJA-030).
 *
 * A chave `telas_so_equipe` fecha o que o dono de empresa herda pelo papel `Admin#`, mas não o que foi
 * marcado direto no papel. Medido em produção em 01/01/2027: um só papel de cliente nessa situação.
 * Papel da empresa operadora e permissão dada direto à pessoa não mudam.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('role_has_permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        $permissoes = DB::table('permissions')->where('name', 'jana.cc.read.team')->pluck('id');
        $papeis = DB::table('roles')->where('business_id', '!=', (int) config('constants.operator_business_id'))->pluck('id');
        if ($permissoes->isEmpty() || $papeis->isEmpty()) {
            return;
        }

        DB::table('role_has_permissions')->whereIn('permission_id', $permissoes)->whereIn('role_id', $papeis)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Não devolve o acesso: se for preciso, marque de novo no papel. */
    public function down(): void
    {
    }
};
